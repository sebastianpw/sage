<?php
// src/Service/PolliTelemetry.php
// ─────────────────────────────────────────────────────────────────────────────
// Pollinations Request Telemetry, Header Capture & /account/usage Billing
// Reconciliation for WTF, Studio, and all SAGE execution engines.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;

class PolliTelemetry
{
    private static ?self $instance = null;
    private static bool $schemaReady = false;
    private static array $contextStack = [];
    private static ?array $modelAliasMap = null;

    private PDO $pdo;
    private string $projectRoot;

    private function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
        $this->ensureSchema();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function ensureSchema(): void
    {
        if (self::$schemaReady) return;

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `polli_request_log` (
                `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) DEFAULT NULL,
                `wtf_run_id` INT(11) DEFAULT NULL,
                `wtf_step_id` INT(11) DEFAULT NULL,
                `module_key` VARCHAR(40) NOT NULL DEFAULT 'direct',
                `module_run_id` VARCHAR(100) DEFAULT NULL,
                `parent_module_key` VARCHAR(40) DEFAULT NULL,
                `parent_module_run_id` VARCHAR(100) DEFAULT NULL,
                `sub_ref` VARCHAR(120) DEFAULT NULL,
                `provider` VARCHAR(40) NOT NULL DEFAULT 'Pollinations',
                `media_type` VARCHAR(20) NOT NULL DEFAULT 'text',
                `endpoint` VARCHAR(255) DEFAULT NULL,
                `requested_model` VARCHAR(160) DEFAULT NULL,
                `resolved_model` VARCHAR(160) DEFAULT NULL,
                `http_code` INT(11) DEFAULT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'ok',
                `error_text` TEXT DEFAULT NULL,
                `req_bytes` INT(11) NOT NULL DEFAULT 0,
                `resp_bytes` INT(11) NOT NULL DEFAULT 0,
                `prompt_tokens` INT(11) DEFAULT NULL,
                `completion_tokens` INT(11) DEFAULT NULL,
                `total_tokens` INT(11) DEFAULT NULL,
                `cached_tokens` INT(11) DEFAULT NULL,
                `reasoning_tokens` INT(11) DEFAULT NULL,
                `header_cost_pollen` DECIMAL(14,8) DEFAULT NULL,
                `usage_headers_json` TEXT DEFAULT NULL,
                `provider_request_id` VARCHAR(120) DEFAULT NULL,
                `started_at_ms` BIGINT(20) NOT NULL,
                `finished_at_ms` BIGINT(20) NOT NULL,
                `duration_ms` INT(11) NOT NULL DEFAULT 0,
                `matched_activity_id` BIGINT(20) DEFAULT NULL,
                `billed_cost_pollen` DECIMAL(14,8) DEFAULT NULL,
                `match_confidence` VARCHAR(32) DEFAULT NULL,
                `match_note` VARCHAR(255) DEFAULT NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                KEY `idx_polli_req_wtf` (`wtf_run_id`, `wtf_step_id`),
                KEY `idx_polli_req_mod` (`module_key`, `module_run_id`),
                KEY `idx_polli_req_time` (`started_at_ms`, `finished_at_ms`),
                KEY `idx_polli_req_match` (`matched_activity_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `polli_usage_activity` (
                `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
                `fingerprint` CHAR(40) NOT NULL,
                `upstream_id` VARCHAR(120) DEFAULT NULL,
                `event_ts_ms` BIGINT(20) NOT NULL,
                `event_at_utc` DATETIME(3) NOT NULL,
                `model` VARCHAR(160) DEFAULT NULL,
                `request_type` VARCHAR(40) DEFAULT NULL,
                `prompt_tokens` INT(11) DEFAULT NULL,
                `completion_tokens` INT(11) DEFAULT NULL,
                `total_tokens` INT(11) DEFAULT NULL,
                `cached_tokens` INT(11) DEFAULT NULL,
                `cost_pollen` DECIMAL(14,8) NOT NULL DEFAULT 0,
                `duration_ms` INT(11) DEFAULT NULL,
                `api_key_name` VARCHAR(120) DEFAULT NULL,
                `raw_json` MEDIUMTEXT NOT NULL,
                `matched_request_id` BIGINT(20) DEFAULT NULL,
                `fetched_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_polli_act_fp` (`fingerprint`),
                KEY `idx_polli_act_ts` (`event_ts_ms`),
                KEY `idx_polli_act_match` (`matched_request_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `polli_sync_state` (
                `id` TINYINT(4) NOT NULL,
                `last_usage_sync_at` BIGINT(20) NOT NULL DEFAULT 0,
                `last_balance_sync_at` BIGINT(20) NOT NULL DEFAULT 0,
                `balance_total` DECIMAL(14,6) DEFAULT NULL,
                `balance_tier` DECIMAL(14,6) DEFAULT NULL,
                `balance_paid` DECIMAL(14,6) DEFAULT NULL,
                `sync_source` VARCHAR(64) DEFAULT NULL,
                `last_error` TEXT DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        self::$schemaReady = true;
    }

    // ── Trace Context Stack ──────────────────────────────────────────────────

    public static function pushContext(array $ctx): void
    {
        $top = self::getContext();
        $merged = $top;

        $newMod = $ctx['module_key'] ?? null;
        $newModRun = $ctx['module_run_id'] ?? null;
        if ($newMod !== null && !empty($top['module_key']) && ($top['module_key'] !== $newMod || ($top['module_run_id'] ?? '') !== (string)$newModRun)) {
            if (empty($ctx['parent_module_key'])) {
                $merged['parent_module_key'] = $top['module_key'];
                $merged['parent_module_run_id'] = $top['module_run_id'] ?? null;
            }
        }

        foreach ($ctx as $k => $v) {
            if ($v !== null && $v !== '') {
                $merged[$k] = $v;
            }
        }
        self::$contextStack[] = $merged;
    }

    public static function popContext(): void
    {
        if (!empty(self::$contextStack)) {
            array_pop(self::$contextStack);
        }
    }

    public static function getContext(): array
    {
        if (empty(self::$contextStack)) {
            return [];
        }
        return self::$contextStack[count(self::$contextStack) - 1];
    }

    public function resolveWtfStepForModule(string $handlerKey, string $jsonKey, $childId): array
    {
        try {
            $needle = is_numeric($childId)
                ? ('%"' . $jsonKey . '":' . (int)$childId . '%')
                : ('%"' . $jsonKey . '":"' . str_replace('"', '', (string)$childId) . '"%');
            $st = $this->pdo->prepare("
                SELECT id, run_id
                FROM wtf_run_steps
                WHERE handler_key = ? AND result_json LIKE ?
                ORDER BY id DESC LIMIT 1
            ");
            $st->execute([$handlerKey, $needle]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return ['wtf_run_id' => (int)$row['run_id'], 'wtf_step_id' => (int)$row['id']];
            }
        } catch (\Throwable $e) {}
        return [];
    }

    public function resolveWtfStepForSplashRun(int $splashRunId): array
    {
        $direct = $this->resolveWtfStepForModule('splash_run', 'splash_run_id', $splashRunId);
        if (!empty($direct)) return $direct;

        try {
            $st = $this->pdo->prepare("
                SELECT run_id, id
                FROM swarmish_run_items
                WHERE resolved_target_type = 'splash_template' AND child_run_id = ?
                ORDER BY id DESC LIMIT 1
            ");
            $st->execute([$splashRunId]);
            $sw = $st->fetch(PDO::FETCH_ASSOC);
            if ($sw) {
                $wtf = $this->resolveWtfStepForModule('swarmish_run', 'swarmish_run_id', (int)$sw['run_id']);
                $wtf['parent_module_key'] = 'swarmish';
                $wtf['parent_module_run_id'] = (string)$sw['run_id'];
                return $wtf;
            }
        } catch (\Throwable $e) {}
        return [];
    }

    // ── Record Local Request ─────────────────────────────────────────────────

    public function recordRequest(array $entry): int
    {
        $ctx = self::getContext();
        $userId = $entry['user_id'] ?? ($ctx['user_id'] ?? ($GLOBALS['spw_active_user_id'] ?? null));
        $wtfRunId = $entry['wtf_run_id'] ?? ($ctx['wtf_run_id'] ?? null);
        $wtfStepId = $entry['wtf_step_id'] ?? ($ctx['wtf_step_id'] ?? null);
        $moduleKey = (string)($entry['module_key'] ?? ($ctx['module_key'] ?? 'direct'));
        $moduleRunId = $entry['module_run_id'] ?? ($ctx['module_run_id'] ?? null);
        $parentModKey = $entry['parent_module_key'] ?? ($ctx['parent_module_key'] ?? null);
        $parentModRunId = $entry['parent_module_run_id'] ?? ($ctx['parent_module_run_id'] ?? null);
        $subRef = $entry['sub_ref'] ?? ($ctx['sub_ref'] ?? null);

        $headers = is_array($entry['headers'] ?? null) ? $entry['headers'] : [];
        $parsedHeaders = $this->extractUsageFromHeaders($headers);

        $usage = is_array($entry['usage'] ?? null) ? $entry['usage'] : [];
        $promptTokens = $this->firstInt(
            $usage['prompt_tokens'] ?? null,
            $usage['input_tokens'] ?? null,
            $usage['promptTokenCount'] ?? null,
            $parsedHeaders['prompt_tokens']
        );
        $completionTokens = $this->firstInt(
            $usage['completion_tokens'] ?? null,
            $usage['output_tokens'] ?? null,
            $usage['candidatesTokenCount'] ?? null,
            $parsedHeaders['completion_tokens']
        );
        $totalTokens = $this->firstInt(
            $usage['total_tokens'] ?? null,
            $usage['totalTokenCount'] ?? null,
            $parsedHeaders['total_tokens']
        );
        if ($totalTokens === null && ($promptTokens !== null || $completionTokens !== null)) {
            $totalTokens = (int)($promptTokens ?? 0) + (int)($completionTokens ?? 0);
        }
        $cachedTokens = $this->firstInt(
            $usage['prompt_tokens_details']['cached_tokens'] ?? null,
            $usage['cache_read_input_tokens'] ?? null,
            $parsedHeaders['cached_tokens']
        );
        $reasoningTokens = $this->firstInt(
            $usage['completion_tokens_details']['reasoning_tokens'] ?? null,
            $usage['reasoning_tokens'] ?? null
        );

        $headerCost = ($parsedHeaders['cost_pollen'] !== null && $parsedHeaders['cost_pollen'] > 0) ? $parsedHeaders['cost_pollen'] : null;
        $usageCost = $this->extractCostFromRow($usage);
        $immediateCost = $headerCost ?? ($usageCost > 0 ? $usageCost : null);
        $confidence = $immediateCost !== null ? 'header_exact' : null;

        $startMs = (int)($entry['started_at_ms'] ?? round(microtime(true) * 1000));
        $endMs = (int)($entry['finished_at_ms'] ?? round(microtime(true) * 1000));
        $durMs = isset($entry['duration_ms']) ? (int)$entry['duration_ms'] : max(0, $endMs - $startMs);

        $usageHeadersJson = !empty($parsedHeaders['filtered_headers'])
            ? json_encode($parsedHeaders['filtered_headers'], JSON_UNESCAPED_UNICODE)
            : null;
        $providerReqId = trim((string)($entry['provider_request_id'] ?? ($parsedHeaders['request_id'] ?? ''))) ?: null;

        $stmt = $this->pdo->prepare("
            INSERT INTO polli_request_log (
                user_id, wtf_run_id, wtf_step_id, module_key, module_run_id,
                parent_module_key, parent_module_run_id, sub_ref,
                provider, media_type, endpoint, requested_model, resolved_model,
                http_code, status, error_text, req_bytes, resp_bytes,
                prompt_tokens, completion_tokens, total_tokens, cached_tokens, reasoning_tokens,
                header_cost_pollen, usage_headers_json, provider_request_id,
                started_at_ms, finished_at_ms, duration_ms,
                billed_cost_pollen, match_confidence
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId ? (int)$userId : null,
            $wtfRunId ? (int)$wtfRunId : null,
            $wtfStepId ? (int)$wtfStepId : null,
            substr($moduleKey, 0, 40),
            $moduleRunId !== null ? substr((string)$moduleRunId, 0, 100) : null,
            $parentModKey !== null ? substr((string)$parentModKey, 0, 40) : null,
            $parentModRunId !== null ? substr((string)$parentModRunId, 0, 100) : null,
            $subRef !== null ? substr((string)$subRef, 0, 120) : null,
            substr((string)($entry['provider'] ?? 'Pollinations'), 0, 40),
            substr((string)($entry['media_type'] ?? 'text'), 0, 20),
            isset($entry['endpoint']) ? substr((string)$entry['endpoint'], 0, 255) : null,
            isset($entry['requested_model']) ? substr((string)$entry['requested_model'], 0, 160) : null,
            isset($entry['resolved_model']) ? substr((string)$entry['resolved_model'], 0, 160) : null,
            isset($entry['http_code']) ? (int)$entry['http_code'] : null,
            (string)($entry['status'] ?? 'ok'),
            isset($entry['error_text']) ? mb_substr((string)$entry['error_text'], 0, 2000) : null,
            (int)($entry['req_bytes'] ?? 0),
            (int)($entry['resp_bytes'] ?? 0),
            $promptTokens,
            $completionTokens,
            $totalTokens,
            $cachedTokens,
            $reasoningTokens,
            $headerCost,
            $usageHeadersJson,
            $providerReqId,
            $startMs,
            $endMs,
            $durMs,
            $immediateCost,
            $confidence,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    // ── Pollinations API Sync & Reconciliation ───────────────────────────────

    public function syncIfStale(int $maxAgeSeconds = 20): array
    {
        $st = $this->pdo->query("SELECT last_usage_sync_at FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        $last = $st ? (int)$st['last_usage_sync_at'] : 0;
        if ((time() - $last) < $maxAgeSeconds) {
            return ['skipped' => true, 'last_sync_at' => $last];
        }
        return $this->syncUsage(false);
    }

    public function syncUsage(bool $force = false, int $limit = 300): array
    {
        $lockName = 'polli_usage_sync_' . substr(md5((string)$this->pdo->query("SELECT DATABASE()")->fetchColumn()), 0, 8);
        $gotLock = (int)$this->pdo->query("SELECT GET_LOCK(" . $this->pdo->quote($lockName) . ", 0)")->fetchColumn() === 1;
        if (!$gotLock && !$force) {
            return ['skipped' => true, 'reason' => 'sync_in_progress'];
        }
        if (!$gotLock && $force) {
            $gotLock = (int)$this->pdo->query("SELECT GET_LOCK(" . $this->pdo->quote($lockName) . ", 3)")->fetchColumn() === 1;
        }

        try {
            if (!$force) {
                $st = $this->pdo->query("SELECT last_usage_sync_at FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
                if ($st && (time() - (int)$st['last_usage_sync_at']) < 12) {
                    return ['skipped' => true];
                }
            }

            $token = $this->getPollinationsApiKey();
            if ($token === '') {
                $this->saveSyncState(null, null, null, null, 'No Pollinations API key found.');
                return ['ok' => false, 'error' => 'No Pollinations API key configured.'];
            }

            // 1. Fetch balance
            $balTotal = null;
            $balTier = null;
            $balPaid = null;
            $balResp = $this->httpGetJson('https://gen.pollinations.ai/account/balance', $token, 4);
            if ($balResp['ok'] && is_array($balResp['data'])) {
                $bd = $balResp['data'];
                if (isset($bd['balance'])) $balTotal = (float)$bd['balance'];
                if (isset($bd['accountBalance']) && is_array($bd['accountBalance'])) {
                    if (isset($bd['accountBalance']['total'])) $balTotal = (float)$bd['accountBalance']['total'];
                    if (isset($bd['accountBalance']['tier'])) $balTier = (float)$bd['accountBalance']['tier'];
                    if (isset($bd['accountBalance']['paid'])) $balPaid = (float)$bd['accountBalance']['paid'];
                }
            }

            // 2. Fetch usage activity (account-wide first, fallback to key-scoped on 403)
            $limit = max(50, min(1500, $limit));
            $syncSource = '/account/usage';
            $uResp = $this->httpGetJson("https://gen.pollinations.ai/account/usage?limit={$limit}", $token, 6);
            if (!$uResp['ok'] && (int)$uResp['http_code'] === 403) {
                $syncSource = '/account/key/usage';
                $uResp = $this->httpGetJson("https://gen.pollinations.ai/account/key/usage?limit={$limit}", $token, 6);
            }

            if (!$uResp['ok'] || !is_array($uResp['data'])) {
                $errMsg = $uResp['error'] ?: ("HTTP " . $uResp['http_code']);
                $this->saveSyncState($balTotal, $balTier, $balPaid, $syncSource, $errMsg);
                return ['ok' => false, 'error' => $errMsg, 'balance_total' => $balTotal];
            }

            $rows = $this->unwrapUsageRows($uResp['data']);
            $inserted = $this->ingestActivityRows($rows);
            $this->repairZeroCostsFromRaw();
            $matched = $this->reconcileRequests();

            $this->saveSyncState($balTotal, $balTier, $balPaid, $syncSource, null);

            return [
                'ok' => true,
                'sync_source' => $syncSource,
                'fetched_rows' => count($rows),
                'inserted_rows' => $inserted,
                'matched_new' => $matched,
                'balance_total' => $balTotal,
                'balance_tier' => $balTier,
                'balance_paid' => $balPaid,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } finally {
            if ($gotLock) {
                try { $this->pdo->query("SELECT RELEASE_LOCK(" . $this->pdo->quote($lockName) . ")"); } catch (\Throwable $e) {}
            }
        }
    }

    private function ingestActivityRows(array $rows): int
    {
        $ins = $this->pdo->prepare("
            INSERT INTO polli_usage_activity (
                fingerprint, upstream_id, event_ts_ms, event_at_utc, model, request_type,
                prompt_tokens, completion_tokens, total_tokens, cached_tokens,
                cost_pollen, duration_ms, api_key_name, raw_json
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                cost_pollen = IF(VALUES(cost_pollen) > 0, VALUES(cost_pollen), cost_pollen),
                prompt_tokens = COALESCE(VALUES(prompt_tokens), prompt_tokens),
                completion_tokens = COALESCE(VALUES(completion_tokens), completion_tokens),
                total_tokens = COALESCE(VALUES(total_tokens), total_tokens),
                cached_tokens = COALESCE(VALUES(cached_tokens), cached_tokens),
                raw_json = VALUES(raw_json)
        ");

        $seenBatchKeys = [];
        $inserted = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $tsRaw = (string)($row['timestamp'] ?? $row['created_at'] ?? $row['date'] ?? '');
            $tsMs = $this->parseTimestampMs($tsRaw);
            if ($tsMs <= 0) continue;

            $sec = (int)floor($tsMs / 1000);
            $msRem = $tsMs % 1000;
            $utcStr = gmdate('Y-m-d H:i:s', $sec) . '.' . str_pad((string)$msRem, 3, '0', STR_PAD_LEFT);

            $model = trim((string)($row['model'] ?? '')) ?: null;
            $reqType = trim((string)($row['type'] ?? $row['category'] ?? $row['modality'] ?? '')) ?: null;
            $cachedTok = $this->firstInt($row['cached_tokens'] ?? null, $row['input_cached_tokens'] ?? null, $row['prompt_cached_tokens'] ?? null, $row['cache_read_input_tokens'] ?? null);
            $pTok = $this->firstInt($row['prompt_tokens'] ?? null, $row['input_tokens'] ?? null);
            if ($pTok === null) {
                $inText = $this->firstInt($row['input_text_tokens'] ?? null, $row['prompt_text_tokens'] ?? null);
                if ($inText !== null) $pTok = $inText + (int)($cachedTok ?? 0);
            }
            $cTok = $this->firstInt($row['completion_tokens'] ?? null, $row['output_tokens'] ?? null);
            if ($cTok === null) {
                $outText = $this->firstInt($row['output_text_tokens'] ?? null, $row['completion_text_tokens'] ?? null);
                $outReason = $this->firstInt($row['output_reasoning_tokens'] ?? null, $row['reasoning_tokens'] ?? null);
                if ($outText !== null || $outReason !== null) $cTok = (int)($outText ?? 0) + (int)($outReason ?? 0);
            }
            $tTok = $this->firstInt($row['total_tokens'] ?? null);
            if ($tTok === null && ($pTok !== null || $cTok !== null)) {
                $tTok = (int)($pTok ?? 0) + (int)($cTok ?? 0);
            }
            $cost = $this->extractCostFromRow($row);

            $durMs = null;
            if (isset($row['response_time_ms'])) $durMs = (int)$row['response_time_ms'];
            elseif (isset($row['responseTimeMs'])) $durMs = (int)$row['responseTimeMs'];
            elseif (isset($row['duration_ms'])) $durMs = (int)$row['duration_ms'];
            elseif (isset($row['duration']) && is_numeric($row['duration'])) {
                $durVal = (float)$row['duration'];
                $durMs = $durVal < 120 ? (int)round($durVal * 1000) : (int)round($durVal);
            }

            $upId = trim((string)($row['id'] ?? $row['request_id'] ?? $row['usage_id'] ?? '')) ?: null;
            $keyName = trim((string)($row['api_key_name'] ?? $row['key_name'] ?? $row['apiKeyName'] ?? '')) ?: null;

            if ($upId !== null) {
                $fp = sha1('id|' . $upId);
            } else {
                $baseKey = "{$tsRaw}|{$model}|{$pTok}|{$cTok}|{$cost}";
                $occ = $seenBatchKeys[$baseKey] ?? 0;
                $seenBatchKeys[$baseKey] = $occ + 1;
                $fp = sha1($baseKey . '|' . $occ);
            }

            $ins->execute([
                $fp,
                $upId,
                $tsMs,
                $utcStr,
                $model,
                $reqType,
                $pTok,
                $cTok,
                $tTok,
                $cachedTok,
                $cost,
                $durMs,
                $keyName,
                json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
            if ($ins->rowCount() > 0) $inserted++;
        }

        return $inserted;
    }

    public function reconcileRequests(int $lookbackHours = 72): int
    {
        $cutoffMs = (int)round((microtime(true) - ($lookbackHours * 3600)) * 1000);

        $reqSt = $this->pdo->prepare("
            SELECT *
            FROM polli_request_log
            WHERE provider = 'Pollinations'
              AND matched_activity_id IS NULL
              AND started_at_ms >= ?
              AND (status = 'ok' OR http_code IN (400, 422))
            ORDER BY started_at_ms ASC
            LIMIT 400
        ");
        $reqSt->execute([$cutoffMs]);
        $requests = $reqSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($requests)) return 0;

        $minMs = max(0, (int)$requests[0]['started_at_ms'] - 20000);
        $actSt = $this->pdo->prepare("
            SELECT *
            FROM polli_usage_activity
            WHERE matched_request_id IS NULL
              AND event_ts_ms >= ?
            ORDER BY event_ts_ms ASC
        ");
        $actSt->execute([$minMs]);
        $activities = $actSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($activities)) return 0;

        $aliasMap = $this->getModelAliasMap();

        // Build candidate pairs sorted by score descending (greedy 1-to-1 bipartite assignment)
        $candidates = [];
        foreach ($requests as $ri => $req) {
            $reqStart = (int)$req['started_at_ms'];
            $reqEnd = (int)$req['finished_at_ms'];
            $winLow = $reqStart - 15000;
            $winHigh = $reqEnd + 30000;

            $reqMod1 = $this->canonicalModel((string)($req['resolved_model'] ?? ''), $aliasMap);
            $reqMod2 = $this->canonicalModel((string)($req['requested_model'] ?? ''), $aliasMap);
            $reqP = $req['prompt_tokens'] !== null ? (int)$req['prompt_tokens'] : null;
            $reqC = $req['completion_tokens'] !== null ? (int)$req['completion_tokens'] : null;
            $reqT = $req['total_tokens'] !== null ? (int)$req['total_tokens'] : null;
            $isImage = ($req['media_type'] === 'image');

            foreach ($activities as $ai => $act) {
                $aTs = (int)$act['event_ts_ms'];
                if ($aTs < $winLow || $aTs > $winHigh) continue;

                $actMod = $this->canonicalModel((string)($act['model'] ?? ''), $aliasMap);
                $modScore = $this->scoreModelMatch($reqMod1, $reqMod2, (string)($req['requested_model'] ?? ''), $actMod, (string)($act['model'] ?? ''));
                if ($modScore === 0) continue;

                $score = $modScore;
                $conf = 'time_model';

                $actP = $act['prompt_tokens'] !== null ? (int)$act['prompt_tokens'] : null;
                $actC = $act['completion_tokens'] !== null ? (int)$act['completion_tokens'] : null;
                $actT = $act['total_tokens'] !== null ? (int)$act['total_tokens'] : null;

                if (!$isImage && $reqP !== null && $reqC !== null && $actP !== null && $actC !== null && ($reqP > 0 || $reqC > 0)) {
                    if ($reqP === $actP && $reqC === $actC) {
                        $score += 120;
                        $conf = 'exact_tokens';
                    } elseif ($reqT !== null && $actT !== null && $reqT > 0 && $reqT === $actT) {
                        $score += 80;
                        $conf = 'exact_total_tokens';
                    } elseif ($reqP === $actP && abs($reqC - $actC) <= 2) {
                        $score += 55;
                        $conf = 'near_tokens';
                    } else {
                        // Text call with strongly mismatched tokens -> reject unless very close
                        continue;
                    }
                } elseif ($req['media_type'] === 'image') {
                    // For images, prefer activity timestamps inside [started_at, finished_at + 4s]
                    if ($aTs >= ($reqStart - 2000) && $aTs <= ($reqEnd + 5000)) {
                        $score += 35;
                    }
                }

                // Proximity bonus (0..30)
                $distMs = ($aTs < $reqStart)
                    ? ($reqStart - $aTs)
                    : (($aTs > $reqEnd) ? ($aTs - $reqEnd) : (int)abs($aTs - $reqStart) * 0.25);
                $prox = max(0, 30 - (int)floor($distMs / 1000));
                $score += $prox;

                $candidates[] = [
                    'score' => $score,
                    'conf' => $conf,
                    'req_idx' => $ri,
                    'act_idx' => $ai,
                    'dist_ms' => (int)$distMs,
                ];
            }
        }

        usort($candidates, fn($a, $b) => ($b['score'] <=> $a['score']) ?: ($a['dist_ms'] <=> $b['dist_ms']));

        $usedReq = [];
        $usedAct = [];
        $updReq = $this->pdo->prepare("UPDATE polli_request_log SET matched_activity_id=?, billed_cost_pollen=?, match_confidence=?, match_note=? WHERE id=? AND matched_activity_id IS NULL");
        $updAct = $this->pdo->prepare("UPDATE polli_usage_activity SET matched_request_id=? WHERE id=? AND matched_request_id IS NULL");
        $matchedCount = 0;

        foreach ($candidates as $c) {
            if (isset($usedReq[$c['req_idx']]) || isset($usedAct[$c['act_idx']])) continue;
            $req = $requests[$c['req_idx']];
            $act = $activities[$c['act_idx']];

            $usedReq[$c['req_idx']] = true;
            $usedAct[$c['act_idx']] = true;

            $note = "act#{$act['id']} model=" . ($act['model'] ?? '?') . " dt={$c['dist_ms']}ms";
            $updReq->execute([(int)$act['id'], $act['cost_pollen'], $c['conf'], $note, (int)$req['id']]);
            if ($updReq->rowCount() > 0) {
                $updAct->execute([(int)$req['id'], (int)$act['id']]);
                $matchedCount++;
            }
        }

        return $matchedCount;
    }

    // ── Query Breakdown for WTF & Studio ─────────────────────────────────────

    public function getWtfRunBreakdown(int $wtfRunId, ?string $runCreatedAt = null, ?string $runFinishedAt = null): array
    {
        $st = $this->pdo->prepare("
            SELECT r.*, a.event_at_utc AS act_utc, a.model AS act_model, a.cost_pollen AS act_cost, a.raw_json AS act_raw_json
            FROM polli_request_log r
            LEFT JOIN polli_usage_activity a ON a.id = r.matched_activity_id
            WHERE r.wtf_run_id = ?
            ORDER BY r.started_at_ms ASC, r.id ASC
        ");
        $st->execute([$wtfRunId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        // Also grab sync state & balance
        $syncRow = $this->pdo->query("SELECT * FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];

        $runSummary = [
            'total_calls' => 0,
            'matched_calls' => 0,
            'unmatched_calls' => 0,
            'failed_calls' => 0,
            'total_cost_pollen' => 0.0,
            'text_cost_pollen' => 0.0,
            'image_cost_pollen' => 0.0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'cached_tokens' => 0,
            'total_tokens' => 0,
            'account_balance' => [
                'total' => isset($syncRow['balance_total']) ? (float)$syncRow['balance_total'] : null,
                'tier' => isset($syncRow['balance_tier']) ? (float)$syncRow['balance_tier'] : null,
                'paid' => isset($syncRow['balance_paid']) ? (float)$syncRow['balance_paid'] : null,
            ],
            'last_sync_at' => !empty($syncRow['last_usage_sync_at']) ? (int)$syncRow['last_usage_sync_at'] : null,
            'sync_error' => $syncRow['last_error'] ?? null,
            'unattributed_window_activity' => [],
        ];

        $byStep = [];
        $bySubRef = [];

        foreach ($rows as $r) {
            $stepId = (int)($r['wtf_step_id'] ?? 0);
            $cost = $r['billed_cost_pollen'] !== null ? (float)$r['billed_cost_pollen'] : ($r['header_cost_pollen'] !== null ? (float)$r['header_cost_pollen'] : null);
            $isMatched = !empty($r['matched_activity_id']) || $r['header_cost_pollen'] !== null;
            $isImage = ($r['media_type'] === 'image');

            $pTok = (int)($r['prompt_tokens'] ?? 0);
            $cTok = (int)($r['completion_tokens'] ?? 0);
            $tTok = (int)($r['total_tokens'] ?? ($pTok + $cTok));
            $caTok = (int)($r['cached_tokens'] ?? 0);

            $runSummary['total_calls']++;
            if ($isMatched) $runSummary['matched_calls']++;
            else $runSummary['unmatched_calls']++;
            if ($r['status'] !== 'ok') $runSummary['failed_calls']++;
            if ($cost !== null) {
                $runSummary['total_cost_pollen'] += $cost;
                if ($isImage) $runSummary['image_cost_pollen'] += $cost;
                else $runSummary['text_cost_pollen'] += $cost;
            }
            $runSummary['prompt_tokens'] += $pTok;
            $runSummary['completion_tokens'] += $cTok;
            $runSummary['cached_tokens'] += $caTok;
            $runSummary['total_tokens'] += $tTok;

            if (!isset($byStep[$stepId])) {
                $byStep[$stepId] = [
                    'calls' => 0,
                    'matched_calls' => 0,
                    'cost_pollen' => 0.0,
                    'has_cost' => false,
                    'prompt_tokens' => 0,
                    'completion_tokens' => 0,
                    'cached_tokens' => 0,
                    'total_tokens' => 0,
                    'models_used' => [],
                    'requests' => [],
                ];
            }

            $bs = &$byStep[$stepId];
            $bs['calls']++;
            if ($isMatched) $bs['matched_calls']++;
            if ($cost !== null) {
                $bs['cost_pollen'] += $cost;
                $bs['has_cost'] = true;
            }
            $bs['prompt_tokens'] += $pTok;
            $bs['completion_tokens'] += $cTok;
            $bs['cached_tokens'] += $caTok;
            $bs['total_tokens'] += $tTok;
            $mdl = trim((string)($r['resolved_model'] ?: $r['requested_model'] ?: ''));
            if ($mdl !== '' && !in_array($mdl, $bs['models_used'], true)) {
                $bs['models_used'][] = $mdl;
            }

            $bs['requests'][] = [
                'id' => (int)$r['id'],
                'module_key' => $r['module_key'],
                'module_run_id' => $r['module_run_id'],
                'sub_ref' => $r['sub_ref'],
                'provider' => $r['provider'],
                'media_type' => $r['media_type'],
                'model' => $mdl,
                'requested_model' => $r['requested_model'],
                'http_code' => $r['http_code'] !== null ? (int)$r['http_code'] : null,
                'status' => $r['status'],
                'error_text' => $r['error_text'],
                'req_bytes' => (int)$r['req_bytes'],
                'resp_bytes' => (int)$r['resp_bytes'],
                'prompt_tokens' => $r['prompt_tokens'] !== null ? (int)$r['prompt_tokens'] : null,
                'completion_tokens' => $r['completion_tokens'] !== null ? (int)$r['completion_tokens'] : null,
                'total_tokens' => $r['total_tokens'] !== null ? (int)$r['total_tokens'] : null,
                'cached_tokens' => $r['cached_tokens'] !== null ? (int)$r['cached_tokens'] : null,
                'reasoning_tokens' => $r['reasoning_tokens'] !== null ? (int)$r['reasoning_tokens'] : null,
                'cost_pollen' => $cost,
                'match_confidence' => $r['match_confidence'] ?: 'unmatched',
                'started_at_ms' => (int)$r['started_at_ms'],
                'duration_ms' => (int)$r['duration_ms'],
                'usage_headers' => !empty($r['usage_headers_json']) ? (json_decode((string)$r['usage_headers_json'], true) ?: null) : null,
            ];
            unset($bs);

            // Group by module + module_run_id + sub_ref for sub-tree rollups
            $subKey = $stepId . '|' . $r['module_key'] . '|' . ($r['module_run_id'] ?? '') . '|' . ($r['sub_ref'] ?? '');
            if (!isset($bySubRef[$subKey])) {
                $bySubRef[$subKey] = ['calls' => 0, 'cost_pollen' => 0.0, 'has_cost' => false, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'cached_tokens' => 0];
            }
            $bySubRef[$subKey]['calls']++;
            if ($cost !== null) {
                $bySubRef[$subKey]['cost_pollen'] += $cost;
                $bySubRef[$subKey]['has_cost'] = true;
            }
            $bySubRef[$subKey]['prompt_tokens'] += $pTok;
            $bySubRef[$subKey]['completion_tokens'] += $cTok;
            $bySubRef[$subKey]['cached_tokens'] += $caTok;
        }

        // Check for unattributed Pollinations activity during the run's time window
        if ($runCreatedAt) {
            $startTs = strtotime($runCreatedAt . ' UTC');
            $endTs = $runFinishedAt ? strtotime($runFinishedAt . ' UTC') : time();
            if ($startTs !== false && $endTs !== false) {
                $wStartMs = ($startTs - 2) * 1000;
                $wEndMs = ($endTs + 15) * 1000;
                $uSt = $this->pdo->prepare("
                    SELECT id, event_ts_ms, event_at_utc, model, request_type, prompt_tokens, completion_tokens, total_tokens, cost_pollen, duration_ms
                    FROM polli_usage_activity
                    WHERE matched_request_id IS NULL
                      AND event_ts_ms BETWEEN ? AND ?
                    ORDER BY event_ts_ms ASC
                    LIMIT 50
                ");
                $uSt->execute([$wStartMs, $wEndMs]);
                $runSummary['unattributed_window_activity'] = $uSt->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        return [
            'run_summary' => $runSummary,
            'by_step' => $byStep,
            'by_sub_ref' => $bySubRef,
        ];
    }

    public function getSplashRunBreakdown(int $splashRunId, ?string $runCreatedAt = null, ?string $runFinishedAt = null): array
    {
        $st = $this->pdo->prepare("
            SELECT r.*, a.event_at_utc AS act_utc, a.model AS act_model, a.cost_pollen AS act_cost
            FROM polli_request_log r
            LEFT JOIN polli_usage_activity a ON a.id = r.matched_activity_id
            WHERE r.module_key = 'splash' AND r.module_run_id = ?
            ORDER BY r.started_at_ms ASC, r.id ASC
        ");
        $st->execute([(string)$splashRunId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        $syncRow = $this->pdo->query("SELECT * FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $runSummary = $this->initSummaryEnvelope($syncRow, $runCreatedAt, $runFinishedAt);
        $byRole = [];
        $allRequests = [];

        foreach ($rows as $r) {
            $reqOut = $this->accumulateSummary($runSummary, $r);
            $allRequests[] = $reqOut;

            if (preg_match('/(?:^|\|)role:(\d+)/', (string)($r['sub_ref'] ?? ''), $m)) {
                $roleOrder = (int)$m[1];
                if (!isset($byRole[$roleOrder])) {
                    $byRole[$roleOrder] = $this->initBucket();
                }
                $this->accumulateBucket($byRole[$roleOrder], $reqOut);
            }
        }

        return [
            'run_summary' => $runSummary,
            'by_role' => $byRole,
            'requests' => $allRequests,
        ];
    }

    /**
     * @param array<int,int> $childSplashToItemMap [splash_run_id => swarmish_item_id]
     */
    public function getSwarmishRunBreakdown(
        int $swarmishRunId,
        array $childSplashToItemMap = [],
        ?string $runCreatedAt = null,
        ?string $runFinishedAt = null
    ): array {
        $sql = "
            SELECT r.*, a.event_at_utc AS act_utc, a.model AS act_model, a.cost_pollen AS act_cost
            FROM polli_request_log r
            LEFT JOIN polli_usage_activity a ON a.id = r.matched_activity_id
            WHERE (r.module_key = 'swarmish' AND r.module_run_id = ?)
               OR (r.parent_module_key = 'swarmish' AND r.parent_module_run_id = ?)
        ";
        $params = [(string)$swarmishRunId, (string)$swarmishRunId];

        $childIds = array_values(array_unique(array_filter(array_map('intval', array_keys($childSplashToItemMap)), fn($x) => $x > 0)));
        if (!empty($childIds)) {
            $ph = implode(',', array_fill(0, count($childIds), '?'));
            $sql .= " OR (r.module_key = 'splash' AND r.module_run_id IN ({$ph}))";
            foreach ($childIds as $cid) {
                $params[] = (string)$cid;
            }
        }
        $sql .= " ORDER BY r.started_at_ms ASC, r.id ASC";

        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        $syncRow = $this->pdo->query("SELECT * FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $runSummary = $this->initSummaryEnvelope($syncRow, $runCreatedAt, $runFinishedAt);
        $runSummary['split_cost_pollen'] = 0.0;
        $runSummary['items_cost_pollen'] = 0.0;
        $runSummary['merge_cost_pollen'] = 0.0;

        $splitBucket = $this->initBucket();
        $mergeBucket = $this->initBucket();
        $byItem = [];
        $seenIds = [];

        foreach ($rows as $r) {
            $rid = (int)$r['id'];
            if (isset($seenIds[$rid])) continue;
            $seenIds[$rid] = true;

            $reqOut = $this->accumulateSummary($runSummary, $r);
            $cost = $reqOut['cost_pollen'];
            $subRef = (string)($r['sub_ref'] ?? '');

            if ($r['module_key'] === 'swarmish' && $subRef === 'split') {
                if ($cost !== null) $runSummary['split_cost_pollen'] += $cost;
                $this->accumulateBucket($splitBucket, $reqOut);
                continue;
            }
            if ($r['module_key'] === 'swarmish' && $subRef === 'merge') {
                if ($cost !== null) $runSummary['merge_cost_pollen'] += $cost;
                $this->accumulateBucket($mergeBucket, $reqOut);
                continue;
            }

            if ($cost !== null) $runSummary['items_cost_pollen'] += $cost;

            $itemId = 0;
            if (preg_match('/(?:^|\|)item:(\d+)/', $subRef, $mi)) {
                $itemId = (int)$mi[1];
            } elseif ($r['module_key'] === 'splash' && isset($childSplashToItemMap[(int)$r['module_run_id']])) {
                $itemId = (int)$childSplashToItemMap[(int)$r['module_run_id']];
            }

            if ($itemId > 0) {
                if (!isset($byItem[$itemId])) {
                    $byItem[$itemId] = $this->initBucket() + ['by_role' => []];
                }
                $this->accumulateBucket($byItem[$itemId], $reqOut);

                if (preg_match('/(?:^|\|)role:(\d+)/', $subRef, $mr)) {
                    $roleOrder = (int)$mr[1];
                    if (!isset($byItem[$itemId]['by_role'][$roleOrder])) {
                        $byItem[$itemId]['by_role'][$roleOrder] = $this->initBucket();
                    }
                    $this->accumulateBucket($byItem[$itemId]['by_role'][$roleOrder], $reqOut);
                }
            }
        }

        return [
            'run_summary' => $runSummary,
            'split' => $splitBucket['calls'] > 0 ? $splitBucket : null,
            'merge' => $mergeBucket['calls'] > 0 ? $mergeBucket : null,
            'by_item' => $byItem,
        ];
    }

    public function getChatSessionBreakdown(string $sessionId, array $extraMapRunIds = []): array
    {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            $syncRow = $this->pdo->query("SELECT * FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
            return [
                'run_summary' => $this->initSummaryEnvelope($syncRow, null, null),
                'requests' => [],
            ];
        }

        $sql = "
            SELECT r.*, a.event_at_utc AS act_utc, a.model AS act_model, a.cost_pollen AS act_cost
            FROM polli_request_log r
            LEFT JOIN polli_usage_activity a ON a.id = r.matched_activity_id
            WHERE (r.module_key = 'chatty' AND r.module_run_id = ?)
               OR (r.parent_module_key = 'chatty' AND r.parent_module_run_id = ?)
        ";
        $params = [$sessionId, $sessionId];

        $mrIds = array_values(array_unique(array_filter(array_map('intval', $extraMapRunIds), fn($x) => $x > 0)));
        if (!empty($mrIds)) {
            $ph = implode(',', array_fill(0, count($mrIds), '?'));
            $sql .= " OR (r.media_type = 'image' AND r.module_run_id IN ({$ph}))";
            foreach ($mrIds as $mrId) {
                $params[] = (string)$mrId;
            }
        }
        $sql .= " ORDER BY r.started_at_ms ASC, r.id ASC";

        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        $syncRow = $this->pdo->query("SELECT * FROM polli_sync_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $summary = $this->initSummaryEnvelope($syncRow, null, null);
        $summary['audio_cost_pollen'] = 0.0;
        $requests = [];
        $seen = [];

        foreach ($rows as $r) {
            $rid = (int)$r['id'];
            if (isset($seen[$rid])) continue;
            $seen[$rid] = true;
            $reqOut = $this->accumulateSummary($summary, $r);
            if ($reqOut['media_type'] === 'audio' && $reqOut['cost_pollen'] !== null) {
                $summary['audio_cost_pollen'] += (float)$reqOut['cost_pollen'];
            }
            $requests[] = $reqOut;
        }

        return [
            'run_summary' => $summary,
            'requests' => $requests,
        ];
    }

    private function initBucket(): array
    {
        return [
            'calls' => 0,
            'matched_calls' => 0,
            'cost_pollen' => 0.0,
            'has_cost' => false,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'cached_tokens' => 0,
            'total_tokens' => 0,
            'models_used' => [],
            'requests' => [],
        ];
    }

    private function initSummaryEnvelope(array $syncRow, ?string $runCreatedAt, ?string $runFinishedAt): array
    {
        $summary = [
            'total_calls' => 0,
            'matched_calls' => 0,
            'unmatched_calls' => 0,
            'failed_calls' => 0,
            'total_cost_pollen' => 0.0,
            'text_cost_pollen' => 0.0,
            'image_cost_pollen' => 0.0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'cached_tokens' => 0,
            'total_tokens' => 0,
            'account_balance' => [
                'total' => isset($syncRow['balance_total']) ? (float)$syncRow['balance_total'] : null,
                'tier' => isset($syncRow['balance_tier']) ? (float)$syncRow['balance_tier'] : null,
                'paid' => isset($syncRow['balance_paid']) ? (float)$syncRow['balance_paid'] : null,
            ],
            'last_sync_at' => !empty($syncRow['last_usage_sync_at']) ? (int)$syncRow['last_usage_sync_at'] : null,
            'sync_error' => $syncRow['last_error'] ?? null,
            'unattributed_window_activity' => [],
        ];

        if ($runCreatedAt) {
            $startTs = strtotime($runCreatedAt . ' UTC');
            $endTs = $runFinishedAt ? strtotime($runFinishedAt . ' UTC') : time();
            if ($startTs !== false && $endTs !== false) {
                $uSt = $this->pdo->prepare("
                    SELECT id, event_ts_ms, event_at_utc, model, request_type, prompt_tokens, completion_tokens, total_tokens, cost_pollen, duration_ms
                    FROM polli_usage_activity
                    WHERE matched_request_id IS NULL
                      AND event_ts_ms BETWEEN ? AND ?
                    ORDER BY event_ts_ms ASC
                    LIMIT 50
                ");
                $uSt->execute([($startTs - 2) * 1000, ($endTs + 15) * 1000]);
                $summary['unattributed_window_activity'] = $uSt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        return $summary;
    }

    private function accumulateSummary(array &$summary, array $r): array
    {
        $cost = $r['billed_cost_pollen'] !== null ? (float)$r['billed_cost_pollen'] : ($r['header_cost_pollen'] !== null ? (float)$r['header_cost_pollen'] : null);
        $isMatched = !empty($r['matched_activity_id']) || ($r['header_cost_pollen'] !== null && (float)$r['header_cost_pollen'] > 0);
        $isImage = ($r['media_type'] === 'image');

        $pTok = (int)($r['prompt_tokens'] ?? 0);
        $cTok = (int)($r['completion_tokens'] ?? 0);
        $tTok = (int)($r['total_tokens'] ?? ($pTok + $cTok));
        $caTok = (int)($r['cached_tokens'] ?? 0);

        $summary['total_calls']++;
        if ($isMatched) $summary['matched_calls']++;
        else $summary['unmatched_calls']++;
        if ($r['status'] !== 'ok') $summary['failed_calls']++;
        if ($cost !== null) {
            $summary['total_cost_pollen'] += $cost;
            if ($isImage) $summary['image_cost_pollen'] += $cost;
            else $summary['text_cost_pollen'] += $cost;
        }
        $summary['prompt_tokens'] += $pTok;
        $summary['completion_tokens'] += $cTok;
        $summary['cached_tokens'] += $caTok;
        $summary['total_tokens'] += $tTok;

        $mdl = trim((string)($r['resolved_model'] ?: $r['requested_model'] ?: ''));
        return [
            'id' => (int)$r['id'],
            'module_key' => $r['module_key'],
            'module_run_id' => $r['module_run_id'],
            'sub_ref' => $r['sub_ref'],
            'provider' => $r['provider'],
            'media_type' => $r['media_type'],
            'model' => $mdl,
            'requested_model' => $r['requested_model'],
            'http_code' => $r['http_code'] !== null ? (int)$r['http_code'] : null,
            'status' => $r['status'],
            'error_text' => $r['error_text'],
            'req_bytes' => (int)$r['req_bytes'],
            'resp_bytes' => (int)$r['resp_bytes'],
            'prompt_tokens' => $r['prompt_tokens'] !== null ? (int)$r['prompt_tokens'] : null,
            'completion_tokens' => $r['completion_tokens'] !== null ? (int)$r['completion_tokens'] : null,
            'total_tokens' => $r['total_tokens'] !== null ? (int)$r['total_tokens'] : null,
            'cached_tokens' => $r['cached_tokens'] !== null ? (int)$r['cached_tokens'] : null,
            'reasoning_tokens' => $r['reasoning_tokens'] !== null ? (int)$r['reasoning_tokens'] : null,
            'cost_pollen' => $cost,
            'match_confidence' => $r['match_confidence'] ?: 'unmatched',
            'started_at_ms' => (int)$r['started_at_ms'],
            'duration_ms' => (int)$r['duration_ms'],
        ];
    }

    private function accumulateBucket(array &$b, array $reqOut): void
    {
        $b['calls']++;
        if ($reqOut['cost_pollen'] !== null) {
            $b['cost_pollen'] += $reqOut['cost_pollen'];
            $b['has_cost'] = true;
            $b['matched_calls']++;
        }
        $pTok = (int)($reqOut['prompt_tokens'] ?? 0);
        $cTok = (int)($reqOut['completion_tokens'] ?? 0);
        $tTok = (int)($reqOut['total_tokens'] ?? ($pTok + $cTok));
        $caTok = (int)($reqOut['cached_tokens'] ?? 0);
        $b['prompt_tokens'] += $pTok;
        $b['completion_tokens'] += $cTok;
        $b['cached_tokens'] += $caTok;
        $b['total_tokens'] += $tTok;
        if ($reqOut['model'] !== '' && !in_array($reqOut['model'], $b['models_used'], true)) {
            $b['models_used'][] = $reqOut['model'];
        }
        $b['requests'][] = $reqOut;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function extractUsageFromHeaders(array $headers): array
    {
        $filtered = [];
        $cost = null;
        $pTok = null;
        $cTok = null;
        $tTok = null;
        $caTok = null;
        $reqId = null;

        foreach ($headers as $k => $v) {
            $lk = strtolower((string)$k);
            if (str_starts_with($lk, 'x-usage') || str_starts_with($lk, 'x-pollinations') || in_array($lk, ['x-request-id', 'cf-ray', 'x-cache', 'link'], true)) {
                $filtered[$lk] = $v;
            }
            if ($lk === 'x-request-id' && $reqId === null) {
                $reqId = trim((string)$v);
            }
            if (in_array($lk, ['x-usage-cost', 'x-usage-total-cost', 'x-usage-pollen', 'x-usage-cost-usd'], true) && is_numeric($v)) {
                $fv = (float)$v;
                if ($cost === null || ($cost <= 0 && $fv > 0)) {
                    $cost = $fv;
                }
            } elseif (in_array($lk, ['x-usage-prompt-tokens', 'x-usage-input-tokens', 'x-usage-prompt-text-tokens', 'x-usage-input-text-tokens'], true) && is_numeric($v)) {
                $pTok = (int)$v;
            } elseif (in_array($lk, ['x-usage-completion-tokens', 'x-usage-output-tokens', 'x-usage-completion-text-tokens', 'x-usage-output-text-tokens'], true) && is_numeric($v)) {
                $cTok = (int)$v;
            } elseif ($lk === 'x-usage-total-tokens' && is_numeric($v)) {
                $tTok = (int)$v;
            } elseif (in_array($lk, ['x-usage-cached-tokens', 'x-usage-prompt-cached-tokens', 'x-usage-cache-read-tokens'], true) && is_numeric($v)) {
                $caTok = (int)$v;
            }
        }

        return [
            'filtered_headers' => $filtered,
            'cost_pollen' => $cost,
            'prompt_tokens' => $pTok,
            'completion_tokens' => $cTok,
            'total_tokens' => $tTok,
            'cached_tokens' => $caTok,
            'request_id' => $reqId,
        ];
    }

    private function extractCostFromRow(array $row): float
    {
        foreach (['cost', 'total_cost', 'price', 'pollen', 'spend', 'billed', 'amount'] as $k) {
            if (isset($row[$k]) && !is_array($row[$k])) {
                $v = $this->parseFloatLike($row[$k]);
                if ($v !== null && $v > 0) return $v;
            }
        }
        foreach ($row as $k => $val) {
            if (!is_array($val)) {
                $lk = strtolower((string)$k);
                if (str_contains($lk, 'cost') || str_contains($lk, 'price') || str_contains($lk, 'pollen')) {
                    $v = $this->parseFloatLike($val);
                    if ($v !== null && $v > 0) return $v;
                }
            }
        }
        foreach ($row as $val) {
            if (is_array($val)) {
                foreach ($val as $sk => $sv) {
                    if (!is_array($sv)) {
                        $lsk = strtolower((string)$sk);
                        if (str_contains($lsk, 'cost') || str_contains($lsk, 'price') || str_contains($lsk, 'pollen')) {
                            $v = $this->parseFloatLike($sv);
                            if ($v !== null && $v > 0) return $v;
                        }
                    }
                }
            }
        }
        return 0.0;
    }

    private function repairZeroCostsFromRaw(): void
    {
        try {
            $st = $this->pdo->query("SELECT id, raw_json FROM polli_usage_activity WHERE cost_pollen = 0 ORDER BY id DESC LIMIT 300");
            $upd = $this->pdo->prepare("UPDATE polli_usage_activity SET cost_pollen = ? WHERE id = ?");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $dec = json_decode((string)$row['raw_json'], true);
                if (!is_array($dec)) continue;
                $c = $this->extractCostFromRow($dec);
                if ($c > 0) {
                    $upd->execute([$c, (int)$row['id']]);
                }
            }
            // Clear any unconfirmed zero header_cost_pollen so reconcileRequests can populate exact billing
            $this->pdo->exec("UPDATE polli_request_log SET billed_cost_pollen = NULL, match_confidence = NULL WHERE matched_activity_id IS NULL AND billed_cost_pollen = 0");
            // Keep matched polli_request_log rows in sync with repaired activity costs
            $this->pdo->exec("
                UPDATE polli_request_log r
                JOIN polli_usage_activity a ON a.id = r.matched_activity_id
                SET r.billed_cost_pollen = a.cost_pollen
                WHERE a.cost_pollen > 0 AND (r.billed_cost_pollen IS NULL OR r.billed_cost_pollen <> a.cost_pollen)
            ");
        } catch (\Throwable $e) {}
    }

    private function parseFloatLike($val): ?float
    {
        if (is_int($val) || is_float($val)) return (float)$val;
        if (!is_string($val)) return null;
        $trimmed = trim($val);
        if ($trimmed !== '' && is_numeric($trimmed)) return (float)$trimmed;
        $clean = preg_replace('/[^0-9eE.+\-]+/', '', $trimmed);
        if ($clean === '' || !is_numeric($clean)) return null;
        return (float)$clean;
    }

    private function firstInt(...$vals): ?int
    {
        foreach ($vals as $v) {
            if ($v !== null && $v !== '' && is_numeric($v)) {
                return (int)$v;
            }
        }
        return null;
    }

    private function parseTimestampMs(string $tsRaw): int
    {
        $tsRaw = trim($tsRaw);
        if ($tsRaw === '') return 0;
        if (is_numeric($tsRaw)) {
            $n = (float)$tsRaw;
            return $n > 100000000000 ? (int)$n : (int)round($n * 1000);
        }
        try {
            $dt = new \DateTimeImmutable($tsRaw);
            $sec = (int)$dt->format('U');
            $ms = (int)floor((int)$dt->format('u') / 1000);
            return ($sec * 1000) + $ms;
        } catch (\Throwable $e) {
            $t = strtotime($tsRaw);
            return $t !== false ? ($t * 1000) : 0;
        }
    }

    private function unwrapUsageRows($data): array
    {
        if (!is_array($data)) return [];
        if (array_is_list($data)) return $data;
        foreach (['data', 'usage', 'items'] as $k) {
            if (isset($data[$k]) && is_array($data[$k])) return $data[$k];
        }
        return [];
    }

    private function getModelAliasMap(): array
    {
        if (self::$modelAliasMap !== null) return self::$modelAliasMap;

        $map = [];
        $cacheFile = $this->projectRoot . '/temp/pollinations_all_models_cache.json';
        $catalog = null;
        if (is_readable($cacheFile) && (time() - @filemtime($cacheFile)) < 3600) {
            $catalog = json_decode((string)@file_get_contents($cacheFile), true);
        }
        if (!is_array($catalog)) {
            $res = $this->httpGetJson('https://gen.pollinations.ai/models', '', 3);
            if ($res['ok'] && is_array($res['data'])) {
                $catalog = isset($res['data']['data']) && is_array($res['data']['data']) ? $res['data']['data'] : $res['data'];
                if (!is_dir(dirname($cacheFile))) @mkdir(dirname($cacheFile), 0775, true);
                @file_put_contents($cacheFile, json_encode($catalog));
            }
        }
        if (is_array($catalog)) {
            foreach ($catalog as $item) {
                if (!is_array($item)) continue;
                $id = strtolower(trim((string)($item['id'] ?? $item['name'] ?? '')));
                if ($id === '') continue;
                $map[$id] = $id;
                if (!empty($item['name'])) {
                    $map[strtolower(trim((string)$item['name']))] = $id;
                }
                foreach ((array)($item['aliases'] ?? []) as $al) {
                    $alL = strtolower(trim((string)$al));
                    if ($alL !== '') $map[$alL] = $id;
                }
            }
        }
        self::$modelAliasMap = $map;
        return $map;
    }

    private function canonicalModel(string $model, array $aliasMap): string
    {
        $l = strtolower(trim($model));
        if ($l === '') return '';
        return $aliasMap[$l] ?? $l;
    }

    private function scoreModelMatch(string $reqCanon1, string $reqCanon2, string $reqRaw, string $actCanon, string $actRaw): int
    {
        $actL = strtolower(trim($actRaw));
        if ($actCanon === '' && $actL === '') return 0;

        if ($reqCanon1 !== '' && ($reqCanon1 === $actCanon || $reqCanon1 === $actL)) return 50;
        if ($reqCanon2 !== '' && ($reqCanon2 === $actCanon || $reqCanon2 === $actL)) return 48;

        $reqRawL = strtolower(trim($reqRaw));
        if ($reqRawL !== '' && $actL !== '' && (str_contains($actL, $reqRawL) || str_contains($reqRawL, $actL))) {
            return 34;
        }
        $reqBase = strtolower(trim((string)preg_replace('#^.*/#', '', $reqRaw)));
        $actBase = strtolower(trim((string)preg_replace('#^.*/#', '', $actL)));
        if ($reqBase !== '' && $actBase !== '') {
            if ($reqBase === $actBase) return 40;
            if (str_contains($actBase, $reqBase) || str_contains($reqBase, $actBase)) return 28;
        }
        return 0;
    }

    private function saveSyncState(?float $balTotal, ?float $balTier, ?float $balPaid, ?string $source, ?string $err): void
    {
        $now = time();
        $balTs = ($balTotal !== null) ? $now : 0;
        $this->pdo->prepare("
            INSERT INTO polli_sync_state (id, last_usage_sync_at, last_balance_sync_at, balance_total, balance_tier, balance_paid, sync_source, last_error)
            VALUES (1, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                last_usage_sync_at = VALUES(last_usage_sync_at),
                last_balance_sync_at = IF(VALUES(balance_total) IS NOT NULL, VALUES(last_balance_sync_at), last_balance_sync_at),
                balance_total = COALESCE(VALUES(balance_total), balance_total),
                balance_tier = COALESCE(VALUES(balance_tier), balance_tier),
                balance_paid = COALESCE(VALUES(balance_paid), balance_paid),
                sync_source = COALESCE(VALUES(sync_source), sync_source),
                last_error = VALUES(last_error)
        ")->execute([$now, $balTs, $balTotal, $balTier, $balPaid, $source, $err]);
    }

    private function httpGetJson(string $url, string $token, int $timeoutSec): array
    {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeoutSec),
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            return ['ok' => false, 'http_code' => $code, 'error' => $err ?: 'cURL error', 'data' => null];
        }
        $dec = json_decode($resp, true);
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'http_code' => $code, 'error' => "HTTP {$code}", 'data' => $dec];
        }
        return ['ok' => true, 'http_code' => $code, 'error' => null, 'data' => $dec];
    }

    private function getPollinationsApiKey(): string
    {
        $env = getenv('POLLINATIONS_API_KEY');
        if (is_string($env) && trim($env) !== '') return trim($env);
        $path = $this->projectRoot . '/token/.pollinationsaitoken';
        if (is_readable($path)) {
            $t = trim((string)@file_get_contents($path));
            if ($t !== '') return $t;
        }
        return '';
    }
}