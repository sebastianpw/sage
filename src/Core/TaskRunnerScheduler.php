<?php
namespace App\Core;

use PDO;

class TaskRunnerScheduler extends AbstractScheduler
{
    protected int $sleepInterval = 1;
    protected TaskLockManager $lockManager;
    protected int $maxTaskRunMinutes = 60;

    public function __construct(int $sleepInterval = 1)
    {
        parent::__construct();
        $this->sleepInterval = $sleepInterval;
        $this->lockManager = new TaskLockManager();
    }

    public function run(): void
    {
        $spw = $this->spw;
        $logger = $spw->getSchedulerFileLogger();
        $logger->log('INFO', ["Scheduler started. Sleep interval: {$this->sleepInterval} seconds"]);

        $heartbeat = new TaskHeartbeat();

        while (true) {
            try {
                // Update heartbeat first
                $heartbeat->updateSchedulerHeartbeat();

                // Check for stale tasks (but DON'T do lock cleanup here - let tracker handle it)
                $heartbeat->checkStaleTasks($this->maxTaskRunMinutes);

                // Watchdog: terminate any CLI PHP worker wedged in curl_exec past its deadline
                $this->checkInflightApiTimeouts();

                // Process due tasks
                $this->processDueTasks();

                // WTF — Work The Flow: advance any running+auto_advance runs by one
                // step each, once per tick. This intentionally lives here instead of
                // as a scheduled_tasks row: it's a cheap DB-only nudge (no process,
                // no PID, no lock, no per-run log file needed), and it rides the
                // heartbeat loop that already runs unconditionally every tick with
                // zero log noise of its own. If a WTF step happens to trigger a real
                // scheduler_task under the hood, that sub-task still gets its own
                // task_runs row and log files exactly as before — nothing about
                // that path changed. See App\Wtf\WorkflowExecutor::advanceAllAutoRuns().
                $this->advanceWtfRuns();

            } catch (\Throwable $e) {
                $logger->log('ERROR', [
                    "Scheduler loop error",
                    "message" => $e->getMessage(),
                    "trace" => $e->getTraceAsString(),
                ]);
            }

            sleep($this->sleepInterval);
        }
    }

    /**
     * Advance WTF auto-advance runs. Deliberately silent on the common case
     * (nothing to do) — only genuine state transitions inside WorkflowExecutor
     * (step_started, step_done, step_failed, run_paused, run_completed, etc.)
     * produce a wtf_run_events row, and those are visible in the WTF UI itself,
     * not in the scheduler's own log file. This method never writes to the
     * scheduler log — that's the whole point of moving this off a
     * scheduled_tasks row in the first place.
     */
    /**
     * Throttled (every 10s) watchdog for CLI workers wedged inside curl_exec()
     * on Termux/Android beyond their API timeout + 30s grace.
     */
    protected function checkInflightApiTimeouts(): void
    {
        static $lastCheck = 0;
        $now = time();
        if (($now - $lastCheck) < 10) {
            return;
        }
        $lastCheck = $now;

        $root = rtrim($this->spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
        $files = glob($root . '/temp/inflight_api_*.json');
        if (empty($files)) {
            return;
        }

        $selfPid = getmypid();
        $logger = $this->spw->getSchedulerFileLogger();

        foreach ($files as $file) {
            $raw = @file_get_contents($file);
            if ($raw === false) continue;
            $lease = json_decode($raw, true);
            if (!is_array($lease)) {
                @unlink($file);
                continue;
            }

            $pid = (int)($lease['pid'] ?? 0);
            $deadline = (int)($lease['deadline_at'] ?? 0);
            $provider = (string)($lease['provider'] ?? 'AI');
            $timeoutSec = (int)($lease['timeout_sec'] ?? 330);

            if ($pid <= 0 || !file_exists("/proc/{$pid}")) {
                @unlink($file);
                continue;
            }

            if ($pid === $selfPid || $deadline <= 0 || $now <= $deadline) {
                continue;
            }

            $elapsed = $now - (int)($lease['started_at'] ?? $now);
            $logger->log('ERROR', [
                "Watchdog killing wedged {$provider} API worker",
                "pid" => $pid,
                "elapsed_sec" => $elapsed,
                "timeout_sec" => $timeoutSec,
                "argv" => $lease['argv'] ?? [],
            ]);

            if (function_exists('posix_kill')) {
                @posix_kill($pid, 15);
            } else {
                @exec("kill -15 " . escapeshellarg((string)$pid) . " 2>/dev/null");
            }
            usleep(250000);
            if (file_exists("/proc/{$pid}")) {
                if (function_exists('posix_kill')) {
                    @posix_kill($pid, 9);
                } else {
                    @exec("kill -9 " . escapeshellarg((string)$pid) . " 2>/dev/null");
                }
            }

            @unlink($file);
            $this->recoverKilledWorkerState($lease, $elapsed, $root);
        }
    }

    protected function recoverKilledWorkerState(array $lease, int $elapsed, string $root): void
    {
        $argv = is_array($lease['argv'] ?? null) ? $lease['argv'] : [];
        $script = basename((string)($argv[0] ?? ''));
        if ($script === '') return;

        $provider = (string)($lease['provider'] ?? 'AI');
        $reason = "{$provider} API request hung for {$elapsed}s and was terminated by scheduler watchdog.";

        try {
            $pdo = $this->spw->getPDO();
            if ($script === 'chatty_bg_runner.php') {
                $sid = (string)($argv[1] ?? '');
                $uid = (int)($argv[2] ?? 0);
                if ($sid !== '' && $uid > 0) {
                    $pdo->prepare("UPDATE chatty_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
                        ->execute([$sid, $uid]);
                    $pdo->prepare("INSERT INTO chatty_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)")
                        ->execute([$uid, $sid, "⚠️ {$reason} Please retry.", (int)round(microtime(true) * 1000)]);
                }
            } elseif ($script === 'wrish_bg_runner.php') {
                $sid = (string)($argv[1] ?? '');
                $uid = (int)($argv[2] ?? 0);
                if ($sid !== '' && $uid > 0) {
                    $pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
                        ->execute([$sid, $uid]);
                    $pdo->prepare("UPDATE wrish_runs SET status = 'failed', last_error = ?, finished_at = NOW() WHERE session_id = ? AND user_id = ? AND status = 'running'")
                        ->execute([$reason, $sid, $uid]);
                    @unlink($root . "/temp/wrish_pid_{$sid}.pid");
                    @unlink($root . "/temp/wrish_req_{$sid}.json");
                }
            } elseif ($script === 'splash_bg_runner.php') {
                $runId = (int)($argv[1] ?? 0);
                $uid = (int)($argv[2] ?? 0);
                if ($runId > 0 && $uid > 0) {
                    $pdo->prepare("UPDATE splash_runs SET status = 'failed', is_generating = 0, last_error = ?, finished_at = NOW() WHERE id = ? AND user_id = ? AND status = 'running'")
                        ->execute([$reason, $runId, $uid]);
                    $pdo->prepare("UPDATE splash_run_roles SET status = 'failed', error_text = ?, finished_at = NOW() WHERE run_id = ? AND status = 'active'")
                        ->execute([$reason, $runId]);
                    @unlink($root . "/temp/splash_pid_{$runId}.pid");
                }
            } elseif ($script === 'agentish_bg_runner.php') {
                $runId = (int)($argv[1] ?? 0);
                $uid = (int)($argv[2] ?? 0);
                if ($runId > 0 && $uid > 0) {
                    $pdo->prepare("UPDATE agentish_runs SET status = 'failed', is_generating = 0, last_error = ?, finished_at = NOW() WHERE id = ? AND user_id = ? AND status = 'running'")
                        ->execute([$reason, $runId, $uid]);
                    @unlink($root . "/temp/agentish_pid_{$runId}.pid");
                }
            } elseif ($script === 'swarmish_bg_runner.php') {
                $runId = (int)($argv[1] ?? 0);
                $uid = (int)($argv[2] ?? 0);
                $itemId = (int)($argv[3] ?? 0);
                if ($runId > 0 && $itemId > 0) {
                    $pdo->prepare("UPDATE swarmish_run_items SET status = 'failed', error_text = ?, worker_pid = NULL, finished_at = NOW() WHERE id = ? AND run_id = ? AND status = 'running'")
                        ->execute([$reason, $itemId, $runId]);
                } elseif ($runId > 0 && $uid > 0) {
                    $pdo->prepare("UPDATE swarmish_runs SET status = 'failed', is_generating = 0, last_error = ?, finished_at = NOW() WHERE id = ? AND user_id = ? AND status = 'running'")
                        ->execute([$reason, $runId, $uid]);
                    @unlink($root . "/temp/swarmish_pid_{$runId}.pid");
                }
            }
        } catch (\Throwable $e) {
            $this->spw->getSchedulerFileLogger()->log('ERROR', [
                "Watchdog DB recovery failed",
                "script" => $script,
                "message" => $e->getMessage(),
            ]);
        }
    }

    protected function advanceWtfRuns(): void
    {
        static $classesLoaded = false;

        if (!$classesLoaded) {
            // Lazily require WTF's classes the first time this fires, so a
            // fresh install that hasn't set up WTF at all doesn't pay any
            // cost or risk any fatal include error on every scheduler tick.
            $base = dirname(__DIR__, 2); // project root (src/Core -> project root)
            $files = [
                $base . '/src/Wtf/StepHandlerInterface.php',
                $base . '/src/Wtf/Handlers/ManualHandler.php',
                $base . '/src/Wtf/Handlers/NoopDelayHandler.php',
                $base . '/src/Wtf/Handlers/SchedulerTaskHandler.php',
                $base . '/src/Service/GeneratorRepository.php',
                $base . '/src/Service/WrishEngine.php',
                $base . '/src/Wtf/Handlers/WrishRunHandler.php',
                $base . '/src/Service/SqlishEngine.php',
                $base . '/src/Wtf/Handlers/SqlishRunHandler.php',
                $base . '/src/Service/SplashEngine.php',
                $base . '/src/Wtf/Handlers/SplashRunHandler.php',
                $base . '/src/Wtf/Handlers/SubWorkflowHandler.php',
                $base . '/src/Service/ContinuityEngine.php',
                $base . '/src/Wtf/Handlers/ContinuityIngestHandler.php',
                $base . '/src/Service/SwarmishEngine.php',
                $base . '/src/Wtf/Handlers/SwarmishRunHandler.php',
                $base . '/src/Service/AgentToolService.php',
                $base . '/src/Service/RecipeEngine.php',
                $base . '/src/Service/AgentLoopEngine.php',
                $base . '/src/Service/AgentishEngine.php',
                $base . '/src/Service/SuperfishEngine.php',
                $base . '/src/Wtf/Handlers/AgentishRunHandler.php',
                $base . '/src/Wtf/Handlers/MdDocHandler.php',
                $base . '/src/Wtf/Handlers/FrameBatchHandler.php',
                $base . '/src/Wtf/Handlers/ComicPublishHandler.php',
                $base . '/src/Wtf/HandlerRegistry.php',
                $base . '/src/Wtf/WorkflowExecutor.php',
            ];
            foreach ($files as $f) {
                if (file_exists($f)) {
                    require_once $f;
                }
            }
            $classesLoaded = true;
        }

        if (!class_exists('\App\Wtf\WorkflowExecutor')) {
            // WTF not installed on this instance — nothing to do, no error.
            return;
        }

        try {
            $executor = new \App\Wtf\WorkflowExecutor();
            $executor->advanceAllAutoRuns();
        } catch (\Throwable $e) {
            // A genuine problem advancing WTF runs (e.g. a handler class
            // missing) IS worth a log line, since it's not the "nothing to
            // do" common case — but it must never crash the main scheduler
            // loop, since task scheduling is the higher-priority job here.
            $this->spw->getSchedulerFileLogger()->log('ERROR', [
                "WTF advanceAllAutoRuns() failed",
                "message" => $e->getMessage(),
            ]);
        }
    }

    protected function processDueTasks(): void
    {
        $pdo = $this->spw->getPDO();
        $logger = $this->spw->getSchedulerFileLogger();

        $stmt = $pdo->query("
            SELECT 
                id, name, `order`, script_path, args, 
                schedule_time, schedule_interval, schedule_dow, 
                last_run, active, description, created_at, 
                updated_at, run_now,
                max_concurrent_runs, lock_timeout_minutes, 
                require_lock, lock_scope
            FROM scheduled_tasks
            WHERE active = 1 OR run_now = 1
            ORDER BY run_now DESC, `order` ASC, id ASC
        ");

        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($tasks as $task) {
            try {
                if ($this->isTaskDue($task)) {
                    $this->runTask($task);
                }
            } catch (\Throwable $e) {
                $logger->log('ERROR', [
                    "Error processing task",
                    "task_id" => $task['id'] ?? null,
                    "task_name" => $task['name'] ?? null,
                    "message" => $e->getMessage(),
                ]);
            }
        }
    }

    protected function isTaskDue(array $task): bool
    {
        // Check run_now flag first
        if (!empty($task['run_now'])) {
            return true;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        // Task must be active
        if ((int)($task['active'] ?? 0) !== 1) {
            return false;
        }

        // Day-of-week check
        $dowAllowed = array_map('intval', explode(',', $task['schedule_dow'] ?? '0,1,2,3,4,5,6'));
        $today = (int)$now->format('w');

        if (!in_array($today, $dowAllowed, true)) {
            return false;
        }

        $lastRun = !empty($task['last_run']) 
            ? new \DateTimeImmutable($task['last_run'], new \DateTimeZone('UTC')) 
            : null;

        // Schedule time check
        if (!empty($task['schedule_time'])) {
            $scheduleTime = \DateTimeImmutable::createFromFormat('H:i:s', $task['schedule_time'], new \DateTimeZone('UTC'))
                ?: \DateTimeImmutable::createFromFormat('H:i', $task['schedule_time'], new \DateTimeZone('UTC'));
            if ($scheduleTime !== false) {
                $scheduleDateTime = $now->setTime(
                    (int)$scheduleTime->format('H'), 
                    (int)$scheduleTime->format('i'), 
                    (int)$scheduleTime->format('s')
                );

                if ($lastRun === null || $lastRun->format('Y-m-d') < $now->format('Y-m-d')) {
                    if ($now >= $scheduleDateTime) {
                        return true;
                    }
                }
            }
        }

        // Schedule interval check
        if (!empty($task['schedule_interval'])) {
            $intervalSeconds = (int)$task['schedule_interval'];

            if ($lastRun === null) {
                return true;
            }

            $diffSeconds = $now->getTimestamp() - $lastRun->getTimestamp();

            if ($diffSeconds >= $intervalSeconds) {
                return true;
            }
        }

        return false;
    }

    protected function runTask(array $task): void
    {
        $spw = $this->spw;
        $pdo = $spw->getPDO();
        $logger = $spw->getSchedulerFileLogger();

        $taskId = (int)$task['id'];
        $script = trim($task['script_path'] ?? '');
        $args = trim($task['args'] ?? '');

        if ($script === '') {
            $logger->log('ERROR', ["Task $taskId has no script defined"]);
            if (!empty($task['run_now'])) {
                $pdo->prepare("UPDATE scheduled_tasks SET run_now = 0 WHERE id = :id")->execute([':id' => $taskId]);
            }
            return;
        }

        // Resolve script path
        if (!str_starts_with($script, '/')) {
            $script = rtrim($spw->getProjectPath(), '/') . '/' . ltrim($script, '/');
        }

        $realScript = realpath($script);
        if ($realScript === false || !file_exists($realScript)) {
            $logger->log('ERROR', ["Task $taskId script not found: $script"]);
            if (!empty($task['run_now'])) {
                $pdo->prepare("UPDATE scheduled_tasks SET run_now = 0 WHERE id = :id")->execute([':id' => $taskId]);
            }
            return;
        }

        // Parse entity information for entity-scoped locks
        $entityInfo = $this->lockManager->parseEntityFromArgs($args);
        $entityType = $entityInfo['entity_type'];
        $entityId = $entityInfo['entity_id'];

        // Pre-check lock before inserting task_runs to avoid AUTO_INCREMENT burn & log spam
        static $lastSkipLog = [];
        if (!$this->lockManager->hasAvailableSlot($taskId, $entityType, $entityId)) {
            $nowTs = time();
            if (($nowTs - ($lastSkipLog[$taskId] ?? 0)) >= 30) {
                $lastSkipLog[$taskId] = $nowTs;
                $logger->log('INFO', ["Task {$task['name']} deferred — active lock still held", "task_id" => $taskId]);
            }
            return;
        }

        // FIX: Create task_runs entry FIRST, then acquire lock with proper runId
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $startedAt = $now->format('Y-m-d H:i:s');

        // Prepare log files
        $logDir = $spw->getProjectPath() . '/logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0777, true);
        }

        // Create temporary run entry to get runId
        $stmt = $pdo->prepare("
            INSERT INTO task_runs 
            (task_id, started_at, status, entity_type, entity_id)
            VALUES 
            (:task_id, :started_at, 'pending', :entity_type, :entity_id)
        ");
        $stmt->execute([
            ':task_id' => $taskId,
            ':started_at' => $startedAt,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId
        ]);
        $runId = (int)$pdo->lastInsertId();

        // NOW acquire lock with proper runId
        $lock = $this->lockManager->acquireLock(
            $taskId,
            $entityType,
            $entityId,
            $runId  // FIX: Pass actual runId
        );

        if ($lock === null) {
            // Failed to acquire lock - delete the pending run
            $stmt = $pdo->prepare("DELETE FROM task_runs WHERE id = :id");
            $stmt->execute([':id' => $runId]);
            
            $logger->log('WARNING', [
                "Task {$task['name']} skipped - could not acquire lock",
                "entity_type" => $entityType,
                "entity_id" => $entityId,
                "run_id" => $runId
            ]);
            return;
        }

        // Update run with lock information
        $stmt = $pdo->prepare("
            UPDATE task_runs 
            SET lock_id = :lock_id, lock_owner_token = :lock_owner_token
            WHERE id = :id
        ");
        $stmt->execute([
            ':lock_id' => $lock['lock_id'] ?? null,
            ':lock_owner_token' => $lock['owner_token'] ?? null,
            ':id' => $runId
        ]);

        // Resolve inline PHP calls in args
        if (str_contains($args, '$(php ')) {
            $args = preg_replace_callback(
                '/\$\((php [^)]+)\)/',
                fn($matches) => trim((string)shell_exec($matches[1])),
                $args
            );
        }

        // Setup log files using runId for uniqueness
        $stdoutLog = "$logDir/task_run_{$runId}_out.log";
        $stderrLog = "$logDir/task_run_{$runId}_err.log";
        $exitCodeLog = "$logDir/task_run_{$runId}_exit.log";

        // Update task_runs with log paths
        $stmt = $pdo->prepare("
            UPDATE task_runs 
            SET stdout_log = :stdout_log, stderr_log = :stderr_log
            WHERE id = :id
        ");
        $stmt->execute([
            ':stdout_log' => $stdoutLog,
            ':stderr_log' => $stderrLog,
            ':id' => $runId
        ]);

        // Build command to capture exit code
        $cmdArray = array_merge([$realScript], $args === '' ? [] : preg_split('/\s+/', $args));
        $cmd = implode(' ', array_map('escapeshellarg', $cmdArray));
        $wrappedCmd = "($cmd); echo \$? > " . escapeshellarg($exitCodeLog);
        $fullCmd = "nohup bash -c " . escapeshellarg($wrappedCmd) . " > " . escapeshellarg($stdoutLog) . " 2> " . escapeshellarg($stderrLog) . " & echo $!";

        $logger->log('INFO', [
            "Running Task {$task['name']}",
            "command" => $fullCmd,
            "run_id" => $runId,
            "lock_id" => $lock['lock_id'] ?? 'none',
            "owner_token" => $lock['owner_token'] ?? null
        ]);

        // Execute and get PID
        $pid = (int)shell_exec($fullCmd);

        if ($pid <= 0) {
            $logger->log('ERROR', [
                "Failed to start task - no PID",
                "task_name" => $task['name'],
                "run_id" => $runId
            ]);
            
            // Clean up failed run
            $stmt = $pdo->prepare("UPDATE task_runs SET status = 'failed', finished_at = UTC_TIMESTAMP(), exit_code = -1 WHERE id = :id");
            $stmt->execute([':id' => $runId]);
            
            // Release lock
            if (isset($lock['lock_id'])) {
                $this->lockManager->releaseLock($lock['lock_id'], true);
            }

            if (!empty($task['run_now'])) {
                $pdo->prepare("UPDATE scheduled_tasks SET run_now = 0 WHERE id = :id")->execute([':id' => $taskId]);
            }
            return;
        }

        $dispatchedAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        // Update task_runs with PID and mark as running (do not set finished_at at start)
        $stmt = $pdo->prepare("
            UPDATE task_runs
            SET pid = :pid,
                status = 'running'
            WHERE id = :id
        ");
        $stmt->execute([
            ':pid' => $pid,
            ':id' => $runId,
        ]);

        if (!empty($lock['lock_id'])) {
            $this->lockManager->updateLockPid((int)$lock['lock_id'], $pid);
        }

        // Update scheduled_tasks.last_run and clear run_now flag
        $stmt = $pdo->prepare("UPDATE scheduled_tasks SET last_run = :last_run, run_now = 0 WHERE id = :id");
        $stmt->execute([
            ':last_run' => $dispatchedAt,
            ':id' => $taskId,
        ]);

        $logger->log('INFO', [
            "Task {$task['name']} dispatched successfully",
            "run_id" => $runId,
            "pid" => $pid,
            "lock_id" => $lock['lock_id'] ?? 'none',
            "owner_token" => $lock['owner_token'] ?? null
        ]);
    }
}
