<?php
/**
 * bash/superfish_bg_runner.php
 * Detached CLI worker executed by PyAPI /aiprovider/superfish_bg.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/SuperfishEngine.php';

$incidentId = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);

if ($incidentId <= 0 || $userId <= 0) {
    die("Usage: php superfish_bg_runner.php <incident_id> <user_id>\n");
}

set_time_limit(3600);
ini_set('memory_limit', '1024M');

$logFile = PROJECT_ROOT . '/wtflogs/superfish_bg.log';
if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);

function sf_log(string $msg): void {
    global $logFile, $incidentId;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] [SuperfishIncident:$incidentId] $msg\n", FILE_APPEND);
}

sf_log("Worker started (pid=" . getmypid() . ")");

global $spw;
$pdo = $spw->getPDO();

try {
    $engine = new \App\Service\SuperfishEngine();
    $engine->executeIncident($userId, $incidentId);
    sf_log("Worker finished cleanly.");
} catch (\Throwable $e) {
    sf_log("Worker exception: " . $e->getMessage());
    try {
        $pdo->prepare("UPDATE superfish_incidents SET status='failed', resolution_summary=?, is_generating=0, finished_at=NOW() WHERE id=?")
            ->execute([$e->getMessage(), $incidentId]);
    } catch (\Throwable $ex) {}
}
