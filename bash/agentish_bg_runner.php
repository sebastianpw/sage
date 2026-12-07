<?php
/**
 * bash/agentish_bg_runner.php
 * Detached CLI background worker for Bounded Agent Step runs (Agentish).
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/AgentishEngine.php';

$runId = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);

if ($runId <= 0 || $userId <= 0) {
    die("Usage: php agentish_bg_runner.php <run_id> <user_id>\n");
}

set_time_limit(3600);
ini_set('memory_limit', '1024M');

$logFile = PROJECT_ROOT . '/wtflogs/agentish_bg.log';
if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);

function ag_log(string $msg): void {
    global $logFile, $runId;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] [AgentishRun:$runId] $msg\n", FILE_APPEND);
}

ag_log("Worker started (pid=" . getmypid() . ")");

global $spw;
$pdo = $spw->getPDO();

try {
    $engine = new \App\Service\AgentishEngine();
    $engine->executeRun($userId, $runId);
    ag_log("Worker finished cleanly.");
} catch (\Throwable $e) {
    ag_log("Worker exception: " . $e->getMessage());
    try {
        $pdo->prepare("UPDATE agentish_runs SET status='failed', last_error=?, is_generating=0, finished_at=NOW() WHERE id=?")
            ->execute([$e->getMessage(), $runId]);
    } catch (\Throwable $ex) {}
}
