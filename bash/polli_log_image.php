<?php
// bash/polli_log_image.php
// CLI helper called by bash/genworker_queue.sh to record Pollinations image
// generation telemetry (headers, timing, status, map_run_id, wtf_run_id/step_id).

if (php_sapi_name() !== 'cli') {
    exit(1);
}

require_once dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';

$opts = getopt('', [
    'map_run_id:',
    'queue_id:',
    'entity_type:',
    'entity_id:',
    'style_id::',
    'model::',
    'endpoint::',
    'http_code::',
    'status::',
    'error::',
    'start_ms::',
    'end_ms::',
    'bytes::',
    'header_file::',
]);

$mapRunId = (int)($opts['map_run_id'] ?? 0);
$queueId = (int)($opts['queue_id'] ?? 0);
$entityType = (string)($opts['entity_type'] ?? 'sketches');
$entityId = (int)($opts['entity_id'] ?? 0);
$styleId = (int)($opts['style_id'] ?? 0);
$model = trim((string)($opts['model'] ?? 'flux'));
$endpoint = trim((string)($opts['endpoint'] ?? 'https://gen.pollinations.ai/image'));
$httpCode = isset($opts['http_code']) && is_numeric($opts['http_code']) ? (int)$opts['http_code'] : null;
$status = (($opts['status'] ?? 'ok') === 'ok') ? 'ok' : 'error';
$errorText = isset($opts['error']) && trim((string)$opts['error']) !== '' ? trim((string)$opts['error']) : null;
$startMs = (int)($opts['start_ms'] ?? round(microtime(true) * 1000));
$endMs = (int)($opts['end_ms'] ?? round(microtime(true) * 1000));
$respBytes = (int)($opts['bytes'] ?? 0);
$hdrFile = (string)($opts['header_file'] ?? '');

$headers = [];
if ($hdrFile !== '' && is_file($hdrFile)) {
    $lines = @file($hdrFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
            $k = strtolower(trim($parts[0]));
            $v = trim($parts[1]);
            if ($k !== '') $headers[$k] = $v;
        }
    }
    @unlink($hdrFile);
}

$provider = stripos($endpoint, 'pollinations.ai') !== false ? 'Pollinations' : 'ImageAPI';

global $spw;
$pdo = $spw->getPDO();
$wtfRunId = null;
$wtfStepId = null;

if ($mapRunId > 0) {
    try {
        $st = $pdo->prepare("SELECT note FROM map_runs WHERE id = ? LIMIT 1");
        $st->execute([$mapRunId]);
        $note = (string)($st->fetchColumn() ?: '');
        if (preg_match('/WTF Run #(\d+)/', $note, $mRun)) {
            $wtfRunId = (int)$mRun[1];
        }
        if (preg_match('/\[wtf_step:(\d+)\]/', $note, $mStep)) {
            $wtfStepId = (int)$mStep[1];
        }
        if ($wtfStepId && !$wtfRunId) {
            $sSt = $pdo->prepare("SELECT run_id FROM wtf_run_steps WHERE id = ?");
            $sSt->execute([$wtfStepId]);
            $wtfRunId = (int)($sSt->fetchColumn() ?: 0) ?: null;
        }
    } catch (\Throwable $e) {}
}

try {
$telemetry = \App\Service\PolliTelemetry::getInstance();
$telemetry->recordRequest([
    'wtf_run_id' => $wtfRunId,
    'wtf_step_id' => $wtfStepId,
    'module_key' => 'frame_batch',
    'module_run_id' => (string)$mapRunId,
    'sub_ref' => "q:{$queueId}|{$entityType}:{$entityId}|s:{$styleId}",
    'provider' => $provider,
    'media_type' => 'image',
    'endpoint' => $endpoint,
    'requested_model' => $model,
    'resolved_model' => $headers['x-model'] ?? null,
    'http_code' => $httpCode,
    'status' => $status,
    'error_text' => $errorText,
    'req_bytes' => strlen($endpoint),
    'resp_bytes' => $respBytes,
    'headers' => $headers,
    'started_at_ms' => $startMs,
    'finished_at_ms' => $endMs,
]);
} catch (\Throwable $e) {
    // Non-fatal: never block image worker
}