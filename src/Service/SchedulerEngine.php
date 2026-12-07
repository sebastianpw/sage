<?php
// src/Service/SchedulerEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// SCHEDULER & SAGE CONTROL DECK ENGINE
// Reusable service class encapsulating scheduled_tasks, task_runs, task_locks,
// scheduler_heartbeat, log tailing, and SAGE dashboard profiles & task wrappers.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\Core\TaskLockManager;

class SchedulerEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private TaskLockManager $lockManager;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
        $this->lockManager = new TaskLockManager();
    }

    // ── Scheduler Status & Heartbeat ─────────────────────────────────────────

    public function getStatus(?int $recentRunsLimit = 15, bool $includeHeartbeat = true): array
    {
        $limit = max(1, min(50, (int)($recentRunsLimit ?? 15)));

        $heartbeat = null;
        if ($includeHeartbeat) {
            $lastSeen = $this->pdo->query("SELECT last_seen FROM scheduler_heartbeat WHERE id = 1")->fetchColumn();
            $serverNow = gmdate('Y-m-d H:i:s');
            $ageSec = null;
            $alive = false;
            if ($lastSeen) {
                $tLast = strtotime($lastSeen . ' UTC');
                $tNow = strtotime($serverNow . ' UTC');
                if ($tLast !== false && $tNow !== false) {
                    $ageSec = max(0, $tNow - $tLast);
                    $alive = ($ageSec <= 15);
                }
            }

            $schedPidInfo = $this->readPidStatus($this->projectRoot . '/public/scheduler.pid');
            $trackerPidInfo = $this->readPidStatus($this->projectRoot . '/public/completion_tracker.pid');

            $heartbeat = [
                'last_seen_utc' => $lastSeen ?: null,
                'server_time_utc' => $serverNow,
                'age_seconds' => $ageSec,
                'scheduler_alive' => $alive,
                'scheduler_pid' => $schedPidInfo,
                'completion_tracker_pid' => $trackerPidInfo,
            ];
        }

        $taskCounts = $this->pdo->query("
            SELECT
                COUNT(*) AS total_tasks,
                SUM(CASE WHEN active = 1 THEN 1 ELSE 0 END) AS active_tasks,
                SUM(CASE WHEN run_now = 1 THEN 1 ELSE 0 END) AS queued_run_now
            FROM scheduled_tasks
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $runCounts = $this->pdo->query("
            SELECT
                SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) AS running_runs,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_runs
            FROM task_runs
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $activeLocksCount = (int)$this->pdo->query("
            SELECT COUNT(*) FROM task_locks
            WHERE status = 'active' AND expires_at > UTC_TIMESTAMP()
        ")->fetchColumn();

        $runsStmt = $this->pdo->prepare("
            SELECT tr.id, tr.task_id, st.name AS task_name, tr.pid, tr.status,
                   tr.started_at, tr.finished_at, tr.exit_code, tr.bytes_out, tr.bytes_err,
                   tr.entity_type, tr.entity_id
            FROM task_runs tr
            LEFT JOIN scheduled_tasks st ON tr.task_id = st.id
            ORDER BY tr.id DESC
            LIMIT :lim
        ");
        $runsStmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $runsStmt->execute();
        $recentRuns = $runsStmt->fetchAll(PDO::FETCH_ASSOC);

        $locks = $this->pdo->query("
            SELECT l.id, l.task_id, t.name AS task_name, l.lock_key, l.acquired_at, l.expires_at,
                   l.pid, l.run_id,
                   TIMESTAMPDIFF(SECOND, l.acquired_at, UTC_TIMESTAMP()) AS age_seconds,
                   TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), l.expires_at) AS ttl_seconds
            FROM task_locks l
            LEFT JOIN scheduled_tasks t ON l.task_id = t.id
            WHERE l.status = 'active'
            ORDER BY l.acquired_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'ok' => true,
            'heartbeat' => $heartbeat,
            'counts' => [
                'total_tasks' => (int)($taskCounts['total_tasks'] ?? 0),
                'active_tasks' => (int)($taskCounts['active_tasks'] ?? 0),
                'queued_run_now' => (int)($taskCounts['queued_run_now'] ?? 0),
                'running_runs' => (int)($runCounts['running_runs'] ?? 0),
                'pending_runs' => (int)($runCounts['pending_runs'] ?? 0),
                'active_locks' => $activeLocksCount,
            ],
            'active_locks' => $locks,
            'recent_runs' => $recentRuns,
        ];
    }

    // ── Scheduled Tasks CRUD & Inspection ────────────────────────────────────

    public function listTasks(
        ?string $search = null,
        ?bool $activeOnly = null,
        bool $includeRecentRuns = false,
        int $page = 1,
        int $perPage = 40
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];

        if ($search !== null && trim($search) !== '') {
            $q = trim($search);
            if (ctype_digit($q)) {
                $where[] = "(id = :id_exact OR name LIKE :q OR script_path LIKE :q OR args LIKE :q)";
                $params[':id_exact'] = (int)$q;
                $params[':q'] = "%{$q}%";
            } else {
                $where[] = "(name LIKE :q OR script_path LIKE :q OR args LIKE :q OR description LIKE :q)";
                $params[':q'] = "%{$q}%";
            }
        }

        if ($activeOnly !== null) {
            $where[] = "active = :active_val";
            $params[':active_val'] = $activeOnly ? 1 : 0;
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM scheduled_tasks {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT id, name, `order`, script_path, args, schedule_time, schedule_interval,
                   schedule_dow, last_run, active, description, require_lock, lock_scope,
                   lock_timeout_minutes, max_concurrent_runs, run_now
            FROM scheduled_tasks
            {$whereSql}
            ORDER BY `order` ASC, id ASC
            LIMIT :lim OFFSET :off
        ";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $locksStmt = $this->pdo->query("
            SELECT task_id, COUNT(*) AS c
            FROM task_locks
            WHERE status = 'active' AND expires_at > UTC_TIMESTAMP()
            GROUP BY task_id
        ");
        $locksMap = [];
        foreach ($locksStmt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
            $locksMap[(int)$lr['task_id']] = (int)$lr['c'];
        }

        foreach ($tasks as &$t) {
            $tid = (int)$t['id'];
            $t['id'] = $tid;
            $t['active'] = (bool)$t['active'];
            $t['require_lock'] = (bool)$t['require_lock'];
            $t['run_now'] = (bool)$t['run_now'];
            $t['active_locks'] = $locksMap[$tid] ?? 0;

            if ($includeRecentRuns) {
                $rStmt = $this->pdo->prepare("
                    SELECT id, status, pid, started_at, finished_at, exit_code
                    FROM task_runs
                    WHERE task_id = ?
                    ORDER BY id DESC
                    LIMIT 3
                ");
                $rStmt->execute([$tid]);
                $t['recent_runs'] = $rStmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        unset($t);

        return [
            'ok' => true,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
            'tasks' => $tasks,
        ];
    }

    public function getTask(int $taskId, int $runsLimit = 20, bool $includeStats = true): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM scheduled_tasks WHERE id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            throw new Exception("Scheduled task #{$taskId} not found.");
        }

        $runsLimit = max(1, min(50, $runsLimit));
        $runsStmt = $this->pdo->prepare("
            SELECT id, pid, status, started_at, finished_at, exit_code, bytes_out, bytes_err,
                   stdout_log, stderr_log, entity_type, entity_id
            FROM task_runs
            WHERE task_id = :tid
            ORDER BY id DESC
            LIMIT :lim
        ");
        $runsStmt->bindValue(':tid', $taskId, PDO::PARAM_INT);
        $runsStmt->bindValue(':lim', $runsLimit, PDO::PARAM_INT);
        $runsStmt->execute();
        $runs = $runsStmt->fetchAll(PDO::FETCH_ASSOC);

        $locks = $this->lockManager->getTaskLocks($taskId);

        $stats = [];
        if ($includeStats) {
            $stStmt = $this->pdo->prepare("
                SELECT date, total_runs, successful_runs, failed_runs, stale_runs,
                       avg_duration_seconds, max_duration_seconds
                FROM task_execution_stats
                WHERE task_id = ?
                ORDER BY date DESC
                LIMIT 14
            ");
            $stStmt->execute([$taskId]);
            $stats = $stStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $wrapStmt = $this->pdo->prepare("
            SELECT id, profile_name, name, summary, fixed_args, icon, display_order, active
            FROM sage_task_wrappers
            WHERE task_id = ?
            ORDER BY profile_name ASC, display_order ASC
        ");
        $wrapStmt->execute([$taskId]);
        $wrappers = $wrapStmt->fetchAll(PDO::FETCH_ASSOC);

        $scriptCheck = $this->resolveScriptPath((string)($task['script_path'] ?? ''));

        return [
            'ok' => true,
            'task' => $task,
            'script_resolved' => $scriptCheck['resolved_path'],
            'script_exists' => $scriptCheck['exists'],
            'active_locks' => $locks,
            'recent_runs' => $runs,
            'execution_stats' => $stats,
            'sage_wrappers' => $wrappers,
        ];
    }

    public function manageTask(
        string $operation,
        ?int $taskId = null,
        ?string $name = null,
        ?string $scriptPath = null,
        ?string $args = null,
        ?string $scheduleTime = null,
        ?int $scheduleInterval = null,
        ?string $scheduleDow = null,
        ?bool $active = null,
        ?string $description = null,
        ?int $order = null,
        ?bool $requireLock = null,
        ?string $lockScope = null,
        ?int $lockTimeoutMinutes = null,
        ?int $maxConcurrentRuns = null
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'create') {
            $nameClean = trim((string)($name ?? ''));
            $scriptClean = trim((string)($scriptPath ?? ''));
            if ($nameClean === '' || $scriptClean === '') {
                throw new Exception("Both 'name' and 'script_path' are required to create a scheduled task.");
            }
            $scope = in_array($lockScope ?? 'global', ['global', 'entity', 'none'], true) ? ($lockScope ?? 'global') : 'global';
            $schedTimeVal = ($scheduleTime !== null && trim($scheduleTime) !== '') ? trim($scheduleTime) : null;
            $schedIntVal = ($scheduleInterval !== null && $scheduleInterval > 0) ? $scheduleInterval : null;
            $dowVal = ($scheduleDow !== null && trim($scheduleDow) !== '') ? trim($scheduleDow) : '0,1,2,3,4,5,6';

            $stmt = $this->pdo->prepare("
                INSERT INTO scheduled_tasks
                (`name`, `order`, `script_path`, `args`, `schedule_time`, `schedule_interval`, `schedule_dow`,
                 `active`, `description`, `max_concurrent_runs`, `lock_timeout_minutes`, `require_lock`, `lock_scope`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $nameClean,
                $order ?? 0,
                $scriptClean,
                ($args !== null && $args !== '') ? $args : null,
                $schedTimeVal,
                $schedIntVal,
                $dowVal,
                $active !== null ? ($active ? 1 : 0) : 1,
                ($description !== null && trim($description) !== '') ? trim($description) : null,
                max(1, $maxConcurrentRuns ?? 1),
                max(1, $lockTimeoutMinutes ?? 60),
                $requireLock !== null ? ($requireLock ? 1 : 0) : 1,
                $scope,
            ]);
            $newId = (int)$this->pdo->lastInsertId();
            $scriptCheck = $this->resolveScriptPath($scriptClean);
            return [
                'ok' => true,
                'operation' => 'create',
                'task_id' => $newId,
                'script_exists' => $scriptCheck['exists'],
                'warning' => $scriptCheck['exists'] ? null : "Script not found on disk yet: {$scriptCheck['resolved_path']}",
                'message' => "Created scheduled task #{$newId} '{$nameClean}'.",
            ];
        }

        if (!$taskId) {
            throw new Exception("'task_id' is required for operation '{$op}'.");
        }

        $existingStmt = $this->pdo->prepare("SELECT * FROM scheduled_tasks WHERE id = ?");
        $existingStmt->execute([$taskId]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            throw new Exception("Scheduled task #{$taskId} not found.");
        }

        if ($op === 'edit') {
            $sets = [];
            $vals = [];

            if ($name !== null) {
                $sets[] = "`name` = ?";
                $vals[] = trim($name) !== '' ? trim($name) : $existing['name'];
            }
            if ($scriptPath !== null) {
                $sets[] = "`script_path` = ?";
                $vals[] = trim($scriptPath) !== '' ? trim($scriptPath) : $existing['script_path'];
            }
            if ($args !== null) {
                $sets[] = "`args` = ?";
                $vals[] = $args === '' ? null : $args;
            }
            if ($scheduleTime !== null) {
                $sets[] = "`schedule_time` = ?";
                $vals[] = trim($scheduleTime) === '' ? null : trim($scheduleTime);
            }
            if ($scheduleInterval !== null) {
                $sets[] = "`schedule_interval` = ?";
                $vals[] = $scheduleInterval <= 0 ? null : $scheduleInterval;
            }
            if ($scheduleDow !== null) {
                $sets[] = "`schedule_dow` = ?";
                $vals[] = trim($scheduleDow) === '' ? '0,1,2,3,4,5,6' : trim($scheduleDow);
            }
            if ($active !== null) {
                $sets[] = "`active` = ?";
                $vals[] = $active ? 1 : 0;
            }
            if ($description !== null) {
                $sets[] = "`description` = ?";
                $vals[] = trim($description) === '' ? null : trim($description);
            }
            if ($order !== null) {
                $sets[] = "`order` = ?";
                $vals[] = $order;
            }
            if ($requireLock !== null) {
                $sets[] = "`require_lock` = ?";
                $vals[] = $requireLock ? 1 : 0;
            }
            if ($lockScope !== null) {
                if (!in_array($lockScope, ['global', 'entity', 'none'], true)) {
                    throw new Exception("Invalid lock_scope '{$lockScope}'. Use global, entity, or none.");
                }
                $sets[] = "`lock_scope` = ?";
                $vals[] = $lockScope;
            }
            if ($lockTimeoutMinutes !== null) {
                $sets[] = "`lock_timeout_minutes` = ?";
                $vals[] = max(1, $lockTimeoutMinutes);
            }
            if ($maxConcurrentRuns !== null) {
                $sets[] = "`max_concurrent_runs` = ?";
                $vals[] = max(1, $maxConcurrentRuns);
            }

            if (empty($sets)) {
                return ['ok' => true, 'operation' => 'edit', 'task_id' => $taskId, 'message' => 'No fields provided to update.'];
            }

            $vals[] = $taskId;
            $this->pdo->prepare("UPDATE scheduled_tasks SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
            $effectiveScript = $scriptPath !== null ? $scriptPath : (string)$existing['script_path'];
            $scriptCheck = $this->resolveScriptPath($effectiveScript);

            return [
                'ok' => true,
                'operation' => 'edit',
                'task_id' => $taskId,
                'script_exists' => $scriptCheck['exists'],
                'message' => "Updated scheduled task #{$taskId}.",
            ];
        }

        if ($op === 'copy') {
            $newName = ($name !== null && trim($name) !== '') ? trim($name) : ('Copy of ' . $existing['name']);
            $stmt = $this->pdo->prepare("
                INSERT INTO scheduled_tasks
                (`name`, `order`, `script_path`, `args`, `schedule_time`, `schedule_interval`, `schedule_dow`,
                 `active`, `description`, `max_concurrent_runs`, `lock_timeout_minutes`, `require_lock`, `lock_scope`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $newName,
                $existing['order'],
                $existing['script_path'],
                $existing['args'],
                $existing['schedule_time'],
                $existing['schedule_interval'],
                $existing['schedule_dow'],
                $active !== null ? ($active ? 1 : 0) : (int)$existing['active'],
                $existing['description'],
                $existing['max_concurrent_runs'],
                $existing['lock_timeout_minutes'],
                $existing['require_lock'],
                $existing['lock_scope'],
            ]);
            $newId = (int)$this->pdo->lastInsertId();
            return [
                'ok' => true,
                'operation' => 'copy',
                'source_task_id' => $taskId,
                'new_task_id' => $newId,
                'message' => "Copied task #{$taskId} to new task #{$newId} '{$newName}'.",
            ];
        }

        if ($op === 'toggle_active') {
            if ($active !== null) {
                $this->pdo->prepare("UPDATE scheduled_tasks SET active = ? WHERE id = ?")->execute([$active ? 1 : 0, $taskId]);
            } else {
                $this->pdo->prepare("UPDATE scheduled_tasks SET active = NOT active WHERE id = ?")->execute([$taskId]);
            }
            $newState = (bool)$this->pdo->query("SELECT active FROM scheduled_tasks WHERE id = " . (int)$taskId)->fetchColumn();
            return [
                'ok' => true,
                'operation' => 'toggle_active',
                'task_id' => $taskId,
                'active' => $newState,
                'message' => "Task #{$taskId} is now " . ($newState ? 'ACTIVE' : 'INACTIVE') . ".",
            ];
        }

        if ($op === 'delete') {
            $this->pdo->prepare("DELETE FROM scheduled_tasks WHERE id = ?")->execute([$taskId]);
            return [
                'ok' => true,
                'operation' => 'delete',
                'task_id' => $taskId,
                'message' => "Deleted scheduled task #{$taskId}.",
            ];
        }

        throw new Exception("Unknown operation '{$operation}'. Permitted: create, edit, copy, delete, toggle_active.");
    }

    public function runTask(int $taskId, ?string $args = null, int $waitSeconds = 0): array
    {
        $stmt = $this->pdo->prepare("SELECT id, name, script_path, args FROM scheduled_tasks WHERE id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            throw new Exception("Scheduled task #{$taskId} not found.");
        }

        $maxStmt = $this->pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM task_runs WHERE task_id = ?");
        $maxStmt->execute([$taskId]);
        $prevMaxRunId = (int)$maxStmt->fetchColumn();

        if ($args !== null) {
            $upd = $this->pdo->prepare("UPDATE scheduled_tasks SET args = ?, run_now = 1 WHERE id = ?");
            $upd->execute([$args === '' ? null : $args, $taskId]);
            $effectiveArgs = $args;
        } else {
            $this->pdo->prepare("UPDATE scheduled_tasks SET run_now = 1 WHERE id = ?")->execute([$taskId]);
            $effectiveArgs = $task['args'];
        }

        $lastSeen = $this->pdo->query("SELECT last_seen FROM scheduler_heartbeat WHERE id = 1")->fetchColumn();
        $schedulerAlive = false;
        if ($lastSeen) {
            $diff = strtotime(gmdate('Y-m-d H:i:s') . ' UTC') - strtotime($lastSeen . ' UTC');
            $schedulerAlive = ($diff <= 15);
        }

        $waitSeconds = max(0, min(30, $waitSeconds));
        $observedRun = null;

        if ($waitSeconds > 0) {
            $deadline = microtime(true) + $waitSeconds;
            while (microtime(true) < $deadline) {
                $rStmt = $this->pdo->prepare("
                    SELECT id, status, pid, started_at, finished_at, exit_code, stdout_log, stderr_log
                    FROM task_runs
                    WHERE task_id = ? AND id > ?
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $rStmt->execute([$taskId, $prevMaxRunId]);
                $runRow = $rStmt->fetch(PDO::FETCH_ASSOC);
                if ($runRow) {
                    $observedRun = $runRow;
                    if (in_array($runRow['status'], ['completed', 'failed', 'stale', 'cancelled'], true)) {
                        break;
                    }
                }
                sleep(1);
            }
            if ($observedRun) {
                $observedRun['stdout_tail'] = $this->safeReadLogTail($observedRun['stdout_log'] ?? null, 40);
                $observedRun['stderr_tail'] = $this->safeReadLogTail($observedRun['stderr_log'] ?? null, 30);
            }
        }

        return [
            'ok' => true,
            'task_id' => $taskId,
            'task_name' => $task['name'],
            'script_path' => $task['script_path'],
            'args' => $effectiveArgs,
            'scheduler_alive' => $schedulerAlive,
            'warning' => $schedulerAlive ? null : 'Scheduler heartbeat is older than 15s (daemon may be stopped). run_now=1 was set and will execute when scheduler runs.',
            'observed_run' => $observedRun,
            'message' => "Triggered task #{$taskId} '{$task['name']}' (run_now=1).",
        ];
    }

    // ── Locks Manager ────────────────────────────────────────────────────────

    public function manageLocks(string $operation = 'list', ?int $lockId = null, ?int $taskId = null): array
    {
        $op = strtolower(trim($operation));

        if ($op === 'list') {
            $sql = "
                SELECT l.id, l.task_id, t.name AS task_name, l.lock_key, l.acquired_at, l.expires_at,
                       l.pid, l.hostname, l.status, l.run_id,
                       TIMESTAMPDIFF(SECOND, l.acquired_at, UTC_TIMESTAMP()) AS age_seconds,
                       TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), l.expires_at) AS ttl_seconds
                FROM task_locks l
                LEFT JOIN scheduled_tasks t ON l.task_id = t.id
                WHERE l.status = 'active'
            ";
            $params = [];
            if ($taskId !== null && $taskId > 0) {
                $sql .= " AND l.task_id = ?";
                $params[] = $taskId;
            }
            $sql .= " ORDER BY l.acquired_at DESC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $locks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                'ok' => true,
                'count' => count($locks),
                'locks' => $locks,
            ];
        }

        if ($op === 'release') {
            if (!$lockId) {
                throw new Exception("'lock_id' is required for operation 'release'.");
            }
            $ok = $this->lockManager->releaseLock($lockId, true);
            return [
                'ok' => $ok,
                'operation' => 'release',
                'lock_id' => $lockId,
                'message' => $ok ? "Force-released lock #{$lockId}." : "Lock #{$lockId} was not active or not found.",
            ];
        }

        if ($op === 'release_task') {
            if (!$taskId) {
                throw new Exception("'task_id' is required for operation 'release_task'.");
            }
            $count = $this->lockManager->forceReleaseTaskLocks($taskId);
            return [
                'ok' => true,
                'operation' => 'release_task',
                'task_id' => $taskId,
                'released_count' => $count,
                'message' => "Force-released {$count} active lock(s) for task #{$taskId}.",
            ];
        }

        if ($op === 'cleanup_expired') {
            $count = $this->lockManager->cleanupExpiredLocks();
            return [
                'ok' => true,
                'operation' => 'cleanup_expired',
                'cleaned_count' => $count,
                'message' => "Cleaned up {$count} expired lock(s).",
            ];
        }

        throw new Exception("Unknown lock operation '{$operation}'. Permitted: list, release, release_task, cleanup_expired.");
    }

    // ── Logs Viewer ──────────────────────────────────────────────────────────

    public function getLogs(
        ?int $runId = null,
        ?int $taskId = null,
        string $logType = 'both',
        ?string $logFile = null,
        int $tailLines = 120,
        bool $listFiles = false
    ): array {
        $tailLines = max(1, min(500, $tailLines));
        $logsDir = $this->projectRoot . '/logs';

        if ($listFiles) {
            if (!is_dir($logsDir)) {
                return ['ok' => true, 'files' => []];
            }
            $entries = array_values(array_filter(scandir($logsDir) ?: [], function ($f) use ($logsDir) {
                return is_file($logsDir . '/' . $f) && preg_match('/\.log$/i', $f) && stripos($f, '_exit.log') === false;
            }));
            usort($entries, fn($a, $b) => filemtime($logsDir . '/' . $b) <=> filemtime($logsDir . '/' . $a));
            $entries = array_slice($entries, 0, 50);
            $files = array_map(fn($f) => [
                'name' => $f,
                'size_bytes' => (int)@filesize($logsDir . '/' . $f),
                'modified_utc' => gmdate('Y-m-d H:i:s', (int)@filemtime($logsDir . '/' . $f)),
            ], $entries);
            return ['ok' => true, 'count' => count($files), 'files' => $files];
        }

        if ($logFile !== null && trim($logFile) !== '') {
            $safeName = basename(trim($logFile));
            $candidate = $logsDir . '/' . $safeName;
            $realLogs = realpath($logsDir);
            $realFile = realpath($candidate);
            if (!$realLogs || !$realFile || !str_starts_with($realFile, $realLogs . '/') || !is_file($realFile)) {
                throw new Exception("Log file '{$safeName}' not found in logs directory.");
            }
            return [
                'ok' => true,
                'file' => $safeName,
                'tail_lines' => $tailLines,
                'content' => $this->tailFileText($realFile, $tailLines),
            ];
        }

        if (!$runId && $taskId) {
            $st = $this->pdo->prepare("SELECT id FROM task_runs WHERE task_id = ? ORDER BY id DESC LIMIT 1");
            $st->execute([$taskId]);
            $runId = (int)$st->fetchColumn() ?: null;
            if (!$runId) {
                return ['ok' => true, 'task_id' => $taskId, 'run' => null, 'message' => "No runs recorded yet for task #{$taskId}."];
            }
        }

        if (!$runId) {
            throw new Exception("Provide 'run_id', 'task_id', 'log_file', or set 'list_files=true'.");
        }

        $stmt = $this->pdo->prepare("
            SELECT tr.*, st.name AS task_name
            FROM task_runs tr
            LEFT JOIN scheduled_tasks st ON tr.task_id = st.id
            WHERE tr.id = ?
        ");
        $stmt->execute([$runId]);
        $run = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$run) {
            throw new Exception("Task run #{$runId} not found.");
        }

        $lt = strtolower(trim($logType));
        $res = [
            'ok' => true,
            'run' => [
                'id' => (int)$run['id'],
                'task_id' => (int)$run['task_id'],
                'task_name' => $run['task_name'],
                'status' => $run['status'],
                'pid' => $run['pid'] !== null ? (int)$run['pid'] : null,
                'started_at' => $run['started_at'],
                'finished_at' => $run['finished_at'],
                'exit_code' => $run['exit_code'] !== null ? (int)$run['exit_code'] : null,
            ],
        ];

        if ($lt === 'stdout' || $lt === 'both') {
            $res['stdout'] = $this->safeReadLogTail($run['stdout_log'] ?? null, $tailLines);
        }
        if ($lt === 'stderr' || $lt === 'both') {
            $res['stderr'] = $this->safeReadLogTail($run['stderr_log'] ?? null, $tailLines);
        }

        return $res;
    }

    // ── SAGE Profiles & Control Deck Wrappers ────────────────────────────────

    public function listSageProfiles(?string $profileName = null, bool $includeSettings = false): array
    {
        $this->ensureSageTables();

        if ($profileName !== null && trim($profileName) !== '') {
            $stmt = $this->pdo->prepare("SELECT id, profile_name, settings_json, updated_at FROM sage_settings WHERE profile_name = ?");
            $stmt->execute([trim($profileName)]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new Exception("SAGE profile '{$profileName}' not found.");
            }
            $settings = json_decode($row['settings_json'], true) ?: [];
            $wStmt = $this->pdo->prepare("SELECT COUNT(*) FROM sage_task_wrappers WHERE profile_name = ?");
            $wStmt->execute([$row['profile_name']]);
            return [
                'ok' => true,
                'profile_name' => $row['profile_name'],
                'updated_at' => $row['updated_at'],
                'wrapper_count' => (int)$wStmt->fetchColumn(),
                'shortcut_count' => count($settings['shortcuts'] ?? []),
                'custom_tab_count' => count($settings['custom_tabs'] ?? []),
                'cb_area' => $settings['cb_area'] ?? 'global',
                'shortcut_cols' => $settings['shortcut_cols'] ?? 4,
                'settings' => $includeSettings ? $settings : [
                    'shortcuts' => array_map(fn($s) => [
                        'icon' => $s['icon'] ?? '',
                        'label' => $s['label'] ?? '',
                        'url' => $s['url'] ?? '',
                        'visible' => $s['visible'] ?? true,
                    ], $settings['shortcuts'] ?? []),
                    'custom_tabs' => $settings['custom_tabs'] ?? [],
                    'cb_area' => $settings['cb_area'] ?? 'global',
                    'shortcut_cols' => $settings['shortcut_cols'] ?? 4,
                ],
            ];
        }

        $rows = $this->pdo->query("SELECT id, profile_name, settings_json, updated_at FROM sage_settings ORDER BY profile_name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $wrapCounts = [];
        foreach ($this->pdo->query("SELECT profile_name, COUNT(*) AS c FROM sage_task_wrappers GROUP BY profile_name")->fetchAll(PDO::FETCH_ASSOC) as $wc) {
            $wrapCounts[$wc['profile_name']] = (int)$wc['c'];
        }

        $profiles = [];
        foreach ($rows as $r) {
            $settings = json_decode($r['settings_json'], true) ?: [];
            $item = [
                'id' => (int)$r['id'],
                'profile_name' => $r['profile_name'],
                'updated_at' => $r['updated_at'],
                'wrapper_count' => $wrapCounts[$r['profile_name']] ?? 0,
                'shortcut_count' => count($settings['shortcuts'] ?? []),
                'custom_tab_count' => count($settings['custom_tabs'] ?? []),
                'cb_area' => $settings['cb_area'] ?? 'global',
                'shortcut_cols' => $settings['shortcut_cols'] ?? 4,
            ];
            if ($includeSettings) {
                $item['settings'] = $settings;
            }
            $profiles[] = $item;
        }

        return [
            'ok' => true,
            'count' => count($profiles),
            'profiles' => $profiles,
        ];
    }

    public function manageSageProfile(
        string $operation,
        string $profileName = 'Default',
        ?string $sourceProfile = null,
        ?string $cbArea = null,
        ?int $shortcutCols = null,
        ?string $shortcutLabel = null,
        ?string $shortcutIcon = null,
        ?string $shortcutUrl = null,
        ?bool $shortcutModal = null,
        ?bool $shortcutFullscreen = null,
        ?bool $shortcutVisible = null,
        ?array $creativesVisibility = null
    ): array {
        $this->ensureSageTables();
        $op = strtolower(trim($operation));
        $profile = trim($profileName) ?: 'Default';

        if ($op === 'create') {
            $check = $this->pdo->prepare("SELECT id FROM sage_settings WHERE profile_name = ?");
            $check->execute([$profile]);
            if ($check->fetchColumn()) {
                throw new Exception("SAGE profile '{$profile}' already exists.");
            }
            $baseSettings = [
                'shortcuts' => [],
                'custom_tabs' => [],
                'panel_height' => 81,
                'cb_area' => $cbArea ?: 'global',
                'shortcut_cols' => $shortcutCols ?: 4,
                'creatives_visibility' => $creativesVisibility ?: [],
            ];
            if ($sourceProfile !== null && trim($sourceProfile) !== '') {
                $sStmt = $this->pdo->prepare("SELECT settings_json FROM sage_settings WHERE profile_name = ?");
                $sStmt->execute([trim($sourceProfile)]);
                $srcJson = $sStmt->fetchColumn();
                if ($srcJson) {
                    $baseSettings = json_decode($srcJson, true) ?: $baseSettings;
                }
            }
            $this->pdo->prepare("INSERT INTO sage_settings (profile_name, settings_json) VALUES (?, ?)")
                ->execute([$profile, json_encode($baseSettings, JSON_UNESCAPED_UNICODE)]);
            return [
                'ok' => true,
                'operation' => 'create',
                'profile_name' => $profile,
                'message' => "Created SAGE profile '{$profile}'.",
            ];
        }

        if ($op === 'delete') {
            if (strcasecmp($profile, 'Default') === 0) {
                throw new Exception("Cannot delete the 'Default' SAGE profile.");
            }
            $this->pdo->prepare("DELETE FROM sage_settings WHERE profile_name = ?")->execute([$profile]);
            $this->pdo->prepare("DELETE FROM sage_task_wrappers WHERE profile_name = ?")->execute([$profile]);
            return [
                'ok' => true,
                'operation' => 'delete',
                'profile_name' => $profile,
                'message' => "Deleted SAGE profile '{$profile}' and its Control Deck wrappers.",
            ];
        }

        if ($op === 'copy_wrappers') {
            $src = trim((string)($sourceProfile ?? ''));
            if ($src === '' || $src === $profile) {
                throw new Exception("Provide a valid 'source_profile' different from 'profile_name'.");
            }
            $this->pdo->beginTransaction();
            try {
                $this->pdo->prepare("DELETE FROM sage_task_wrappers WHERE profile_name = ?")->execute([$profile]);
                $ins = $this->pdo->prepare("
                    INSERT INTO sage_task_wrappers (profile_name, task_id, name, summary, fixed_args, icon, display_order, active)
                    SELECT ?, task_id, name, summary, fixed_args, icon, display_order, active
                    FROM sage_task_wrappers
                    WHERE profile_name = ?
                ");
                $ins->execute([$profile, $src]);
                $copied = $ins->rowCount();
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
            return [
                'ok' => true,
                'operation' => 'copy_wrappers',
                'source_profile' => $src,
                'dest_profile' => $profile,
                'copied_count' => $copied,
                'message' => "Copied {$copied} Control Deck wrapper(s) from '{$src}' to '{$profile}'.",
            ];
        }

        $stmt = $this->pdo->prepare("SELECT settings_json FROM sage_settings WHERE profile_name = ?");
        $stmt->execute([$profile]);
        $rowJson = $stmt->fetchColumn();
        if (!$rowJson) {
            throw new Exception("SAGE profile '{$profile}' not found.");
        }
        $settings = json_decode($rowJson, true) ?: [];

        if ($op === 'copy_shortcuts') {
            $src = trim((string)($sourceProfile ?? ''));
            if ($src === '' || $src === $profile) {
                throw new Exception("Provide a valid 'source_profile' different from 'profile_name'.");
            }
            $sStmt = $this->pdo->prepare("SELECT settings_json FROM sage_settings WHERE profile_name = ?");
            $sStmt->execute([$src]);
            $srcJson = $sStmt->fetchColumn();
            if (!$srcJson) {
                throw new Exception("Source profile '{$src}' not found.");
            }
            $srcSettings = json_decode($srcJson, true) ?: [];
            $settings['shortcuts'] = $srcSettings['shortcuts'] ?? [];
            if (isset($srcSettings['shortcut_cols'])) {
                $settings['shortcut_cols'] = $srcSettings['shortcut_cols'];
            }
            $this->pdo->prepare("UPDATE sage_settings SET settings_json = ? WHERE profile_name = ?")
                ->execute([json_encode($settings, JSON_UNESCAPED_UNICODE), $profile]);
            return [
                'ok' => true,
                'operation' => 'copy_shortcuts',
                'source_profile' => $src,
                'dest_profile' => $profile,
                'shortcut_count' => count($settings['shortcuts']),
                'message' => "Copied shortcuts from '{$src}' to '{$profile}'.",
            ];
        }

        if ($op === 'update') {
            if ($cbArea !== null && trim($cbArea) !== '') {
                $settings['cb_area'] = trim($cbArea);
            }
            if ($shortcutCols !== null && $shortcutCols >= 3 && $shortcutCols <= 6) {
                $settings['shortcut_cols'] = $shortcutCols;
            }
            if ($creativesVisibility !== null) {
                $curVis = is_array($settings['creatives_visibility'] ?? null) ? $settings['creatives_visibility'] : [];
                foreach ($creativesVisibility as $k => $v) {
                    $curVis[(string)$k] = (bool)$v;
                }
                $settings['creatives_visibility'] = $curVis;
            }
            $this->pdo->prepare("UPDATE sage_settings SET settings_json = ? WHERE profile_name = ?")
                ->execute([json_encode($settings, JSON_UNESCAPED_UNICODE), $profile]);
            return [
                'ok' => true,
                'operation' => 'update',
                'profile_name' => $profile,
                'message' => "Updated SAGE profile '{$profile}'.",
            ];
        }

        if ($op === 'upsert_shortcut') {
            $lbl = trim((string)($shortcutLabel ?? ''));
            if ($lbl === '') {
                throw new Exception("'shortcut_label' is required for upsert_shortcut.");
            }
            $shortcuts = is_array($settings['shortcuts'] ?? null) ? $settings['shortcuts'] : [];
            $foundIdx = null;
            foreach ($shortcuts as $idx => $sc) {
                if (strcasecmp((string)($sc['label'] ?? ''), $lbl) === 0) {
                    $foundIdx = $idx;
                    break;
                }
            }
            if ($foundIdx !== null) {
                $sc = $shortcuts[$foundIdx];
                if ($shortcutIcon !== null) $sc['icon'] = $shortcutIcon;
                if ($shortcutUrl !== null) $sc['url'] = $shortcutUrl;
                if ($shortcutModal !== null) $sc['modal'] = $shortcutModal;
                if ($shortcutFullscreen !== null) $sc['fullscreen'] = $shortcutFullscreen;
                if ($shortcutVisible !== null) $sc['visible'] = $shortcutVisible;
                $shortcuts[$foundIdx] = $sc;
            } else {
                $shortcuts[] = [
                    'icon' => $shortcutIcon ?: '⚗',
                    'label' => $lbl,
                    'url' => $shortcutUrl ?? '',
                    'modal' => (bool)($shortcutModal ?? false) || (bool)($shortcutFullscreen ?? false),
                    'fullscreen' => (bool)($shortcutFullscreen ?? false),
                    'visible' => $shortcutVisible ?? true,
                ];
            }
            $settings['shortcuts'] = $shortcuts;
            $this->pdo->prepare("UPDATE sage_settings SET settings_json = ? WHERE profile_name = ?")
                ->execute([json_encode($settings, JSON_UNESCAPED_UNICODE), $profile]);
            return [
                'ok' => true,
                'operation' => 'upsert_shortcut',
                'profile_name' => $profile,
                'shortcut_label' => $lbl,
                'message' => ($foundIdx !== null ? "Updated" : "Added") . " shortcut '{$lbl}' in profile '{$profile}'.",
            ];
        }

        if ($op === 'remove_shortcut') {
            $lbl = trim((string)($shortcutLabel ?? ''));
            if ($lbl === '') {
                throw new Exception("'shortcut_label' is required for remove_shortcut.");
            }
            $shortcuts = is_array($settings['shortcuts'] ?? null) ? $settings['shortcuts'] : [];
            $before = count($shortcuts);
            $shortcuts = array_values(array_filter($shortcuts, fn($sc) => strcasecmp((string)($sc['label'] ?? ''), $lbl) !== 0));
            $settings['shortcuts'] = $shortcuts;
            $this->pdo->prepare("UPDATE sage_settings SET settings_json = ? WHERE profile_name = ?")
                ->execute([json_encode($settings, JSON_UNESCAPED_UNICODE), $profile]);
            return [
                'ok' => true,
                'operation' => 'remove_shortcut',
                'profile_name' => $profile,
                'removed' => $before - count($shortcuts),
                'message' => "Removed " . ($before - count($shortcuts)) . " shortcut(s) named '{$lbl}' from '{$profile}'.",
            ];
        }

        throw new Exception("Unknown profile operation '{$operation}'.");
    }

    public function listSageWrappers(?string $profileName = null, ?string $search = null, bool $activeOnly = false): array
    {
        $this->ensureSageTables();

        $where = [];
        $params = [];

        if ($profileName !== null && trim($profileName) !== '') {
            $where[] = "w.profile_name = :prof";
            $params[':prof'] = trim($profileName);
        }
        if ($activeOnly) {
            $where[] = "w.active = 1";
        }
        if ($search !== null && trim($search) !== '') {
            $q = '%' . trim($search) . '%';
            $where[] = "(w.name LIKE :q OR w.summary LIKE :q OR w.fixed_args LIKE :q OR t.name LIKE :q)";
            $params[':q'] = $q;
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->pdo->prepare("
            SELECT w.id, w.profile_name, w.task_id, w.name, w.summary, w.fixed_args,
                   w.icon, w.display_order, w.active,
                   t.name AS original_task_name, t.script_path, t.args AS current_task_args,
                   t.last_run, t.run_now
            FROM sage_task_wrappers w
            LEFT JOIN scheduled_tasks t ON w.task_id = t.id
            {$whereSql}
            ORDER BY w.profile_name ASC, w.display_order ASC, w.id ASC
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['task_id'] = (int)$r['task_id'];
            $r['display_order'] = (int)$r['display_order'];
            $r['active'] = (bool)$r['active'];
            $r['run_now'] = (bool)($r['run_now'] ?? false);
        }
        unset($r);

        return [
            'ok' => true,
            'count' => count($rows),
            'wrappers' => $rows,
        ];
    }

    public function runSageWrapper(
        ?int $wrapperId = null,
        ?string $name = null,
        string $profileName = 'Default',
        ?string $argsOverride = null,
        int $waitSeconds = 0
    ): array {
        $this->ensureSageTables();

        $wrapper = null;
        if ($wrapperId !== null && $wrapperId > 0) {
            $stmt = $this->pdo->prepare("
                SELECT w.*, t.name AS task_name, t.script_path
                FROM sage_task_wrappers w
                JOIN scheduled_tasks t ON w.task_id = t.id
                WHERE w.id = ?
            ");
            $stmt->execute([$wrapperId]);
            $wrapper = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$wrapper) {
                throw new Exception("Control Deck wrapper #{$wrapperId} (or its target scheduled task) not found.");
            }
        } elseif ($name !== null && trim($name) !== '') {
            $prof = trim($profileName) ?: 'Default';
            $qName = trim($name);

            // Try exact case-insensitive match first
            $stmt = $this->pdo->prepare("
                SELECT w.*, t.name AS task_name, t.script_path
                FROM sage_task_wrappers w
                JOIN scheduled_tasks t ON w.task_id = t.id
                WHERE w.profile_name = ? AND LOWER(TRIM(w.name)) = LOWER(?)
                LIMIT 1
            ");
            $stmt->execute([$prof, $qName]);
            $wrapper = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$wrapper) {
                $stmt = $this->pdo->prepare("
                    SELECT w.*, t.name AS task_name, t.script_path
                    FROM sage_task_wrappers w
                    JOIN scheduled_tasks t ON w.task_id = t.id
                    WHERE w.profile_name = ? AND w.name LIKE ?
                    ORDER BY w.display_order ASC
                ");
                $stmt->execute([$prof, '%' . $qName . '%']);
                $matches = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (count($matches) === 1) {
                    $wrapper = $matches[0];
                } elseif (count($matches) > 1) {
                    $names = array_map(fn($m) => "#{$m['id']} '{$m['name']}'", $matches);
                    throw new Exception("Multiple wrappers matched '{$qName}' in '{$prof}': " . implode(', ', $names) . ". Specify wrapper_id.");
                } else {
                    throw new Exception("No Control Deck wrapper matching '{$qName}' found in profile '{$prof}'.");
                }
            }
        } else {
            throw new Exception("Provide either 'wrapper_id' or 'name' to run a SAGE Control Deck wrapper.");
        }

        $effectiveArgs = ($argsOverride !== null) ? $argsOverride : (string)($wrapper['fixed_args'] ?? '');
        $runResult = $this->runTask((int)$wrapper['task_id'], $effectiveArgs, $waitSeconds);

        return array_merge($runResult, [
            'wrapper_id' => (int)$wrapper['id'],
            'wrapper_name' => $wrapper['name'],
            'profile_name' => $wrapper['profile_name'],
            'message' => "Triggered Control Deck preset '{$wrapper['name']}' (wrapper #{$wrapper['id']} -> task #{$wrapper['task_id']}).",
        ]);
    }

    public function manageSageWrapper(
        string $operation,
        ?int $wrapperId = null,
        string $profileName = 'Default',
        ?int $taskId = null,
        ?string $name = null,
        ?string $summary = null,
        ?string $fixedArgs = null,
        ?string $icon = null,
        ?int $displayOrder = null,
        ?bool $active = null,
        ?array $orderIds = null
    ): array {
        $this->ensureSageTables();
        $op = strtolower(trim($operation));
        $prof = trim($profileName) ?: 'Default';

        if ($op === 'create') {
            if (!$taskId) {
                throw new Exception("'task_id' is required to create a Control Deck wrapper.");
            }
            $tCheck = $this->pdo->prepare("SELECT id FROM scheduled_tasks WHERE id = ?");
            $tCheck->execute([$taskId]);
            if (!$tCheck->fetchColumn()) {
                throw new Exception("Target scheduled_tasks #{$taskId} does not exist.");
            }
            $wName = trim((string)($name ?? ''));
            if ($wName === '') {
                throw new Exception("'name' is required to create a Control Deck wrapper.");
            }
            if ($displayOrder === null) {
                $mStmt = $this->pdo->prepare("SELECT COALESCE(MAX(display_order), -1) + 1 FROM sage_task_wrappers WHERE profile_name = ?");
                $mStmt->execute([$prof]);
                $displayOrder = (int)$mStmt->fetchColumn();
            }
            $ins = $this->pdo->prepare("
                INSERT INTO sage_task_wrappers (profile_name, task_id, name, summary, fixed_args, icon, display_order, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $prof,
                $taskId,
                $wName,
                $summary ?? '',
                $fixedArgs ?? '',
                $icon ?: '🚀',
                $displayOrder,
                $active !== null ? ($active ? 1 : 0) : 1,
            ]);
            $newId = (int)$this->pdo->lastInsertId();
            return [
                'ok' => true,
                'operation' => 'create',
                'wrapper_id' => $newId,
                'profile_name' => $prof,
                'message' => "Created Control Deck wrapper #{$newId} '{$wName}' in '{$prof}'.",
            ];
        }

        if ($op === 'reorder') {
            if (empty($orderIds)) {
                throw new Exception("'order_ids' array of wrapper IDs is required for reorder.");
            }
            $this->pdo->beginTransaction();
            try {
                $upd = $this->pdo->prepare("UPDATE sage_task_wrappers SET display_order = ? WHERE id = ?");
                foreach (array_values($orderIds) as $idx => $wid) {
                    $upd->execute([$idx, (int)$wid]);
                }
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
            return [
                'ok' => true,
                'operation' => 'reorder',
                'count' => count($orderIds),
                'message' => "Reordered " . count($orderIds) . " Control Deck wrapper(s).",
            ];
        }

        if (!$wrapperId) {
            throw new Exception("'wrapper_id' is required for operation '{$op}'.");
        }

        $stmt = $this->pdo->prepare("SELECT * FROM sage_task_wrappers WHERE id = ?");
        $stmt->execute([$wrapperId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            throw new Exception("Control Deck wrapper #{$wrapperId} not found.");
        }

        if ($op === 'edit') {
            $sets = [];
            $vals = [];
            if ($taskId !== null) {
                $tCheck = $this->pdo->prepare("SELECT id FROM scheduled_tasks WHERE id = ?");
                $tCheck->execute([$taskId]);
                if (!$tCheck->fetchColumn()) {
                    throw new Exception("Target scheduled_tasks #{$taskId} does not exist.");
                }
                $sets[] = "task_id = ?";
                $vals[] = $taskId;
            }
            if ($name !== null) {
                $sets[] = "name = ?";
                $vals[] = trim($name) !== '' ? trim($name) : $existing['name'];
            }
            if ($summary !== null) {
                $sets[] = "summary = ?";
                $vals[] = $summary;
            }
            if ($fixedArgs !== null) {
                $sets[] = "fixed_args = ?";
                $vals[] = $fixedArgs;
            }
            if ($icon !== null) {
                $sets[] = "icon = ?";
                $vals[] = $icon ?: '🚀';
            }
            if ($displayOrder !== null) {
                $sets[] = "display_order = ?";
                $vals[] = $displayOrder;
            }
            if ($active !== null) {
                $sets[] = "active = ?";
                $vals[] = $active ? 1 : 0;
            }
            if (empty($sets)) {
                return ['ok' => true, 'operation' => 'edit', 'wrapper_id' => $wrapperId, 'message' => 'No fields provided to update.'];
            }
            $vals[] = $wrapperId;
            $this->pdo->prepare("UPDATE sage_task_wrappers SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
            return [
                'ok' => true,
                'operation' => 'edit',
                'wrapper_id' => $wrapperId,
                'message' => "Updated Control Deck wrapper #{$wrapperId}.",
            ];
        }

        if ($op === 'delete') {
            $this->pdo->prepare("DELETE FROM sage_task_wrappers WHERE id = ?")->execute([$wrapperId]);
            return [
                'ok' => true,
                'operation' => 'delete',
                'wrapper_id' => $wrapperId,
                'message' => "Deleted Control Deck wrapper #{$wrapperId}.",
            ];
        }

        throw new Exception("Unknown wrapper operation '{$operation}'. Permitted: create, edit, delete, reorder.");
    }

    // ── Private Helpers ──────────────────────────────────────────────────────

    private function ensureSageTables(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `sage_settings` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `profile_name` varchar(100) NOT NULL DEFAULT 'Default',
            `settings_json` longtext NOT NULL,
            `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `profile_name` (`profile_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `sage_task_wrappers` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `profile_name` varchar(100) NOT NULL DEFAULT 'Default',
            `task_id` int(11) NOT NULL,
            `name` varchar(100) NOT NULL,
            `summary` varchar(255) DEFAULT NULL,
            `fixed_args` text DEFAULT NULL,
            `icon` varchar(50) DEFAULT '🚀',
            `display_order` int(11) DEFAULT 0,
            `active` tinyint(1) DEFAULT 1,
            PRIMARY KEY (`id`),
            KEY `idx_profile` (`profile_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");
    }

    private function resolveScriptPath(string $scriptPath): array
    {
        $script = trim($scriptPath);
        if ($script === '') {
            return ['resolved_path' => '', 'exists' => false];
        }
        $resolved = str_starts_with($script, '/')
            ? $script
            : ($this->projectRoot . '/' . ltrim($script, '/'));
        $real = realpath($resolved);
        return [
            'resolved_path' => $real ?: $resolved,
            'exists' => ($real !== false && is_file($real)),
        ];
    }

    private function readPidStatus(string $pidFile): array
    {
        if (!is_file($pidFile)) {
            return ['pid' => null, 'running' => false];
        }
        $pid = (int)trim((string)@file_get_contents($pidFile));
        if ($pid <= 0) {
            return ['pid' => null, 'running' => false];
        }
        return [
            'pid' => $pid,
            'running' => $this->isPidAlive($pid),
        ];
    }

    private function isPidAlive(int $pid): bool
    {
        if ($pid <= 0) return false;
        $procStatus = "/proc/{$pid}/status";
        if (file_exists($procStatus)) {
            $content = @file_get_contents($procStatus);
            if ($content !== false && preg_match('/^State:\s+([A-Z])/m', $content, $m)) {
                return $m[1] !== 'Z';
            }
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }
        return file_exists("/proc/{$pid}");
    }

    private function safeReadLogTail(?string $path, int $lines): ?string
    {
        if (!$path || trim($path) === '') return null;
        $real = realpath($path);
        $realProj = realpath($this->projectRoot);
        if (!$real || !$realProj || !str_starts_with($real, $realProj . '/') || !is_file($real)) {
            return null;
        }
        return $this->tailFileText($real, $lines);
    }

    private function tailFileText(string $filepath, int $lines = 100): string
    {
        $f = @fopen($filepath, 'r');
        if (!$f) {
            return '[Error] Cannot open log file.';
        }
        if (fseek($f, 0, SEEK_END) === -1) {
            fclose($f);
            return '[Error] Unable to seek log file.';
        }
        $pos = ftell($f);
        $buffer = '';
        $chunkSize = 4096;
        $lineCount = 0;
        $linesArr = [];

        while ($pos > 0 && $lineCount <= $lines) {
            $read = min($chunkSize, $pos);
            $pos -= $read;
            if (fseek($f, $pos) === -1) break;
            $chunk = @fread($f, $read);
            if ($chunk === false) break;
            $buffer = $chunk . $buffer;
            $linesArr = explode("\n", $buffer);
            $lineCount = count($linesArr) - 1;
        }
        fclose($f);

        $slice = array_values(array_filter(array_slice($linesArr, -$lines), fn($l) => trim($l) !== ''));
        return !empty($slice) ? implode("\n", $slice) : '[Info] Log file is empty.';
    }
}
