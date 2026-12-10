<?php
/**
 * bash/studio_tts_bg_runner.php
 * Async background worker for Pollinations TTS MP3 generation via AIProvider
 * + temp cache GC + fatal shutdown safety guard.
 * Usage: php bash/studio_tts_bg_runner.php <job_key> <user_id>
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

$jobKey = preg_replace('/[^a-f0-9]/', '', (string)($argv[1] ?? ''));
$userId = (int)($argv[2] ?? 0);

if ($jobKey === '' || $userId <= 0) {
    die("Missing or invalid arguments.\n");
}

$rootDir = dirname(__DIR__);
$ttsDir = $rootDir . '/temp/studio_tts';
if (!is_dir($ttsDir)) {
    @mkdir($ttsDir, 0775, true);
}
$jobFile = $ttsDir . "/job_{$jobKey}.json";
$logFile = $rootDir . '/temp/studio_tts.log';

function tts_log(string $msg): void {
    global $logFile, $jobKey;
    @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . "] [TTS:{$jobKey}] {$msg}\n", FILE_APPEND);
}

$writeJob = static function (array $data) use ($jobFile): void {
    $tmp = $jobFile . '.tmp_' . getmypid();
    @file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE));
    @rename($tmp, $jobFile);
};

$completedCleanly = false;
register_shutdown_function(static function () use (&$completedCleanly, $jobFile, $writeJob): void {
    if ($completedCleanly || !is_file($jobFile)) return;
    $err = error_get_last();
    $cur = json_decode((string)@file_get_contents($jobFile), true);
    if (!is_array($cur) || ($cur['status'] ?? '') !== 'running') return;
    $msg = $err ? ('PHP Fatal: ' . ($err['message'] ?? 'unknown') . ' at ' . ($err['file'] ?? '') . ':' . ($err['line'] ?? 0)) : 'TTS worker exited unexpectedly before completion.';
    tts_log("SHUTDOWN GUARD: {$msg}");
    $cur['status'] = 'failed';
    $cur['error'] = $msg;
    $cur['finished_at'] = time();
    $writeJob($cur);
});

tts_log("Starting TTS runner for user {$userId}");

require $rootDir . '/public/bootstrap.php';
require_once $rootDir . '/src/Service/StudioHelperService.php';

if (!is_file($jobFile)) {
    tts_log("Job file missing: {$jobFile}");
    $completedCleanly = true;
    exit(1);
}

$job = json_decode((string)@file_get_contents($jobFile), true);
if (!is_array($job)) {
    tts_log("Invalid job JSON");
    $completedCleanly = true;
    exit(1);
}

try {
    $svc = new \App\Service\StudioHelperService();
    $lang  = (string)($job['lang'] ?? 'en');
    $model = (string)($job['model'] ?? 'auto');
    $voice = (string)($job['voice'] ?? 'auto');
    tts_log("Calling AIProvider::generateSpeech lang={$lang}, model={$model}, voice={$voice}");

    $chatSessId = trim((string)($job['chat_session_id'] ?? '')) ?: null;
    $res = $svc->generateTtsAudio(
        (string)($job['text'] ?? ''),
        $voice,
        $model,
        $userId,
        $lang,
        $chatSessId
    );
    $job['status'] = 'done';
    $job['cache_key'] = $res['cache_key'];
    $job['bytes'] = $res['bytes'];
    $job['model'] = $res['model'] ?? $model;
    $job['voice'] = $res['voice'] ?? $voice;
    $job['finished_at'] = time();
    $writeJob($job);
    $completedCleanly = true;
    tts_log("Completed cleanly ({$res['bytes']} bytes, cached=" . (!empty($res['cached']) ? '1' : '0') . ")");
} catch (\Throwable $e) {
    tts_log("ERROR: " . $e->getMessage());
    $job['status'] = 'failed';
    $job['error'] = $e->getMessage();
    $job['finished_at'] = time();
    $writeJob($job);
    $completedCleanly = true;
}