<?php
/**
 * bash/wrish_bg_runner.php
 * CLI background worker for long-running Wrish AI generation requests.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';

$sessionId = $argv[1] ?? '';
$userId = (int)($argv[2] ?? 0);

if (!$sessionId || !$userId) {
    die("Missing arguments\n");
}

// Ensure temp directory exists for logging
$logFile = PROJECT_ROOT . '/wtflogs/wrish_bg.log';
if (!is_dir(dirname($logFile))) {
    mkdir(dirname($logFile), 0777, true);
}

$pidFile = PROJECT_ROOT . "/temp/wrish_pid_{$sessionId}.pid";
file_put_contents($pidFile, getmypid());

function bg_log($msg) {
    global $logFile, $sessionId;
    $time = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$time] [WrishSession:$sessionId] $msg\n", FILE_APPEND);
}

bg_log("--- Starting Wrish background job for user $userId ---");

// Extended execution threshold since it may loop auto-advance steps
set_time_limit(3600);
ini_set('memory_limit', '1024M');

global $spw;
$pdo = $spw->getPDO();

$reqFile = PROJECT_ROOT . "/temp/wrish_req_{$sessionId}.json";
if (!file_exists($reqFile)) {
    bg_log("Request file not found at: $reqFile - aborting.");
    @unlink($pidFile);
    try {
        $pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);
    } catch (\Throwable $ex) {}
    exit(1);
}

$reqData = json_decode(file_get_contents($reqFile), true);
$userInput = $reqData['message'] ?? null;
$settings = $reqData['settings'] ?? [];
$runId = isset($reqData['run_id']) ? (int)$reqData['run_id'] : null;
$wtfRunId = isset($reqData['wtf_run_id']) ? (int)$reqData['wtf_run_id'] : null;
$wtfStepId = isset($reqData['wtf_step_id']) ? (int)$reqData['wtf_step_id'] : null;

$telPushed = false;
if (is_file(dirname(__DIR__) . '/src/Service/PolliTelemetry.php')) {
    require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
    \App\Service\PolliTelemetry::pushContext([
        'user_id' => $userId,
        'wtf_run_id' => $wtfRunId,
        'wtf_step_id' => $wtfStepId,
        'module_key' => 'wrish',
        'module_run_id' => $sessionId,
    ]);
    $telPushed = true;
}

try {
    $engine = new \App\Service\WrishEngine();
    
    $maxAutoLoops = 200; // Safety circuit breaker
    $loops = 0;
    
    do {
        // Safe-check the lock before every step execution to allow UI cancellation
        $stmt = $pdo->prepare("SELECT is_generating FROM wrish_chat_sessions WHERE session_id = ? AND user_id = ?");
        $stmt->execute([$sessionId, $userId]);
        if (!$stmt->fetchColumn()) {
            bg_log("Generating lock cleared (likely stopped by user). Halting loop.");
            break;
        }
        if ($runId) {
            $rSt = $pdo->prepare("SELECT status FROM wrish_runs WHERE id = ? AND user_id = ?");
            $rSt->execute([$runId, $userId]);
            $rStatus = $rSt->fetchColumn();
            if ($rStatus && $rStatus !== 'running') {
                bg_log("Wrish run #{$runId} status is '{$rStatus}'. Halting loop.");
                break;
            }
        }

        bg_log("Delegating execution to WrishEngine::runStep (Loop: " . ($loops + 1) . ")...");
        try {
            $result = $engine->runStep($userId, $sessionId, $userInput, $settings, $runId);
        } catch (\Throwable $stepEx) {
            $rescued = false;
            if (empty($GLOBALS['spw_in_superfish']) && class_exists('\App\Service\SuperfishEngine')) {
                $sf = new \App\Service\SuperfishEngine();
                if ($sf->shouldTrigger($userId, 'wrish', 'on_failure')) {
                    bg_log("Wrish step failed ({$stepEx->getMessage()}) -> Triggering Superfish 🐳 rescue...");
                    $inc = $sf->rescueOrQaSync($userId, 'wrish', $sessionId, "Wrish Session {$sessionId}", 'on_failure', $stepEx->getMessage(), [
                        'session_id' => $sessionId,
                        'loop' => $loops,
                    ]);
                    if ($inc && in_array($inc['status'], ['rescued', 'qa_fixed'], true)) {
                        bg_log("Superfish 🐳 successfully rescued Wrish step! Continuing auto-advance...");
                        $rescued = true;
                    }
                }
            }
            if (!$rescued) {
                throw $stepEx;
            }
            $result = ['turn_type' => 'step_completed'];
        }
        
        $turnType = $result['turn_type'] ?? 'unknown';
        bg_log("Wrish step executed successfully. Turn type: $turnType");
        
        if ($turnType === 'done') {
            bg_log("Plan is fully complete. Halting loop.");
            break;
        }
        
        // After the first manual input is executed, subsequent auto-advance steps 
        // rely purely on the engine's deterministic logic without extra user input.
        $userInput = null;
        
        $loops++;
        
    } while (!empty($settings['autoAdvance']) && $loops < $maxAutoLoops);
    
    if ($loops >= $maxAutoLoops) {
        bg_log("Safety circuit breaker hit: auto-advanced $maxAutoLoops times. Stopping.");
    }

} catch (\Throwable $e) {
    bg_log("WrishEngine Exception: " . $e->getMessage());
    if (!empty($runId)) {
        try {
            $pdo->prepare("UPDATE wrish_runs SET status = 'failed', last_error = ?, finished_at = NOW() WHERE id = ? AND user_id = ? AND status = 'running'")
                ->execute([$e->getMessage(), $runId, $userId]);
        } catch (\Throwable $ex2) {}
    }
} finally {
    if (!empty($telPushed)) {
        \App\Service\PolliTelemetry::popContext();
    }
    // ALWAYS clean up the temp file and reset the generating flag
    @unlink($reqFile);
    @unlink($pidFile);
    try {
        bg_log("Clearing generating lock for session.");
        $stmt = $pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?");
        $stmt->execute([$sessionId, $userId]);
    } catch (\Throwable $ex) {
        bg_log("Failed to clear generating lock: " . $ex->getMessage());
    }
}
