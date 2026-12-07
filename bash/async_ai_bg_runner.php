<?php
/**
 * bash/async_ai_bg_runner.php
 * Detached CLI background worker for general async AI jobs (e.g., continuity_repair).
 * Uses AIProvider retry/fallback + [[SAGE_MORE]] chunked continuation + PolliTelemetry.
 * Usage: php bash/async_ai_bg_runner.php <job_id> <user_id>
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/ContinuityJsonRepairService.php';

$jobId  = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);

if ($jobId <= 0 || $userId <= 0) {
    die("Usage: php async_ai_bg_runner.php <job_id> <user_id>\n");
}

set_time_limit(3600);
ini_set('memory_limit', '1024M');

$logFile = PROJECT_ROOT . '/wtflogs/async_ai_bg.log';
if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);
$pidFile = PROJECT_ROOT . "/temp/async_ai_pid_{$jobId}.pid";
if (!is_dir(dirname($pidFile))) @mkdir(dirname($pidFile), 0777, true);
@file_put_contents($pidFile, getmypid());

function aai_log(string $msg): void {
    global $logFile, $jobId;
    @file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] [AsyncJob:{$jobId}] {$msg}\n", FILE_APPEND);
}

function aai_pdo(\App\Core\SpwBase $spw, PDO $pdo): PDO {
    try {
        $pdo->query("SELECT 1");
        return $pdo;
    } catch (\Throwable $e) {
        aai_log("Reconnecting PDO...");
        return $spw->getPDOForDatabase($spw->getDbName());
    }
}

global $spw;
$pdo = $spw->getPDO();
aai_log("Worker started (pid=" . getmypid() . ")");

$telPushed = false;
try {
    $st = $pdo->prepare("SELECT * FROM async_ai_jobs WHERE id = ? AND user_id = ? LIMIT 1");
    $st->execute([$jobId, $userId]);
    $job = $st->fetch(PDO::FETCH_ASSOC);

    if (!$job) {
        throw new \RuntimeException("Async AI job #{$jobId} not found for user {$userId}.");
    }
    if ($job['status'] === 'cancelled') {
        aai_log("Job already cancelled; exiting.");
        exit(0);
    }

    $jobType = (string)$job['job_type'];
    $pdo->prepare("UPDATE async_ai_jobs SET status = 'running', pid = ?, progress_msg = 'Starting AI repair worker...' WHERE id = ?")
        ->execute([getmypid(), $jobId]);

    if (is_file(dirname(__DIR__) . '/src/Service/PolliTelemetry.php')) {
        require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
        \App\Service\PolliTelemetry::pushContext([
            'user_id' => $userId,
            'module_key' => 'async_ai',
            'module_run_id' => (string)$jobId,
            'sub_ref' => $jobType,
        ]);
        $telPushed = true;
    }

    if ($jobType !== 'continuity_repair') {
        throw new \RuntimeException("Unsupported async_ai_jobs job_type '{$jobType}'.");
    }

    $payloadData = json_decode((string)($job['input_payload'] ?? '{}'), true);
    $rawText = (string)($payloadData['raw_payload'] ?? '');
    if ($rawText === '') {
        throw new \RuntimeException("Missing raw_payload in job #{$jobId}.");
    }

    $primaryModel = trim((string)($job['model'] ?? '')) ?: \App\Core\AIProvider::DEFAULT_MODEL;
    $fallbackModel = trim((string)($job['fallback_model'] ?? ''));

    $sysPrompt = "You are a strict JSON syntax repair & schema consolidation tool for Comic Book Continuity JSON.\n"
        . "Your ONLY job is to repair syntax errors (missing opening/closing braces, unescaped quotes, missing commas, raw newlines, trailing commas) and ensure the output matches this exact schema:\n"
        . "{\"continuity_tags_new\": {\"TAG_STRING\": \"description\", \"TAG_WITH_REF\": {\"description\": \"...\", \"img2img_frame_id\": 123}}, \"sketches\": [{\"name\": \"...\", \"description\": \"...\", \"overrides\": {\"TAG\": \"...\"}}]}\n\n"
        . "STRICT RULES:\n"
        . "1. PRESERVE ALL CONTENT VERBATIM: Do NOT invent new scenes, do NOT shorten, summarize, omit, or rewrite any character tag, scene name, or description prose.\n"
        . "2. Inside description strings, escape any double quotes properly as \\\" or use single quotes '...' so JSON is 100% valid.\n"
        . "3. PRESERVE img2img_frame_id IF PRESENT: Keep {\"description\": \"...\", \"img2img_frame_id\": 123} objects in continuity_tags_new (and any img2img_frame_id on sketch objects) verbatim. Keep plain string tags as plain strings. Never invent new img2img_frame_id values if none were provided.\n"
        . "4. Output ONLY raw valid JSON (no markdown fences, no comments, no explanations).\n"
        . "5. CHUNKED DELIVERY ([[SAGE_MORE]]): Upstream gateways enforce a ~4.5-minute timeout per response. If the repaired JSON exceeds ~12-16 KB (~2,000 words), pause cleanly at a newline between JSON lines/entries and place [[SAGE_MORE]] on its own final line; you will immediately be asked to continue seamlessly. When finished, do NOT include [[SAGE_MORE]].";

    $ai = $spw->getAIProvider();
    $maxChunks = 6;
    $maxRetries = 3;

    $runRepair = function (string $useModel, string $phaseLabel) use ($ai, $sysPrompt, $rawText, $maxChunks, $maxRetries, $spw, &$pdo, $jobId): string {
        $conv = [
            ['role' => 'system', 'content' => $sysPrompt],
            ['role' => 'user', 'content' => "Fix only the JSON syntax/structure of the following Continuity JSON and return valid raw JSON:\n\n" . $rawText],
        ];
        $modelCap = \App\Core\AIProvider::getPollinationsMaxTokensForModel($useModel);
        $opts = [
            'temperature' => 0.0,
            'max_tokens' => min(65536, $modelCap),
            'timeout' => 310,
        ];

        $chunks = [];
        for ($chunkIdx = 1; $chunkIdx <= $maxChunks; $chunkIdx++) {
            $pdo = aai_pdo($spw, $pdo);
            $curSt = $pdo->prepare("SELECT status FROM async_ai_jobs WHERE id = ?");
            $curSt->execute([$jobId]);
            if ($curSt->fetchColumn() === 'cancelled') {
                throw new \RuntimeException('Cancelled by user.');
            }

            $pdo->prepare("UPDATE async_ai_jobs SET progress_msg = ? WHERE id = ?")
                ->execute(["AI repairing JSON ({$phaseLabel}: {$useModel}, chunk {$chunkIdx}/{$maxChunks})...", $jobId]);
            aai_log("{$phaseLabel} chunk {$chunkIdx}/{$maxChunks} starting (model={$useModel})...");

            $rawChunk = '';
            $lastEx = null;
            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $rawChunk = $ai->sendMessage($useModel, $conv, $opts);
                    $lastEx = null;
                    break;
                } catch (\Throwable $e) {
                    $lastEx = $e;
                    $errStr = $e->getMessage();
                    $isFilter = \App\Core\AIProvider::isContentFilterError($errStr);
                    $isTransient = \App\Core\AIProvider::isTransientError($errStr);
                    aai_log("{$phaseLabel} attempt {$attempt}/{$maxRetries} error: " . mb_substr($errStr, 0, 220));
                    if ((!$isTransient && !$isFilter) || $attempt >= $maxRetries) {
                        throw $e;
                    }
                    sleep($isFilter ? 2 : ($attempt * 4));
                }
            }
            if ($lastEx !== null) throw $lastEx;

            $trimmed = trim((string)$rawChunk);
            $hasMore = (bool)preg_match('/\[\[(?:SAGE_MORE|WRISH_MORE|SPLASH_MORE)\]\][\s\*_`~]*$/i', $trimmed);
            $clean = trim((string)preg_replace('/[\*_`~]*\[\[(?:SAGE_MORE|SAGE_DONE|WRISH_MORE|SPLASH_MORE)\]\][\*_`~]*/i', '', $trimmed));
            aai_log("Chunk {$chunkIdx} received (" . strlen($clean) . " B)" . ($hasMore ? " -> [[SAGE_MORE]]" : " -> complete"));

            if ($clean !== '') {
                $chunks[] = $clean;
            }
            if (!$hasMore || $chunkIdx >= $maxChunks) {
                break;
            }
            $conv[] = ['role' => 'assistant', 'content' => $clean];
            $conv[] = ['role' => 'user', 'content' => 'Continue seamlessly from the exact character where you left off. Do not repeat anything already output. End with [[SAGE_MORE]] on its own line only if more remains; otherwise finish cleanly.'];
        }

        return implode("\n", $chunks);
    };

    $repairedRaw = '';
    try {
        $repairedRaw = $runRepair($primaryModel, 'Primary');
    } catch (\Throwable $primaryEx) {
        if ($fallbackModel !== '' && strcasecmp($fallbackModel, $primaryModel) !== 0 && !str_contains($primaryEx->getMessage(), 'Cancelled')) {
            aai_log("Primary model '{$primaryModel}' failed ({$primaryEx->getMessage()}); switching to fallback '{$fallbackModel}'...");
            $repairedRaw = $runRepair($fallbackModel, 'Fallback');
        } else {
            throw $primaryEx;
        }
    }

    $pdo = aai_pdo($spw, $pdo);
    $pdo->prepare("UPDATE async_ai_jobs SET progress_msg = 'Validating repaired JSON...' WHERE id = ?")->execute([$jobId]);

    $validated = \App\Service\ContinuityJsonRepairService::tryParseAndNormalize($repairedRaw);
    if (!$validated['ok']) {
        aai_log("Validation failed (" . ($validated['error'] ?? 'unknown') . ") raw_len=" . strlen($repairedRaw) . " head=" . mb_substr($repairedRaw, 0, 220) . " | tail=" . mb_substr($repairedRaw, -220));
        throw new \RuntimeException('AI repair could not produce valid Continuity JSON: ' . ($validated['error'] ?? 'unknown error'));
    }

    $resultEnvelope = [
        'ok' => true,
        'repaired' => true,
        'method' => 'ai',
        'data' => $validated['data'],
        'stats' => $validated['stats'],
    ];

    $pdo->prepare("UPDATE async_ai_jobs SET status = 'done', progress_msg = 'Repaired and validated.', result_json = ?, error_text = NULL, finished_at = NOW() WHERE id = ?")
        ->execute([json_encode($resultEnvelope, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $jobId]);
    aai_log("Job #{$jobId} completed cleanly ({$validated['stats']['sketches_count']} sketches).");
} catch (\Throwable $e) {
    aai_log("Job #{$jobId} failed: " . $e->getMessage());
    try {
        $pdo = aai_pdo($spw, $pdo);
        $pdo->prepare("UPDATE async_ai_jobs SET status = IF(status='cancelled','cancelled','failed'), error_text = ?, finished_at = NOW() WHERE id = ?")
            ->execute([$e->getMessage(), $jobId]);
    } catch (\Throwable $ex2) {}
} finally {
    if ($telPushed) {
        \App\Service\PolliTelemetry::popContext();
    }
    @unlink($pidFile);
}