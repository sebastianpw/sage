<?php
// src/Wtf/Handlers/FrameBatchHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'frame_batch'. Isolated Frame Enqueue & Parallel Worker Execution.
//
// Enqueues ONLY the sketch IDs passed in via source_text_context_key (e.g.
// continuity_ingest writeback {ids: [...]}) under a dedicated map_runs batch,
// applies optional per-batch image provider/model/size overrides via
// map_run_queue.api_provider_config (leaving system defaults untouched), and
// runs up to `concurrency` (default 4) isolated genworker_queue.sh workers
// scoped strictly to THAT map_run_id so manual view_queue work is never touched.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use PDO;

class FrameBatchHandler implements StepHandlerInterface
{
    private PDO $pdo;
    private string $projectRoot;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 3), '/');
    }

    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $sourceKey = trim((string)($config['source_text_context_key'] ?? ''));
        $writebackKey = trim((string)($config['writeback_context_key'] ?? ''));
        $entityType = trim((string)($config['entity_type'] ?? 'sketches')) ?: 'sketches';
        $concurrency = max(1, min(6, (int)($config['concurrency'] ?? 4)));
        $batchPerWorker = max(1, min(20, (int)($config['batch_per_worker'] ?? 2)));
        $workerScope = in_array($config['worker_scope'] ?? 'global', ['global', 'manual'], true) ? $config['worker_scope'] : 'global';

        $stepId = (int)($step['id'] ?? 0);
        $pollState = is_array($step['result'] ?? null) ? $step['result'] : [];
        $mapRunId = (int)($pollState['map_run_id'] ?? 0);
        $workerPids = is_array($pollState['worker_pids'] ?? null) ? array_map('intval', $pollState['worker_pids']) : [];
        $workerSpawnTimes = is_array($pollState['worker_spawn_times'] ?? null) ? $pollState['worker_spawn_times'] : [];

        $rewritePassesDone = (int)($pollState['rewrite_passes_done'] ?? 0);
        $rewriteHistory = is_array($pollState['rewrite_history'] ?? null) ? $pollState['rewrite_history'] : [];

        // First tick / missing pollState: check for an existing map_run tagged to this WTF step before creating one
        if ($mapRunId <= 0 && $stepId > 0) {
            $dupSt = $this->pdo->prepare("SELECT id FROM map_runs WHERE note LIKE ? ORDER BY id DESC LIMIT 1");
            $dupSt->execute(["%[wtf_step:{$stepId}]%"]);
            $existingMrId = (int)($dupSt->fetchColumn() ?: 0);
            if ($existingMrId > 0) {
                $exCounts = $this->getQueueCounts($existingMrId);
                if ($exCounts['total'] > 0) {
                    $reuseExisting = ($exCounts['pending'] > 0 || $exCounts['processing'] > 0 || $exCounts['failed'] > 0);
                    if (!$reuseExisting && $exCounts['completed'] === $exCounts['total']) {
                        // Only skip reuse if sketches were explicitly re-flagged regenerate_images=1
                        $hasRegen = 0;
                        if ($entityType === 'sketches' && $sourceKey !== '' && isset($context[$sourceKey])) {
                            $chkIds = $this->extractEntityIds($context[$sourceKey]);
                            if (!empty($chkIds)) {
                                $ph = implode(',', array_fill(0, count($chkIds), '?'));
                                $rSt = $this->pdo->prepare("SELECT COUNT(*) FROM sketches WHERE regenerate_images = 1 AND id IN ({$ph})");
                                $rSt->execute($chkIds);
                                $hasRegen = (int)$rSt->fetchColumn();
                            }
                        }
                        if ($hasRegen === 0) {
                            $reuseExisting = true;
                        }
                    }
                    if ($reuseExisting) {
                        $mapRunId = $existingMrId;
                    }
                }
            }
        }

        // Retry handling: reset failed/cancelled items & rewrite counter on explicit step retry
        if ($mapRunId > 0 && !empty($step['is_retry'])) {
            $this->pdo->prepare("UPDATE map_run_queue SET status='pending', attempts=0, error_msg=NULL, started_at=NULL, completed_at=NULL WHERE map_run_id=? AND status IN ('failed','cancelled')")
                ->execute([$mapRunId]);
            $workerPids = [];
            $workerSpawnTimes = [];
            $rewritePassesDone = 0;
        }

        // First tick: create isolated map_run + enqueue ONLY the specified sketch IDs
        if ($mapRunId <= 0) {
            $keys = array_values(array_unique(array_filter(array_map('trim', explode(',', $sourceKey)), fn($k) => $k !== '')));
            if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
                foreach ($config['extra_source_keys'] as $ek) {
                    $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                    if ($k !== '' && !in_array($k, $keys, true)) $keys[] = $k;
                }
            }
            $entityIds = [];
            foreach ($keys as $k) {
                if (isset($context[$k])) {
                    foreach ($this->extractEntityIds($context[$k]) as $eid) $entityIds[] = $eid;
                }
            }
            $entityIds = array_values(array_unique($entityIds));
            if (empty($entityIds)) {
                return ['success' => false, 'error' => "No sketch/entity IDs found at context['{$sourceKey}'] for frame_batch."];
            }

            $total = count($entityIds);
            $stepTag = $stepId > 0 ? " [wtf_step:{$stepId}]" : '';
            $note = "WTF Run #" . ($step['run_id'] ?? '?') . " Frame Batch{$stepTag} ({$total} {$entityType}, scope={$workerScope})";
            $this->pdo->prepare("INSERT INTO map_runs (entity_type, note) VALUES (?, ?)")->execute([$entityType, $note]);
            $mapRunId = (int)$this->pdo->lastInsertId();

            $apiConfigJson = $this->buildQueueProviderConfigJson($config);
            $priority = ($workerScope === 'manual') ? 1 : 0;

            $insQ = $this->pdo->prepare("
                INSERT INTO map_run_queue (map_run_id, entity_type, entity_id, asset_type, status, priority, api_provider_config)
                VALUES (?, ?, ?, 'frames', 'pending', ?, ?)
            ");
            foreach ($entityIds as $eid) {
                $insQ->execute([$mapRunId, $entityType, $eid, $priority, $apiConfigJson]);
            }

            // Clear regenerate_images only on the exact IDs we just enqueued
            if ($entityType === 'sketches') {
                $ph = implode(',', array_fill(0, count($entityIds), '?'));
                $params = array_merge([$mapRunId], $entityIds);
                $this->pdo->prepare("UPDATE sketches SET active_map_run_id = ?, regenerate_images = 0 WHERE id IN ({$ph})")->execute($params);
            }
        }

        // Prune exited worker PIDs and keep spawn timestamps
        $alivePids = [];
        $aliveSpawnTimes = [];
        foreach ($workerPids as $wpid) {
            if ($wpid > 0 && file_exists("/proc/{$wpid}")) {
                $alivePids[] = $wpid;
                $aliveSpawnTimes[(string)$wpid] = (int)($workerSpawnTimes[(string)$wpid] ?? 0);
            }
        }

        // Check queue counts strictly for THIS map_run_id
        $counts = $this->getQueueCounts($mapRunId);

        // If any items are stuck 'processing' with ZERO alive workers, recover them promptly (after 15s grace)
        if ($counts['processing'] > 0 && empty($alivePids)) {
            $this->pdo->prepare("
                UPDATE map_run_queue
                SET status = IF(attempts + 1 >= max_attempts, 'failed', 'pending'),
                    attempts = attempts + 1,
                    error_msg = 'Worker exited before finishing item'
                WHERE map_run_id = ? AND status = 'processing' AND started_at < (NOW() - INTERVAL 15 SECOND)
            ")->execute([$mapRunId]);
            $counts = $this->getQueueCounts($mapRunId);
        }

        // Spawn up to $concurrency isolated workers scoped strictly to $mapRunId
        $workerScript = $this->projectRoot . '/bash/genworker_queue.sh';
        if (!is_file($workerScript)) {
            return ['success' => false, 'error' => "Missing worker script: bash/genworker_queue.sh", 'data' => ['map_run_id' => $mapRunId]];
        }

        // Only subtract pending capacity for workers spawned within the last 2s (older workers have already moved their claims to 'processing')
        $nowTs = time();
        $recentUnclaimed = 0;
        foreach ($alivePids as $wpid) {
            $sTs = (int)($aliveSpawnTimes[(string)$wpid] ?? 0);
            if ($sTs > 0 && ($nowTs - $sTs) <= 2) {
                $recentUnclaimed += $batchPerWorker;
            }
        }
        $effectivePending = max(0, $counts['pending'] - $recentUnclaimed);

        while (count($alivePids) < $concurrency && $effectivePending > 0) {
            $slotsLeft = max(1, $concurrency - count($alivePids));
            $thisWorkerLimit = min($batchPerWorker, max(1, (int)ceil($effectivePending / $slotsLeft)));

            $logFile = $this->projectRoot . "/wtflogs/wtf_qworker_{$mapRunId}.log";
            if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);
            $cmd = sprintf(
                'nohup bash %s %d %s %d >> %s 2>&1 < /dev/null & echo $!',
                escapeshellarg($workerScript),
                $thisWorkerLimit,
                escapeshellarg($workerScope),
                $mapRunId,
                escapeshellarg($logFile)
            );
            $pid = (int)trim((string)@shell_exec($cmd));
            if ($pid > 0) {
                $alivePids[] = $pid;
                $aliveSpawnTimes[(string)$pid] = time();
                $effectivePending -= $thisWorkerLimit;
                usleep(120000); // stagger worker claims slightly
            } else {
                break;
            }
        }

        $dataState = [
            'map_run_id' => $mapRunId,
            'worker_pids' => $alivePids,
            'worker_spawn_times' => $aliveSpawnTimes,
            'total' => $counts['total'],
            'completed' => $counts['completed'],
            'pending' => $counts['pending'],
            'processing' => $counts['processing'],
            'failed' => $counts['failed'],
            'rewrite_passes_done' => $rewritePassesDone,
            'rewrite_history' => $rewriteHistory,
        ];

        // Still running
        if ($counts['pending'] > 0 || $counts['processing'] > 0 || !empty($alivePids)) {
            $activeWorkers = count($alivePids);
            return [
                'in_progress' => true,
                'summary' => "Frames MapRun #{$mapRunId}: {$counts['completed']}/{$counts['total']} done, {$counts['processing']} generating, {$counts['pending']} pending ({$activeWorkers} worker(s))...",
                'data' => $dataState,
            ];
        }

        // Terminal check -> Tier-1 Auto Prompt Rewrite before escalating to Superfish
        if ($counts['failed'] > 0) {
            $autoRewrite = !isset($config['auto_rewrite_failed']) || !empty($config['auto_rewrite_failed']);
            $maxRewritePasses = max(0, min(2, (int)($config['max_rewrite_passes'] ?? 1)));

            if ($autoRewrite && $rewritePassesDone < $maxRewritePasses) {
                $fSt = $this->pdo->prepare("SELECT id, entity_type, entity_id, error_msg FROM map_run_queue WHERE map_run_id = ? AND status = 'failed' ORDER BY id ASC");
                $fSt->execute([$mapRunId]);
                $failedRows = $fSt->fetchAll(PDO::FETCH_ASSOC);

                $rewriterPath = $this->projectRoot . '/src/Service/SketchPromptRewriter.php';
                if (!empty($failedRows) && is_file($rewriterPath)) {
                    require_once $rewriterPath;
                    $rewriter = new \App\Service\SketchPromptRewriter();
                    $rwModel = trim((string)($config['rewrite_model'] ?? '')) ?: null;
                    $rwFallback = trim((string)($config['rewrite_fallback_model'] ?? '')) ?: null;
                    $rwCfgId = trim((string)($config['rewrite_config_id'] ?? '')) ?: null;
                    $uid = (int)($step['user_id'] ?? 1) ?: 1;

                    $rewrittenCount = 0;
                    foreach ($failedRows as $fr) {
                        if (($fr['entity_type'] ?? '') !== 'sketches') continue;
                        $eid = (int)$fr['entity_id'];
                        try {
                            $rwRes = $rewriter->rewriteSketchPrompt(
                                sketchId: $eid,
                                errorReason: $fr['error_msg'] ?? null,
                                modelOverride: $rwModel,
                                configId: $rwCfgId,
                                saveToDb: true,
                                requeueMapRunId: $mapRunId,
                                userId: $uid,
                                fallbackModel: $rwFallback
                            );
                            $rewriteHistory[] = [
                                'pass' => $rewritePassesDone + 1,
                                'sketch_id' => $eid,
                                'ok' => !empty($rwRes['ok']),
                                'model' => $rwRes['model_used'] ?? '',
                                'note' => !empty($rwRes['ok']) ? "{$rwRes['old_bytes']}B -> {$rwRes['new_bytes']}B" : ($rwRes['error'] ?? 'failed'),
                            ];
                            if (!empty($rwRes['ok'])) {
                                $rewrittenCount++;
                            }
                        } catch (\Throwable $rwEx) {
                            $rewriteHistory[] = [
                                'pass' => $rewritePassesDone + 1,
                                'sketch_id' => $eid,
                                'ok' => false,
                                'note' => $rwEx->getMessage(),
                            ];
                        }
                    }

                    $rewritePassesDone++;
                    $counts = $this->getQueueCounts($mapRunId);
                    $dataState['rewrite_passes_done'] = $rewritePassesDone;
                    $dataState['rewrite_history'] = $rewriteHistory;
                    $dataState['pending'] = $counts['pending'];
                    $dataState['failed'] = $counts['failed'];

                    if ($rewrittenCount > 0 && $counts['pending'] > 0) {
                        return [
                            'in_progress' => true,
                            'summary' => "Frames MapRun #{$mapRunId}: Auto-rewrote {$rewrittenCount} failed prompt(s) (pass {$rewritePassesDone}/{$maxRewritePasses}); retrying workers...",
                            'data' => $dataState,
                        ];
                    }
                }
            }

            $rwDetail = '';
            if (!empty($rewriteHistory)) {
                $notes = array_map(fn($rh) => "Sketch #{$rh['sketch_id']}: " . ($rh['ok'] ? 'rewritten' : 'rewrite failed') . (!empty($rh['note']) ? " ({$rh['note']})" : ''), array_slice($rewriteHistory, -4));
                $rwDetail = ' [' . implode('; ', $notes) . ']';
            }
            $rwNote = $rewritePassesDone > 0 ? " (after {$rewritePassesDone} prompt rewrite pass(es){$rwDetail})" : '';
            return [
                'success' => false,
                'error' => "Frames MapRun #{$mapRunId}: {$counts['completed']}/{$counts['total']} completed, {$counts['failed']} failed{$rwNote}.",
                'data' => $dataState,
            ];
        }

        $fStmt = $this->pdo->prepare("SELECT asset_id FROM map_run_queue WHERE map_run_id = ? AND status = 'completed' AND asset_id IS NOT NULL ORDER BY id ASC");
        $fStmt->execute([$mapRunId]);
        $frameIds = array_map('intval', $fStmt->fetchAll(PDO::FETCH_COLUMN));

        $result = [
            'success' => true,
            'summary' => "Frames MapRun #{$mapRunId} complete: {$counts['completed']}/{$counts['total']} frame(s) generated.",
            'data' => $dataState + ['frame_ids' => $frameIds],
        ];

        if ($writebackKey !== '') {
            $result['context_patch'] = [
                $writebackKey => [
                    'map_run_id' => $mapRunId,
                    'count' => $counts['completed'],
                    'frame_ids' => $frameIds,
                ],
            ];
        }

        return $result;
    }

    private function getQueueCounts(int $mapRunId): array
    {
        $row = $this->pdo->query("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status='processing' THEN 1 ELSE 0 END) AS processing,
                SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) AS failed
            FROM map_run_queue
            WHERE map_run_id = " . (int)$mapRunId
        )->fetch(PDO::FETCH_ASSOC);

        return array_map('intval', $row ?: ['total' => 0, 'completed' => 0, 'pending' => 0, 'processing' => 0, 'failed' => 0]);
    }

    private function extractEntityIds($raw): array
    {
        $ids = [];
        if (is_array($raw)) {
            if (isset($raw['ids']) && is_array($raw['ids'])) {
                $ids = $raw['ids'];
            } elseif (isset($raw['sketch_ids']) && is_array($raw['sketch_ids'])) {
                $ids = $raw['sketch_ids'];
            } else {
                foreach ($raw as $v) {
                    if (is_numeric($v)) $ids[] = (int)$v;
                }
            }
        } elseif (is_string($raw)) {
            $dec = json_decode($raw, true);
            if (is_array($dec)) return $this->extractEntityIds($dec);
            foreach (preg_split('/[\s,]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                if (is_numeric($part)) $ids[] = (int)$part;
            }
        } elseif (is_numeric($raw)) {
            $ids[] = (int)$raw;
        }
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    }

    private function buildQueueProviderConfigJson(array $config): ?string
    {
        $out = [];
        if (!empty($config['style_limit']) && (int)$config['style_limit'] > 0) $out['limit'] = (string)(int)$config['style_limit'];
        if (!empty($config['style_offset']) && (int)$config['style_offset'] > 0) $out['offset'] = (string)(int)$config['style_offset'];
        if (isset($config['no_styles']) && $config['no_styles'] !== '') $out['no_styles'] = (string)(int)(!empty($config['no_styles']));
        if (!empty($config['add_to_prompt']) && trim((string)$config['add_to_prompt']) !== '') $out['add_to_prompt'] = trim((string)$config['add_to_prompt']);

        $prov = [];
        if (!empty($config['endpoint_id']) && (int)$config['endpoint_id'] > 0) $prov['endpoint_id'] = (int)$config['endpoint_id'];
        if (!empty($config['image_model']) && trim((string)$config['image_model']) !== '') $prov['model'] = trim((string)$config['image_model']);
        if (!empty($config['width']) && (int)$config['width'] > 0) $prov['width'] = (int)$config['width'];
        if (!empty($config['height']) && (int)$config['height'] > 0) $prov['height'] = (int)$config['height'];
        if (!empty($prov)) $out['provider'] = $prov;

        return !empty($out) ? json_encode($out, JSON_UNESCAPED_UNICODE) : null;
    }
}
