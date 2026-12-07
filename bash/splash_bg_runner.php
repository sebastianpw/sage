<?php
/**
 * bash/splash_bg_runner.php
 * CLI background worker for long-running Splash Writers' Room pipelines.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/SplashEngine.php';
require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';

$runId = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);

if (!$runId || !$userId) {
    die("Missing arguments\n");
}

// Ensure temp directory exists for logging
$logFile = PROJECT_ROOT . '/wtflogs/splash_bg.log';
if (!is_dir(dirname($logFile))) {
    mkdir(dirname($logFile), 0777, true);
}
$pidFile = PROJECT_ROOT . "/temp/splash_pid_{$runId}.pid";
@file_put_contents($pidFile, getmypid());

function bg_log($msg) {
    global $logFile, $runId;
    $time = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$time] [SplashRun:$runId] $msg\n", FILE_APPEND);
}

bg_log("--- Starting Splash background job for user $userId ---");

// Extended execution threshold for looping long chains
set_time_limit(3600);
ini_set('memory_limit', '1024M');

global $spw;
$pdo = $spw->getPDO();

try {
    $engine = new \App\Service\SplashEngine();
    
    $maxAutoLoops = 100; // Safety circuit breaker
    $loops = 0;
    
    do {
        // Safe-check the lock before every role execution to allow UI cancellation
        $stmt = $pdo->prepare("SELECT status, is_generating, auto_advance FROM splash_runs WHERE id = ? AND user_id = ?");
        $stmt->execute([$runId, $userId]);
        $runState = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$runState || !$runState['is_generating'] || $runState['status'] === 'cancelled') {
            bg_log("Generating lock cleared (likely stopped by user). Halting pipeline.");
            break;
        }

        bg_log("Executing next Splash role (Loop: " . ($loops + 1) . ")...");
        try { (new \App\Service\SwarmishEngine())->syncSplashProgressToItem($runId); } catch (\Throwable $syncEx) {}
        $run = $engine->runNextRole($userId, $runId);
        try { (new \App\Service\SwarmishEngine())->syncSplashProgressToItem($runId); } catch (\Throwable $syncEx) { bg_log("Swarmish sync error: " . $syncEx->getMessage()); }
        
        if ($run['status'] !== 'running') {
            bg_log("Splash run has finished (Status: {$run['status']}). Halting pipeline.");
            break;
        }
        
        if (empty($runState['auto_advance'])) {
            bg_log("Auto-advance disabled for this run. Halting after 1 role.");
            break; 
        }
        
        $loops++;
        
    } while ($loops < $maxAutoLoops);
    
    if ($loops >= $maxAutoLoops) {
        bg_log("Safety circuit breaker hit: auto-advanced $maxAutoLoops times. Stopping.");
    }

} catch (\Throwable $e) {
    bg_log("SplashEngine Exception: " . $e->getMessage());
} finally {
    @unlink($pidFile);
    try {
        bg_log("Clearing generating lock for session.");
        $stmt = $pdo->prepare("UPDATE splash_runs SET is_generating = 0 WHERE id = ? AND user_id = ?");
        $stmt->execute([$runId, $userId]);
    } catch (\Throwable $ex) {
        bg_log("Failed to clear generating lock: " . $ex->getMessage());
    }
    try {
        $swSync = new \App\Service\SwarmishEngine();
        $swSync->syncSplashProgressToItem($runId);
        $swSync->syncSplashStatusToWtf($runId, "Splash Run #{$runId} finished background execution.");
    } catch (\Throwable $syncEx) {
        bg_log("Final Swarmish/WTF sync error: " . $syncEx->getMessage());
    }
}