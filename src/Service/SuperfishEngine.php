<?php
// src/Service/SuperfishEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// SUPERFISH 🐳 — Configurable QA & Self-Healing Supervisor Engine
// Manages per-module supervisor policies (stored in DB, editable via
// public/superfish.php) and executes bounded-but-capable AgentLoopEngine
// rescue/QA sessions for non-technical self-healing across SAGE modules.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

require_once __DIR__ . '/AgentToolService.php';
require_once __DIR__ . '/AgentLoopEngine.php';
require_once __DIR__ . '/RecipeEngine.php';

class SuperfishEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private static bool $schemaReady = false;

    public const MANAGED_MODULES = [
        'wtf',
        'swarmish',
        'splash',
        'splashu',
        'wrish',
        'sqlish',
        'agentish',
    ];

    public const TRIGGER_MODES = [
        'off',
        'on_failure',
        'qa_on_run_end',
        'qa_every_step',
    ];

    public const DEFAULT_MODEL = 'deepseek/deepseek-v4.1-flash-1017';
    public const DEFAULT_MAX_STEPS = 100;
    public const DEFAULT_MAX_SECONDS = 600;
    public const DEFAULT_MAX_RESCUES = 2;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        if (self::$schemaReady) return;

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `superfish_policies` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `module_key` VARCHAR(40) NOT NULL,
                `trigger_mode` VARCHAR(32) NOT NULL DEFAULT 'on_failure',
                `model` VARCHAR(120) NOT NULL DEFAULT 'deepseek/deepseek-v4.1-flash-1017',
                `tool_profile` VARCHAR(32) NOT NULL DEFAULT 'full',
                `tool_protocol` VARCHAR(20) NOT NULL DEFAULT 'auto',
                `tool_loading` VARCHAR(20) NOT NULL DEFAULT 'manifest',
                `max_steps` INT(11) NOT NULL DEFAULT 100,
                `max_seconds` INT(11) NOT NULL DEFAULT 600,
                `max_rescues_per_run` INT(11) NOT NULL DEFAULT 2,
                `recipe_slug` VARCHAR(80) DEFAULT NULL,
                `system_prompt` LONGTEXT DEFAULT NULL,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_superfish_user_mod` (`user_id`, `module_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `superfish_incidents` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `module_key` VARCHAR(40) NOT NULL,
                `target_run_id` VARCHAR(100) NOT NULL DEFAULT '',
                `target_step_ref` VARCHAR(120) DEFAULT NULL,
                `trigger_kind` VARCHAR(32) NOT NULL DEFAULT 'on_failure',
                `status` VARCHAR(32) NOT NULL DEFAULT 'running',
                `error_summary` TEXT DEFAULT NULL,
                `dossier_json` LONGTEXT DEFAULT NULL,
                `resolution_summary` LONGTEXT DEFAULT NULL,
                `steps_taken` INT(11) NOT NULL DEFAULT 0,
                `elapsed_seconds` FLOAT NOT NULL DEFAULT 0,
                `is_generating` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                `finished_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_sf_inc_user` (`user_id`),
                KEY `idx_sf_inc_target` (`module_key`, `target_run_id`),
                KEY `idx_sf_inc_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `superfish_incident_events` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `incident_id` INT(11) NOT NULL,
                `user_id` INT(11) NOT NULL,
                `event_type` VARCHAR(40) NOT NULL,
                `tool_call_id` VARCHAR(100) DEFAULT NULL,
                `tool_name` VARCHAR(100) DEFAULT NULL,
                `tool_calls_json` MEDIUMTEXT DEFAULT NULL,
                `content` MEDIUMTEXT DEFAULT NULL,
                `ts` BIGINT(20) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_sf_ev_inc` (`incident_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

                $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `superfish_settings` (
                `user_id` INT(11) NOT NULL,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                PRIMARY KEY (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");
        self::$schemaReady = true;
    }

            public static function defaultSystemPrompt(): string
    {
        return "You are SUPERFISH, the autonomous Quality Assurance and Self-Healing Supervisor for SAGE.\n"
            . "Your mission is to diagnose and resolve pipeline failures autonomously so non-technical users get a completed run without manual debugging.\n\n"
            . "OPERATING PROTOCOL:\n"
            . "1. USE THE TURN-0 PLAN & STATE BRIEFING FIRST: Your initial prompt already provides the module intent, ordered execution plan, failing step config, error summary, and inline small payloads. Do not re-query metadata you already hold.\n"
            . "2. FULL TOOLKIT OPEN: Prefer clean domain tools (`wtf_*`, `continuity_*`, `recipe_get_generator_passes`, `superfish_commit_*`) first; `run_shell`, `query_db_readonly`, `query_db`, and file tools are all available whenever genuinely needed.\n"
            . "3. REPAIR & COMPLETE THE WORK:\n"
            . "   - Diagnose why the step failed and fix the root cause (e.g. malformed JSON, missing wrapper key, truncated prose, bad context mapping, or failed generation), then verify your fix.\n"
            . "   - Record completion with the module's exit tool:\n"
            . "     * `wtf` -> `superfish_commit_wtf_step` (once you have performed/repaired the step's work and have its summary + context patch), OR `wtf_control_run(action='retry_step')` if you repaired an external config/file for WTF to re-run.\n"
            . "     * `splash` -> `superfish_commit_splash_role`\n"
            . "     * `swarmish` -> `superfish_commit_swarmish_item`\n"
            . "     * `wrish` -> `superfish_commit_wrish_step`\n"
            . "   - Only call `superfish_escalate_to_human` as a true last resort when external credentials/credits are dead or required source content is genuinely missing from the system.\n"
            . "4. CONCLUDE CLEARLY: End your final message with `VERDICT: RESCUED`, `VERDICT: QA_PASSED`, `VERDICT: QA_FIXED`, or `VERDICT: ESCALATED` and a brief plain-English summary.";
    }

    public function ensureDefaultPolicies(int $userId): void
    {
        $ins = $this->pdo->prepare("
            INSERT IGNORE INTO superfish_policies
                (user_id, module_key, trigger_mode, model, tool_profile, tool_protocol, tool_loading, max_steps, max_seconds, max_rescues_per_run, recipe_slug, system_prompt)
            VALUES (?, ?, ?, ?, 'full', 'auto', 'manifest', ?, ?, ?, NULL, ?)
        ");

        $defaultPrompt = self::defaultSystemPrompt();
        foreach (self::MANAGED_MODULES as $mod) {
            // Default: on_failure enabled for production pipelines; agentish off to prevent recursive agent loops unless explicitly enabled
            $mode = ($mod === 'agentish') ? 'off' : 'on_failure';
            $ins->execute([
                $userId,
                $mod,
                $mode,
                self::DEFAULT_MODEL,
                self::DEFAULT_MAX_STEPS,
                self::DEFAULT_MAX_SECONDS,
                self::DEFAULT_MAX_RESCUES,
                $defaultPrompt,
            ]);
        }
    }

    public function listPolicies(int $userId): array
    {
        $this->ensureDefaultPolicies($userId);
        $stmt = $this->pdo->prepare("SELECT * FROM superfish_policies WHERE user_id = ? ORDER BY FIELD(module_key, 'wtf','swarmish','splash','splashu','wrish','sqlish','agentish'), module_key ASC");
        $stmt->execute([$userId]);
        return array_map([$this, 'hydratePolicy'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function getPolicy(int $userId, string $moduleKey): array
    {
        $this->ensureDefaultPolicies($userId);
        $stmt = $this->pdo->prepare("SELECT * FROM superfish_policies WHERE user_id = ? AND module_key = ? LIMIT 1");
        $stmt->execute([$userId, $moduleKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return [
                'user_id' => $userId,
                'module_key' => $moduleKey,
                'trigger_mode' => 'on_failure',
                'model' => self::DEFAULT_MODEL,
                'tool_profile' => 'full',
                'tool_protocol' => 'auto',
                'tool_loading' => 'manifest',
                'max_steps' => self::DEFAULT_MAX_STEPS,
                'max_seconds' => self::DEFAULT_MAX_SECONDS,
                'max_rescues_per_run' => self::DEFAULT_MAX_RESCUES,
                'recipe_slug' => null,
                'system_prompt' => self::defaultSystemPrompt(),
            ];
        }
        return $this->hydratePolicy($row);
    }

    private function hydratePolicy(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['user_id'] = (int)$row['user_id'];
        $row['max_steps'] = max(1, min(200, (int)$row['max_steps']));
        $row['max_seconds'] = max(10, min(3600, (int)$row['max_seconds']));
        $row['max_rescues_per_run'] = max(0, min(20, (int)$row['max_rescues_per_run']));
        return $row;
    }

    public function savePolicy(int $userId, array $p): array
    {
        $this->ensureDefaultPolicies($userId);
        $mod = strtolower(trim((string)($p['module_key'] ?? '')));
        if (!in_array($mod, self::MANAGED_MODULES, true)) {
            throw new Exception("Unknown module_key '{$mod}'.");
        }

        $mode = strtolower(trim((string)($p['trigger_mode'] ?? 'on_failure')));
        if (!in_array($mode, self::TRIGGER_MODES, true)) $mode = 'on_failure';

        $model = trim((string)($p['model'] ?? '')) ?: self::DEFAULT_MODEL;
        $profile = strtolower(trim((string)($p['tool_profile'] ?? 'full')));
        if (!in_array($profile, AgentLoopEngine::TOOL_PROFILES, true)) $profile = 'full';

        $protocol = strtolower(trim((string)($p['tool_protocol'] ?? 'auto')));
        if (!in_array($protocol, ['auto', 'native', 'prompt'], true)) $protocol = 'auto';

        $loading = strtolower(trim((string)($p['tool_loading'] ?? 'manifest')));
        if (!in_array($loading, ['manifest', 'all'], true)) $loading = 'manifest';

        $maxSteps = max(1, min(200, (int)($p['max_steps'] ?? self::DEFAULT_MAX_STEPS)));
        $maxSeconds = max(10, min(3600, (int)($p['max_seconds'] ?? self::DEFAULT_MAX_SECONDS)));
        $maxRescues = max(0, min(20, (int)($p['max_rescues_per_run'] ?? self::DEFAULT_MAX_RESCUES)));
        $recipeSlug = trim((string)($p['recipe_slug'] ?? '')) ?: null;
        $sysPrompt = trim((string)($p['system_prompt'] ?? '')) ?: self::defaultSystemPrompt();

        $stmt = $this->pdo->prepare("
            INSERT INTO superfish_policies
                (user_id, module_key, trigger_mode, model, tool_profile, tool_protocol, tool_loading, max_steps, max_seconds, max_rescues_per_run, recipe_slug, system_prompt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                trigger_mode=VALUES(trigger_mode), model=VALUES(model), tool_profile=VALUES(tool_profile),
                tool_protocol=VALUES(tool_protocol), tool_loading=VALUES(tool_loading),
                max_steps=VALUES(max_steps), max_seconds=VALUES(max_seconds),
                max_rescues_per_run=VALUES(max_rescues_per_run), recipe_slug=VALUES(recipe_slug),
                system_prompt=VALUES(system_prompt)
        ");
        $stmt->execute([
            $userId, $mod, $mode, $model, $profile, $protocol, $loading,
            $maxSteps, $maxSeconds, $maxRescues, $recipeSlug, $sysPrompt
        ]);

        return $this->getPolicy($userId, $mod);
    }

    public function resetPoliciesToDefaults(int $userId): array
    {
        $this->pdo->prepare("DELETE FROM superfish_policies WHERE user_id = ?")->execute([$userId]);
        $this->ensureDefaultPolicies($userId);
        return $this->listPolicies($userId);
    }

    // ── INCIDENTS ────────────────────────────────────────────────────────────

    public function listIncidentsPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $c = $this->pdo->prepare("SELECT COUNT(*) FROM superfish_incidents WHERE user_id = ?");
        $c->execute([$userId]);
        $total = (int)$c->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT id, module_key, target_run_id, target_step_ref, trigger_kind, status, error_summary, steps_taken, elapsed_seconds, is_generating, created_at, updated_at
            FROM superfish_incidents
            WHERE user_id = ?
            ORDER BY id DESC LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'incidents' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    public function getIncident(int $userId, int $incidentId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM superfish_incidents WHERE id = ? AND user_id = ?");
        $stmt->execute([$incidentId, $userId]);
        $inc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inc) return null;

        $inc['id'] = (int)$inc['id'];
        $inc['is_generating'] = (bool)$inc['is_generating'];
        $inc['dossier'] = json_decode((string)($inc['dossier_json'] ?? '{}'), true) ?: [];

        $evStmt = $this->pdo->prepare("SELECT * FROM superfish_incident_events WHERE incident_id = ? ORDER BY id ASC");
        $evStmt->execute([$incidentId]);
        $events = $evStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($events as &$ev) {
            $ev['id'] = (int)$ev['id'];
            $ev['tool_calls'] = !empty($ev['tool_calls_json']) ? (json_decode((string)$ev['tool_calls_json'], true) ?: []) : [];
        }
        unset($ev);
        $inc['events'] = $events;
        return $inc;
    }

    public function countRescuesForRun(int $userId, string $moduleKey, string $targetRunId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM superfish_incidents
            WHERE user_id = ? AND module_key = ? AND target_run_id = ? AND trigger_kind = 'on_failure'
        ");
        $stmt->execute([$userId, $moduleKey, $targetRunId]);
        return (int)$stmt->fetchColumn();
    }

    public function createIncident(
        int $userId,
        string $moduleKey,
        string $targetRunId,
        string $targetStepRef,
        string $triggerKind,
        string $errorSummary,
        array $dossier = [],
        bool $async = true
    ): array {
        $policy = $this->getPolicy($userId, $moduleKey);
        if ($triggerKind === 'on_failure' && $policy['max_rescues_per_run'] > 0) {
            $priorCount = $this->countRescuesForRun($userId, $moduleKey, $targetRunId);
            if ($priorCount >= $policy['max_rescues_per_run']) {
                throw new Exception("Superfish rescue circuit breaker reached ({$priorCount}/{$policy['max_rescues_per_run']}) for {$moduleKey} #{$targetRunId}.");
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO superfish_incidents
                (user_id, module_key, target_run_id, target_step_ref, trigger_kind, status, error_summary, dossier_json, is_generating)
            VALUES (?, ?, ?, ?, ?, 'running', ?, ?, 1)
        ");
        $stmt->execute([
            $userId,
            $moduleKey,
            $targetRunId,
            $targetStepRef,
            $triggerKind,
            $errorSummary,
            json_encode($dossier, JSON_UNESCAPED_UNICODE),
        ]);
        $incidentId = (int)$this->pdo->lastInsertId();

        if ($async) {
            $this->dispatchViaPyApi($incidentId, $userId);
            return $this->getIncident($userId, $incidentId);
        }

        $this->executeIncident($userId, $incidentId);
        return $this->getIncident($userId, $incidentId);
    }

    public function stopIncident(int $userId, int $incidentId): array
    {
        $this->pdo->prepare("UPDATE superfish_incidents SET status='failed', resolution_summary=COALESCE(NULLIF(resolution_summary,''), 'Stopped manually by user.'), is_generating=0, finished_at=NOW() WHERE id=? AND user_id=?")
            ->execute([$incidentId, $userId]);
        return $this->getIncident($userId, $incidentId);
    }

    public function dispatchViaPyApi(int $incidentId, int $userId): void
    {
        $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? (getenv('WORDNET_PYAPI_URL') ?: 'http://127.0.0.1:8009'), '/');
        $ch = curl_init($pyapiUrl . '/aiprovider/superfish_bg');
        curl_setopt_array($ch, [
            CURLOPT_POST => 1,
            CURLOPT_POSTFIELDS => json_encode(['incident_id' => $incidentId, 'user_id' => $userId], JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code < 200 || $code >= 300) {
            throw new Exception("PyAPI dispatch failed for /aiprovider/superfish_bg: " . ($err ?: "HTTP {$code}"));
        }
    }

    // ── EXECUTION (Runs AgentLoopEngine with Full Policy Config) ─────────────

    public function executeIncident(int $userId, int $incidentId): void
    {
        $inc = $this->getIncident($userId, $incidentId);
        if (!$inc) throw new Exception("Superfish Incident #{$incidentId} not found.");
        $policy = $this->getPolicy($userId, $inc['module_key']);

        $prevSfFlag = $GLOBALS['spw_in_superfish'] ?? null;
        $GLOBALS['spw_in_superfish'] = true;
        if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(__DIR__ . '/PolliTelemetry.php')) {
            require_once __DIR__ . '/PolliTelemetry.php';
        }
        $sfTel = false;
        if (class_exists('\App\Service\PolliTelemetry', false)) {
            $sfCtx = [
                'user_id' => $userId,
                'module_key' => 'superfish',
                'module_run_id' => (string)$incidentId,
                'sub_ref' => "inc:{$incidentId}",
            ];
            if ($inc['module_key'] === 'wtf' && is_numeric($inc['target_run_id'])) {
                $sfCtx['wtf_run_id'] = (int)$inc['target_run_id'];
                if (preg_match('/Step\s*#(\d+)/i', (string)($inc['target_step_ref'] ?? ''), $sm)) {
                    $sfCtx['wtf_step_id'] = (int)$sm[1];
                }
            }
            \App\Service\PolliTelemetry::pushContext($sfCtx);
            $sfTel = true;
        }
        try {
        $toolService = new AgentToolService();
        $enabledTools = $toolService->listTools($userId, true);
        $modKey = (string)$inc['module_key'];
        foreach ($enabledTools as &$et) {
            $tName = (string)($et['name'] ?? '');
            if (str_starts_with($tName, 'superfish_')) {
                $et['autoload'] = 'always';
            } elseif ($modKey === 'wtf' && (str_starts_with($tName, 'wtf_') || $tName === 'continuity_validate_and_ingest_file')) {
                $et['autoload'] = 'always';
            } elseif (in_array($modKey, ['splash', 'swarmish', 'splashu'], true) && str_starts_with($tName, 'continuity_')) {
                $et['autoload'] = 'always';
            }
        }
        unset($et);

        $sysParts = [trim((string)($policy['system_prompt'] ?: self::defaultSystemPrompt()))];
        $blockedTools = [];

        if (!empty($policy['recipe_slug'])) {
            try {
                $re = new RecipeEngine();
                $loaded = $re->loadRecipe($policy['recipe_slug'], $userId);
                if (!empty($loaded['instructions_md'])) {
                    $sysParts[] = "═══ SUPERFISH RECIPE ({$loaded['slug']}) ═══\n" . $loaded['instructions_md'];
                }
                $reqMap = array_flip($loaded['required_tools'] ?? []);
                foreach ($enabledTools as &$tr) {
                    if (isset($reqMap[$tr['name']])) $tr['autoload'] = 'always';
                }
                unset($tr);
                foreach ($loaded['forbidden_tools'] ?? [] as $ft) {
                    $blockedTools[] = (string)$ft;
                }
            } catch (\Throwable $e) {}
        }

        $taskPrompt = $this->buildIncidentPrompt($inc);
        $tsMs = (int)round(microtime(true) * 1000);
        $this->pdo->prepare("INSERT INTO superfish_incident_events (incident_id, user_id, event_type, content, ts) VALUES (?, ?, 'user', ?, ?)")
            ->execute([$incidentId, $userId, $taskPrompt, $tsMs]);

        $loop = new AgentLoopEngine($this->spw->getAIProvider(), $toolService);
        $res = $loop->run([
            'user_id' => $userId,
            'model' => $policy['model'],
            'system_prompt' => implode("\n\n", $sysParts),
            'messages' => [['role' => 'user', 'content' => $taskPrompt]],
            'tools' => $enabledTools,
            'tool_profile' => $policy['tool_profile'],
            'tool_protocol' => $policy['tool_protocol'],
            'tool_loading' => $policy['tool_loading'],
            'blocked_tools' => $blockedTools,
            'max_steps' => $policy['max_steps'],
            'max_seconds' => $policy['max_seconds'],
            'nudge_conclude_at' => min(30, max(4, (int)$policy['max_steps'] - 4)),
            'on_assistant_message' => function (string $content, array $toolCalls) use ($userId, $incidentId) {
                $tcJson = !empty($toolCalls) ? json_encode($toolCalls, JSON_UNESCAPED_UNICODE) : null;
                $this->pdo->prepare("
                    INSERT INTO superfish_incident_events (incident_id, user_id, event_type, tool_calls_json, content, ts)
                    VALUES (?, ?, 'assistant', ?, ?, ?)
                ")->execute([$incidentId, $userId, $tcJson, $content, (int)round(microtime(true) * 1000)]);
            },
            'on_tool_result' => function (string $tcId, string $toolName, string $resultJson) use ($userId, $incidentId) {
                $this->pdo->prepare("
                    INSERT INTO superfish_incident_events (incident_id, user_id, event_type, tool_call_id, tool_name, content, ts)
                    VALUES (?, ?, 'tool', ?, ?, ?, ?)
                ")->execute([$incidentId, $userId, $tcId, $toolName, $resultJson, (int)round(microtime(true) * 1000)]);
            },
            'should_stop' => function () use ($incidentId): bool {
                $st = $this->pdo->prepare("SELECT status, is_generating FROM superfish_incidents WHERE id = ?");
                $st->execute([$incidentId]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                return !$r || $r['status'] === 'failed' || (int)$r['is_generating'] !== 1;
            },
        ]);

        $finalMsg = (string)($res['final_message'] ?? '');
        $stepsTaken = (int)($res['steps_taken'] ?? 0);
        $elapsed = (float)($res['elapsed_seconds'] ?? 0);
        $loopStatus = $res['status'] ?? 'completed';

        // Inspect actual exit tools called during this incident
        $toolNamesSt = $this->pdo->prepare("SELECT DISTINCT tool_name FROM superfish_incident_events WHERE incident_id = ? AND event_type = 'tool' AND tool_name IS NOT NULL");
        $toolNamesSt->execute([$incidentId]);
        $calledTools = $toolNamesSt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $calledCommit = (bool)array_filter($calledTools, fn($t) => str_starts_with((string)$t, 'superfish_commit_'));
        $calledEscalate = in_array('superfish_escalate_to_human', $calledTools, true);

        // Evaluate explicit VERDICT & exit tools BEFORE $loopStatus so valid escalations/commits aren't overwritten
        $finalStatus = null;
        if (preg_match('/VERDICT:\s*ESCALATED/i', $finalMsg) || $calledEscalate) {
            $finalStatus = 'escalated';
        } elseif (preg_match('/VERDICT:\s*QA_PASSED/i', $finalMsg)) {
            $finalStatus = 'qa_passed';
        } elseif (preg_match('/VERDICT:\s*QA_FIXED/i', $finalMsg)) {
            $finalStatus = 'qa_fixed';
        } elseif (preg_match('/VERDICT:\s*RESCUED/i', $finalMsg) || $calledCommit) {
            $finalStatus = 'rescued';
        } elseif (in_array($loopStatus, ['error', 'limit_reached', 'stopped'], true)) {
            $finalStatus = 'failed';
        } else {
            // Completed without calling commit/escalate or emitting an explicit VERDICT
            $finalStatus = 'failed';
            $finalMsg = trim($finalMsg . "\n\n[Note: Supervisor ended without calling a commit/escalate tool or explicit VERDICT.]");
        }

        if (trim($finalMsg) === '') {
            $lastEvSt = $this->pdo->prepare("SELECT event_type, tool_name, content FROM superfish_incident_events WHERE incident_id = ? AND event_type IN ('assistant','tool') AND TRIM(COALESCE(content,'')) != '' ORDER BY id DESC LIMIT 1");
            $lastEvSt->execute([$incidentId]);
            $lastEv = $lastEvSt->fetch(PDO::FETCH_ASSOC);
            $snippet = $lastEv ? mb_substr(trim((string)$lastEv['content']), 0, 500) : '';
            $finalMsg = "Superfish ended ({$loopStatus}) after {$stepsTaken} step(s) / {$elapsed}s." . ($snippet !== '' ? "\nLast trace: {$snippet}" : '');
        }

        $this->pdo->prepare("
            UPDATE superfish_incidents
            SET status=?, resolution_summary=?, steps_taken=?, elapsed_seconds=?, is_generating=0, finished_at=NOW()
            WHERE id=?
        ")->execute([$finalStatus, $finalMsg, $stepsTaken, $elapsed, $incidentId]);
        } finally {
            if ($sfTel) \App\Service\PolliTelemetry::popContext();
            $GLOBALS['spw_in_superfish'] = $prevSfFlag;
        }
    }

    // ── HOOK HELPERS & DOMAIN TOOLS ──────────────────────────────────────────

        public function isGlobalEnabled(int $userId): bool
    {
        $stmt = $this->pdo->prepare("SELECT is_enabled FROM superfish_settings WHERE user_id = ?");
        $stmt->execute([$userId]);
        $val = $stmt->fetchColumn();
        return $val === false ? true : (bool)$val;
    }

    public function setGlobalEnabled(int $userId, bool $enabled): bool
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO superfish_settings (user_id, is_enabled)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)
        ");
        $stmt->execute([$userId, $enabled ? 1 : 0]);
        return $enabled;
    }

    public function shouldTrigger(int $userId, string $moduleKey, string $eventKind): bool
    {
        if (!empty($GLOBALS['spw_in_superfish'])) {
            return false;
        }
        if (!$this->isGlobalEnabled($userId)) {
            return false;
        }
        $pol = $this->getPolicy($userId, $moduleKey);
        $mode = $pol['trigger_mode'] ?? 'off';
        if ($mode === 'off') return false;
        if ($eventKind === 'on_failure') {
            return in_array($mode, ['on_failure', 'qa_on_run_end', 'qa_every_step'], true);
        }
        if ($eventKind === 'qa_on_run_end') {
            return in_array($mode, ['qa_on_run_end', 'qa_every_step'], true);
        }
        if ($eventKind === 'qa_every_step') {
            return $mode === 'qa_every_step';
        }
        return false;
    }

    public function rescueOrQaSync(
        int $userId,
        string $moduleKey,
        string $targetRunId,
        string $targetStepRef,
        string $triggerKind,
        string $errorOrNote,
        array $dossier = []
    ): ?array {
        if (!$this->shouldTrigger($userId, $moduleKey, $triggerKind)) {
            return null;
        }
        try {
            return $this->createIncident(
                $userId,
                $moduleKey,
                $targetRunId,
                $targetStepRef,
                $triggerKind,
                $errorOrNote,
                $dossier,
                false // sync inside already-detached background worker
            );
        } catch (\Throwable $e) {
            return null;
        }
    }

        public function inspectIncidentDossier(int $incidentId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM superfish_incidents WHERE id = ?");
        $st->execute([$incidentId]);
        $inc = $st->fetch(PDO::FETCH_ASSOC);
        if (!$inc) throw new Exception("Incident #{$incidentId} not found.");

        $mod = $inc['module_key'];
        $runId = $inc['target_run_id'];
        $state = [];

        if ($mod === 'wtf' && is_numeric($runId)) {
            $r = $this->pdo->prepare("SELECT r.id, r.workflow_id, w.title AS workflow_title, w.description AS workflow_description, r.title, r.status, r.current_step_id, r.context_json FROM wtf_runs r JOIN wtf_workflows w ON w.id = r.workflow_id WHERE r.id = ?");
            $r->execute([(int)$runId]);
            $runRow = $r->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($runRow) {
                $ctx = json_decode((string)($runRow['context_json'] ?? '{}'), true) ?: [];
                unset($runRow['context_json']);
                $ctxMeta = [];
                foreach ($ctx as $ck => $cv) {
                    $cs = is_string($cv) ? $cv : json_encode($cv, JSON_UNESCAPED_UNICODE);
                    $bytes = strlen((string)$cs);
                    $item = ['key' => $ck, 'type' => is_array($cv) ? 'json' : gettype($cv), 'bytes' => $bytes];
                    if ($bytes <= 4096) $item['value'] = $cv;
                    else $item['preview'] = mb_substr(preg_replace('/\s+/', ' ', (string)$cs), 0, 220, 'UTF-8');
                    $ctxMeta[] = $item;
                }
                $runRow['intent'] = (string)($ctx['intent'] ?? ($runRow['workflow_description'] ?: $runRow['workflow_title']));
                $state['run'] = $runRow;
                $state['context_keys'] = $ctxMeta;
            }
            $steps = $this->pdo->prepare("SELECT id, sort_order, step_key, label, handler_key, config_json, status, attempts, result_summary, error_text FROM wtf_run_steps WHERE run_id = ? ORDER BY sort_order ASC");
            $steps->execute([(int)$runId]);
            $state['steps'] = array_map(function ($s) {
                $s['config'] = json_decode((string)($s['config_json'] ?? '{}'), true) ?: [];
                unset($s['config_json']);
                return $s;
            }, $steps->fetchAll(PDO::FETCH_ASSOC));
        } elseif ($mod === 'splash' && is_numeric($runId)) {
            $r = $this->pdo->prepare("SELECT r.id, r.template_id, t.name AS template_name, t.description AS template_description, r.title, r.status, r.last_error, LENGTH(r.source_text) AS source_bytes, LEFT(r.source_text, 2000) AS source_preview FROM splash_runs r JOIN splash_templates t ON t.id = r.template_id WHERE r.id = ?");
            $r->execute([(int)$runId]);
            $state['run'] = $r->fetch(PDO::FETCH_ASSOC) ?: null;
            $roles = $this->pdo->prepare("SELECT id, sort_order, role_name, generator_config_id, model_override, status, LENGTH(output_text) AS out_bytes, error_text FROM splash_run_roles WHERE run_id = ? ORDER BY sort_order ASC");
            $roles->execute([(int)$runId]);
            $state['roles'] = $roles->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($mod === 'swarmish' && is_numeric($runId)) {
            $r = $this->pdo->prepare("SELECT r.id, r.template_id, t.name AS template_name, t.split_mode, t.target_type, t.target_id, t.merge_mode, r.title, r.model_override, r.status, r.phase, r.items_total, r.items_done, r.items_failed, r.last_error FROM swarmish_runs r JOIN swarmish_templates t ON t.id = r.template_id WHERE r.id = ?");
            $r->execute([(int)$runId]);
            $state['run'] = $r->fetch(PDO::FETCH_ASSOC) ?: null;
            $its = $this->pdo->prepare("SELECT id, item_index, item_key, item_title, resolved_target_type, resolved_target_id, child_run_id, status, progress_text, error_text, LENGTH(output_text) AS out_bytes FROM swarmish_run_items WHERE run_id = ? ORDER BY item_index ASC");
            $its->execute([(int)$runId]);
            $state['items'] = $its->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($mod === 'wrish') {
            $p = $this->pdo->prepare("SELECT id, title, premise, status FROM wrish_plans WHERE session_id = ? ORDER BY id DESC LIMIT 1");
            $p->execute([$runId]);
            $plan = $p->fetch(PDO::FETCH_ASSOC);
            $state['plan'] = $plan;
            if ($plan) {
                $steps = $this->pdo->prepare("SELECT id, step_order, title, purpose, status, LENGTH(result_summary) AS out_bytes FROM wrish_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
                $steps->execute([(int)$plan['id']]);
                $state['steps'] = $steps->fetchAll(PDO::FETCH_ASSOC);
            }
            $ss = $this->pdo->prepare("SELECT model_override, depth, friction_intensity, session_topic FROM wrish_session_settings WHERE session_id = ? LIMIT 1");
            $ss->execute([$runId]);
            $state['session_settings'] = $ss->fetch(PDO::FETCH_ASSOC) ?: null;
        } elseif ($mod === 'splashu') {
            $p = $this->pdo->prepare("SELECT id, title, premise, status FROM splashu_plans WHERE session_id = ? ORDER BY id DESC LIMIT 1");
            $p->execute([$runId]);
            $plan = $p->fetch(PDO::FETCH_ASSOC);
            $state['plan'] = $plan;
            if ($plan) {
                $steps = $this->pdo->prepare("SELECT id, step_order, title, generator_config_id, status, LENGTH(result_summary) AS out_bytes FROM splashu_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
                $steps->execute([(int)$plan['id']]);
                $state['steps'] = $steps->fetchAll(PDO::FETCH_ASSOC);
            }
        } elseif ($mod === 'agentish' && is_numeric($runId)) {
            $r = $this->pdo->prepare("SELECT r.id, r.template_id, t.name AS template_name, r.title, r.status, r.model_override, r.plan_json, r.steps_taken, r.last_error FROM agentish_runs r JOIN agentish_templates t ON t.id = r.template_id WHERE r.id = ?");
            $r->execute([(int)$runId]);
            $state['run'] = $r->fetch(PDO::FETCH_ASSOC) ?: null;
        } elseif ($mod === 'sqlish' && is_numeric($runId)) {
            $r = $this->pdo->prepare("SELECT r.id, r.template_id, t.name AS template_name, t.target_table, t.operation_type, r.status, r.items_extracted, r.items_written, r.items_failed, r.last_error FROM sqlish_runs r JOIN sqlish_op_templates t ON t.id = r.template_id WHERE r.id = ?");
            $r->execute([(int)$runId]);
            $state['run'] = $r->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        return [
            'incident' => [
                'id' => (int)$inc['id'],
                'module_key' => $mod,
                'target_run_id' => $runId,
                'target_step_ref' => $inc['target_step_ref'],
                'trigger_kind' => $inc['trigger_kind'],
                'error_summary' => $inc['error_summary'],
                'dossier' => json_decode((string)($inc['dossier_json'] ?? '{}'), true) ?: [],
            ],
            'live_state' => $state,
        ];
    }

    public function commitSplashRole(int $runId, int $sortOrder, string $outputText): array
    {
        $st = $this->pdo->prepare("SELECT id, role_name FROM splash_run_roles WHERE run_id = ? AND sort_order = ? LIMIT 1");
        $st->execute([$runId, $sortOrder]);
        $role = $st->fetch(PDO::FETCH_ASSOC);
        if (!$role) throw new Exception("Splash role sort_order={$sortOrder} not found on run #{$runId}.");

        $this->pdo->prepare("UPDATE splash_run_roles SET status='done', output_text=?, error_text=NULL, finished_at=NOW() WHERE id=?")
            ->execute([$outputText, (int)$role['id']]);

        $rem = $this->pdo->prepare("SELECT COUNT(*) FROM splash_run_roles WHERE run_id = ? AND status IN ('pending','active','failed')");
        $rem->execute([$runId]);
        $remaining = (int)$rem->fetchColumn();

        if ($remaining === 0) {
            $this->pdo->prepare("UPDATE splash_runs SET status='done', final_output_text=?, last_error=NULL, finished_at=NOW(), is_generating=0 WHERE id=?")
                ->execute([$outputText, $runId]);
        } else {
            $this->pdo->prepare("UPDATE splash_runs SET status='running', last_error=NULL, finished_at=NULL WHERE id=?")
                ->execute([$runId]);
        }

        return ['committed' => true, 'run_id' => $runId, 'sort_order' => $sortOrder, 'remaining_roles' => $remaining];
    }

    public function commitWrishStep(string $sessionId, int $stepOrder, string $outputText): array
    {
        $p = $this->pdo->prepare("SELECT id, user_id FROM wrish_plans WHERE session_id = ? ORDER BY id DESC LIMIT 1");
        $p->execute([$sessionId]);
        $plan = $p->fetch(PDO::FETCH_ASSOC);
        if (!$plan) throw new Exception("No Wrish plan found for session '{$sessionId}'.");

        $st = $this->pdo->prepare("SELECT id, title FROM wrish_plan_steps WHERE plan_id = ? AND step_order = ? LIMIT 1");
        $st->execute([(int)$plan['id'], $stepOrder]);
        $step = $st->fetch(PDO::FETCH_ASSOC);
        if (!$step) throw new Exception("Wrish step_order={$stepOrder} not found.");

        $this->pdo->prepare("UPDATE wrish_plan_steps SET status='done', result_summary=?, completed_at=NOW() WHERE id=?")
            ->execute([$outputText, (int)$step['id']]);

        $nowMs = (int)round(microtime(true) * 1000);
        $userId = (int)$plan['user_id'];
        $this->pdo->prepare("INSERT INTO wrish_conversation (user_id, session_id, role, content, display_content, ts) VALUES (?, ?, 'user', ?, ?, ?)")
            ->execute([$userId, $sessionId, "QUERY:\nWrite this step now: \"{$step['title']}\"", "Write this step now: \"{$step['title']}\" (Superfish rescue)", $nowMs]);
        $this->pdo->prepare("INSERT INTO wrish_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)")
            ->execute([$userId, $sessionId, $outputText, $nowMs + 1]);

        $next = $this->pdo->prepare("SELECT id FROM wrish_plan_steps WHERE plan_id = ? AND step_order > ? ORDER BY step_order ASC LIMIT 1");
        $next->execute([(int)$plan['id'], $stepOrder]);
        $nextId = $next->fetchColumn();

        if ($nextId) {
            $this->pdo->prepare("UPDATE wrish_plan_steps SET status='active' WHERE id=?")->execute([$nextId]);
            $this->pdo->prepare("UPDATE wrish_plans SET status='active' WHERE id=?")->execute([(int)$plan['id']]);
            $this->pdo->prepare("UPDATE wrish_runs SET status='running', steps_completed=steps_completed+1, finished_at=NULL WHERE session_id=? AND user_id=?")
                ->execute([$sessionId, $userId]);
        } else {
            $this->pdo->prepare("UPDATE wrish_plans SET status='completed' WHERE id=?")->execute([(int)$plan['id']]);
            $this->pdo->prepare("UPDATE wrish_runs SET status='done', steps_completed=steps_completed+1, finished_at=NOW() WHERE session_id=? AND user_id=?")
                ->execute([$sessionId, $userId]);
        }

        return ['committed' => true, 'session_id' => $sessionId, 'step_order' => $stepOrder, 'has_next' => (bool)$nextId];
    }

    public function commitSwarmishItem(int $itemId, string $outputText): array
    {
        $st = $this->pdo->prepare("SELECT run_id FROM swarmish_run_items WHERE id = ?");
        $st->execute([$itemId]);
        $runId = (int)$st->fetchColumn();
        if ($runId <= 0) throw new Exception("Swarmish item #{$itemId} not found.");

        $this->pdo->prepare("UPDATE swarmish_run_items SET status='done', output_text=?, error_text=NULL, progress_text='Rescued by Superfish', worker_pid=NULL, finished_at=NOW() WHERE id=?")
            ->execute([$outputText, $itemId]);

        $swEngine = new SwarmishEngine();
        $counts = $swEngine->refreshRunCounters($runId);
        return ['committed' => true, 'item_id' => $itemId, 'run_id' => $runId, 'counts' => $counts];
    }

    public function commitWtfStep(int $runId, int $stepId, string $summary, ?string $contextPatchJson = null): array
    {
        $st = $this->pdo->prepare("SELECT sort_order, user_id FROM wtf_run_steps WHERE id = ? AND run_id = ?");
        $st->execute([$stepId, $runId]);
        $step = $st->fetch(PDO::FETCH_ASSOC);
        if (!$step) throw new Exception("WTF step #{$stepId} on run #{$runId} not found.");

        $this->pdo->prepare("UPDATE wtf_run_steps SET status='done', result_summary=?, error_text=NULL, finished_at=NOW() WHERE id=?")
            ->execute([$summary, $stepId]);

        if ($contextPatchJson !== null && trim($contextPatchJson) !== '') {
            $patch = json_decode($contextPatchJson, true);
            if (is_array($patch)) {
                $rSt = $this->pdo->prepare("SELECT context_json FROM wtf_runs WHERE id = ?");
                $rSt->execute([$runId]);
                $cur = json_decode((string)($rSt->fetchColumn() ?: '{}'), true) ?: [];
                $merged = array_merge($cur, $patch);
                $this->pdo->prepare("UPDATE wtf_runs SET context_json=? WHERE id=?")
                    ->execute([json_encode($merged, JSON_UNESCAPED_UNICODE), $runId]);
            }
        }

        $next = $this->pdo->prepare("SELECT id FROM wtf_run_steps WHERE run_id = ? AND sort_order > ? ORDER BY sort_order ASC LIMIT 1");
        $next->execute([$runId, (int)$step['sort_order']]);
        $nextId = $next->fetchColumn();

        if ($nextId) {
            $this->pdo->prepare("UPDATE wtf_run_steps SET status='active' WHERE id=?")->execute([$nextId]);
            $this->pdo->prepare("UPDATE wtf_runs SET current_step_id=?, status='running' WHERE id=?")->execute([$nextId, $runId]);
        } else {
            $this->pdo->prepare("UPDATE wtf_runs SET status='done', current_step_id=NULL, finished_at=NOW() WHERE id=?")->execute([$runId]);
        }

        return ['committed' => true, 'run_id' => $runId, 'step_id' => $stepId, 'next_step_id' => $nextId ?: null];
    }

    public function escalateToHuman(int $incidentId, string $plainEnglishReason): array
    {
        $this->pdo->prepare("UPDATE superfish_incidents SET status='escalated', resolution_summary=? WHERE id=?")
            ->execute([$plainEnglishReason, $incidentId]);
        return ['escalated' => true, 'incident_id' => $incidentId];
    }

        private function buildIncidentPrompt(array $inc): string
    {
        $mod = $inc['module_key'];
        $runId = $inc['target_run_id'];
        $stepRef = $inc['target_step_ref'] ?: '(unspecified)';
        $kind = $inc['trigger_kind'];
        $err = $inc['error_summary'] ?: '(none)';
        $dossierArr = is_array($inc['dossier'] ?? null) ? $inc['dossier'] : [];

        // Auto-hydrate live module plan & state snapshot on Turn 0 if not already supplied
        if (empty($dossierArr['pipeline']) && empty($dossierArr['live_state'])) {
            try {
                $live = $this->inspectIncidentDossier((int)$inc['id']);
                if (!empty($live['live_state'])) {
                    $dossierArr['live_state'] = $live['live_state'];
                }
            } catch (\Throwable $e) {}
        }

        // Surface module-relevant tools cleanly so the agent knows its exact toolbox immediately
        $toolHints = match ($mod) {
            'wtf' => 'wtf_get_run_plan, wtf_read_run_context, wtf_control_run, continuity_validate_and_ingest_file, continuity_ingest_sketches, continuity_search_tags, superfish_commit_wtf_step',
            'splash', 'splashu' => 'recipe_get_generator_passes, continuity_search_tags, continuity_validate_and_ingest_file, superfish_commit_splash_role',
            'swarmish' => 'wtf_list_module_templates, continuity_search_tags, superfish_commit_swarmish_item',
            'wrish' => 'recipe_get_generator_passes, continuity_search_tags, superfish_commit_wrish_step',
            default => 'superfish_inspect_incident, query_db_readonly, read_file, run_shell',
        };

        $dossier = !empty($dossierArr) ? json_encode($dossierArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '{}';

        $logHint = '';
        $logFile = is_file($this->projectRoot . "/wtflogs/{$mod}_bg.log") ? ($this->projectRoot . "/wtflogs/{$mod}_bg.log") : ($this->projectRoot . "/temp/{$mod}_bg.log");
        if (is_file($logFile)) {
            $lines = @file($logFile) ?: [];
            if (!empty($lines)) {
                $logHint = "\nRECENT LOG TAIL (temp/{$mod}_bg.log):\n" . implode('', array_slice($lines, -20));
            }
        }

        return "SUPERFISH INCIDENT DOSSIER (#{$inc['id']})\n"
            . "- Module: {$mod}\n"
            . "- Target Run ID: {$runId}\n"
            . "- Target Step / Role: {$stepRef}\n"
            . "- Trigger Kind: {$kind}\n"
            . "- Reported Error / Note: {$err}\n"
            . "- Primary Domain Tools for '{$mod}': {$toolHints}\n\n"
            . "PLAN & LIVE STATE SNAPSHOT:\n{$dossier}\n"
            . "{$logHint}\n\n"
            . "Diagnose the root cause from the Plan & Live State above, repair/complete the failing step cleanly, verify your fix, and commit via the appropriate exit tool + VERDICT.";
    }
}
