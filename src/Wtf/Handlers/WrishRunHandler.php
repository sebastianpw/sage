<?php
// src/Wtf/Handlers/WrishRunHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'wrish_run'. Bridges a WTF step to a Wrish automated run.
//
// Session behavior:
//   - If config['wrish_session_id'] is blank (DEFAULT / RECOMMENDED for templates),
//     a brand-new wrish_chat_sessions row is auto-created on first tick of this
//     WTF step and tracked in wtf_run_steps.result_json across polling ticks.
//   - If config['wrish_session_id'] IS explicitly specified, that session is used;
//     if it already completed ('done' / completed plan) and overwriteDone is false,
//     it is reused cleanly without re-running.
//
// Prompt behavior (Turn 1):
//   - Checks config['initial_message_context_key'] -> config['initial_message']
//     -> context['user_prompt'] -> context['prompt'] -> context['initial_message']
//     -> context['story'] (while source_text_context_key feeds contextExtra).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\WrishEngine;
use PDO;
use Exception;

class WrishRunHandler implements StepHandlerInterface
{
    private PDO $pdo;
    private $spw;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
    }

    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $wrishUserId = (int)($config['wrish_user_id'] ?? ($step['user_id'] ?? 1));
        if ($wrishUserId <= 0) $wrishUserId = 1;

        $pollState = is_array($step['result'] ?? null) ? $step['result'] : [];
        $configuredSessionId = trim((string)($config['wrish_session_id'] ?? ''));
        $isPinnedSession = ($configuredSessionId !== '');

        if ($isPinnedSession) {
            $sessionId = $configuredSessionId;
        } elseif (!empty($pollState['wrish_session_id'])) {
            $sessionId = (string)$pollState['wrish_session_id'];
        } else {
            $sessionId = 'wrish-wtf-' . ($step['run_id'] ?? '0') . '-' . bin2hex(random_bytes(4));
            $sessTitle = trim((string)($step['label'] ?? 'WTF Wrish Run'));
            if (!empty($context['prompt']) && is_string($context['prompt'])) {
                $sessTitle = mb_substr(preg_replace('/\s+/', ' ', trim($context['prompt'])), 0, 60, 'UTF-8');
            }
            $this->pdo->prepare("
                INSERT IGNORE INTO wrish_chat_sessions (session_id, user_id, title, is_generating, updated_at)
                VALUES (?, ?, ?, 0, NOW())
            ")->execute([$sessionId, $wrishUserId, $sessTitle]);
        }

        $engine = new WrishEngine();

        try {
            // Load session / user settings
            $setStmt = $this->pdo->prepare("SELECT * FROM wrish_session_settings WHERE user_id = ? AND session_id = ?");
            $setStmt->execute([$wrishUserId, $sessionId]);
            $sessSettingsRow = $setStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            if (empty($sessSettingsRow)) {
                $setStmt = $this->pdo->prepare("SELECT * FROM wrish_settings WHERE user_id = ?");
                $setStmt->execute([$wrishUserId]);
                $sessSettingsRow = $setStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            }

            $overwriteDone = (bool)($sessSettingsRow['overwrite_done'] ?? 0);

            // If pinned session already finished cleanly, reuse its output without re-running
            if ($isPinnedSession && !$overwriteDone && empty($pollState['wrish_run_id'])) {
                $doneRunSt = $this->pdo->prepare("SELECT * FROM wrish_runs WHERE user_id = ? AND session_id = ? AND status = 'done' ORDER BY id DESC LIMIT 1");
                $doneRunSt->execute([$wrishUserId, $sessionId]);
                $doneRun = $doneRunSt->fetch(PDO::FETCH_ASSOC);
                if ($doneRun) {
                    return $this->mapRunToResult($doneRun, 'reused_completed', $config, $context, $sessionId);
                }
            }

            $run = null;
            if (!empty($pollState['wrish_run_id'])) {
                $run = $engine->getRun($wrishUserId, (int)$pollState['wrish_run_id']);
                if ($run && !empty($step['is_retry']) && in_array($run['status'], ['failed', 'cancelled'], true)) {
                    $this->pdo->prepare("UPDATE wrish_runs SET status='running', last_error=NULL, finished_at=NULL WHERE id=? AND user_id=?")
                        ->execute([(int)$run['id'], $wrishUserId]);
                    $run = $engine->getRun($wrishUserId, (int)$run['id']);
                }
            }
            if (!$run) {
                $run = $engine->getActiveRun($wrishUserId, $sessionId);
            }
            if (!$run) {
                $run = $engine->startRun(
                    $wrishUserId,
                    $sessionId,
                    false,
                    isset($config['max_steps']) ? (int)$config['max_steps'] : null
                );
            }

            if (!in_array($run['status'], ['running'], true)) {
                return $this->mapRunToResult($run, null, $config, $context, $sessionId);
            }

            // Check if a background wrish_bg_runner is already running for this session
            $sessSt = $this->pdo->prepare("SELECT is_generating, UNIX_TIMESTAMP(updated_at) AS upd_ts FROM wrish_chat_sessions WHERE session_id = ? AND user_id = ? LIMIT 1");
            $sessSt->execute([$sessionId, $wrishUserId]);
            $sessRow = $sessSt->fetch(PDO::FETCH_ASSOC);
            if ($sessRow && !empty($sessRow['is_generating'])) {
                $root = rtrim($this->spw->getProjectPath() ?: dirname(__DIR__, 3), '/');
                $pidFile = $root . "/temp/wrish_pid_{$sessionId}.pid";
                $alive = false;
                if (is_file($pidFile)) {
                    $wpid = (int)trim((string)@file_get_contents($pidFile));
                    if ($wpid > 0 && file_exists("/proc/{$wpid}")) {
                        $alive = true;
                    }
                } elseif ((time() - (int)($sessRow['upd_ts'] ?? 0)) < 20) {
                    $alive = true; // startup grace while PyAPI spawns php
                }
                if ($alive) {
                    return $this->mapRunToResult($run, 'running_async', $config, $context, $sessionId);
                }
                // Worker exited without clearing lock (e.g. killed by watchdog or crashed)
                $this->pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
                    ->execute([$sessionId, $wrishUserId]);
                $this->pdo->prepare("UPDATE wrish_runs SET status = 'failed', last_error = COALESCE(NULLIF(last_error,''), 'Wrish background worker exited unexpectedly (timeout or crash).'), finished_at = NOW() WHERE id = ? AND status = 'running'")
                    ->execute([(int)$run['id']]);
                $run = $engine->getRun($wrishUserId, (int)$run['id']);
                return $this->mapRunToResult($run, null, $config, $context, $sessionId);
            }

            $turn1Message = $this->resolveInitialMessage($config, $context);
            $turn1Norm = trim((string)($turn1Message ?? ''));

            $contextExtra = trim((string)($sessSettingsRow['context_extra'] ?? ''));
            $resolvedSources = $this->resolveMultiSourceParts($config, $context);
            foreach ($resolvedSources as $sp) {
                $spNorm = trim((string)$sp['text']);
                if ($spNorm === '' || ($turn1Norm !== '' && $spNorm === $turn1Norm)) {
                    continue; // Already sent as Turn 1 QUERY in wrish_conversation — never duplicate in contextExtra
                }
                if ($contextExtra !== '' && str_contains($contextExtra, $spNorm)) {
                    continue;
                }
                $block = "=== SOURCE CONTEXT ({$sp['key']}) ===\n" . $sp['text'];
                $contextExtra = $contextExtra !== '' ? $contextExtra . "\n\n" . $block : $block;
            }

            $resolvedGenCfgId = trim((string)($config['generator_config_id'] ?? ''));
            if ($resolvedGenCfgId === '') {
                $resolvedGenCfgId = trim((string)($sessSettingsRow['generator_config_id'] ?? ''));
            }
            if ($resolvedGenCfgId === '') {
                $gSt = $this->pdo->prepare("SELECT generator_config_id FROM wrish_settings WHERE user_id = ? LIMIT 1");
                $gSt->execute([$wrishUserId]);
                $resolvedGenCfgId = trim((string)($gSt->fetchColumn() ?: ''));
            }
            if ($resolvedGenCfgId === '') {
                $resolvedGenCfgId = WrishEngine::CREATIVE_CONFIG_ID;
            }

            $settings = [
                'depth' => $sessSettingsRow['depth'] ?? 'standard',
                'frictionIntensity' => $sessSettingsRow['friction_intensity'] ?? 'medium',
                'autoAdvance' => false,
                'autonomousMode' => true,
                'sessionTopic' => $sessSettingsRow['session_topic'] ?? '',
                'contextExtra' => $contextExtra,
                'overwriteDone' => $overwriteDone,
                'generatorConfigId' => $resolvedGenCfgId,
            ];
            if (!empty($config['model_override'])) {
                $settings['modelOverride'] = trim((string)$config['model_override']);
            } elseif (!empty($sessSettingsRow['model_override'])) {
                $settings['modelOverride'] = trim((string)$sessSettingsRow['model_override']);
            }
            $fbModel = trim((string)($config['fallback_model'] ?? ($sessSettingsRow['fallback_model'] ?? '')));
            if ($fbModel !== '') {
                $settings['fallbackModel'] = $fbModel;
                $settings['fallback_model'] = $fbModel;
            }

            // Keep wrish_session_settings in sync so opening wrish.php reflects the exact config/model used by WTF
            if ((int)$run['steps_completed'] === 0) {
                try {
                    $this->pdo->prepare("
                        INSERT INTO wrish_session_settings (session_id, user_id, model_override, generator_config_id)
                        VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            model_override = COALESCE(VALUES(model_override), model_override),
                            generator_config_id = COALESCE(VALUES(generator_config_id), generator_config_id)
                    ")->execute([
                        $sessionId,
                        $wrishUserId,
                        !empty($settings['modelOverride']) ? $settings['modelOverride'] : null,
                        $resolvedGenCfgId,
                    ]);
                } catch (\Throwable $e) {}
            }

            $initialMessage = ((int)$run['steps_completed'] === 0) ? $turn1Message : null;
            $settings['autoAdvance'] = true;

            $root = rtrim($this->spw->getProjectPath() ?: dirname(__DIR__, 3), '/');
            $reqFile = $root . "/temp/wrish_req_{$sessionId}.json";
            if (!is_dir(dirname($reqFile))) @mkdir(dirname($reqFile), 0777, true);
            @file_put_contents($reqFile, json_encode([
                'user_id' => $wrishUserId,
                'session_id' => $sessionId,
                'message' => $initialMessage,
                'settings' => $settings,
                'run_id' => (int)$run['id'],
                'wtf_run_id' => !empty($step['run_id']) ? (int)$step['run_id'] : null,
                'wtf_step_id' => !empty($step['id']) ? (int)$step['id'] : null,
                'ts' => (int)round(microtime(true) * 1000),
            ], JSON_UNESCAPED_UNICODE));

            $sessTitle = trim((string)($step['label'] ?? 'WTF Wrish Run'));
            $this->pdo->prepare("
                INSERT INTO wrish_chat_sessions (session_id, user_id, title, is_generating, updated_at)
                VALUES (?, ?, ?, 1, NOW())
                ON DUPLICATE KEY UPDATE is_generating = 1, updated_at = NOW()
            ")->execute([$sessionId, $wrishUserId, $sessTitle]);

            $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? (getenv('WORDNET_PYAPI_URL') ?: 'http://127.0.0.1:8009'), '/');
            $ch = curl_init($pyapiUrl . '/aiprovider/wrish_bg');
            curl_setopt_array($ch, [
                CURLOPT_POST => 1,
                CURLOPT_POSTFIELDS => json_encode(['session_id' => $sessionId, 'user_id' => $wrishUserId]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 15,
            ]);
            $pyResp = curl_exec($ch);
            $pyCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $pyErr = curl_error($ch);
            curl_close($ch);

            if ($pyResp === false || $pyCode < 200 || $pyCode >= 300) {
                $this->pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
                    ->execute([$sessionId, $wrishUserId]);
                @unlink($reqFile);
                throw new Exception("Failed to dispatch /aiprovider/wrish_bg: " . ($pyErr ?: "HTTP {$pyCode}"));
            }

            return $this->mapRunToResult($run, 'dispatched', $config, $context, $sessionId);
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => 'wrish_run handler error: ' . $e->getMessage(),
                'data' => ['wrish_session_id' => $sessionId],
            ];
        }
    }

    private function resolveMultiSourceParts(array $config, array $context): array
    {
        $keys = [];
        foreach (explode(',', (string)($config['source_text_context_key'] ?? '')) as $k) {
            $k = trim($k);
            if ($k !== '') $keys[] = $k;
        }
        if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
            foreach ($config['extra_source_keys'] as $ek) {
                $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                if ($k !== '') $keys[] = $k;
            }
        }
        $keys = array_values(array_unique($keys));
        $parts = [];
        $seen = [];
        foreach ($keys as $k) {
            $val = $context[$k] ?? null;
            if ($val === null && $k === 'source_text' && isset($context['prompt'])) $val = $context['prompt'];
            if ($val === null && $k === 'prompt' && isset($context['source_text'])) $val = $context['source_text'];
            if ($val === null) continue;
            $s = is_string($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE);
            $norm = trim((string)$s);
            if ($norm !== '' && !isset($seen[$norm])) {
                $seen[$norm] = true;
                $parts[] = ['key' => $k, 'text' => (string)$s];
            }
        }
        return $parts;
    }

    private function resolveInitialMessage(array $config, array $context): ?string
    {
        $msgKey = trim((string)($config['initial_message_context_key'] ?? ''));
        if ($msgKey !== '' && isset($context[$msgKey])) {
            $val = is_string($context[$msgKey]) ? $context[$msgKey] : json_encode($context[$msgKey], JSON_UNESCAPED_UNICODE);
            if (trim($val) !== '') return $val;
        }

        $cfgMsg = trim((string)($config['initial_message'] ?? ''));
        if ($cfgMsg !== '') {
            return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($context) {
                $val = $context;
                foreach (explode('.', trim($m[1])) as $k) {
                    if (is_array($val) && array_key_exists($k, $val)) $val = $val[$k];
                    else return '';
                }
                return is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string)$val;
            }, $cfgMsg);
        }

        foreach (['user_prompt', 'prompt', 'initial_message', 'story'] as $autoKey) {
            if (!empty($context[$autoKey])) {
                $val = is_string($context[$autoKey]) ? $context[$autoKey] : json_encode($context[$autoKey], JSON_UNESCAPED_UNICODE);
                if (trim($val) !== '') return $val;
            }
        }

        return null;
    }

    private function mapRunToResult(array $run, ?string $lastTurnType = null, array $config = [], array $context = [], string $sessionId = ''): array
    {
        $status = $run['status'];
        $sid = $sessionId !== '' ? $sessionId : (string)($run['session_id'] ?? '');

        if ($status === 'running') {
            $label = $lastTurnType ? " (last turn: {$lastTurnType})" : '';
            $planSt = $this->pdo->prepare("
                SELECT COUNT(*) AS total_steps,
                       SUM(CASE WHEN s.status = 'done' THEN 1 ELSE 0 END) AS done_steps
                FROM wrish_plan_steps s
                JOIN wrish_plans p ON s.plan_id = p.id
                WHERE p.session_id = ?
            ");
            $planSt->execute([$sid]);
            $pCounts = $planSt->fetch(PDO::FETCH_ASSOC);
            $totalPlanSteps = (int)($pCounts['total_steps'] ?? 0);
            $donePlanSteps = (int)($pCounts['done_steps'] ?? 0);
            $progressStr = $totalPlanSteps > 0
                ? "Step {$donePlanSteps}/{$totalPlanSteps} done"
                : "Creating Battle Plan";

            return [
                'in_progress' => true,
                'summary' => "Wrish run #{$run['id']} ({$sid}): {$progressStr}{$label}.",
                'data' => [
                    'wrish_run_id' => $run['id'],
                    'wrish_session_id' => $sid,
                    'steps_completed' => $run['steps_completed'],
                    'plan_steps_done' => $donePlanSteps,
                    'plan_steps_total' => $totalPlanSteps,
                ],
            ];
        }

        if ($status === 'done') {
            $writebackKey = $config['writeback_context_key'] ?? '';
            $sourceKey = $config['source_text_context_key'] ?? '';
            $contextPatch = [];

            if ($writebackKey !== '') {
                $stmt = $this->pdo->prepare("
                    SELECT s.title, s.result_summary
                    FROM wrish_plan_steps s
                    JOIN wrish_plans p ON s.plan_id = p.id
                    WHERE p.session_id = ?
                    ORDER BY s.step_order ASC
                ");
                $stmt->execute([$run['session_id']]);
                $steps = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $turn1Norm = trim((string)($this->resolveInitialMessage($config, $context) ?? ''));
                $fullPlotDocument = "";
                foreach ($this->resolveMultiSourceParts($config, $context) as $sp) {
                    $spNorm = trim($sp['text']);
                    if ($spNorm === '' || ($turn1Norm !== '' && $spNorm === $turn1Norm)) {
                        continue; // Never duplicate Turn 1 prompt into downstream writeback
                    }
                    $fullPlotDocument .= "=== SOURCE CONTEXT ({$sp['key']}) ===\n\n" . $spNorm . "\n\n";
                }

                $fullPlotDocument .= "=== NARRATIVE PLOT OUTLINE ===\n\n";
                foreach ($steps as $s) {
                    $fullPlotDocument .= "## " . $s['title'] . "\n";
                    $fullPlotDocument .= ($s['result_summary'] ?? '') . "\n\n";
                }

                $contextPatch[$writebackKey] = $fullPlotDocument;
            }

            return [
                'success' => true,
                'summary' => "Wrish run #{$run['id']} ({$sid}) completed — {$run['steps_completed']} steps.",
                'data' => [
                    'wrish_run_id' => $run['id'],
                    'wrish_session_id' => $sid,
                    'steps_completed' => $run['steps_completed'],
                ],
                'context_patch' => $contextPatch,
            ];
        }

        $suffix = !empty($run['last_error']) ? ' ' . $run['last_error'] : '';
        return [
            'success' => false,
            'error' => "Wrish run #{$run['id']} ({$sid}) ended with status '{$status}'.{$suffix}",
            'data' => ['wrish_run_id' => $run['id'], 'wrish_session_id' => $sid],
        ];
    }
}
