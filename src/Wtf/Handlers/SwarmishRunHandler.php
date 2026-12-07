<?php
// src/Wtf/Handlers/SwarmishRunHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'swarmish_run'. Bridges 1 single WTF step to a full Swarmish
// Split -> Parallel Fan-Out -> Merge run without blocking the 1s scheduler.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\SwarmishEngine;
use Exception;

class SwarmishRunHandler implements StepHandlerInterface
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
            return ['success' => false, 'error' => "swarmish_run step config requires 'template_id'."];
        }

        $engine = new SwarmishEngine();
        $pollState = $step['result'] ?? [];
        $swarmishRunId = $pollState['swarmish_run_id'] ?? null;

        try {
            if (!$swarmishRunId) {
                $sourceText = $this->resolveContextKeysText($sourceKey, $config['extra_source_keys'] ?? null, $context, 'INPUT');
                $sharedText = $this->resolveContextKeysText($sharedKey, $config['extra_shared_keys'] ?? null, $context, 'SHARED');

                $modelOverride = trim((string)($config['model_override'] ?? '')) ?: null;
                $fallbackModel = trim((string)($config['fallback_model'] ?? '')) ?: null;
                $run = $engine->startRun(
                    $userId,
                    $templateId,
                    $sourceText,
                    $sharedText,
                    'WTF Step: ' . ($step['label'] ?? 'Swarmish'),
                    true,
                    $modelOverride,
                    $fallbackModel
                );

                return [
                    'in_progress' => true,
                    'summary' => "Swarmish Run #{$run['id']} started (phase: {$run['phase']})...",
                    'data' => ['swarmish_run_id' => $run['id']],
                ];
            }

            $run = $engine->getRunSummary($userId, (int)$swarmishRunId);
            if (!$run) {
                return ['success' => false, 'error' => "Swarmish Run #{$swarmishRunId} not found."];
            }

            if ($run['status'] === 'failed' || $run['status'] === 'cancelled') {
                if (!empty($step['is_retry'])) {
                    $resumed = $engine->retryFailedItems($userId, (int)$swarmishRunId);
                    return [
                        'in_progress' => true,
                        'summary' => "Resuming Swarmish Run #{$resumed['id']} (phase: {$resumed['phase']})...",
                        'data' => ['swarmish_run_id' => $resumed['id']],
                    ];
                }
                return [
                    'success' => false,
                    'error' => "Swarmish Run #{$run['id']} {$run['status']}: " . ($run['last_error'] ?? 'Unknown error'),
                    'data' => ['swarmish_run_id' => $run['id']],
                ];
            }

            if ($run['status'] === 'done') {
                if ((int)($run['items_total'] ?? 0) === 0) {
                    if (!empty($step['is_retry'])) {
                        $resumed = $engine->retryFailedItems($userId, (int)$swarmishRunId);
                        return ['in_progress' => true, 'summary' => "Re-splitting Swarmish Run #{$resumed['id']}...", 'data' => ['swarmish_run_id' => $resumed['id']]];
                    }
                    return ['success' => false, 'error' => "Swarmish Run #{$run['id']} finished with 0/0 items (splitter produced no items).", 'data' => ['swarmish_run_id' => $run['id']]];
                }
                $contextPatch = [];
                if ($writebackKey !== '') {
                    $fullRun = $engine->getRun($userId, (int)$swarmishRunId);
                    $tpl = $engine->getTemplate($userId, (int)$fullRun['template_id']);
                    $mergeMode = $tpl['merge_mode'] ?? 'concat_text';
                    if (in_array($mergeMode, ['json_array', 'json_flatten'], true) && !empty($fullRun['final_output_json'])) {
                        $decoded = json_decode((string)$fullRun['final_output_json'], true);
                        $contextPatch[$writebackKey] = ($decoded !== null) ? $decoded : $fullRun['final_output_text'];
                    } else {
                        $contextPatch[$writebackKey] = $fullRun['final_output_text'] ?? '';
                    }
                }

                return [
                    'success' => true,
                    'summary' => "Swarmish Run #{$run['id']} completed ({$run['items_done']}/{$run['items_total']} items).",
                    'data' => ['swarmish_run_id' => $run['id']],
                    'context_patch' => $contextPatch,
                ];
            }

            return [
                'in_progress' => true,
                'summary' => "Swarmish #{$run['id']} [{$run['phase']}]: {$run['items_done']}/{$run['items_total']} done"
                    . ($run['items_running'] > 0 ? " ({$run['items_running']} running)" : '') . '...',
                'data' => ['swarmish_run_id' => $run['id']],
            ];
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'swarmish_run handler error: ' . $e->getMessage()];
        }
    }

    private function resolveContextKeysText(string $primaryKey, $extraKeys, array $context, string $multiLabel = 'INPUT'): string
    {
        $keys = [];
        foreach (explode(',', $primaryKey) as $k) {
            $k = trim($k);
            if ($k !== '') $keys[] = $k;
        }
        if (is_array($extraKeys)) {
            foreach ($extraKeys as $ek) {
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
            $str = is_string($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE);
            if (trim((string)$str) !== '') {
                $parts[] = ['key' => $k, 'text' => (string)$str];
            }
        }
        if (empty($parts)) return '';
        if (count($parts) === 1) return $parts[0]['text'];

        return implode("\n\n", array_map(
            fn($p) => "═══ {$multiLabel}: " . strtoupper($p['key']) . " ═══\n" . $p['text'],
            $parts
        ));
    }
}
