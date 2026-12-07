<?php
// src/Wtf/Handlers/AgentishRunHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'agentish_run'. Bridges 1 single WTF step to a Bounded Agent Step
// (AgentishEngine) without blocking the 1s scheduler heartbeat.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\AgentishEngine;
use Exception;

class AgentishRunHandler implements StepHandlerInterface
{
    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $templateId = (int)($config['template_id'] ?? 0);
        $sourceKey = (string)($config['source_text_context_key'] ?? '');
        $sharedKey = (string)($config['shared_text_context_key'] ?? '');
        $writebackKey = (string)($config['writeback_context_key'] ?? '');
        $userId = (int)($step['user_id'] ?? 0);

        if ($templateId <= 0) {
            return ['success' => false, 'error' => "agentish_run step config requires 'template_id'."];
        }

        $engine = new AgentishEngine();
        $pollState = $step['result'] ?? [];
        $agentishRunId = $pollState['agentish_run_id'] ?? null;
        if (!empty($step['is_retry']) && $agentishRunId) {
            $curAg = $engine->getRunSummary($userId, (int)$agentishRunId);
            if ($curAg && in_array($curAg['status'], ['failed', 'cancelled'], true)) {
                $agentishRunId = null;
            }
        }

        try {
            if (!$agentishRunId) {
                $sourceText = $this->resolveContextKeys($sourceKey, $config['extra_source_keys'] ?? [], $context);
                $sharedJoined = $this->resolveContextKeys($sharedKey, [], $context);
                $sharedText = $sharedJoined !== '' ? $sharedJoined : null;

                $kickstarterId = !empty($config['kickstarter_id']) ? (int)$config['kickstarter_id'] : null;
                $rawKsValues = is_array($config['kickstarter_values'] ?? null) ? $config['kickstarter_values'] : null;
                $resolvedKsValues = null;
                if ($rawKsValues !== null) {
                    $resolvedKsValues = [];
                    foreach ($rawKsValues as $k => $v) {
                        if (!is_scalar($v)) {
                            $resolvedKsValues[$k] = $v;
                            continue;
                        }
                        $resolvedKsValues[$k] = preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($context, $sourceText, $sharedText) {
                            $key = trim($m[1]);
                            if ($key === 'source') return $sourceText;
                            if ($key === 'shared') return (string)($sharedText ?? '');
                            $val = $context;
                            foreach (explode('.', $key) as $seg) {
                                if (is_array($val) && array_key_exists($seg, $val)) $val = $val[$seg];
                                else return $m[0];
                            }
                            return is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string)$val;
                        }, (string)$v);
                    }
                }

                $modelOverride = trim((string)($config['model_override'] ?? '')) ?: null;
                $fallbackModel = trim((string)($config['fallback_model'] ?? '')) ?: null;
                $run = $engine->startRun(
                    $userId,
                    $templateId,
                    $sourceText,
                    $sharedText,
                    'WTF Step: ' . ($step['label'] ?? 'Bounded Agent'),
                    true,
                    $modelOverride,
                    $kickstarterId,
                    $resolvedKsValues,
                    $fallbackModel
                );

                return [
                    'in_progress' => true,
                    'summary' => "Bounded Agent Run #{$run['id']} started...",
                    'data' => ['agentish_run_id' => $run['id']],
                ];
            }

            $run = $engine->getRunSummary($userId, (int)$agentishRunId);
            if (!$run) {
                return ['success' => false, 'error' => "Agentish Run #{$agentishRunId} not found."];
            }

            if ($run['status'] === 'waiting_human') {
                return [
                    'requires_human' => true,
                    'summary' => "Agent asks: " . ($run['human_question'] ?: 'Needs human input in Agentish UI.'),
                    'data' => ['agentish_run_id' => $run['id']],
                ];
            }

            if ($run['status'] === 'failed' || $run['status'] === 'cancelled') {
                return [
                    'success' => false,
                    'error' => "Agentish Run #{$run['id']} {$run['status']}: " . ($run['last_error'] ?? 'Unknown error'),
                    'data' => ['agentish_run_id' => $run['id']],
                ];
            }

            if ($run['status'] === 'done') {
                $contextPatch = [];
                if ($writebackKey !== '') {
                    $fullRun = $engine->getRun($userId, (int)$agentishRunId);
                    if (!empty($fullRun['final_output_json'])) {
                        $decoded = json_decode((string)$fullRun['final_output_json'], true);
                        $contextPatch[$writebackKey] = ($decoded !== null) ? $decoded : $fullRun['final_output_text'];
                    } else {
                        $contextPatch[$writebackKey] = $fullRun['final_output_text'] ?? '';
                    }
                }

                return [
                    'success' => true,
                    'summary' => "Bounded Agent Run #{$run['id']} completed ({$run['steps_taken']} steps, {$run['elapsed_seconds']}s).",
                    'data' => ['agentish_run_id' => $run['id']],
                    'context_patch' => $contextPatch,
                ];
            }

            return [
                'in_progress' => true,
                'summary' => "Bounded Agent #{$run['id']} running...",
                'data' => ['agentish_run_id' => $run['id']],
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'agentish_run handler error: ' . $e->getMessage()];
        }
    }

    private function resolveContextKeys(string $csvKeys, array $extraKeys, array $context): string
    {
        $keys = [];
        foreach (explode(',', $csvKeys) as $k) {
            $k = trim($k);
            if ($k !== '') $keys[] = $k;
        }
        foreach ($extraKeys as $ek) {
            $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
            if ($k !== '') $keys[] = $k;
        }
        $keys = array_values(array_unique($keys));
        $parts = [];
        foreach ($keys as $k) {
            $val = $context[$k] ?? null;
            if ($val === null && $k === 'source_text' && isset($context['prompt'])) $val = $context['prompt'];
            if ($val === null) continue;
            $s = is_string($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE);
            if (trim((string)$s) !== '') $parts[] = ['key' => $k, 'text' => (string)$s];
        }
        if (count($parts) === 1) return $parts[0]['text'];
        return implode("\n\n", array_map(fn($p) => "═══ INPUT: " . strtoupper($p['key']) . " ═══\n" . $p['text'], $parts));
    }
}