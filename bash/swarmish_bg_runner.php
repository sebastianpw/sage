<?php
/**
 * bash/swarmish_bg_runner.php
 * CLI Coordinator & Parallel Item Worker for Swarmish.
 *   Coordinator mode: php bash/swarmish_bg_runner.php <run_id> <user_id>
 *   Item worker mode: php bash/swarmish_bg_runner.php <run_id> <user_id> <item_id>
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/SplashEngine.php';
require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/StepHandlerInterface.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/ManualHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/NoopDelayHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SchedulerTaskHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/WrishRunHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SqlishRunHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SplashRunHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SubWorkflowHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/ContinuityIngestHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SwarmishRunHandler.php';
require_once dirname(__DIR__) . '/src/Service/AgentishEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/AgentishRunHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/HandlerRegistry.php';
require_once dirname(__DIR__) . '/src/Wtf/WorkflowExecutor.php';

$runId = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);
$itemId = isset($argv[3]) ? (int)$argv[3] : 0;

if ($runId <= 0 || $userId <= 0) {
    die("Usage: php swarmish_bg_runner.php <run_id> <user_id> [item_id]\n");
}

set_time_limit(3600);
ini_set('memory_limit', '1024M');

$logFile = PROJECT_ROOT . '/wtflogs/swarmish_bg.log';
if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);

function sw_log(string $msg): void {
    global $logFile, $runId, $itemId;
    $tag = $itemId > 0 ? "Run:$runId:Item:$itemId" : "Run:$runId";
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] [$tag] $msg\n", FILE_APPEND);
}

global $spw;
$pdo = $spw->getPDO();
$engine = new \App\Service\SwarmishEngine();

// ── SINGLE-ITEM WORKER MODE ──────────────────────────────────────────────────
if ($itemId > 0) {
    sw_log("Item worker started (pid=" . getmypid() . ")");
    try {
        $engine->executeSingleItem($userId, $runId, $itemId);
        sw_log("Item worker finished.");
    } catch (\Throwable $e) {
        sw_log("Item worker error: " . $e->getMessage());
        $pdo->prepare("UPDATE swarmish_run_items SET status='failed', error_text=?, worker_pid=NULL, finished_at=NOW() WHERE id=?")
            ->execute([$e->getMessage(), $itemId]);
    }
    exit(0);
}

// ── COORDINATOR MODE ─────────────────────────────────────────────────────────
sw_log("Coordinator started (pid=" . getmypid() . ")");
$pidFile = PROJECT_ROOT . "/temp/swarmish_pid_{$runId}.pid";
@file_put_contents($pidFile, getmypid());

try {
    $run = $engine->getRun($userId, $runId);
    if (!$run) throw new Exception("Swarmish Run #{$runId} not found.");
    $tpl = $engine->getTemplate($userId, (int)$run['template_id']);
    if (!$tpl) throw new Exception("Swarmish Template #{$run['template_id']} not found.");

    // Phase 1: Split
    if ($run['phase'] === 'splitting') {
        sw_log("Executing Phase 1 (Split: {$tpl['split_mode']})...");
        $engine->executeSplit($userId, $runId);
    }

    // Phase 2: Parallel Fan-Out Dispatch & Watch Loop
    $maxConcurrency = max(1, min(6, (int)($tpl['max_concurrency'] ?? 2)));
    sw_log("Entering Phase 2 (Fan-Out, max_concurrency={$maxConcurrency})...");

    while ($engine->isRunActive($runId)) {
        // Detect dead item worker PIDs so crashed items fail cleanly instead of hanging
        $runningStmt = $pdo->prepare("SELECT id, worker_pid, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS age_sec FROM swarmish_run_items WHERE run_id = ? AND status = 'running'");
        $runningStmt->execute([$runId]);
        foreach ($runningStmt->fetchAll(PDO::FETCH_ASSOC) as $ri) {
            $wpid = (int)($ri['worker_pid'] ?? 0);
            $age = (int)($ri['age_sec'] ?? 0);
            if ($wpid > 0 && $age > 3 && !file_exists("/proc/{$wpid}")) {
                $pdo->prepare("UPDATE swarmish_run_items SET status='failed', error_text='Worker process exited unexpectedly.', worker_pid=NULL, finished_at=NOW() WHERE id=? AND status='running'")
                    ->execute([(int)$ri['id']]);
                sw_log("Detected dead worker pid={$wpid} for item #{$ri['id']}");
            }
        }

        $counts = $engine->refreshRunCounters($runId);
        $activeSlots = $counts['run_cnt'];

        // Spawn pending items up to max_concurrency
        while ($activeSlots < $maxConcurrency && $counts['pend_cnt'] > 0) {
            $nextStmt = $pdo->prepare("SELECT id FROM swarmish_run_items WHERE run_id = ? AND status = 'pending' ORDER BY item_index ASC LIMIT 1");
            $nextStmt->execute([$runId]);
            $nextItemId = (int)$nextStmt->fetchColumn();
            if ($nextItemId <= 0) break;

            // Claim row before spawning child process so next tick cannot double-dispatch
            $pdo->prepare("UPDATE swarmish_run_items SET status='running', started_at=NOW() WHERE id=? AND status='pending'")
                ->execute([$nextItemId]);

            $engine->dispatchCoordinator($runId, $userId, $nextItemId);
            sw_log("Dispatched item #{$nextItemId}");
            $activeSlots++;
            $counts['pend_cnt']--;
        }

        // Re-check terminal completion of all items
        $counts = $engine->refreshRunCounters($runId);
        if ($counts['pend_cnt'] === 0 && $counts['run_cnt'] === 0) {
            if ($counts['fail_cnt'] > 0) {
                $msg = "{$counts['fail_cnt']} item(s) failed. Fix or retry failed items without re-running completed ones.";
                $pdo->prepare("UPDATE swarmish_runs SET status='failed', phase='failed', last_error=?, is_generating=0, finished_at=NOW() WHERE id=?")
                    ->execute([$msg, $runId]);
                sw_log("Paused/failed with {$counts['fail_cnt']} failed item(s).");
                break;
            }

            // Phase 3: Merge
            sw_log("All {$counts['total']} items done. Executing Phase 3 (Merge: {$tpl['merge_mode']})...");
            $pdo->prepare("UPDATE swarmish_runs SET phase='merging' WHERE id=?")->execute([$runId]);
            $engine->executeMerge($userId, $runId);
            sw_log("Run #{$runId} completed cleanly.");
            break;
        }

        sleep(1);
    }
} catch (\Throwable $e) {
    sw_log("Coordinator exception: " . $e->getMessage());
    try {
        $pdo->prepare("UPDATE swarmish_runs SET status='failed', phase='failed', last_error=?, is_generating=0, finished_at=NOW() WHERE id=?")
            ->execute([$e->getMessage(), $runId]);
    } catch (\Throwable $ex) {}
} finally {
    @unlink($pidFile);
}
