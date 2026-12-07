<?php
// src/Wtf/WorkflowExecutor.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Deterministic orchestration core. Knows about workflows/runs/steps/events
// ONLY. Never references wrish, image generation, sketches, continuity, or
// any other SAGE-specific concept — those live entirely inside handlers
// resolved via HandlerRegistry.
//
// v3 CHANGE: constructor no longer accepts $pdo or $spw. This class (like
// every other class in WTF/Wrish now) pulls the app's single global $spw
// singleton directly and gets $pdo from $spw->getPDO(). Every file that
// constructs a WorkflowExecutor must have already required bootstrap.php
// and env_locals.php (same as every other page in the app).
//
// v4 CHANGE (bugfix): executeStep()'s in-progress branch now persists
// result_json (not just result_summary) on every tick. Handlers like
// SchedulerTaskHandler keep their own poll state (baseline_run_id /
// watch_run_id) inside the step's result data and read it back out via
// $step['result'] on the next call. Previously that data was only ever
// written when a step reached the terminal "done" state (in completeStep()),
// so every in-progress poll looked like a brand-new first call to the
// handler — it kept re-triggering the underlying task over and over and
// never actually tracked it through to completion. This is the root cause
// of "the scheduled task really ran, but WTF never noticed."
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf;

use PDO;
use Exception;

class WorkflowExecutor
{
    private PDO $pdo;
    private HandlerRegistry $registry;
    private array $heldRunLocks = [];
    private string $dbLockPrefix;
    private static bool $categorySchemaReady = false;

    public function __construct(?HandlerRegistry $registry = null)
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->registry = $registry ?? new HandlerRegistry();
        $dbName = (string)($this->pdo->query("SELECT DATABASE()")->fetchColumn() ?: 'spw');
        $this->dbLockPrefix = 'wtf_run_' . substr(md5($dbName), 0, 8) . '_';
        $this->ensureCategorySchema();
    }

    private function ensureCategorySchema(): void
    {
        if (self::$categorySchemaReady) return;
        try {
            $this->pdo->query("SELECT category FROM wtf_workflows LIMIT 1");
        } catch (\Throwable $e) {
            try {
                $this->pdo->exec("ALTER TABLE wtf_workflows ADD COLUMN category VARCHAR(100) DEFAULT NULL");
            } catch (\Throwable $e2) {}
        }
        self::$categorySchemaReady = true;
    }

    private function acquireRunLock(int $runId, int $waitSeconds = 0): bool
    {
        if (!empty($this->heldRunLocks[$runId])) {
            $this->heldRunLocks[$runId]++;
            return true;
        }
        $st = $this->pdo->prepare("SELECT GET_LOCK(?, ?)");
        $st->execute([$this->dbLockPrefix . $runId, $waitSeconds]);
        $got = (int)$st->fetchColumn() === 1;
        if ($got) {
            $this->heldRunLocks[$runId] = 1;
        }
        return $got;
    }

    private function releaseRunLock(int $runId): void
    {
        if (empty($this->heldRunLocks[$runId])) return;
        $this->heldRunLocks[$runId]--;
        if ($this->heldRunLocks[$runId] <= 0) {
            unset($this->heldRunLocks[$runId]);
            try {
                $this->pdo->prepare("SELECT RELEASE_LOCK(?)")->execute([$this->dbLockPrefix . $runId]);
            } catch (\Throwable $e) {}
        }
    }

    // ── Workflow templates ──────────────────────────────────────────────────

    public function listWorkflows(int $userId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM wtf_workflows WHERE user_id = ? ORDER BY updated_at DESC");
        $stmt->execute([$userId]);
        return array_map([$this, 'hydrateWorkflow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Paginated variant of listWorkflows(). Returns a page envelope
     * ({items, page, limit, total, total_pages}) rather than a bare array,
     * so the UI can render prev/next controls and a jump-to-page input
     * without needing a separate count query of its own.
     */
    public function listWorkflowsPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM wtf_workflows WHERE user_id = ?");
        $countStmt->execute([$userId]);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("SELECT * FROM wtf_workflows WHERE user_id = ? ORDER BY updated_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = array_map([$this, 'hydrateWorkflow'], $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'workflows' => $items,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    public function getWorkflow(int $userId, int $workflowId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM wtf_workflows WHERE id = ? AND user_id = ?");
        $stmt->execute([$workflowId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->hydrateWorkflow($row) : null;
    }

    public function saveWorkflow(int $userId, array $workflow): array
    {
        $steps = $workflow['steps'] ?? [];
        $this->validateStepDefs($steps);
        $stepsJson = json_encode($steps, JSON_UNESCAPED_UNICODE);
        $rawCat = trim((string)($workflow['category'] ?? ''));
        $category = $rawCat !== '' ? mb_substr($rawCat, 0, 100, 'UTF-8') : null;

        if (!empty($workflow['id'])) {
            $stmt = $this->pdo->prepare("
                UPDATE wtf_workflows SET title=?, category=?, description=?, steps_json=?, is_active=?
                WHERE id=? AND user_id=?
            ");
            $stmt->execute([
                $workflow['title'] ?? 'Untitled Workflow',
                $category,
                $workflow['description'] ?? '',
                $stepsJson,
                !empty($workflow['is_active']) ? 1 : 1,
                $workflow['id'],
                $userId,
            ]);
            $id = (int)$workflow['id'];
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO wtf_workflows (user_id, title, category, description, steps_json, is_active)
                VALUES (?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                $userId,
                $workflow['title'] ?? 'Untitled Workflow',
                $category,
                $workflow['description'] ?? '',
                $stepsJson,
            ]);
            $id = (int)$this->pdo->lastInsertId();
        }

        return $this->getWorkflow($userId, $id);
    }

    public function deleteWorkflow(int $userId, int $workflowId): void
    {
        $this->pdo->prepare("DELETE FROM wtf_workflows WHERE id=? AND user_id=?")->execute([$workflowId, $userId]);
    }

    private function validateStepDefs(array $steps): void
    {
        foreach ($steps as $i => $s) {
            if (empty($s['handler_key'])) {
                throw new Exception("Step at index {$i} is missing handler_key.");
            }
            $hk = (string)$s['handler_key'];
            if (!$this->registry->has($hk)) {
                $known = implode(', ', $this->registry->availableKeys());
                throw new Exception("Step at index {$i} uses unknown handler_key '{$hk}'. Known handlers: {$known}.");
            }
            $cfg = is_array($s['config'] ?? null) ? $s['config'] : [];
            $label = $s['label'] ?? ("Step " . ($i + 1));
            if (in_array($hk, ['sqlish_run', 'splash_run', 'swarmish_run', 'agentish_run'], true) && (int)($cfg['template_id'] ?? 0) <= 0) {
                throw new Exception("Step '{$label}' ({$hk}) requires a valid 'template_id' > 0.");
            }
            // wrish_run allows blank wrish_session_id (auto-creates a fresh Wrish session per run)
            if ($hk === 'scheduler_task' && (int)($cfg['scheduled_task_id'] ?? 0) <= 0) {
                throw new Exception("Step '{$label}' (scheduler_task) requires a valid 'scheduled_task_id' > 0.");
            }
            if ($hk === 'sub_workflow' && (int)($cfg['workflow_id'] ?? 0) <= 0) {
                throw new Exception("Step '{$label}' (sub_workflow) requires a valid 'workflow_id' > 0.");
            }
            if ($hk === 'continuity_ingest' && trim((string)($cfg['source_text_context_key'] ?? '')) === '') {
                throw new Exception("Step '{$label}' (continuity_ingest) requires 'source_text_context_key'.");
            }
            if ($hk === 'frame_batch' && trim((string)($cfg['source_text_context_key'] ?? '')) === '') {
                throw new Exception("Step '{$label}' (frame_batch) requires 'source_text_context_key'.");
            }
            if ($hk === 'comic_publish' && trim((string)($cfg['source_text_context_key'] ?? '')) === '') {
                throw new Exception("Step '{$label}' (comic_publish) requires 'source_text_context_key'.");
            }
            if ($hk === 'md_doc') {
                $mode = strtolower(trim((string)($cfg['mode'] ?? 'load')));
                if (!in_array($mode, ['load', 'save', 'append'], true)) {
                    throw new Exception("Step '{$label}' (md_doc) invalid mode '{$mode}' (expected load|save|append).");
                }
                $rawIds = $cfg['doc_ids'] ?? '';
                $hasIds = is_array($rawIds) ? count($rawIds) > 0 : trim((string)$rawIds) !== '';
                $hasStaticId = ((int)($cfg['doc_id'] ?? 0) > 0) || $hasIds;
                $hasDynKey = trim((string)($cfg['doc_id_context_key'] ?? '')) !== '';
                if ($mode === 'load') {
                    if (!$hasStaticId && !$hasDynKey) {
                        throw new Exception("Step '{$label}' (md_doc load) requires 'doc_id', 'doc_ids', or 'doc_id_context_key'.");
                    }
                } else {
                    if (trim((string)($cfg['source_text_context_key'] ?? '')) === '') {
                        throw new Exception("Step '{$label}' (md_doc {$mode}) requires 'source_text_context_key'.");
                    }
                    if ($mode === 'append' && (int)($cfg['doc_id'] ?? 0) <= 0 && !$hasDynKey) {
                        throw new Exception("Step '{$label}' (md_doc append) requires 'doc_id' or 'doc_id_context_key'.");
                    }
                    if ($mode === 'save' && (int)($cfg['doc_id'] ?? 0) <= 0 && !$hasDynKey && trim((string)($cfg['doc_name'] ?? '')) === '') {
                        throw new Exception("Step '{$label}' (md_doc save) requires 'doc_id', 'doc_id_context_key', or 'doc_name'.");
                    }
                }
            }
        }
    }
    
    
       // ── Runs ─────────────────────────────────────────────────────────────────

    public function startRun(int $userId, int $workflowId, ?string $title = null, array $initialContext = [], bool $autoAdvance = false): array
    {
        $workflow = $this->getWorkflow($userId, $workflowId);
        if (!$workflow) {
            throw new Exception("Workflow {$workflowId} not found.");
        }
        if (empty($workflow['steps'])) {
            throw new Exception("Workflow '{$workflow['title']}' has no steps defined.");
        }

        $this->pdo->beginTransaction();
        try {
            $runTitle = $title ?: ($workflow['title'] . ' — ' . date('Y-m-d H:i'));
            $stmt = $this->pdo->prepare("
                INSERT INTO wtf_runs (user_id, workflow_id, title, status, context_json, auto_advance)
                VALUES (?, ?, ?, 'running', ?, ?)
            ");
            $stmt->execute([$userId, $workflowId, $runTitle, json_encode($initialContext, JSON_UNESCAPED_UNICODE), $autoAdvance ? 1 : 0]);
            $runId = (int)$this->pdo->lastInsertId();

            $stepStmt = $this->pdo->prepare("
                INSERT INTO wtf_run_steps (run_id, user_id, sort_order, step_key, label, handler_key, config_json, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($workflow['steps'] as $i => $s) {
                $stepStmt->execute([
                    $runId,
                    $userId,
                    $i,
                    $s['key'] ?? null,
                    $s['label'] ?? ('Step ' . ($i + 1)),
                    $s['handler_key'],
                    json_encode($s['config'] ?? [], JSON_UNESCAPED_UNICODE),
                    $i === 0 ? 'active' : 'pending',
                ]);
            }

            // NOTE: lastInsertId after a loop reflects the LAST inserted row, not the first.
            // Re-fetch the actual first step id explicitly to avoid relying on insert order semantics.
            $firstStepStmt = $this->pdo->prepare("SELECT id FROM wtf_run_steps WHERE run_id = ? ORDER BY sort_order ASC LIMIT 1");
            $firstStepStmt->execute([$runId]);
            $firstStepId = (int)$firstStepStmt->fetchColumn();

            $this->pdo->prepare("UPDATE wtf_runs SET current_step_id = ? WHERE id = ?")->execute([$firstStepId, $runId]);

            $this->logEvent($runId, $userId, null, 'run_started', "Run started from workflow '{$workflow['title']}'.");

            $this->pdo->commit();
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->getRun($userId, $runId);
    }

    public function listRuns(int $userId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*, w.title AS workflow_title
            FROM wtf_runs r
            JOIN wtf_workflows w ON w.id = r.workflow_id
            WHERE r.user_id = ?
            ORDER BY r.updated_at DESC
            LIMIT ?
        ");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Paginated variant of listRuns(). Returns a page envelope
     * ({items, page, limit, total, total_pages}) rather than a bare array,
     * so the UI can render prev/next controls and a jump-to-page input
     * without needing a separate count query of its own.
     */
    public function listRunsPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM wtf_runs WHERE user_id = ?");
        $countStmt->execute([$userId]);
        $total = (int)$countStmt->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT r.*, w.title AS workflow_title
            FROM wtf_runs r
            JOIN wtf_workflows w ON w.id = r.workflow_id
            WHERE r.user_id = ?
            ORDER BY r.updated_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'runs' => $items,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    public function getRun(int $userId, int $runId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM wtf_runs WHERE id = ? AND user_id = ?");
        $stmt->execute([$runId, $userId]);
        $run = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$run) return null;

        $run['context'] = json_decode($run['context_json'] ?? '{}', true) ?: [];
        $run['auto_advance'] = (bool)($run['auto_advance'] ?? false);

        $stepStmt = $this->pdo->prepare("SELECT * FROM wtf_run_steps WHERE run_id = ? ORDER BY sort_order ASC");
        $stepStmt->execute([$runId]);
        $steps = $stepStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($steps as &$s) {
            $s['config'] = json_decode($s['config_json'] ?? '{}', true) ?: [];
            $s['result'] = json_decode($s['result_json'] ?? 'null', true);
        }
        unset($s);
        $run['steps'] = $steps;

        return $run;
    }

    public function getRunEvents(int $userId, int $runId, int $limit = 200): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM wtf_run_events WHERE run_id = ? AND user_id = ? ORDER BY id ASC LIMIT ?
        ");
        $stmt->bindValue(1, $runId, PDO::PARAM_INT);
        $stmt->bindValue(2, $userId, PDO::PARAM_INT);
        $stmt->bindValue(3, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['meta'] = json_decode($r['meta_json'] ?? 'null', true);
        }
        return $rows;
    }
    
    
       // ── Step execution ───────────────────────────────────────────────────────

    /**
     * Attempt to execute the run's current active step via its registered
     * handler. Called by "Proceed" in the UI for MANUAL (auto_advance=0)
     * runs, or by the scheduler heartbeat loop for auto_advance=1 runs.
     * The frontend never calls this automatically/on a timer for
     * auto_advance runs — see TaskRunnerScheduler::maybeAdvanceWtfRuns().
     */
    public function advance(int $userId, int $runId): array
    {
        if (!$this->acquireRunLock($runId, 0)) {
            $existing = $this->getRun($userId, $runId);
            if (!$existing) throw new Exception("Run {$runId} not found.");
            return $existing;
        }

        try {
            $run = $this->getRun($userId, $runId);
            if (!$run) throw new Exception("Run {$runId} not found.");
            if (!in_array($run['status'], ['running', 'pending'], true)) {
                throw new Exception("Run is '{$run['status']}' and cannot be advanced.");
            }

            $step = $this->findActiveStep($run);
            if (!$step) {
                return $this->maybeCompleteRun($userId, $run);
            }

            return $this->executeStep($userId, $run, $step);
        } finally {
            $this->releaseRunLock($runId);
        }
    }

    private function findActiveStep(array $run): ?array
    {
        foreach ($run['steps'] as $s) {
            if ($s['status'] === 'active' || $s['status'] === 'rescuing') return $s;
        }
        // No active step marked yet (e.g. fresh run) — promote the first pending one.
        foreach ($run['steps'] as $s) {
            if ($s['status'] === 'pending') return $s;
        }
        return null;
    }

    private function executeStep(int $userId, array $run, array $step): array
    {
        $stepId = (int)$step['id'];
        if ($step['status'] === 'rescuing') {
            $incSt = $this->pdo->prepare("SELECT id, status, is_generating, resolution_summary FROM superfish_incidents WHERE module_key='wtf' AND target_run_id=? ORDER BY id DESC LIMIT 1");
            $incSt->execute([(string)$run['id']]);
            $incRow = $incSt->fetch(PDO::FETCH_ASSOC);

            if ($incRow && empty($incRow['is_generating'])) {
                if (in_array($incRow['status'], ['failed', 'escalated'], true)) {
                    return $this->failStep($userId, $run['id'], $stepId, "Superfish 🐳 {$incRow['status']}: " . ($incRow['resolution_summary'] ?: 'Could not repair step.'), true);
                }
                if (in_array($incRow['status'], ['rescued', 'qa_fixed', 'qa_passed'], true)) {
                    $this->pdo->prepare("UPDATE wtf_run_steps SET status='active', error_text=NULL WHERE id=?")->execute([$stepId]);
                    $this->logEvent($run['id'], $userId, $stepId, 'step_retried', "Superfish 🐳 Incident #{$incRow['id']} ({$incRow['status']}) finished — re-running step.");
                    $step['status'] = 'active';
                    $step['error_text'] = null;
                }
            } else {
                $this->pdo->prepare("UPDATE wtf_run_steps SET result_summary=? WHERE id=?")
                    ->execute(['Superfish 🐳 is diagnosing and repairing step...', $stepId]);
                return $this->getRun($userId, $run['id']);
            }
        }
        $isFirstEntry = $step['status'] !== 'active' || empty($step['started_at']);

        if ($isFirstEntry) {
            // Only stamp started_at / bump attempts / log 'started' the first time
            // a step becomes active — NOT on every re-poll of an in-progress step
            // (e.g. a handler that wraps a long-running external job and is polled
            // repeatedly via advance() until it finishes). Without this guard,
            // polling would spam step_started events and inflate attempts.
            $this->pdo->prepare("
                UPDATE wtf_run_steps SET status='active', started_at=IFNULL(started_at, NOW()), attempts=attempts+1 WHERE id=?
            ")->execute([$stepId]);
            $ctxMeta = $this->summarizeStepContextInputs($step, $run['context']);
            $ctxSuffix = '';
            if (!empty($ctxMeta['inputs'])) {
                $inParts = array_map(fn($it) => "{$it['key']} (" . $this->fmtBytes($it['bytes']) . ")", $ctxMeta['inputs']);
                $ctxSuffix = ' · context in: ' . implode(', ', $inParts);
            }
            $this->logEvent($run['id'], $userId, $stepId, 'step_started', "Step '{$step['label']}' started (handler: {$step['handler_key']}){$ctxSuffix}.", $ctxMeta);
        }

        $telPushed = false;
        if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(dirname(__DIR__) . '/Service/PolliTelemetry.php')) {
            require_once dirname(__DIR__) . '/Service/PolliTelemetry.php';
        }
        if (class_exists('\App\Service\PolliTelemetry', false)) {
            \App\Service\PolliTelemetry::pushContext([
                'user_id' => $userId,
                'wtf_run_id' => (int)$run['id'],
                'wtf_step_id' => $stepId,
            ]);
            $telPushed = true;
        }
        try {
            $handler = $this->registry->resolve($step['handler_key']);
            $result = $handler->execute($step, $run['context']);
        } catch (Exception $e) {
            return $this->failStep($userId, $run['id'], $stepId, $e->getMessage());
        } finally {
            if ($telPushed) {
                \App\Service\PolliTelemetry::popContext();
            }
        }

        if (!empty($result['requires_human'])) {
            // Handler cannot self-complete (e.g. 'manual'). Leave step active,
            // record what it's waiting on, and pause the run for attention.
            $summary = $result['summary'] ?? 'Waiting for human input.';
            $this->pdo->prepare("UPDATE wtf_run_steps SET result_summary=? WHERE id=?")->execute([$summary, $stepId]);
            $this->pdo->prepare("UPDATE wtf_runs SET status='paused' WHERE id=?")->execute([$run['id']]);
            $this->logEvent($run['id'], $userId, $stepId, 'run_paused', $summary);
            return $this->getRun($userId, $run['id']);
        }

        if (!empty($result['in_progress'])) {
            // Handler is watching a still-running external process (e.g. a
            // scheduler task_runs row not yet in a terminal state) or a
            // multi-turn sub-engine (e.g. Wrish). Not a failure, not waiting
            // on a human — just not done yet. Leave the step active and the
            // run 'running' so a later advance() call (from the scheduler
            // heartbeat, or a manual "Proceed" click for non-auto runs) picks
            // up exactly where this left off.
            //
            // CRITICAL: persist result_json here too, not just result_summary.
            // Handlers (e.g. SchedulerTaskHandler) keep their own poll state
            // (baseline_run_id / watch_run_id) inside 'data' and read it back
            // via $step['result'] on the next call. If this isn't persisted,
            // every poll looks like a brand-new first call to the handler.
            $summary = $result['summary'] ?? 'In progress…';
            $dataJson = isset($result['data']) ? json_encode($result['data'], JSON_UNESCAPED_UNICODE) : null;
            $this->pdo->prepare("UPDATE wtf_run_steps SET result_summary=?, result_json=? WHERE id=?")
                ->execute([$summary, $dataJson, $stepId]);
            return $this->getRun($userId, $run['id']);
        }

        if (empty($result['success'])) {
            $err = $result['error'] ?? 'Step handler reported failure with no message.';
            $errData = isset($result['data']) && is_array($result['data']) ? $result['data'] : null;
            return $this->failStep($userId, $run['id'], $stepId, $err, false, $errData);
        }

        return $this->completeStep($userId, $run, $step, $result);
    }

    private function completeStep(int $userId, array $run, array $step, array $result): array
    {
        $stepId = (int)$step['id'];
        $summary = $result['summary'] ?? 'Completed.';
        $dataJson = isset($result['data']) ? json_encode($result['data'], JSON_UNESCAPED_UNICODE) : null;

        $this->pdo->prepare("
            UPDATE wtf_run_steps
            SET status='done', result_summary=?, result_json=?, finished_at=NOW()
            WHERE id=?
        ")->execute([$summary, $dataJson, $stepId]);
        $outMeta = [];
        $outSuffix = '';
        if (!empty($result['context_patch']) && is_array($result['context_patch'])) {
            $outs = [];
            foreach ($result['context_patch'] as $pk => $pv) {
                $ps = is_string($pv) ? $pv : (string)json_encode($pv, JSON_UNESCAPED_UNICODE);
                $pb = strlen($ps);
                $outs[] = ['key' => (string)$pk, 'bytes' => $pb];
            }
            if (!empty($outs)) {
                $outMeta['outputs'] = $outs;
                $outSuffix = ' · writeback: ' . implode(', ', array_map(fn($o) => "{$o['key']} (" . $this->fmtBytes($o['bytes']) . ")", $outs));
            }
        }
        $this->logEvent($run['id'], $userId, $stepId, 'step_done', $summary . $outSuffix, $outMeta);

        if (!empty($result['context_patch']) && is_array($result['context_patch'])) {
            $newContext = array_merge($run['context'], $result['context_patch']);
            $this->pdo->prepare("UPDATE wtf_runs SET context_json=? WHERE id=?")
                ->execute([json_encode($newContext, JSON_UNESCAPED_UNICODE), $run['id']]);
        }

        // Promote next step, if any.
        $nextStmt = $this->pdo->prepare("
            SELECT id FROM wtf_run_steps WHERE run_id=? AND sort_order > ? ORDER BY sort_order ASC LIMIT 1
        ");
        $nextStmt->execute([$run['id'], $step['sort_order']]);
        $nextId = $nextStmt->fetchColumn();

        if ($nextId) {
            $this->pdo->prepare("UPDATE wtf_run_steps SET status='active' WHERE id=?")->execute([$nextId]);
            $this->pdo->prepare("UPDATE wtf_runs SET current_step_id=?, status='running' WHERE id=?")->execute([$nextId, $run['id']]);
            $refreshedRun = $this->getRun($userId, $run['id']);

            if (!empty($refreshedRun['auto_advance'])) {
                $nextStep = $this->findActiveStep($refreshedRun);
                if ($nextStep) {
                    return $this->executeStep($userId, $refreshedRun, $nextStep);
                }
            }
            return $refreshedRun;
        }

        // No more steps — run is complete.
        $this->pdo->prepare("UPDATE wtf_runs SET status='done', current_step_id=NULL, finished_at=NOW() WHERE id=?")
            ->execute([$run['id']]);
        $this->logEvent($run['id'], $userId, null, 'run_completed', 'All steps completed.');

        return $this->getRun($userId, $run['id']);
    }

    private function failStep(int $userId, int $runId, int $stepId, string $error, bool $bypassSuperfish = false, ?array $resultData = null): array
    {
        $dataJson = !empty($resultData) ? json_encode($resultData, JSON_UNESCAPED_UNICODE) : null;
        if (!$bypassSuperfish && empty($GLOBALS['spw_in_superfish']) && class_exists('\App\Service\SuperfishEngine')) {
            $sf = new \App\Service\SuperfishEngine();
            if ($sf->shouldTrigger($userId, 'wtf', 'on_failure')) {
                $st = $this->pdo->prepare("SELECT status FROM wtf_run_steps WHERE id = ?");
                $st->execute([$stepId]);
                $cur = $st->fetchColumn();
                if ($cur !== 'rescuing') {
                    $this->pdo->prepare("UPDATE wtf_run_steps SET status='rescuing', error_text=?, result_summary=?, result_json=COALESCE(?, result_json), finished_at=NULL WHERE id=?")
                        ->execute([$error, 'Superfish 🐳 dispatched to diagnose & repair step...', $dataJson, $stepId]);
                    $this->logEvent($runId, $userId, $stepId, 'superfish_rescuing', "Superfish 🐳 dispatched to diagnose & repair step: {$error}");
                    try {
                        $runFull = $this->getRun($userId, $runId);
                        $wfFull = $runFull ? $this->getWorkflow($userId, (int)$runFull['workflow_id']) : null;
                        $stepRow = null;
                        $pipeline = [];
                        foreach ($runFull['steps'] ?? [] as $ps) {
                            if ((int)$ps['id'] === $stepId) $stepRow = $ps;
                            $pipeline[] = [
                                'order' => (int)$ps['sort_order'] + 1,
                                'step_id' => (int)$ps['id'],
                                'label' => $ps['label'],
                                'handler_key' => $ps['handler_key'],
                                'status' => $ps['status'],
                            ];
                        }
                        $ctxKeys = [];
                        foreach (($runFull['context'] ?? []) as $ck => $cv) {
                            $cs = is_string($cv) ? $cv : json_encode($cv, JSON_UNESCAPED_UNICODE);
                            $bytes = strlen((string)$cs);
                            $entry = [
                                'key' => $ck,
                                'type' => is_array($cv) ? 'json' : gettype($cv),
                                'bytes' => $bytes,
                            ];
                            if ($bytes <= 4096) {
                                $entry['value'] = $cv;
                            } else {
                                $entry['preview'] = mb_substr(preg_replace('/\s+/', ' ', (string)$cs), 0, 220, 'UTF-8');
                            }
                            $ctxKeys[] = $entry;
                        }
                        $evList = array_map(fn($ev) => [
                            'type' => $ev['event_type'],
                            'step_id' => $ev['step_id'],
                            'message' => $ev['message'],
                        ], array_slice($this->getRunEvents($userId, $runId, 200), -6));

                        $stepLabel = $stepRow ? $stepRow['label'] : "Step #{$stepId}";
                        $dossier = [
                            'intent' => (string)($runFull['context']['intent'] ?? ($wfFull ? ($wfFull['description'] ?: $wfFull['title']) : $stepLabel)),
                            'workflow' => $wfFull ? [
                                'id' => (int)$wfFull['id'],
                                'title' => $wfFull['title'],
                                'description' => $wfFull['description'],
                                'total_steps' => count($wfFull['steps'] ?? []),
                            ] : null,
                            'failing_step' => $stepRow ? [
                                'id' => $stepId,
                                'order' => (int)$stepRow['sort_order'] + 1,
                                'label' => $stepRow['label'],
                                'handler_key' => $stepRow['handler_key'],
                                'config' => $stepRow['config'] ?? [],
                                'attempts' => (int)$stepRow['attempts'],
                            ] : ['id' => $stepId],
                            'pipeline' => $pipeline,
                            'context_keys' => $ctxKeys,
                            'recent_events' => $evList,
                        ];
                        $sf->createIncident($userId, 'wtf', (string)$runId, "Step #{$stepId}: {$stepLabel}", 'on_failure', $error, $dossier, true);
                        return $this->getRun($userId, $runId);
                    } catch (\Throwable $e) {}
                } else {
                    return $this->getRun($userId, $runId);
                }
            }
        }

        $this->pdo->prepare("
            UPDATE wtf_run_steps SET status='failed', error_text=?, result_json=COALESCE(?, result_json), finished_at=NOW() WHERE id=?
        ")->execute([$error, $dataJson, $stepId]);
        $this->pdo->prepare("UPDATE wtf_runs SET status='failed', finished_at=NOW() WHERE id=?")->execute([$runId]);
        $this->cancelChildRuns($runId, $stepId);
        $this->logEvent($runId, $userId, $stepId, 'step_failed', $error);

        return $this->getRun($userId, $runId);
    }

    private function maybeCompleteRun(int $userId, array $run): array
    {
        $allDone = true;
        foreach ($run['steps'] as $s) {
            if (!in_array($s['status'], ['done', 'skipped'], true)) { $allDone = false; break; }
        }
        if ($allDone) {
            $this->pdo->prepare("UPDATE wtf_runs SET status='done', current_step_id=NULL, finished_at=NOW() WHERE id=?")
                ->execute([$run['id']]);
            $this->logEvent($run['id'], $userId, null, 'run_completed', 'All steps completed.');
        }
        return $this->getRun($userId, $run['id']);
    }
    
    
    
    
       // ── Human controls ───────────────────────────────────────────────────────

    /** Human marks the current (usually 'manual') step done, with an optional note/result. */
    public function completeStepManually(int $userId, int $runId, int $stepId, string $note = ''): array
    {
        $run = $this->getRun($userId, $runId);
        if (!$run) throw new Exception("Run {$runId} not found.");
        $step = $this->getStepOrFail($run, $stepId);

        $result = ['success' => true, 'summary' => $note !== '' ? $note : 'Marked done by human.'];
        return $this->completeStep($userId, $run, $step, $result);
    }

    public function skipStep(int $userId, int $runId, int $stepId, string $reason = ''): array
    {
        $this->pdo->prepare("
            UPDATE wtf_run_steps SET status='skipped', result_summary=?, finished_at=NOW() WHERE id=? AND run_id=?
        ")->execute([$reason !== '' ? $reason : 'Skipped by human.', $stepId, $runId]);
        $this->cancelChildRuns($runId, $stepId);
        $this->logEvent($runId, $userId, $stepId, 'step_skipped', $reason ?: 'Skipped by human.');

        $run = $this->getRun($userId, $runId);
        $step = $this->getStepOrFail($run, $stepId);

        $nextStmt = $this->pdo->prepare("
            SELECT id FROM wtf_run_steps WHERE run_id=? AND sort_order > ? ORDER BY sort_order ASC LIMIT 1
        ");
        $nextStmt->execute([$runId, $step['sort_order']]);
        $nextId = $nextStmt->fetchColumn();

        if ($nextId) {
            $this->pdo->prepare("UPDATE wtf_run_steps SET status='active' WHERE id=?")->execute([$nextId]);
            $this->pdo->prepare("UPDATE wtf_runs SET current_step_id=?, status='running' WHERE id=?")->execute([$nextId, $runId]);
        } else {
            $this->pdo->prepare("UPDATE wtf_runs SET status='done', current_step_id=NULL, finished_at=NOW() WHERE id=?")->execute([$runId]);
            $this->logEvent($runId, $userId, null, 'run_completed', 'All steps completed (last step skipped).');
        }

        return $this->getRun($userId, $runId);
    }

    public function rewindToStep(int $userId, int $runId, int $stepId): array
    {
        if (!$this->acquireRunLock($runId, 3)) {
            throw new Exception("Run #{$runId} is currently executing a step; try again in a moment.");
        }
        try {
            $run = $this->getRun($userId, $runId);
            if (!$run) throw new Exception("Run {$runId} not found.");
            $target = $this->getStepOrFail($run, $stepId);
            $targetOrder = (int)$target['sort_order'];

            foreach ($run['steps'] as $s) {
                if ((int)$s['sort_order'] >= $targetOrder) {
                    $this->cancelChildRuns($runId, (int)$s['id']);
                }
            }

            $this->pdo->prepare("
                UPDATE wtf_run_steps
                SET status='pending', result_summary=NULL, result_json=NULL, error_text=NULL, started_at=NULL, finished_at=NULL, attempts=0
                WHERE run_id=? AND sort_order > ?
            ")->execute([$runId, $targetOrder]);

            $this->pdo->prepare("
                UPDATE wtf_run_steps
                SET status='pending', error_text=NULL, finished_at=NULL
                WHERE id=? AND run_id=?
            ")->execute([$stepId, $runId]);

            $this->pdo->prepare("UPDATE wtf_runs SET status='running', current_step_id=?, finished_at=NULL WHERE id=?")
                ->execute([$stepId, $runId]);
            $this->logEvent($runId, $userId, $stepId, 'step_retried', "Rewound workflow to Step " . ($targetOrder + 1) . " ('{$target['label']}').");

            $freshRun = $this->getRun($userId, $runId);
            $freshStep = $this->getStepOrFail($freshRun, $stepId);
            $freshStep['is_retry'] = true;
            return $this->executeStep($userId, $freshRun, $freshStep);
        } finally {
            $this->releaseRunLock($runId);
        }
    }

    public function retryStep(int $userId, int $runId, int $stepId): array
    {
        if (!$this->acquireRunLock($runId, 3)) {
            throw new Exception("Run #{$runId} is currently executing a step; try again in a moment.");
        }
        try {
            $this->pdo->prepare("
                UPDATE wtf_run_steps SET status='pending', error_text=NULL, finished_at=NULL WHERE id=? AND run_id=?
            ")->execute([$stepId, $runId]);
            $this->logEvent($runId, $userId, $stepId, 'step_retried', 'Retrying step.');
            $this->pdo->prepare("UPDATE wtf_runs SET status='running', current_step_id=?, finished_at=NULL WHERE id=?")->execute([$stepId, $runId]);

            $run = $this->getRun($userId, $runId);
            $step = $this->getStepOrFail($run, $stepId);
            $step['is_retry'] = true;
            return $this->executeStep($userId, $run, $step);
        } finally {
            $this->releaseRunLock($runId);
        }
    }

    public function pauseRun(int $userId, int $runId): array
    {
        $this->pdo->prepare("UPDATE wtf_runs SET status='paused' WHERE id=? AND user_id=?")->execute([$runId, $userId]);
        $this->logEvent($runId, $userId, null, 'run_paused', 'Paused by human.');
        return $this->getRun($userId, $runId);
    }

    public function resumeRun(int $userId, int $runId): array
    {
        $this->pdo->prepare("UPDATE wtf_runs SET status='running', finished_at=NULL WHERE id=? AND user_id=?")->execute([$runId, $userId]);
        $this->logEvent($runId, $userId, null, 'run_resumed', 'Resumed by human.');
        return $this->getRun($userId, $runId);
    }

    private function cancelChildRuns(int $runId, ?int $onlyStepId = null): void
    {
        try {
            $root = rtrim(dirname(__DIR__, 2), '/');
            $sql = "SELECT handler_key, result_json FROM wtf_run_steps WHERE run_id = ?";
            $params = [$runId];
            if ($onlyStepId !== null) {
                $sql .= " AND id = ?";
                $params[] = $onlyStepId;
            }
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            $splashEngine = null;
            $swarmishEngine = null;

            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $res = json_decode((string)($row['result_json'] ?? '{}'), true);
                if (!is_array($res)) continue;

                if (!empty($res['wrish_run_id'])) {
                    $this->pdo->prepare("UPDATE wrish_runs SET status='cancelled', finished_at=NOW() WHERE id=? AND status IN ('running','paused')")
                        ->execute([(int)$res['wrish_run_id']]);
                    $sid = $res['wrish_session_id'] ?? null;
                    if ($sid && class_exists('\App\Core\ProcessUtils')) {
                        \App\Core\ProcessUtils::killPidFile("{$root}/temp/wrish_pid_{$sid}.pid");
                    }
                }
                if (!empty($res['splash_run_id'])) {
                    if (!$splashEngine) $splashEngine = new \App\Service\SplashEngine();
                    try { $splashEngine->cancelRun(1, (int)$res['splash_run_id']); } catch (\Throwable $e) {}
                }
                if (!empty($res['swarmish_run_id'])) {
                    if (!$swarmishEngine) $swarmishEngine = new \App\Service\SwarmishEngine();
                    try { $swarmishEngine->stopRun(1, (int)$res['swarmish_run_id']); } catch (\Throwable $e) {}
                }
                if (!empty($res['agentish_run_id'])) {
                    $this->pdo->prepare("UPDATE agentish_runs SET status='cancelled', is_generating=0, finished_at=NOW() WHERE id=? AND status='running'")
                        ->execute([(int)$res['agentish_run_id']]);
                    if (class_exists('\App\Core\ProcessUtils')) {
                        \App\Core\ProcessUtils::killPidFile("{$root}/temp/agentish_pid_{$res['agentish_run_id']}.pid");
                    }
                }
                if (!empty($res['map_run_id']) && !empty($res['worker_pids'])) {
                    foreach ((array)$res['worker_pids'] as $wpid) {
                        if ((int)$wpid > 0 && class_exists('\App\Core\ProcessUtils')) {
                            \App\Core\ProcessUtils::killPidGraceful((int)$wpid);
                        }
                    }
                    $this->pdo->prepare("UPDATE map_run_queue SET status='cancelled', completed_at=NOW() WHERE map_run_id=? AND status='pending'")
                        ->execute([(int)$res['map_run_id']]);
                }
            }

            // Also terminate any auto-created wrish-wtf-<runId>-* sessions & PIDs
            if ($onlyStepId === null) {
                $wSt = $this->pdo->prepare("SELECT session_id FROM wrish_runs WHERE session_id LIKE ? AND status IN ('running','paused')");
                $wSt->execute(["wrish-wtf-{$runId}-%"]);
                foreach ($wSt->fetchAll(PDO::FETCH_COLUMN) as $wsid) {
                    if (class_exists('\App\Core\ProcessUtils')) {
                        \App\Core\ProcessUtils::killPidFile("{$root}/temp/wrish_pid_{$wsid}.pid");
                    }
                }
                $this->pdo->prepare("UPDATE wrish_runs SET status='cancelled', finished_at=NOW() WHERE session_id LIKE ? AND status IN ('running','paused')")
                    ->execute(["wrish-wtf-{$runId}-%"]);
            }
        } catch (\Throwable $e) {}
    }

    public function cancelRun(int $userId, int $runId): array
    {
        $this->pdo->prepare("UPDATE wtf_runs SET status='cancelled', finished_at=NOW() WHERE id=? AND user_id=?")->execute([$runId, $userId]);
        $this->pdo->prepare("UPDATE wtf_run_steps SET status='failed', error_text='Cancelled by human.', finished_at=NOW() WHERE run_id=? AND status IN ('active','rescuing')")->execute([$runId]);
        $this->cancelChildRuns($runId);
        $this->logEvent($runId, $userId, null, 'run_cancelled', 'Cancelled by human.');
        return $this->getRun($userId, $runId);
    }

    public function addNote(int $userId, int $runId, string $note, ?int $stepId = null): void
    {
        $this->logEvent($runId, $userId, $stepId, 'note', $note);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function getStepOrFail(array $run, int $stepId): array
    {
        foreach ($run['steps'] as $s) {
            if ((int)$s['id'] === $stepId) return $s;
        }
        throw new Exception("Step {$stepId} not found on run {$run['id']}.");
    }

    private function fmtBytes(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 2) . ' MB';
    }

    private function summarizeStepContextInputs(array $step, array $context): array
    {
        $cfg = is_array($step['config'] ?? null) ? $step['config'] : [];
        $keys = [];
        foreach (['source_text_context_key', 'shared_text_context_key', 'initial_message_context_key', 'doc_id_context_key'] as $ck) {
            foreach (explode(',', (string)($cfg[$ck] ?? '')) as $part) {
                $part = trim($part);
                if ($part !== '') $keys[] = $part;
            }
        }
        foreach (['extra_source_keys', 'extra_shared_keys'] as $ek) {
            if (!empty($cfg[$ek]) && is_array($cfg[$ek])) {
                foreach ($cfg[$ek] as $v) {
                    $k = trim(is_array($v) ? (string)($v['key'] ?? '') : (string)$v);
                    if ($k !== '') $keys[] = $k;
                }
            }
        }
        if (($step['handler_key'] ?? '') === 'wrish_run' && empty($cfg['initial_message_context_key']) && empty($cfg['initial_message'])) {
            foreach (['user_prompt', 'prompt', 'initial_message', 'story'] as $ak) {
                if (!empty($context[$ak])) {
                    $keys[] = $ak;
                    break;
                }
            }
        }
        if (!empty($cfg['input_mapping']) && is_array($cfg['input_mapping'])) {
            foreach ($cfg['input_mapping'] as $parentKey) {
                $pk = trim((string)$parentKey);
                if ($pk !== '') $keys[] = $pk;
            }
        }

        $inputs = [];
        foreach (array_values(array_unique($keys)) as $k) {
            $val = $context[$k] ?? null;
            if ($val === null && $k === 'source_text' && isset($context['prompt'])) {
                $val = $context['prompt'];
            } elseif ($val === null && $k === 'prompt' && isset($context['source_text'])) {
                $val = $context['source_text'];
            }
            if ($val === null) continue;
            $s = is_string($val) ? $val : (string)json_encode($val, JSON_UNESCAPED_UNICODE);
            $inputs[] = ['key' => $k, 'bytes' => strlen($s)];
        }
        $totalBytes = strlen((string)json_encode($context, JSON_UNESCAPED_UNICODE));
        return ['inputs' => $inputs, 'total_ctx_bytes' => $totalBytes];
    }

    private function hydrateWorkflow(array $row): array
    {
        $row['category'] = isset($row['category']) ? trim((string)$row['category']) : '';
        $row['steps'] = json_decode($row['steps_json'] ?? '[]', true) ?: [];
        return $row;
    }

    private function logEvent(int $runId, int $userId, ?int $stepId, string $type, string $message = '', array $meta = []): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO wtf_run_events (run_id, user_id, step_id, event_type, message, meta_json, ts)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $runId,
            $userId,
            $stepId,
            $type,
            $message,
            !empty($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            (int)round(microtime(true) * 1000),
        ]);

        $wtfLog = dirname(__DIR__, 2) . '/wtflogs/wtf_engine.log';
        if (!is_dir(dirname($wtfLog))) @mkdir(dirname($wtfLog), 0777, true);
        $stepPart = $stepId ? " Step#{$stepId}" : '';
        @file_put_contents($wtfLog, '[' . date('Y-m-d H:i:s') . "] [WtfRun:{$runId}{$stepPart}] [{$type}] {$message}\n", FILE_APPEND);
    }

    // ── Scheduler-heartbeat entry point ─────────────────────────────────────
    // Called by TaskRunnerScheduler::maybeAdvanceWtfRuns() once per heartbeat
    // tick (currently every 1s). Advances every running+auto_advance run by
    // exactly one step per call, per run — same "one tick, one step" contract
    // as everywhere else in this class. No logging happens here beyond what
    // advance()/executeStep() already do (i.e. only on real state transitions
    // or errors) — an empty pass produces zero log output.
    //
    // Returns the number of runs it attempted to advance, purely so the
    // caller can decide whether it's worth a log line at all (it isn't,
    // by design — see TaskRunnerScheduler).
    public function advanceAllAutoRuns(): int
    {
        $stmt = $this->pdo->query("
            SELECT id, user_id FROM wtf_runs
            WHERE status = 'running' AND auto_advance = 1
            ORDER BY updated_at ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) return 0;

        foreach ($rows as $row) {
            try {
                $this->advance((int)$row['user_id'], (int)$row['id']);
            } catch (Exception $e) {
                // Swallow here — advance() already wrote a step_failed/run
                // status change + wtf_run_events row for anything that broke.
                // The heartbeat loop itself must never die because one run's
                // handler threw; other runs still need their tick.
            }
        }
        return count($rows);
    }
}
    