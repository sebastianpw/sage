<?php
// src/Service/QueueEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// MAP RUN QUEUE & IMAGE WORKER PROVIDER ENGINE
// Reusable service class encapsulating map_run_queue, map_run_queue_archive,
// map_runs, worker_img_api_endpoint, worker_img_provider_default, enqueuing
// (parity with bash/genframes_queue.sh), and parallel/single worker execution.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class QueueEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
    }

    // ── Queue Status & Listing ───────────────────────────────────────────────

    public function getQueueStatus(
        ?string $status = null,
        ?string $entityType = null,
        ?int $mapRunId = null,
        ?string $assetType = null,
        bool $archive = false,
        int $page = 1,
        int $perPage = 30,
        bool $includeMapRuns = true
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $summaryRows = $this->pdo->query("
            SELECT status, COUNT(*) AS cnt
            FROM map_run_queue
            GROUP BY status
        ")->fetchAll(PDO::FETCH_ASSOC);

        $countsByStatus = [
            'pending' => 0,
            'processing' => 0,
            'completed' => 0,
            'failed' => 0,
            'cancelled' => 0,
        ];
        foreach ($summaryRows as $sr) {
            $countsByStatus[$sr['status']] = (int)$sr['cnt'];
        }

        $pendingByEntity = $this->pdo->query("
            SELECT entity_type, asset_type, COUNT(*) AS cnt
            FROM map_run_queue
            WHERE status = 'pending'
            GROUP BY entity_type, asset_type
            ORDER BY cnt DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $table = $archive ? 'map_run_queue_archive' : 'map_run_queue';
        $where = [];
        $params = [];

        if ($status !== null && trim($status) !== '') {
            $where[] = "status = :status";
            $params[':status'] = trim($status);
        }
        if ($entityType !== null && trim($entityType) !== '') {
            $where[] = "entity_type = :etype";
            $params[':etype'] = trim($entityType);
        }
        if ($mapRunId !== null && $mapRunId > 0) {
            $where[] = "map_run_id = :mrid";
            $params[':mrid'] = $mapRunId;
        }
        if ($assetType !== null && trim($assetType) !== '') {
            $where[] = "asset_type = :atype";
            $params[':atype'] = trim($assetType);
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `{$table}` {$whereSql}");
        $cStmt->execute($params);
        $total = (int)$cStmt->fetchColumn();

        $orderSql = $archive ? "ORDER BY id DESC" : "ORDER BY priority DESC, id DESC";
        $cols = $archive
            ? "id, map_run_id, entity_type, entity_id, asset_type, asset_id, status, priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at, archived_at"
            : "id, map_run_id, entity_type, entity_id, asset_type, asset_id, status, priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at";

        $stmt = $this->pdo->prepare("SELECT {$cols} FROM `{$table}` {$whereSql} {$orderSql} LIMIT :lim OFFSET :off");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['map_run_id'] = (int)$r['map_run_id'];
            $r['entity_id'] = (int)$r['entity_id'];
            $r['asset_id'] = $r['asset_id'] !== null ? (int)$r['asset_id'] : null;
            $r['priority'] = (int)$r['priority'];
            $r['attempts'] = (int)$r['attempts'];
            $r['max_attempts'] = (int)$r['max_attempts'];
            $cfg = !empty($r['api_provider_config']) ? (json_decode($r['api_provider_config'], true) ?: null) : null;
            $r['config'] = $cfg;
            unset($r['api_provider_config']);
        }
        unset($r);

        $recentMapRuns = [];
        if ($includeMapRuns) {
            $recentMapRuns = $this->pdo->query("
                SELECT mr.id, mr.entity_type, mr.note, mr.created_at,
                       (SELECT COUNT(*) FROM map_run_queue q WHERE q.map_run_id = mr.id) AS live_queue_count,
                       (SELECT COUNT(*) FROM frames f WHERE f.map_run_id = mr.id) AS frames_count
                FROM map_runs mr
                ORDER BY mr.id DESC
                LIMIT 10
            ")->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'ok' => true,
            'archive' => $archive,
            'summary' => [
                'counts_by_status' => $countsByStatus,
                'pending_by_entity' => $pendingByEntity,
            ],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
            'rows' => $rows,
            'recent_map_runs' => $recentMapRuns,
        ];
    }

    // ── Enqueue Entities (Parity with bash/genframes_queue.sh) ───────────────

    public function enqueue(
        string $entityType,
        ?array $entityIds = null,
        ?string $note = null,
        string $workerScope = 'global',
        ?int $priority = null,
        ?int $endpointId = null,
        ?string $model = null,
        ?int $width = null,
        ?int $height = null,
        ?int $limit = null,
        ?int $offset = null,
        ?bool $noStyles = null,
        ?string $addToPrompt = null,
        bool $runWorker = false,
        ?int $workerBatchLimit = null
    ): array {
        $etype = trim($entityType);
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $etype)) {
            throw new Exception("Invalid entity_type '{$entityType}'.");
        }

        $tblCheck = $this->pdo->prepare("SHOW TABLES LIKE ?");
        $tblCheck->execute([$etype]);
        if (!$tblCheck->fetchColumn()) {
            throw new Exception("Table '{$etype}' does not exist.");
        }

        $cols = $this->pdo->query("SHOW COLUMNS FROM `{$etype}`")->fetchAll(PDO::FETCH_COLUMN);
        $hasRegenImages = in_array('regenerate_images', $cols, true);
        $hasActiveMapRun = in_array('active_map_run_id', $cols, true);

        $viewName = "v_prompts_{$etype}";
        $viewCheck = $this->pdo->prepare("SHOW TABLES LIKE ?");
        $viewCheck->execute([$viewName]);
        $hasPromptView = (bool)$viewCheck->fetchColumn();

        $targetIds = [];
        if (!empty($entityIds)) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $entityIds), fn($v) => $v > 0)));
            if (empty($cleanIds)) {
                throw new Exception("Provided entity_ids contained no valid positive integers.");
            }
            $ph = implode(',', array_fill(0, count($cleanIds), '?'));
            $sourceTable = $hasPromptView ? $viewName : $etype;
            $vStmt = $this->pdo->prepare("SELECT id FROM `{$sourceTable}` WHERE id IN ({$ph}) ORDER BY id ASC");
            $vStmt->execute($cleanIds);
            $targetIds = array_map('intval', $vStmt->fetchAll(PDO::FETCH_COLUMN));
        } else {
            if ($hasPromptView) {
                $targetIds = array_map('intval', $this->pdo->query("SELECT id FROM `{$viewName}` WHERE regenerate_images = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN));
            } elseif ($hasRegenImages) {
                $targetIds = array_map('intval', $this->pdo->query("SELECT id FROM `{$etype}` WHERE regenerate_images = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN));
            } else {
                throw new Exception("Neither view '{$viewName}' nor 'regenerate_images' column exists on '{$etype}'. Provide explicit 'entity_ids'.");
            }
        }

        $totalCount = count($targetIds);
        if ($totalCount === 0) {
            return [
                'ok' => true,
                'queued_count' => 0,
                'entity_type' => $etype,
                'message' => "No '{$etype}' entities found or flagged with regenerate_images=1.",
            ];
        }

        $scope = ($workerScope === 'manual') ? 'manual' : 'global';
        $effectivePriority = ($priority !== null) ? $priority : ($scope === 'manual' ? 1 : 0);

        $providerCfg = [];
        if ($scope === 'manual') {
            $defRow = $this->pdo->query("
                SELECT endpoint_id, model_override, width_override, height_override
                FROM worker_img_provider_default
                WHERE scope = 'manual'
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC);
            if ($defRow && !empty($defRow['endpoint_id'])) {
                $providerCfg['endpoint_id'] = (int)$defRow['endpoint_id'];
                if (!empty($defRow['model_override'])) $providerCfg['model'] = (string)$defRow['model_override'];
                if (!empty($defRow['width_override'])) $providerCfg['width'] = (int)$defRow['width_override'];
                if (!empty($defRow['height_override'])) $providerCfg['height'] = (int)$defRow['height_override'];
            }
        }

        if ($endpointId !== null && $endpointId > 0) $providerCfg['endpoint_id'] = $endpointId;
        if ($model !== null && trim($model) !== '') $providerCfg['model'] = trim($model);
        if ($width !== null && $width > 0) $providerCfg['width'] = $width;
        if ($height !== null && $height > 0) $providerCfg['height'] = $height;

        $configArr = [];
        if ($limit !== null && $limit > 0) $configArr['limit'] = (string)$limit;
        if ($offset !== null && $offset > 0) $configArr['offset'] = (string)$offset;
        if ($noStyles !== null) $configArr['no_styles'] = $noStyles ? '1' : '0';
        else $configArr['no_styles'] = '0';
        if ($addToPrompt !== null && trim($addToPrompt) !== '') $configArr['add_to_prompt'] = trim($addToPrompt);
        if (!empty($providerCfg)) $configArr['provider'] = $providerCfg;

        $configJson = !empty($configArr) ? json_encode($configArr, JSON_UNESCAPED_UNICODE) : null;

        $mapRunNote = ($note !== null && trim($note) !== '')
            ? trim($note)
            : "Queued Frame Generation Run ({$totalCount} items - {$scope})";

        $this->pdo->beginTransaction();
        try {
            $mrIns = $this->pdo->prepare("INSERT INTO map_runs (entity_type, note) VALUES (?, ?)");
            $mrIns->execute([$etype, $mapRunNote]);
            $mapRunId = (int)$this->pdo->lastInsertId();

            $qIns = $this->pdo->prepare("
                INSERT INTO map_run_queue
                (map_run_id, entity_type, entity_id, asset_type, status, priority, api_provider_config)
                VALUES (?, ?, ?, 'frames', 'pending', ?, ?)
            ");

            $queuedIds = [];
            foreach ($targetIds as $eid) {
                $qIns->execute([$mapRunId, $etype, $eid, $effectivePriority, $configJson]);
                $queuedIds[] = (int)$this->pdo->lastInsertId();
            }

            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            if ($hasActiveMapRun && $hasRegenImages) {
                $upd = $this->pdo->prepare("UPDATE `{$etype}` SET active_map_run_id = ?, regenerate_images = 0 WHERE id IN ({$ph})");
                $upd->execute(array_merge([$mapRunId], $targetIds));
            } elseif ($hasRegenImages) {
                $upd = $this->pdo->prepare("UPDATE `{$etype}` SET regenerate_images = 0 WHERE id IN ({$ph})");
                $upd->execute($targetIds);
            } elseif ($hasActiveMapRun) {
                $upd = $this->pdo->prepare("UPDATE `{$etype}` SET active_map_run_id = ? WHERE id IN ({$ph})");
                $upd->execute(array_merge([$mapRunId], $targetIds));
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $workerTrigger = null;
        if ($runWorker) {
            $batchLim = ($workerBatchLimit !== null && $workerBatchLimit > 0) ? $workerBatchLimit : $totalCount;
            $workerTrigger = $this->runWorker($batchLim, $scope, 'genworker', null, 0, 1);
        }

        return [
            'ok' => true,
            'map_run_id' => $mapRunId,
            'map_run_note' => $mapRunNote,
            'entity_type' => $etype,
            'entity_ids' => $targetIds,
            'queue_ids' => $queuedIds,
            'queued_count' => $totalCount,
            'priority' => $effectivePriority,
            'config' => $configArr,
            'worker_triggered' => $workerTrigger,
            'message' => "Enqueued {$totalCount} '{$etype}' task(s) under Map Run #{$mapRunId}" . ($runWorker ? " and triggered genworker_queue.sh." : "."),
        ];
    }

    // ── Trigger Queue Workers (Single or Parallel) ───────────────────────────

    public function runWorker(
        int $limit = 6,
        string $scope = 'global',
        string $workerType = 'genworker',
        ?int $taskId = null,
        int $waitSeconds = 0,
        int $parallelWorkers = 1
    ): array {
        $limit = max(1, min(200, $limit));
        $scope = ($scope === 'manual') ? 'manual' : 'global';
        $wt = strtolower(trim($workerType));
        $parallel = max(1, min(6, $parallelWorkers));

        $resolvedTaskId = $taskId;
        if (!$resolvedTaskId) {
            $needle = ($wt === 'genframe') ? '%genframe_queue.sh%' : '%genworker_queue.sh%';
            $st = $this->pdo->prepare("SELECT id, script_path FROM scheduled_tasks WHERE script_path LIKE ? ORDER BY id ASC LIMIT 1");
            $st->execute([$needle]);
            $taskRow = $st->fetch(PDO::FETCH_ASSOC);
            $resolvedTaskId = $taskRow ? (int)$taskRow['id'] : (($wt === 'genframe') ? 62 : 63);
            $scriptRel = $taskRow['script_path'] ?? (($wt === 'genframe') ? 'bash/genframe_queue.sh' : 'bash/genworker_queue.sh');
        } else {
            $st = $this->pdo->prepare("SELECT script_path FROM scheduled_tasks WHERE id = ?");
            $st->execute([$resolvedTaskId]);
            $scriptRel = (string)($st->fetchColumn() ?: 'bash/genworker_queue.sh');
        }

        $args = ($wt === 'genframe') ? (string)$limit : "{$limit} {$scope}";
        $scheduler = new SchedulerEngine();

        if ($parallel <= 1) {
            return $scheduler->runTask($resolvedTaskId, $args, $waitSeconds);
        }

        // Parallel launch: worker #1 through Scheduler (records task_run),
        // workers #2..#N spawned concurrently so run_now=1 ticks never coalesce.
        $primary = $scheduler->runTask($resolvedTaskId, $args, 0);

        $absScript = str_starts_with($scriptRel, '/')
            ? $scriptRel
            : ($this->projectRoot . '/' . ltrim($scriptRel, '/'));
        $realScript = realpath($absScript);
        $logsDir = $this->projectRoot . '/logs';
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0775, true);
        }

        $spawned = [];
        if ($realScript && is_file($realScript)) {
            $argList = array_map('escapeshellarg', preg_split('/\s+/', trim($args)) ?: []);
            $argStr = implode(' ', $argList);
            $stamp = gmdate('Ymd_His');
            for ($i = 2; $i <= $parallel; $i++) {
                $logName = "parallel_{$wt}_{$stamp}_w{$i}.log";
                $logPath = $logsDir . '/' . $logName;
                $cmd = "nohup bash " . escapeshellarg($realScript) . ($argStr !== '' ? " {$argStr}" : "") . " > " . escapeshellarg($logPath) . " 2>&1 </dev/null & echo $!";
                $pid = (int)trim((string)@shell_exec($cmd));
                $spawned[] = ['worker' => $i, 'pid' => $pid, 'log_file' => $logName];
            }
        }

        $waitSeconds = max(0, min(30, $waitSeconds));
        if ($waitSeconds > 0 && !empty($spawned)) {
            $deadline = microtime(true) + $waitSeconds;
            while (microtime(true) < $deadline) {
                $anyAlive = false;
                foreach ($spawned as $sp) {
                    if ($sp['pid'] > 0 && file_exists("/proc/{$sp['pid']}")) {
                        $anyAlive = true;
                        break;
                    }
                }
                if (!$anyAlive) break;
                sleep(1);
            }
        }

        return [
            'ok' => true,
            'parallel_workers' => $parallel,
            'primary_scheduler_trigger' => $primary,
            'spawned_parallel_workers' => $spawned,
            'message' => "Launched {$parallel} parallel {$wt} worker(s) (limit={$limit}, scope={$scope}).",
        ];
    }

    // ── Queue Item Management (Cancel / Reset / Priority / Per-Job Model) ────

    public function manageQueueItems(
        string $operation,
        ?array $ids = null,
        ?int $id = null,
        ?int $mapRunId = null,
        ?int $priority = null,
        ?int $endpointId = null,
        ?string $model = null,
        ?int $width = null,
        ?int $height = null,
        ?int $limit = null,
        ?int $offset = null,
        ?bool $noStyles = null,
        ?string $addToPrompt = null,
        bool $clearProvider = false
    ): array {
        $op = strtolower(trim($operation));

        $targetIds = [];
        if ($id !== null && $id > 0) $targetIds[] = $id;
        if (is_array($ids)) {
            foreach ($ids as $v) {
                if (is_numeric($v) && (int)$v > 0) $targetIds[] = (int)$v;
            }
        }
        $targetIds = array_values(array_unique($targetIds));

        if ($op === 'archive_completed') {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec("
                    INSERT IGNORE INTO map_run_queue_archive
                    (id, map_run_id, entity_type, entity_id, asset_type, asset_id, status, priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at, archived_at)
                    SELECT id, map_run_id, entity_type, entity_id, asset_type, asset_id, status, priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at, NOW()
                    FROM map_run_queue
                    WHERE status = 'completed'
                ");
                $count = $this->pdo->exec("DELETE FROM map_run_queue WHERE status = 'completed'");
                $this->pdo->commit();
                return [
                    'ok' => true,
                    'operation' => 'archive_completed',
                    'count' => (int)$count,
                    'message' => "Archived {$count} completed queue item(s).",
                ];
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $e;
            }
        }

        if ($op === 'cancel') {
            $targetIds = $this->resolveQueueIds('map_run_queue', $targetIds, $mapRunId, ['pending']);
            if (empty($targetIds)) {
                return ['ok' => true, 'operation' => 'cancel', 'count' => 0, 'message' => 'No matching pending items to cancel.'];
            }
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            $this->pdo->beginTransaction();
            try {
                $ins = $this->pdo->prepare("
                    INSERT IGNORE INTO map_run_queue_archive
                    (id, map_run_id, entity_type, entity_id, asset_type, asset_id, status, priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at, archived_at)
                    SELECT id, map_run_id, entity_type, entity_id, asset_type, asset_id, 'cancelled', priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at, NOW()
                    FROM map_run_queue
                    WHERE id IN ({$ph}) AND status = 'pending'
                ");
                $ins->execute($targetIds);

                $del = $this->pdo->prepare("DELETE FROM map_run_queue WHERE id IN ({$ph}) AND status = 'pending'");
                $del->execute($targetIds);
                $count = $del->rowCount();
                $this->pdo->commit();
                return [
                    'ok' => true,
                    'operation' => 'cancel',
                    'count' => $count,
                    'message' => "Cancelled and archived {$count} pending item(s).",
                ];
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $e;
            }
        }

        if ($op === 'uncancel') {
            $targetIds = $this->resolveQueueIds('map_run_queue_archive', $targetIds, $mapRunId, ['cancelled']);
            if (empty($targetIds)) {
                return ['ok' => true, 'operation' => 'uncancel', 'count' => 0, 'message' => 'No matching cancelled items to restore.'];
            }
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            $this->pdo->beginTransaction();
            try {
                $ins = $this->pdo->prepare("
                    INSERT IGNORE INTO map_run_queue
                    (id, map_run_id, entity_type, entity_id, asset_type, asset_id, status, priority, attempts, max_attempts, api_provider_config, error_msg, created_at, started_at, completed_at)
                    SELECT id, map_run_id, entity_type, entity_id, asset_type, asset_id, 'pending', priority, attempts, max_attempts, api_provider_config, error_msg, created_at, NULL, NULL
                    FROM map_run_queue_archive
                    WHERE id IN ({$ph}) AND status = 'cancelled'
                ");
                $ins->execute($targetIds);
                $count = $ins->rowCount();

                $del = $this->pdo->prepare("DELETE FROM map_run_queue_archive WHERE id IN ({$ph}) AND status = 'cancelled'");
                $del->execute($targetIds);
                $this->pdo->commit();
                return [
                    'ok' => true,
                    'operation' => 'uncancel',
                    'count' => $count,
                    'message' => "Restored {$count} cancelled item(s) to pending.",
                ];
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $e;
            }
        }

        if ($op === 'reset_failed') {
            $targetIds = $this->resolveQueueIds('map_run_queue', $targetIds, $mapRunId, ['failed']);
            if (empty($targetIds)) {
                return ['ok' => true, 'operation' => 'reset_failed', 'count' => 0, 'message' => 'No matching failed items to reset.'];
            }
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            $upd = $this->pdo->prepare("
                UPDATE map_run_queue
                SET status = 'pending', attempts = 0, error_msg = NULL, started_at = NULL, completed_at = NULL
                WHERE id IN ({$ph}) AND status = 'failed'
            ");
            $upd->execute($targetIds);
            $count = $upd->rowCount();
            return [
                'ok' => true,
                'operation' => 'reset_failed',
                'count' => $count,
                'message' => "Reset {$count} failed item(s) back to pending.",
            ];
        }

        if ($op === 'delete_failed') {
            if (empty($targetIds)) {
                throw new Exception("Operation 'delete_failed' requires explicit 'id' or 'ids' array for safety.");
            }
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            $del = $this->pdo->prepare("DELETE FROM map_run_queue WHERE id IN ({$ph}) AND status = 'failed'");
            $del->execute($targetIds);
            $count = $del->rowCount();
            return [
                'ok' => true,
                'operation' => 'delete_failed',
                'count' => $count,
                'message' => "Deleted {$count} failed queue item(s).",
            ];
        }

        if ($op === 'set_priority') {
            $targetIds = $this->resolveQueueIds('map_run_queue', $targetIds, $mapRunId, ['pending', 'failed']);
            if (empty($targetIds)) {
                return ['ok' => true, 'operation' => 'set_priority', 'count' => 0, 'message' => 'No matching pending/failed items found.'];
            }
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            if ($priority !== null) {
                $upd = $this->pdo->prepare("UPDATE map_run_queue SET priority = ? WHERE id IN ({$ph})");
                $upd->execute(array_merge([$priority], $targetIds));
            } else {
                $upd = $this->pdo->prepare("UPDATE map_run_queue SET priority = CASE WHEN priority = 0 THEN 1 ELSE 0 END WHERE id IN ({$ph})");
                $upd->execute($targetIds);
            }
            $count = $upd->rowCount();
            return [
                'ok' => true,
                'operation' => 'set_priority',
                'count' => $count,
                'priority' => $priority,
                'message' => "Updated priority on {$count} queue item(s).",
            ];
        }

        if ($op === 'set_provider') {
            $targetIds = $this->resolveQueueIds('map_run_queue', $targetIds, $mapRunId, ['pending', 'failed']);
            if (empty($targetIds)) {
                return ['ok' => true, 'operation' => 'set_provider', 'count' => 0, 'message' => 'No matching editable (pending/failed) items found.'];
            }
            $ph = implode(',', array_fill(0, count($targetIds), '?'));
            $rowsStmt = $this->pdo->prepare("SELECT id, api_provider_config FROM map_run_queue WHERE id IN ({$ph}) AND status IN ('pending','failed')");
            $rowsStmt->execute($targetIds);
            $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);

            $upd = $this->pdo->prepare("UPDATE map_run_queue SET api_provider_config = ? WHERE id = ?");
            $updated = 0;

            foreach ($rows as $row) {
                $cfg = !empty($row['api_provider_config']) ? json_decode($row['api_provider_config'], true) : [];
                if (!is_array($cfg)) $cfg = [];

                if ($clearProvider) {
                    unset($cfg['provider']);
                } else {
                    $prov = is_array($cfg['provider'] ?? null) ? $cfg['provider'] : [];
                    if ($endpointId !== null && $endpointId > 0) $prov['endpoint_id'] = $endpointId;
                    if ($model !== null) {
                        if (trim($model) === '') unset($prov['model']);
                        else $prov['model'] = trim($model);
                    }
                    if ($width !== null) {
                        if ($width <= 0) unset($prov['width']);
                        else $prov['width'] = $width;
                    }
                    if ($height !== null) {
                        if ($height <= 0) unset($prov['height']);
                        else $prov['height'] = $height;
                    }
                    if (!empty($prov)) $cfg['provider'] = $prov;
                    else unset($cfg['provider']);
                }

                if ($limit !== null) {
                    if ($limit <= 0) unset($cfg['limit']);
                    else $cfg['limit'] = (string)$limit;
                }
                if ($offset !== null) {
                    if ($offset <= 0) unset($cfg['offset']);
                    else $cfg['offset'] = (string)$offset;
                }
                if ($noStyles !== null) {
                    $cfg['no_styles'] = $noStyles ? '1' : '0';
                }
                if ($addToPrompt !== null) {
                    if (trim($addToPrompt) === '') unset($cfg['add_to_prompt']);
                    else $cfg['add_to_prompt'] = trim($addToPrompt);
                }

                $newJson = !empty($cfg) ? json_encode($cfg, JSON_UNESCAPED_UNICODE) : null;
                $upd->execute([$newJson, (int)$row['id']]);
                $updated++;
            }

            return [
                'ok' => true,
                'operation' => 'set_provider',
                'count' => $updated,
                'ids' => array_map(fn($r) => (int)$r['id'], $rows),
                'message' => "Updated provider/job config on {$updated} queue item(s).",
            ];
        }

        throw new Exception("Unknown queue operation '{$operation}'.");
    }

    // ── Provider & Endpoint Configuration ────────────────────────────────────

    public function manageProviderConfig(
        string $operation = 'get',
        ?string $scope = null,
        ?int $endpointId = null,
        ?string $modelOverride = null,
        ?int $widthOverride = null,
        ?int $heightOverride = null,
        bool $fetchRemoteModels = false
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'get') {
            $endpoints = $this->pdo->query("
                SELECT id, endpoint_code, provider_name, base_url, path_template,
                       http_method, url_mode, is_enabled, notes
                FROM worker_img_api_endpoint
                WHERE is_enabled = 1
                ORDER BY provider_name ASC, endpoint_code ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $defaults = $this->pdo->query("
                SELECT d.id, d.scope, d.endpoint_id, d.model_override,
                       d.width_override, d.height_override, d.notes, d.updated_at,
                       e.endpoint_code, e.provider_name
                FROM worker_img_provider_default d
                JOIN worker_img_api_endpoint e ON e.id = d.endpoint_id
                ORDER BY d.scope ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $params = $this->pdo->query("
                SELECT endpoint_id, param_key, location, value_type, is_enabled, default_value_text
                FROM worker_img_api_endpoint_param
                WHERE is_enabled = 1
                ORDER BY endpoint_id ASC, sort_order ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $res = [
                'ok' => true,
                'endpoints' => $endpoints,
                'scope_defaults' => $defaults,
                'endpoint_params' => $params,
            ];

            if ($fetchRemoteModels) {
                $res['available_image_models'] = $this->fetchPollinationsImageModels();
            }

            return $res;
        }

        if ($op === 'set_default') {
            $sc = trim((string)($scope ?? ''));
            if (!in_array($sc, ['global', 'manual'], true)) {
                throw new Exception("'scope' must be 'global' or 'manual'.");
            }
            if (!$endpointId) {
                $curEp = $this->pdo->prepare("SELECT endpoint_id FROM worker_img_provider_default WHERE scope = ?");
                $curEp->execute([$sc]);
                $endpointId = (int)$curEp->fetchColumn();
            }
            if (!$endpointId) {
                throw new Exception("'endpoint_id' is required.");
            }

            $epCheck = $this->pdo->prepare("SELECT id FROM worker_img_api_endpoint WHERE id = ? AND is_enabled = 1");
            $epCheck->execute([$endpointId]);
            if (!$epCheck->fetchColumn()) {
                throw new Exception("Enabled endpoint #{$endpointId} not found.");
            }

            $curStmt = $this->pdo->prepare("SELECT model_override, width_override, height_override FROM worker_img_provider_default WHERE scope = ?");
            $curStmt->execute([$sc]);
            $cur = $curStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $finalModel = ($modelOverride !== null)
                ? (trim($modelOverride) === '' ? null : trim($modelOverride))
                : ($cur['model_override'] ?? null);
            $finalWidth = ($widthOverride !== null)
                ? ($widthOverride <= 0 ? null : $widthOverride)
                : (isset($cur['width_override']) ? (int)$cur['width_override'] : null);
            $finalHeight = ($heightOverride !== null)
                ? ($heightOverride <= 0 ? null : $heightOverride)
                : (isset($cur['height_override']) ? (int)$cur['height_override'] : null);

            $upsert = $this->pdo->prepare("
                INSERT INTO worker_img_provider_default
                    (scope, endpoint_id, model_override, width_override, height_override)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    endpoint_id = VALUES(endpoint_id),
                    model_override = VALUES(model_override),
                    width_override = VALUES(width_override),
                    height_override = VALUES(height_override)
            ");
            $upsert->execute([$sc, $endpointId, $finalModel, $finalWidth, $finalHeight]);

            return [
                'ok' => true,
                'operation' => 'set_default',
                'scope' => $sc,
                'endpoint_id' => $endpointId,
                'model_override' => $finalModel,
                'width_override' => $finalWidth,
                'height_override' => $finalHeight,
                'message' => "Updated '{$sc}' worker provider default (endpoint #{$endpointId}, model=" . ($finalModel ?: 'default') . ").",
            ];
        }

        throw new Exception("Unknown provider config operation '{$operation}'. Permitted: get, set_default.");
    }

    // ── Map Runs Inspection & Semantic Notes ─────────────────────────────────

    public function manageMapRuns(
        string $operation = 'list',
        ?int $mapRunId = null,
        ?string $entityType = null,
        ?string $search = null,
        ?string $note = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'list') {
            $page = max(1, $page);
            $perPage = max(1, min(100, $perPage));
            $offset = ($page - 1) * $perPage;

            $where = [];
            $params = [];
            if ($entityType !== null && trim($entityType) !== '') {
                $where[] = "mr.entity_type = :etype";
                $params[':etype'] = trim($entityType);
            }
            if ($search !== null && trim($search) !== '') {
                $q = trim($search);
                if (ctype_digit($q)) {
                    $where[] = "(mr.id = :id_exact OR mr.note LIKE :q)";
                    $params[':id_exact'] = (int)$q;
                    $params[':q'] = "%{$q}%";
                } else {
                    $where[] = "(mr.note LIKE :q OR mr.entity_type LIKE :q)";
                    $params[':q'] = "%{$q}%";
                }
            }
            $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

            $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM map_runs mr {$whereSql}");
            $cStmt->execute($params);
            $total = (int)$cStmt->fetchColumn();

            $stmt = $this->pdo->prepare("
                SELECT mr.id, mr.entity_type, mr.note, mr.parent_map_run_id, mr.created_at, mr.updated_at,
                       (SELECT COUNT(*) FROM frames f WHERE f.map_run_id = mr.id) AS frames_count,
                       (SELECT COUNT(*) FROM map_run_queue q WHERE q.map_run_id = mr.id) AS live_queue_count
                FROM map_runs mr
                {$whereSql}
                ORDER BY mr.id DESC
                LIMIT :lim OFFSET :off
            ");
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $runs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'ok' => true,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
                'map_runs' => $runs,
            ];
        }

        if (!$mapRunId) {
            throw new Exception("'map_run_id' is required for operation '{$op}'.");
        }

        $mrStmt = $this->pdo->prepare("SELECT * FROM map_runs WHERE id = ?");
        $mrStmt->execute([$mapRunId]);
        $mr = $mrStmt->fetch(PDO::FETCH_ASSOC);
        if (!$mr) {
            throw new Exception("Map Run #{$mapRunId} not found.");
        }

        if ($op === 'get') {
            $qStats = $this->pdo->prepare("
                SELECT status, COUNT(*) AS cnt
                FROM map_run_queue
                WHERE map_run_id = ?
                GROUP BY status
            ");
            $qStats->execute([$mapRunId]);

            $fStmt = $this->pdo->prepare("
                SELECT id, name, filename, model, entity_id, style_id, rating, created_at
                FROM frames
                WHERE map_run_id = ?
                ORDER BY id DESC
                LIMIT 50
            ");
            $fStmt->execute([$mapRunId]);
            $frames = $fStmt->fetchAll(PDO::FETCH_ASSOC);

            $totalFrames = (int)$this->pdo->query("SELECT COUNT(*) FROM frames WHERE map_run_id = " . (int)$mapRunId)->fetchColumn();

            return [
                'ok' => true,
                'map_run' => $mr,
                'live_queue_counts' => $qStats->fetchAll(PDO::FETCH_ASSOC),
                'total_frames' => $totalFrames,
                'frames_sample' => $frames,
            ];
        }

        if ($op === 'update_note') {
            $this->pdo->prepare("UPDATE map_runs SET note = ? WHERE id = ?")
                ->execute([$note !== null ? trim($note) : null, $mapRunId]);
            return [
                'ok' => true,
                'operation' => 'update_note',
                'map_run_id' => $mapRunId,
                'note' => $note !== null ? trim($note) : null,
                'message' => "Updated note on Map Run #{$mapRunId}.",
            ];
        }

        throw new Exception("Unknown map_run operation '{$operation}'. Permitted: list, get, update_note.");
    }

    // ── Private Helpers ──────────────────────────────────────────────────────

    private function resolveQueueIds(string $table, array $explicitIds, ?int $mapRunId, array $allowedStatuses): array
    {
        if (!empty($explicitIds)) {
            return $explicitIds;
        }
        if ($mapRunId !== null && $mapRunId > 0) {
            $ph = implode(',', array_fill(0, count($allowedStatuses), '?'));
            $stmt = $this->pdo->prepare("SELECT id FROM `{$table}` WHERE map_run_id = ? AND status IN ({$ph})");
            $stmt->execute(array_merge([$mapRunId], $allowedStatuses));
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
        throw new Exception("Provide either 'id'/'ids' or 'map_run_id'.");
    }

    private function fetchPollinationsImageModels(): array
    {
        try {
            $ch = curl_init('https://gen.pollinations.ai/image/models');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($resp !== false && $code >= 200 && $code < 300) {
                $decoded = json_decode($resp, true);
                if (is_array($decoded)) {
                    $models = [];
                    foreach ($decoded as $item) {
                        if (is_array($item) && !empty($item['name'])) {
                            $models[] = (string)$item['name'];
                        } elseif (is_string($item)) {
                            $models[] = $item;
                        }
                    }
                    if (!empty($models)) return $models;
                }
            }
        } catch (\Throwable $e) {}

        return ['flux', 'turbo', 'nanobanana', 'gptimage'];
    }
}
