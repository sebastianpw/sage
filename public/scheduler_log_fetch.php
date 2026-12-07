<?php
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php'; // same folder

$rootDir    = dirname(__DIR__);
$logsDir    = $rootDir . '/logs';
$wtfLogsDir = $rootDir . '/wtflogs';
$rawFile    = trim((string)($_GET['file'] ?? ''));
$logfile    = '';

if (str_starts_with($rawFile, 'wtflogs/')) {
    $logfile = $wtfLogsDir . '/' . basename(substr($rawFile, 8));
} elseif (str_starts_with($rawFile, 'logs/')) {
    $logfile = $logsDir . '/' . basename(substr($rawFile, 5));
} else {
    $bn = basename($rawFile);
    if ($bn !== '' && is_file($logsDir . '/' . $bn)) {
        $logfile = $logsDir . '/' . $bn;
    } elseif ($bn !== '' && is_file($wtfLogsDir . '/' . $bn)) {
        $logfile = $wtfLogsDir . '/' . $bn;
    }
}

// ✅ Verify the log file is a *regular file* (not dir or missing)
if (!is_file($logfile)) {
    echo "[Info] No valid log file found yet.";
    exit;
}

// ✅ Efficiently read last N lines, safely
function tailFile($filepath, $lines = 50) {
    $f = @fopen($filepath, "r");
    if (!$f) {
        return ["[Error] Cannot open log file: " . htmlspecialchars(basename($filepath))];
    }

    $buffer = '';
    $chunkSize = 4096;

    if (fseek($f, 0, SEEK_END) === -1) {
        fclose($f);
        return ["[Error] Unable to seek in file."];
    }

    $pos = ftell($f);
    $lineCount = 0;
    $linesInBuffer = [];

    while ($pos > 0 && $lineCount < $lines) {
        $read = min($chunkSize, $pos);
        $pos -= $read;

        if (fseek($f, $pos) === -1) break;
        $chunk = @fread($f, $read);
        if ($chunk === false) break;

        $buffer = $chunk . $buffer;
        $linesInBuffer = explode("\n", $buffer);
        $lineCount = count($linesInBuffer) - 1;
    }

    fclose($f);

    // ✅ Trim trailing empty line if exists
    $result = array_filter(array_slice($linesInBuffer, -$lines), fn($l) => trim($l) !== '');
    return $result ?: ["[Info] Log file is empty."];
}

$lines = tailFile($logfile, 150);
echo implode("\n", $lines);
