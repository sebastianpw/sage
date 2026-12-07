<?php
// src/Service/SketchPromptRewriter.php
// ─────────────────────────────────────────────────────────────────────────────
// Rewrites failed/rejected image-generation prompts on `sketches.description`
// using the v2.1 Prompt Rewrite Instruction Document (`sketch_prompt_rewriter_v1`),
// while keeping `sketches.description_raw` safely preserved.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class SketchPromptRewriter
{
    const DEFAULT_CONFIG_ID = 'sketch_prompt_rewriter_v1';

    private PDO $pdo;
    private $spw;
    private GeneratorRepository $repo;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->repo = new GeneratorRepository($this->pdo);
    }

    private function rwLog(int $sketchId, string $msg): void
    {
        $logFile = dirname(__DIR__, 2) . '/wtflogs/sketch_rewrite.log';
        if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);
        @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . "] [Sketch:{$sketchId}] {$msg}\n", FILE_APPEND);
    }

    public function rewriteSketchPrompt(
        int $sketchId,
        ?string $errorReason = null,
        ?string $modelOverride = null,
        ?string $configId = null,
        bool $saveToDb = true,
        ?int $requeueMapRunId = null,
        int $userId = 1,
        ?string $fallbackModel = null
    ): array {
        if ($sketchId <= 0) {
            throw new Exception("Valid sketch_id is required.");
        }

        $st = $this->pdo->prepare("SELECT id, name, description, description_raw FROM sketches WHERE id = ? LIMIT 1");
        $st->execute([$sketchId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception("Sketch #{$sketchId} not found.");
        }

        $sourcePrompt = trim((string)($row['description'] ?: $row['description_raw'] ?: ''));
        if ($sourcePrompt === '') {
            throw new Exception("Sketch #{$sketchId} has an empty description.");
        }

        $cfgId = trim((string)$configId) ?: self::DEFAULT_CONFIG_ID;
        $rec = $this->repo->findActiveForUser($cfgId, $userId);
        if (!$rec) {
            throw new Exception("Generator config '{$cfgId}' not found or inactive.");
        }

        $sysParts = [];
        if ($rec->systemRole) $sysParts[] = $rec->systemRole;
        if (!empty($rec->instructions)) {
            $sysParts[] = "═══ PROMPT REWRITE INSTRUCTION RULES (v2.1) ═══\n" . implode("\n\n", $rec->instructions);
        }

        $userParts = [];
        if ($errorReason !== null && trim($errorReason) !== '') {
            $userParts[] = "FAILED IMAGE WORKER ERROR:\n" . trim($errorReason);
        }
        $userParts[] = "--- BEGIN SOURCE PROMPT ---\n" . $sourcePrompt . "\n--- END SOURCE PROMPT ---\n\nReturn ONLY the finished rewritten prompt inside a single fenced code block.";

        $messages = [
            ['role' => 'system', 'content' => implode("\n\n", $sysParts)],
            ['role' => 'user', 'content' => implode("\n\n", $userParts)],
        ];

        $model = trim((string)$modelOverride) ?: $rec->model;
        $modelCap = class_exists('\App\Core\AIProvider') && method_exists('\App\Core\AIProvider', 'getPollinationsMaxTokensForModel')
            ? \App\Core\AIProvider::getPollinationsMaxTokensForModel($model)
            : 65536;

        $reqMax = isset($rec->parameters['max_tokens']) ? (int)$rec->parameters['max_tokens']['default'] : 32768;
        $aiOptions = [
            'temperature' => isset($rec->parameters['temperature']) ? (float)$rec->parameters['temperature']['default'] : 0.2,
            'max_tokens'  => min($reqMax, $modelCap),
            'timeout'     => 310,
        ];

        $fbModel = trim((string)$fallbackModel);
        $modelsToTry = [$model];
        if ($fbModel !== '' && $fbModel !== $model) $modelsToTry[] = $fbModel;

        $rewritten = '';
        $raw = '';
        $modelUsed = $model;
        $lastErrMsg = null;

        if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(__DIR__ . '/PolliTelemetry.php')) {
            require_once __DIR__ . '/PolliTelemetry.php';
        }
        $rwTel = false;
        if (class_exists('\App\Service\PolliTelemetry', false)) {
            \App\Service\PolliTelemetry::pushContext([
                'user_id' => $userId,
                'module_key' => 'frame_batch',
                'module_run_id' => $requeueMapRunId ? (string)$requeueMapRunId : 'rewrite',
                'sub_ref' => "rewrite:{$sketchId}",
            ]);
            $rwTel = true;
        }
        try {
        foreach ($modelsToTry as $tryIdx => $tryModel) {
            $tryCap = class_exists('\App\Core\AIProvider') && method_exists('\App\Core\AIProvider', 'getPollinationsMaxTokensForModel')
                ? \App\Core\AIProvider::getPollinationsMaxTokensForModel($tryModel)
                : $modelCap;
            $tryOpts = $aiOptions;
            $tryOpts['max_tokens'] = min($reqMax, $tryCap);
            $this->rwLog($sketchId, "Starting rewrite (config={$cfgId}, model={$tryModel}" . ($tryIdx > 0 ? " [FALLBACK]" : "") . ", max_tokens={$tryOpts['max_tokens']}, src_bytes=" . strlen($sourcePrompt) . ")");
            try {
                $raw = $this->callWithRetry($sketchId, $tryModel, $messages, $tryOpts, $tryCap);
                $cand = $this->extractRewrittenPrompt($raw);
                if ($this->isValidRewrittenPrompt($cand)) {
                    $rewritten = $cand;
                    $modelUsed = $tryModel;
                    $lastErrMsg = null;
                    break;
                }
                $lastErrMsg = 'Rewriter returned a refusal, content-restriction report, or unusable short text: ' . mb_substr(trim((string)$raw), 0, 220);
                $this->rwLog($sketchId, "Validation failed on {$tryModel}: {$lastErrMsg}");
            } catch (\Throwable $e) {
                $lastErrMsg = $e->getMessage();
                $this->rwLog($sketchId, "Model {$tryModel} failed after retries: {$lastErrMsg}");
            }
        }

        } finally {
            if ($rwTel) \App\Service\PolliTelemetry::popContext();
        }
        if ($rewritten === '') {
            return [
                'ok' => false,
                'sketch_id' => $sketchId,
                'sketch_name' => $row['name'],
                'model_used' => $modelUsed,
                'saved' => false,
                'error' => $lastErrMsg ?: 'Prompt rewrite failed.',
            ];
        }
        $model = $modelUsed;

        $saved = false;
        $requeued = 0;
        if ($saveToDb) {
            $this->pdo->prepare("
                UPDATE sketches
                SET description_raw = COALESCE(NULLIF(description_raw, ''), description),
                    description = ?
                WHERE id = ?
            ")->execute([$rewritten, $sketchId]);
            $saved = true;

            if ($requeueMapRunId !== null && $requeueMapRunId > 0) {
                $rq = $this->pdo->prepare("
                    UPDATE map_run_queue
                    SET status = 'pending', attempts = 0, error_msg = 'Prompt rewritten (v2.1); retrying', started_at = NULL, completed_at = NULL
                    WHERE map_run_id = ? AND entity_type = 'sketches' AND entity_id = ? AND status IN ('failed','cancelled')
                ");
                $rq->execute([$requeueMapRunId, $sketchId]);
                $requeued = $rq->rowCount();
            }
        }

        $this->rwLog($sketchId, "SUCCESS ({$row['name']}): " . strlen($sourcePrompt) . "B -> " . strlen($rewritten) . "B, saved=" . ($saved ? '1' : '0') . ", requeued={$requeued}");

        return [
            'ok' => true,
            'sketch_id' => $sketchId,
            'sketch_name' => $row['name'],
            'model_used' => $model,
            'old_bytes' => strlen($sourcePrompt),
            'new_bytes' => strlen($rewritten),
            'saved' => $saved,
            'requeued_jobs' => $requeued,
            'rewritten_prompt' => $rewritten,
        ];
    }

    private function callWithRetry(int $sketchId, string $model, array $messages, array $opts, int $modelCap): string
    {
        $lastEx = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return $this->spw->getAIProvider()->sendMessage($model, $messages, $opts);
            } catch (\Throwable $e) {
                $lastEx = $e;
                $msg = strtolower($e->getMessage());

                $isTokenLimit = str_contains($msg, 'output_token_limit_exceeded')
                    || str_contains($msg, 'exhausted its output token limit');
                if ($isTokenLimit && $attempt < 3) {
                    $curMax = (int)($opts['max_tokens'] ?? 32768);
                    $nextMax = min($modelCap, max(65536, $curMax * 2));
                    if ($nextMax > $curMax) {
                        $opts['max_tokens'] = $nextMax;
                        $this->rwLog($sketchId, "Hit output_token_limit_exceeded (attempt {$attempt}/3) -> bumping max_tokens {$curMax} -> {$nextMax}");
                        sleep(2);
                        continue;
                    }
                }

                $ai = $this->spw->getAIProvider();
                $isFilter = (method_exists($ai, 'isContentFilterError') && $ai::isContentFilterError($e->getMessage()))
                    || str_contains($msg, '422') || str_contains($msg, 'data_inspection_failed') || str_contains($msg, 'inappropriate content');
                $transient = $isFilter
                    || (method_exists($ai, 'isTransientError') && $ai::isTransientError($e->getMessage()))
                    || str_contains($msg, '504') || str_contains($msg, '502') || str_contains($msg, '503')
                    || str_contains($msg, '429') || str_contains($msg, '408') || str_contains($msg, 'timeout')
                    || str_contains($msg, 'timed out') || str_contains($msg, 'gateway') || str_contains($msg, 'curl');
                $this->rwLog($sketchId, "Attempt {$attempt}/3 error: " . mb_substr($e->getMessage(), 0, 220));
                if (!$transient || $attempt >= 3) throw $e;
                sleep($attempt * 4);
            }
        }
        throw $lastEx ?? new Exception('Prompt rewrite call failed.');
    }

    private function extractRewrittenPrompt(string $raw): string
    {
        $trimmed = trim($raw);
        if (preg_match_all('/```(?:\w*)\s*\n?(.*?)\n?```/s', $trimmed, $matches) && !empty($matches[1])) {
            $best = '';
            foreach ($matches[1] as $block) {
                if (strlen(trim($block)) > strlen($best)) $best = trim($block);
            }
            if ($best !== '') return $best;
        }
        $cleaned = preg_replace('/^```(?:\w*)\s*/', '', $trimmed);
        $cleaned = preg_replace('/\s*```$/', '', $cleaned);
        return trim((string)$cleaned);
    }

    private function isValidRewrittenPrompt(string $text): bool
    {
        $t = trim($text);
        if (mb_strlen($t) < 30) return false;
        $lower = strtolower($t);
        foreach (['i cannot', 'i am unable', 'i apologize', "i'm sorry", 'cannot rewrite', 'content restriction:'] as $bad) {
            if (str_starts_with($lower, $bad)) return false;
        }
        if (mb_strlen($t) < 600 && (str_contains($lower, 'i cannot fulfill') || str_contains($lower, 'as an ai'))) {
            return false;
        }
        return true;
    }
}
