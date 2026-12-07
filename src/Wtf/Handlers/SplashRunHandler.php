<?php
// src/Wtf/Handlers/SplashRunHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'splash_run'. Bridges WTF to a Splash Writers' Room pipeline.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\SplashEngine;
use Exception;

class SplashRunHandler implements StepHandlerInterface
{
    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $templateId = (int)($config['template_id'] ?? 0);
        $sourceKey = $config['source_text_context_key'] ?? '';
        $writebackKey = $config['writeback_context_key'] ?? '';
        $userId = (int)($step['user_id'] ?? 0);

        if ($templateId <= 0) {
            return ['success' => false, 'error' => "splash_run step config requires 'template_id'."];
        }

        $engine = new SplashEngine();
        $pollState = $step['result'] ?? [];
        $splashRunId = $pollState['splash_run_id'] ?? null;

        try {
            if (!$splashRunId) {
                $sourceText = $this->resolveMultiSourceText($config, $context);
                $run = $engine->startRun($userId, $templateId, $sourceText, 'WTF Step: ' . ($step['label'] ?? 'Splash'));
                $splashRunId = $run['id'];
            }

            $curSp = $engine->getRun($userId, (int)$splashRunId);
            if (!empty($step['is_retry'])) {
                if ($curSp && in_array($curSp['status'], ['failed', 'cancelled'], true)) {
                    $curSp = $engine->resumeRun($userId, (int)$splashRunId);
                }
            }

            global $spw;
            $pdo = $spw->getPDO();
            $root = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 3), '/');

            if ($curSp && $curSp['status'] === 'running' && !empty($curSp['is_generating'])) {
                $pidFile = $root . "/temp/splash_pid_{$curSp['id']}.pid";
                $alive = false;
                if (is_file($pidFile)) {
                    $spid = (int)trim((string)@file_get_contents($pidFile));
                    if ($spid > 0 && file_exists("/proc/{$spid}")) {
                        $alive = true;
                    }
                } elseif (!empty($curSp['updated_at']) && (time() - strtotime((string)$curSp['updated_at'])) < 20) {
                    $alive = true; // startup grace while PyAPI spawns php
                }

                if ($alive) {
                    $activeRole = 'Running...';
                    foreach ($curSp['roles'] as $r) {
                        if ($r['status'] === 'active' || $r['status'] === 'pending') { $activeRole = $r['role_name']; break; }
                    }
                    return [
                        'in_progress' => true,
                        'summary' => "Splash Run #{$curSp['id']} working: [{$activeRole}]...",
                        'data' => ['splash_run_id' => $curSp['id']]
                    ];
                }

                $pdo->prepare("UPDATE splash_runs SET status = 'failed', is_generating = 0, last_error = COALESCE(NULLIF(last_error,''), 'Splash background worker exited unexpectedly (timeout or crash).'), finished_at = NOW() WHERE id = ? AND user_id = ? AND status = 'running'")
                    ->execute([(int)$curSp['id'], $userId]);
                $curSp = $engine->getRun($userId, (int)$curSp['id']);
            }

            if ($curSp && $curSp['status'] === 'running' && empty($curSp['is_generating'])) {
                $modelOverride = trim((string)($config['model_override'] ?? '')) ?: null;
                $fallbackModel = trim((string)($config['fallback_model'] ?? '')) ?: null;
                $pdo->prepare("
                    UPDATE splash_runs
                    SET is_generating = 1,
                        auto_advance = 1,
                        model_override = COALESCE(?, model_override),
                        fallback_model = COALESCE(?, fallback_model),
                        updated_at = NOW()
                    WHERE id = ? AND user_id = ?
                ")->execute([$modelOverride, $fallbackModel, (int)$splashRunId, $userId]);

                $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? (getenv('WORDNET_PYAPI_URL') ?: 'http://127.0.0.1:8009'), '/');
                $ch = curl_init($pyapiUrl . '/aiprovider/splash_bg');
                curl_setopt_array($ch, [
                    CURLOPT_POST => 1,
                    CURLOPT_POSTFIELDS => json_encode(['run_id' => (int)$splashRunId, 'user_id' => $userId]),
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
                    $pdo->prepare("UPDATE splash_runs SET is_generating = 0 WHERE id = ? AND user_id = ?")
                        ->execute([(int)$splashRunId, $userId]);
                    throw new Exception("Failed to dispatch /aiprovider/splash_bg: " . ($pyErr ?: "HTTP {$pyCode}"));
                }

                $curSp = $engine->getRun($userId, (int)$splashRunId);
            }

            $run = $curSp;

            if ($run['status'] === 'failed') {
                return [
                    'success' => false,
                    'error' => "Splash Run #{$run['id']} failed: " . ($run['last_error'] ?? 'Unknown error'),
                    'data' => ['splash_run_id' => $run['id']]
                ];
            }

            if ($run['status'] === 'done') {
                $contextPatch = [];
                if ($writebackKey !== '') {
                    $contextPatch[$writebackKey] = $run['final_output_text'];
                }

                return [
                    'success' => true,
                    'summary' => "Splash Writers' Room finished successfully.",
                    'data' => ['splash_run_id' => $run['id']],
                    'context_patch' => $contextPatch
                ];
            }

            // Find current active role for summary
            $activeRole = 'Initializing...';
            foreach ($run['roles'] as $r) {
                if ($r['status'] === 'active' || $r['status'] === 'pending') {
                    $activeRole = $r['role_name'];
                    break;
                }
            }

            return [
                'in_progress' => true,
                'summary' => "Splash Writers' Room working: [{$activeRole}]...",
                'data' => ['splash_run_id' => $run['id']]
            ];

        } catch (Exception $e) {
            return ['success' => false, 'error' => 'splash_run handler error: ' . $e->getMessage()];
        }
    }

    private function resolveMultiSourceText(array $config, array $context): string
    {
        $keys = [];
        $rawPrimary = $config['source_text_context_key'] ?? '';
        foreach (is_array($rawPrimary) ? $rawPrimary : explode(',', (string)$rawPrimary) as $k) {
            $k = trim((string)$k);
            if ($k !== '') $keys[] = $k;
        }
        if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
            foreach ($config['extra_source_keys'] as $ek) {
                $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                if ($k !== '') $keys[] = $k;
            }
        }
        $keys = array_values(array_unique($keys));
        if (empty($keys)) return '';

        $parts = [];
        foreach ($keys as $k) {
            $val = $context[$k] ?? null;
            if ($val === null && $k === 'source_text' && isset($context['prompt'])) $val = $context['prompt'];
            if ($val === null && $k === 'prompt' && isset($context['source_text'])) $val = $context['source_text'];
            if ($val === null) continue;
            $str = is_string($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if (trim((string)$str) !== '') $parts[] = ['key' => $k, 'text' => (string)$str];
        }
        if (empty($parts)) return '';
        if (count($parts) === 1) return $parts[0]['text'];

        return implode("\n\n", array_map(fn($p) => "═══ INPUT: " . strtoupper($p['key']) . " ═══\n" . $p['text'], $parts));
    }
}