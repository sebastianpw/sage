<?php
// src/Service/AgentishEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// AGENTISH — Bounded Agent Step Module
// Standalone, reusable bounded-agent engine wrapping AgentLoopEngine +
// RecipeEngine + Tool Profiles + strict input/output contracts so an
// autonomous agent can run safely either standalone (public/agentish.php) or
// as a single deterministic step inside WTF (agentish_run).
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\Core\AIProvider;

require_once __DIR__ . '/AgentToolService.php';
require_once __DIR__ . '/AgentLoopEngine.php';
require_once __DIR__ . '/RecipeEngine.php';

class AgentishEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private static bool $schemaReady = false;

    public const ALLOWED_PROFILES = ['full', 'production', 'kg', 'readonly'];
    public const ALLOWED_PROTOCOLS = ['auto', 'native', 'prompt'];
    public const ALLOWED_OUTPUT_MODES = ['text', 'json'];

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
            CREATE TABLE IF NOT EXISTS `agentish_templates` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `description` TEXT DEFAULT NULL,
                `model` VARCHAR(100) NOT NULL DEFAULT 'openai',
                `system_prompt` LONGTEXT DEFAULT NULL,
                `recipe_slug` VARCHAR(80) DEFAULT NULL,
                `tool_profile` VARCHAR(32) NOT NULL DEFAULT 'production',
                `tool_protocol` VARCHAR(20) NOT NULL DEFAULT 'auto',
                `allowed_tools_json` LONGTEXT DEFAULT NULL,
                `autoload_all_allowed` TINYINT(1) NOT NULL DEFAULT 1,
                `allow_ask_human` TINYINT(1) NOT NULL DEFAULT 0,
                `max_steps` INT(11) NOT NULL DEFAULT 20,
                `max_seconds` INT(11) NOT NULL DEFAULT 300,
                `task_prompt_template` LONGTEXT DEFAULT NULL,
                `output_mode` VARCHAR(20) NOT NULL DEFAULT 'text',
                `output_schema_json` LONGTEXT DEFAULT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                KEY `idx_agentish_tpl_user` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `agentish_runs` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `template_id` INT(11) NOT NULL,
                `title` VARCHAR(255) DEFAULT NULL,
                `status` VARCHAR(30) NOT NULL DEFAULT 'running',
                `source_text` LONGTEXT DEFAULT NULL,
                `shared_text` LONGTEXT DEFAULT NULL,
                `human_question` TEXT DEFAULT NULL,
                `human_reply` TEXT DEFAULT NULL,
                `plan_json` MEDIUMTEXT DEFAULT NULL,
                `steps_taken` INT(11) NOT NULL DEFAULT 0,
                `elapsed_seconds` FLOAT NOT NULL DEFAULT 0,
                `protocol_used` VARCHAR(20) DEFAULT NULL,
                `final_output_text` LONGTEXT DEFAULT NULL,
                `final_output_json` LONGTEXT DEFAULT NULL,
                `last_error` TEXT DEFAULT NULL,
                `is_generating` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                `finished_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_agentish_run_user` (`user_id`),
                KEY `idx_agentish_run_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `agentish_run_events` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `run_id` INT(11) NOT NULL,
                `user_id` INT(11) NOT NULL,
                `event_type` VARCHAR(40) NOT NULL,
                `tool_call_id` VARCHAR(100) DEFAULT NULL,
                `tool_name` VARCHAR(100) DEFAULT NULL,
                `tool_calls_json` MEDIUMTEXT DEFAULT NULL,
                `content` MEDIUMTEXT DEFAULT NULL,
                `ts` BIGINT(20) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_agentish_ev_run` (`run_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        try { $this->pdo->exec("ALTER TABLE `agentish_runs` ADD COLUMN `model_override` VARCHAR(100) DEFAULT NULL AFTER `title`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_templates` ADD COLUMN `fallback_model` VARCHAR(100) DEFAULT NULL AFTER `model`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_runs` ADD COLUMN `fallback_model` VARCHAR(100) DEFAULT NULL AFTER `model_override`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_templates` ADD COLUMN `kickstarter_id` INT(11) DEFAULT NULL AFTER `recipe_slug`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_runs` ADD COLUMN `kickstarter_id` INT(11) DEFAULT NULL AFTER `model_override`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_runs` ADD COLUMN `kickstarter_values_json` LONGTEXT DEFAULT NULL AFTER `kickstarter_id`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_runs` ADD COLUMN `req_total_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_runs` ADD COLUMN `req_peak_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_run_events` ADD COLUMN `req_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_run_events` ADD COLUMN `resp_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `agentish_run_events` ADD COLUMN `model_used` VARCHAR(100) DEFAULT NULL"); } catch (\Throwable $e) {}

        self::$schemaReady = true;
    }

    // ── TEMPLATES ────────────────────────────────────────────────────────────

    public function listTemplatesPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $c = $this->pdo->prepare("SELECT COUNT(*) FROM agentish_templates WHERE user_id = ?");
        $c->execute([$userId]);
        $total = (int)$c->fetchColumn();

        $stmt = $this->pdo->prepare("SELECT * FROM agentish_templates WHERE user_id = ? ORDER BY updated_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = array_map([$this, 'hydrateTemplate'], $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'templates' => $items,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    public function getTemplate(int $userId, int $templateId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM agentish_templates WHERE id = ? AND user_id = ?");
        $stmt->execute([$templateId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->hydrateTemplate($row) : null;
    }

    private function hydrateTemplate(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['user_id'] = (int)$row['user_id'];
        $row['kickstarter_id'] = !empty($row['kickstarter_id']) ? (int)$row['kickstarter_id'] : null;
        $row['max_steps'] = max(1, min(200, (int)$row['max_steps']));
        $row['max_seconds'] = max(10, min(3600, (int)$row['max_seconds']));
        $row['autoload_all_allowed'] = (bool)$row['autoload_all_allowed'];
        $row['allow_ask_human'] = (bool)$row['allow_ask_human'];
        $row['allowed_tools'] = json_decode((string)($row['allowed_tools_json'] ?? '[]'), true) ?: [];
        return $row;
    }

    public function saveTemplate(int $userId, array $tpl): array
    {
        $id = !empty($tpl['id']) ? (int)$tpl['id'] : 0;
        $name = trim((string)($tpl['name'] ?? ''));
        if ($name === '') throw new Exception('Template name is required.');

        $model = trim((string)($tpl['model'] ?? '')) ?: AIProvider::DEFAULT_MODEL;
        $fallbackModel = trim((string)($tpl['fallback_model'] ?? '')) ?: null;
        $profile = strtolower(trim((string)($tpl['tool_profile'] ?? 'production')));
        if (!in_array($profile, self::ALLOWED_PROFILES, true)) $profile = 'production';
        $protocol = strtolower(trim((string)($tpl['tool_protocol'] ?? 'auto')));
        if (!in_array($protocol, self::ALLOWED_PROTOCOLS, true)) $protocol = 'auto';
        $outMode = strtolower(trim((string)($tpl['output_mode'] ?? 'text')));
        if (!in_array($outMode, self::ALLOWED_OUTPUT_MODES, true)) $outMode = 'text';

        $allowedTools = $tpl['allowed_tools'] ?? [];
        if (is_string($allowedTools)) {
            $allowedTools = array_values(array_filter(array_map('trim', explode(',', $allowedTools))));
        }
        $allowedJson = json_encode(array_values(array_unique(array_map('strval', (array)$allowedTools))), JSON_UNESCAPED_UNICODE);

        $schemaRaw = trim((string)($tpl['output_schema_json'] ?? ''));
        if ($schemaRaw !== '') {
            $decodedSchema = json_decode($schemaRaw, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedSchema)) {
                throw new Exception('Output JSON Schema is invalid JSON: ' . json_last_error_msg());
            }
            $schemaRaw = json_encode($decodedSchema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        } else {
            $schemaRaw = null;
        }

        $kickstarterId = !empty($tpl['kickstarter_id']) ? (int)$tpl['kickstarter_id'] : null;
        $fields = [
            $name,
            trim((string)($tpl['description'] ?? '')),
            $model,
            $fallbackModel,
            trim((string)($tpl['system_prompt'] ?? '')) ?: null,
            trim((string)($tpl['recipe_slug'] ?? '')) ?: null,
            $kickstarterId,
            $profile,
            $protocol,
            $allowedJson,
            !empty($tpl['autoload_all_allowed']) ? 1 : 0,
            !empty($tpl['allow_ask_human']) ? 1 : 0,
            max(1, min(200, (int)($tpl['max_steps'] ?? 20))),
            max(10, min(3600, (int)($tpl['max_seconds'] ?? 300))),
            trim((string)($tpl['task_prompt_template'] ?? '')) ?: null,
            $outMode,
            $schemaRaw,
        ];

        if ($id > 0) {
            $sql = "UPDATE agentish_templates SET
                name=?, description=?, model=?, fallback_model=?, system_prompt=?, recipe_slug=?, kickstarter_id=?, tool_profile=?, tool_protocol=?,
                allowed_tools_json=?, autoload_all_allowed=?, allow_ask_human=?, max_steps=?, max_seconds=?,
                task_prompt_template=?, output_mode=?, output_schema_json=?
                WHERE id=? AND user_id=?";
            $this->pdo->prepare($sql)->execute(array_merge($fields, [$id, $userId]));
        } else {
            $sql = "INSERT INTO agentish_templates (
                user_id, name, description, model, fallback_model, system_prompt, recipe_slug, kickstarter_id, tool_profile, tool_protocol,
                allowed_tools_json, autoload_all_allowed, allow_ask_human, max_steps, max_seconds,
                task_prompt_template, output_mode, output_schema_json, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
            $this->pdo->prepare($sql)->execute(array_merge([$userId], $fields));
            $id = (int)$this->pdo->lastInsertId();
        }

        return $this->getTemplate($userId, $id);
    }

    public function copyTemplate(int $userId, int $templateId): array
    {
        $tpl = $this->getTemplate($userId, $templateId);
        if (!$tpl) throw new Exception("Template #{$templateId} not found.");
        unset($tpl['id']);
        $tpl['name'] .= ' (Copy)';
        return $this->saveTemplate($userId, $tpl);
    }

    public function deleteTemplate(int $userId, int $templateId): void
    {
        $this->pdo->prepare("DELETE FROM agentish_templates WHERE id = ? AND user_id = ?")->execute([$templateId, $userId]);
    }

    // ── RUNS ─────────────────────────────────────────────────────────────────

    public function listRunsPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $c = $this->pdo->prepare("SELECT COUNT(*) FROM agentish_runs WHERE user_id = ?");
        $c->execute([$userId]);
        $total = (int)$c->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT r.id, r.template_id, r.title, r.status, r.steps_taken, r.elapsed_seconds, r.is_generating, r.created_at, r.updated_at, t.name AS template_name
            FROM agentish_runs r
            JOIN agentish_templates t ON t.id = r.template_id
            WHERE r.user_id = ?
            ORDER BY r.id DESC LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'runs' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    public function getRunSummary(int $userId, int $runId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, template_id, title, status, steps_taken, elapsed_seconds, human_question, last_error, is_generating
            FROM agentish_runs WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$runId, $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getRun(int $userId, int $runId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*, t.name AS template_name, t.model, t.tool_profile, t.recipe_slug, t.output_mode
            FROM agentish_runs r
            JOIN agentish_templates t ON t.id = r.template_id
            WHERE r.id = ? AND r.user_id = ?
        ");
        $stmt->execute([$runId, $userId]);
        $run = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$run) return null;

        $run['id'] = (int)$run['id'];
        $run['is_generating'] = (bool)$run['is_generating'];
        $run['plan'] = !empty($run['plan_json']) ? (json_decode((string)$run['plan_json'], true) ?: null) : null;

        $evStmt = $this->pdo->prepare("SELECT * FROM agentish_run_events WHERE run_id = ? ORDER BY id ASC");
        $evStmt->execute([$runId]);
        $events = $evStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($events as &$ev) {
            $ev['id'] = (int)$ev['id'];
            $ev['tool_calls'] = !empty($ev['tool_calls_json']) ? (json_decode((string)$ev['tool_calls_json'], true) ?: []) : [];
        }
        unset($ev);
        $run['events'] = $events;

        return $run;
    }

    public function startRun(
        int $userId,
        int $templateId,
        string $sourceText,
        ?string $sharedText = null,
        ?string $title = null,
        bool $dispatch = true,
        ?string $modelOverride = null,
        ?int $kickstarterId = null,
        ?array $kickstarterValues = null,
        ?string $fallbackModel = null
    ): array {
        $tpl = $this->getTemplate($userId, $templateId);
        if (!$tpl) throw new Exception("Agentish template #{$templateId} not found.");

        $effKsId = ($kickstarterId !== null && $kickstarterId > 0)
            ? $kickstarterId
            : (!empty($tpl['kickstarter_id']) ? (int)$tpl['kickstarter_id'] : null);
        $ksValsJson = is_array($kickstarterValues) && !empty($kickstarterValues)
            ? json_encode($kickstarterValues, JSON_UNESCAPED_UNICODE)
            : null;

        $runTitle = trim((string)$title) ?: ($tpl['name'] . ' — ' . date('Y-m-d H:i'));
        $cleanModelOv = trim((string)$modelOverride) ?: null;
        $cleanFb = trim((string)$fallbackModel) ?: null;
        $stmt = $this->pdo->prepare("
            INSERT INTO agentish_runs (user_id, template_id, title, model_override, fallback_model, kickstarter_id, kickstarter_values_json, status, source_text, shared_text, is_generating)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'running', ?, ?, ?)
        ");
        $stmt->execute([$userId, $templateId, $runTitle, $cleanModelOv, $cleanFb, $effKsId, $ksValsJson, $sourceText, $sharedText, $dispatch ? 1 : 0]);
        $runId = (int)$this->pdo->lastInsertId();

        if ($dispatch) {
            $this->dispatchWorker($runId, $userId);
        }

        return $this->getRun($userId, $runId);
    }

    public function resumeWithHumanReply(int $userId, int $runId, string $reply): array
    {
        $run = $this->getRunSummary($userId, $runId);
        if (!$run) throw new Exception("Run #{$runId} not found.");

        $reply = trim($reply);
        if ($reply === '') throw new Exception("Reply text is required.");

        $tsMs = (int)round(microtime(true) * 1000);
        $this->pdo->prepare("INSERT INTO agentish_run_events (run_id, user_id, event_type, content, ts) VALUES (?, ?, 'human', ?, ?)")
            ->execute([$runId, $userId, $reply, $tsMs]);

        $this->pdo->prepare("
            UPDATE agentish_runs
            SET status='running', human_reply=?, human_question=NULL, last_error=NULL, is_generating=1, finished_at=NULL
            WHERE id=? AND user_id=?
        ")->execute([$reply, $runId, $userId]);

        $this->dispatchWorker($runId, $userId);
        return $this->getRun($userId, $runId);
    }

    public function stopRun(int $userId, int $runId): array
    {
        $this->pdo->prepare("UPDATE agentish_runs SET status='cancelled', is_generating=0, finished_at=NOW() WHERE id=? AND user_id=?")
            ->execute([$runId, $userId]);
        return $this->getRun($userId, $runId);
    }

    public function dispatchWorker(int $runId, int $userId): void
    {
        $payload = ['run_id' => $runId, 'user_id' => $userId];

        $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? (getenv('WORDNET_PYAPI_URL') ?: 'http://127.0.0.1:8009'), '/');

        $ch = curl_init($pyapiUrl . '/aiprovider/agentish_bg');
        curl_setopt_array($ch, [
            CURLOPT_POST => 1,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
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
            throw new Exception("PyAPI dispatch failed for /aiprovider/agentish_bg: " . ($err ?: "HTTP {$code}"));
        }
    }

    // ── BOUNDED AGENT EXECUTION (Called by bash/agentish_bg_runner.php) ──────

    public function executeRun(int $userId, int $runId): void
    {
        $run = $this->getRun($userId, $runId);
        if (!$run) throw new Exception("Agentish Run #{$runId} not found.");
        $tpl = $this->getTemplate($userId, (int)$run['template_id']);
        if (!$tpl) throw new Exception("Agentish Template #{$run['template_id']} not found.");

        $toolService = new AgentToolService();
        $allEnabledTools = $toolService->listTools($userId, true);

        $sysParts = [];
        if (!empty($tpl['system_prompt'])) {
            $sysParts[] = $tpl['system_prompt'];
        }

        $blockedTools = [];
        if (!$tpl['allow_ask_human']) {
            $blockedTools[] = 'ask_human';
        }

        $recipeRequiredMap = [];
        if (!empty($tpl['recipe_slug'])) {
            $recipeEngine = new RecipeEngine();
            $loadedRecipe = $recipeEngine->loadRecipe($tpl['recipe_slug'], $userId);
            if (!empty($loadedRecipe['instructions_md'])) {
                $sysParts[] = "═══ BOUNDED RECIPE: {$loadedRecipe['title']} ({$loadedRecipe['slug']}) ═══\n" . $loadedRecipe['instructions_md'];
            }
            foreach ($loadedRecipe['required_tools'] ?? [] as $rt) {
                $recipeRequiredMap[(string)$rt] = true;
            }
            foreach ($loadedRecipe['forbidden_tools'] ?? [] as $ft) {
                $blockedTools[] = (string)$ft;
            }
        }

        if ($tpl['output_mode'] === 'json') {
            $jsonRule = "STRICT OUTPUT CONTRACT:\nWhen your work is finished and verified, your FINAL plain-text response MUST be ONLY valid JSON (no markdown commentary outside the JSON).";
            if (!empty($tpl['output_schema_json'])) {
                $jsonRule .= "\nRequired JSON structure / schema:\n" . $tpl['output_schema_json'];
            }
            $sysParts[] = $jsonRule;
        }

        // Scope tools: explicit allowlist + recipe required tools
        $explicitAllowed = array_flip($tpl['allowed_tools'] ?? []);
        $scopedTools = [];
        foreach ($allEnabledTools as $t) {
            $tName = (string)$t['name'];
            if (!empty($explicitAllowed)) {
                $isAlwaysHelper = in_array($tName, ['manage_plan', 'ask_human', 'search_tools', 'load_tools'], true);
                if (!isset($explicitAllowed[$tName]) && !isset($recipeRequiredMap[$tName]) && !$isAlwaysHelper) {
                    continue;
                }
                if ($tpl['autoload_all_allowed']) {
                    $t['autoload'] = 'always';
                }
            }
            if (isset($recipeRequiredMap[$tName])) {
                $t['autoload'] = 'always';
            }
            $scopedTools[] = $t;
        }

        // Build or reconstruct message history
        $messages = $this->buildLoopMessages($run, $tpl);

        if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(__DIR__ . '/PolliTelemetry.php')) {
            require_once __DIR__ . '/PolliTelemetry.php';
        }
        $agTelPushed = false;
        if (class_exists('\App\Service\PolliTelemetry', false)) {
            $agCtx = ['user_id' => $userId, 'module_key' => 'agentish', 'module_run_id' => (string)$runId];
            if (empty(\App\Service\PolliTelemetry::getContext()['wtf_run_id'])) {
                $agCtx = array_merge($agCtx, \App\Service\PolliTelemetry::getInstance()->resolveWtfStepForModule('agentish_run', 'agentish_run_id', $runId));
            }
            \App\Service\PolliTelemetry::pushContext($agCtx);
            $agTelPushed = true;
        }
        try {
        $loopEngine = new AgentLoopEngine($this->spw->getAIProvider(), $toolService);
        $effectiveModel = !empty($run['model_override']) ? $run['model_override'] : $tpl['model'];
        $effectiveFallback = trim((string)($run['fallback_model'] ?? '')) ?: trim((string)($tpl['fallback_model'] ?? ''));
        $lastTurnMetrics = ['req_bytes' => null, 'resp_bytes' => null, 'model' => null];
        $loopResult = $loopEngine->run([
            'user_id' => $userId,
            'model' => $effectiveModel,
            'fallback_model' => $effectiveFallback,
            'system_prompt' => implode("\n\n", $sysParts),
            'messages' => $messages,
            'tools' => $scopedTools,
            'tool_protocol' => $tpl['tool_protocol'],
            'tool_profile' => $tpl['tool_profile'],
            'blocked_tools' => array_values(array_unique($blockedTools)),
            'max_steps' => $tpl['max_steps'],
            'max_seconds' => $tpl['max_seconds'],
            'plan' => $run['plan'],
            'on_turn_metrics' => function (array $m) use (&$lastTurnMetrics) {
                $lastTurnMetrics = $m;
            },
            'on_assistant_message' => function (string $content, array $toolCalls) use ($userId, $runId, &$lastTurnMetrics) {
                $tsMs = (int)round(microtime(true) * 1000);
                $tcJson = !empty($toolCalls) ? json_encode($toolCalls, JSON_UNESCAPED_UNICODE) : null;
                $this->pdo->prepare("
                    INSERT INTO agentish_run_events (run_id, user_id, event_type, tool_calls_json, content, req_bytes, resp_bytes, model_used, ts)
                    VALUES (?, ?, 'assistant', ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $runId,
                    $userId,
                    $tcJson,
                    $content,
                    $lastTurnMetrics['req_bytes'] ?? null,
                    $lastTurnMetrics['resp_bytes'] ?? null,
                    $lastTurnMetrics['model'] ?? null,
                    $tsMs,
                ]);
                $lastTurnMetrics = ['req_bytes' => null, 'resp_bytes' => null, 'model' => null];
            },
            'on_tool_result' => function (string $tcId, string $toolName, string $resultJson) use ($userId, $runId) {
                $tsMs = (int)round(microtime(true) * 1000);
                $this->pdo->prepare("
                    INSERT INTO agentish_run_events (run_id, user_id, event_type, tool_call_id, tool_name, content, ts)
                    VALUES (?, ?, 'tool', ?, ?, ?, ?)
                ")->execute([$runId, $userId, $tcId, $toolName, $resultJson, $tsMs]);
            },
            'on_plan_update' => function (array $plan) use ($userId, $runId) {
                $this->pdo->prepare("UPDATE agentish_runs SET plan_json = ? WHERE id = ? AND user_id = ?")
                    ->execute([json_encode($plan, JSON_UNESCAPED_UNICODE), $runId, $userId]);
            },
            'should_stop' => function () use ($runId): bool {
                $st = $this->pdo->prepare("SELECT status, is_generating FROM agentish_runs WHERE id = ?");
                $st->execute([$runId]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                return !$r || $r['status'] === 'cancelled' || (int)$r['is_generating'] !== 1;
            },
        ]);

        $status = $loopResult['status'];
        $finalMsg = (string)($loopResult['final_message'] ?? '');
        $stepsTaken = (int)($loopResult['steps_taken'] ?? 0);
        $elapsed = (float)($loopResult['elapsed_seconds'] ?? 0);
        $protocol = (string)($loopResult['protocol_used'] ?? 'auto');
        $reqTotalBytes = (int)($loopResult['req_total_bytes'] ?? 0);
        $reqPeakBytes = (int)($loopResult['req_peak_bytes'] ?? 0);
        try {
            $this->pdo->prepare("UPDATE agentish_runs SET req_total_bytes=COALESCE(req_total_bytes,0)+?, req_peak_bytes=GREATEST(COALESCE(req_peak_bytes,0),?) WHERE id=?")
                ->execute([$reqTotalBytes, $reqPeakBytes, $runId]);
        } catch (\Throwable $e) {}

        if ($status === 'waiting_human') {
            $this->pdo->prepare("
                UPDATE agentish_runs
                SET status='waiting_human', human_question=?, steps_taken=steps_taken+?, elapsed_seconds=elapsed_seconds+?, protocol_used=?, is_generating=0
                WHERE id=?
            ")->execute([$finalMsg, $stepsTaken, $elapsed, $protocol, $runId]);
            return;
        }

        if ($status === 'stopped') {
            $this->pdo->prepare("
                UPDATE agentish_runs
                SET status='cancelled', steps_taken=steps_taken+?, elapsed_seconds=elapsed_seconds+?, protocol_used=?, is_generating=0, finished_at=NOW()
                WHERE id=?
            ")->execute([$stepsTaken, $elapsed, $protocol, $runId]);
            return;
        }

        if ($status === 'error' || $status === 'limit_reached') {
            $this->pdo->prepare("
                UPDATE agentish_runs
                SET status='failed', last_error=?, steps_taken=steps_taken+?, elapsed_seconds=elapsed_seconds+?, protocol_used=?, is_generating=0, finished_at=NOW()
                WHERE id=?
            ")->execute([$finalMsg ?: "Bounded agent stopped ({$status}).", $stepsTaken, $elapsed, $protocol, $runId]);
            return;
        }

        // Completed: validate & normalize JSON output if output_mode === 'json'
        $finalJson = null;
        if ($tpl['output_mode'] === 'json') {
            $parsed = $this->parseJsonObjectOrArray($finalMsg);
            if ($parsed === null) {
                $repaired = $this->repairJsonOnce($effectiveModel, $finalMsg, $tpl['output_schema_json'] ?? '');
                $parsed = $this->parseJsonObjectOrArray($repaired);
                if ($parsed === null) {
                    $this->pdo->prepare("
                        UPDATE agentish_runs
                        SET status='failed', last_error='Agent finished but output could not be parsed as valid JSON.', final_output_text=?, steps_taken=steps_taken+?, elapsed_seconds=elapsed_seconds+?, protocol_used=?, is_generating=0, finished_at=NOW()
                        WHERE id=?
                    ")->execute([$finalMsg, $stepsTaken, $elapsed, $protocol, $runId]);
                    return;
                }
                $finalMsg = json_encode($parsed, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            }
            $finalJson = json_encode($parsed, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $finalMsg = $finalJson;
        }

        $this->pdo->prepare("
            UPDATE agentish_runs
            SET status='done', final_output_text=?, final_output_json=?, steps_taken=steps_taken+?, elapsed_seconds=elapsed_seconds+?, protocol_used=?, is_generating=0, finished_at=NOW()
            WHERE id=?
        ")->execute([$finalMsg, $finalJson, $stepsTaken, $elapsed, $protocol, $runId]);
        } finally {
            if ($agTelPushed) \App\Service\PolliTelemetry::popContext();
        }
    }

    // ── PRIVATE HELPERS ──────────────────────────────────────────────────────

    private function buildLoopMessages(array $run, array $tpl): array
    {
        $events = $run['events'] ?? [];
        $initialPrompt = $this->formatInitialPrompt($run, $tpl);

        $messages = [
            ['role' => 'user', 'content' => $initialPrompt],
        ];

        if (empty($events)) {
            $tsMs = (int)round(microtime(true) * 1000);
            $this->pdo->prepare("INSERT INTO agentish_run_events (run_id, user_id, event_type, content, ts) VALUES (?, ?, 'user', ?, ?)")
                ->execute([$run['id'], $run['user_id'], $initialPrompt, $tsMs]);
            return $messages;
        }

        // Rehydrate from events (e.g. when resuming from waiting_human)
        $rebuilt = [];
        $pendingTc = [];
        foreach ($events as $ev) {
            $type = $ev['event_type'];
            $content = (string)($ev['content'] ?? '');
            if ($type === 'user' || $type === 'human') {
                if (!empty($pendingTc)) {
                    foreach ($pendingTc as $oid => $oname) {
                        $rebuilt[] = ['role' => 'tool', 'tool_call_id' => $oid, 'name' => $oname, 'content' => '{"ok":false,"error":"Interrupted"}'];
                    }
                    $pendingTc = [];
                }
                $rebuilt[] = ['role' => 'user', 'content' => $content];
            } elseif ($type === 'tool') {
                $tcId = (string)($ev['tool_call_id'] ?? '');
                $tName = (string)($ev['tool_name'] ?? 'tool');
                if ($tcId !== '' && isset($pendingTc[$tcId])) {
                    unset($pendingTc[$tcId]);
                    $rebuilt[] = ['role' => 'tool', 'tool_call_id' => $tcId, 'name' => $tName, 'content' => $content];
                }
            } elseif ($type === 'assistant') {
                $tcs = $ev['tool_calls'] ?? [];
                if (!empty($tcs)) {
                    foreach ($tcs as $tc) {
                        if (!empty($tc['id'])) $pendingTc[$tc['id']] = $tc['function']['name'] ?? 'tool';
                    }
                    $rebuilt[] = ['role' => 'assistant', 'content' => $content !== '' ? $content : null, 'tool_calls' => $tcs];
                } else {
                    $rebuilt[] = ['role' => 'assistant', 'content' => $content];
                }
            }
        }
        if (!empty($pendingTc)) {
            foreach ($pendingTc as $oid => $oname) {
                $rebuilt[] = ['role' => 'tool', 'tool_call_id' => $oid, 'name' => $oname, 'content' => '{"ok":true,"resumed":true}'];
            }
        }
        return $rebuilt;
    }

    private function compileKickstarterPrompt(int $userId, int $kickstarterId, array $rawValues, string $source, string $shared): ?string
    {
        if ($kickstarterId <= 0) return null;
        try {
            $st = $this->pdo->prepare("SELECT * FROM chatty_kickstarters WHERE id = ? AND user_id = ? LIMIT 1");
            $st->execute([$kickstarterId, $userId]);
            $ks = $st->fetch(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return null;
        }
        if (!$ks) return null;

        $fields = json_decode((string)($ks['fields_json'] ?? '[]'), true) ?: [];
        $promptTpl = (string)($ks['prompt_template'] ?? '');
        $sourceData = json_decode($source, true);

        $interpolateVal = function (string $val) use ($source, $shared, $sourceData): string {
            if (!str_contains($val, '{{')) return $val;
            return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($source, $shared, $sourceData) {
                $k = trim($m[1]);
                if ($k === 'source') return $source;
                if ($k === 'shared') return $shared;
                if (str_starts_with($k, 'source.') && is_array($sourceData)) {
                    $v = $sourceData;
                    foreach (explode('.', substr($k, 7)) as $seg) {
                        if (is_array($v) && array_key_exists($seg, $v)) $v = $v[$seg];
                        else return '';
                    }
                    return is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v;
                }
                return '';
            }, $val);
        };

        $values = [];
        foreach ($fields as $f) {
            $k = (string)($f['key'] ?? '');
            if ($k === '') continue;
            $type = (string)($f['type'] ?? 'text');
            $hasExplicit = array_key_exists($k, $rawValues);
            $val = $hasExplicit ? (string)$rawValues[$k] : (string)($f['default'] ?? '');
            $val = trim($interpolateVal($val));

            if ($type === 'textarea' && $val === '' && !empty($f['required']) && $source !== '') {
                $val = $source;
            }
            if ($type === 'wtf_workflow_select') {
                $values[$k . '_id'] = $val;
                $wfTitle = trim((string)($rawValues[$k . '_title'] ?? ''));
                if ($wfTitle === '' && (int)$val > 0) {
                    try {
                        $wSt = $this->pdo->prepare("SELECT title FROM wtf_workflows WHERE id = ? LIMIT 1");
                        $wSt->execute([(int)$val]);
                        $wfTitle = (string)($wSt->fetchColumn() ?: '');
                    } catch (\Throwable $e) {}
                }
                $values[$k . '_title'] = $wfTitle;
            }
            if ($type === 'textarea' && $val !== '' && str_contains($promptTpl, '{{' . $k . '_file}}')) {
                $relDir = 'temp/kickstart_uploads';
                $absDir = $this->projectRoot . '/' . $relDir;
                if (!is_dir($absDir)) @mkdir($absDir, 0775, true);
                $dec = json_decode($val, true);
                $ext = (json_last_error() === JSON_ERROR_NONE && is_array($dec)) ? 'json' : 'txt';
                $fname = 'ag_u' . $userId . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (@file_put_contents($absDir . '/' . $fname, $val) !== false) {
                    $values[$k . '_file'] = $relDir . '/' . $fname;
                    $val = '';
                }
            }
            $values[$k] = $val;
        }

        // Preserve any extra caller keys (e.g. pre-resolved *_id / *_title)
        foreach ($rawValues as $rk => $rv) {
            if (!array_key_exists($rk, $values) && is_scalar($rv)) {
                $values[$rk] = trim($interpolateVal((string)$rv));
            }
        }

        $compiled = preg_replace_callback('/\{\{#if\s+([a-zA-Z0-9_]+)\}\}([\s\S]*?)\{\{\/if\}\}/', function ($m) use ($values) {
            $k = $m[1];
            return (isset($values[$k]) && trim((string)$values[$k]) !== '') ? $m[2] : '';
        }, $promptTpl);

        $compiled = preg_replace_callback('/\{\{([a-zA-Z0-9_]+)\}\}/', function ($m) use ($values) {
            $k = $m[1];
            return $values[$k] ?? '';
        }, $compiled);

        return trim((string)$compiled);
    }

    private function formatInitialPrompt(array $run, array $tpl): string
    {
        $source = (string)($run['source_text'] ?? '');
        $shared = (string)($run['shared_text'] ?? '');
        $sourceData = json_decode($source, true);

        $ksId = !empty($run['kickstarter_id']) ? (int)$run['kickstarter_id'] : (!empty($tpl['kickstarter_id']) ? (int)$tpl['kickstarter_id'] : 0);
        $ksVals = !empty($run['kickstarter_values_json']) ? (json_decode((string)$run['kickstarter_values_json'], true) ?: []) : [];
        $ksCompiled = $ksId > 0 ? $this->compileKickstarterPrompt((int)$run['user_id'], $ksId, $ksVals, $source, $shared) : null;

        $custom = trim((string)($tpl['task_prompt_template'] ?? ''));
        if ($custom !== '') {
            $hasKsToken = str_contains($custom, '{{kickstarter}}');
            $rendered = preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($source, $shared, $sourceData, $ksCompiled) {
                $k = trim($m[1]);
                if ($k === 'kickstarter') return $ksCompiled ?? $source;
                if ($k === 'source') return ($source !== '' ? $source : ($ksCompiled ?? ''));
                if ($k === 'shared') return $shared;
                if (str_starts_with($k, 'source.') && is_array($sourceData)) {
                    $val = $sourceData;
                    foreach (explode('.', substr($k, 7)) as $seg) {
                        if (is_array($val) && array_key_exists($seg, $val)) $val = $val[$seg];
                        else return '';
                    }
                    return is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string)$val;
                }
                return '';
            }, $custom);

            if ($ksCompiled !== null && $ksCompiled !== '' && !$hasKsToken && !str_contains($custom, '{{source}}')) {
                return $ksCompiled . "\n\n" . $rendered;
            }
            return $rendered;
        }

        if ($ksCompiled !== null && $ksCompiled !== '') {
            $parts = [$ksCompiled];
            if ($shared !== '' && $shared !== $source && !str_contains($ksCompiled, $shared)) {
                $parts[] = "═══ SHARED CONTEXT ═══\n{$shared}";
            }
            return implode("\n\n", $parts);
        }

        $parts = [];
        if ($shared !== '' && $shared !== $source) {
            $parts[] = "═══ SHARED CONTEXT ═══\n{$shared}";
        }
        if ($source !== '') {
            $parts[] = "═══ TASK INPUT ═══\n{$source}";
        }
        if (empty($parts)) {
            $parts[] = "Execute the configured workflow task.";
        }
        return implode("\n\n", $parts);
    }

    private function parseJsonObjectOrArray(string $raw): mixed
    {
        $cleaned = trim($raw);
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
        $cleaned = preg_replace('/\s*```$/', '', $cleaned);
        $cleaned = trim($cleaned);
        if ($cleaned === '') return null;

        $dec = json_decode($cleaned, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) return $dec;

        $firstObj = strpos($cleaned, '{');
        $firstArr = strpos($cleaned, '[');
        $start = ($firstObj !== false && ($firstArr === false || $firstObj < $firstArr)) ? $firstObj : $firstArr;
        if ($start === false) return null;
        $endChar = ($start === $firstObj) ? '}' : ']';
        $end = strrpos($cleaned, $endChar);
        if ($end === false || $end <= $start) return null;

        $dec = json_decode(substr($cleaned, $start, $end - $start + 1), true);
        return (json_last_error() === JSON_ERROR_NONE && is_array($dec)) ? $dec : null;
    }

    private function repairJsonOnce(string $model, string $rawText, string $schema): string
    {
        try {
            $prompt = "Convert the following text into valid JSON ONLY (no markdown, no explanation)."
                . ($schema !== '' ? "\nTarget schema:\n{$schema}" : '')
                . "\n\nTEXT:\n{$rawText}";
            return $this->spw->getAIProvider()->sendMessage($model, [
                ['role' => 'system', 'content' => 'Output valid JSON only.'],
                ['role' => 'user', 'content' => $prompt],
            ], ['jsonMode' => true, 'max_tokens' => 8192]);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
