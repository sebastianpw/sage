<?php
// src/Service/SwarmishEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// SWARMISH — Split -> Parallel Fan-Out -> Merge Engine
// Standalone module (like Wrish, Splash, Sqlish) with zero dependency on WTF
// required for standalone use, while plugging cleanly into WTF as a single step.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\Wtf\WorkflowExecutor;

class SwarmishEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private GeneratorRepository $repo;
    private static bool $schemaReady = false;
    private int $phaseReqBytes = 0;

    public const ALLOWED_SPLIT_MODES = ['ai_split', 'json_array'];
    public const ALLOWED_TARGET_TYPES = ['splash_template', 'wtf_workflow', 'generator_config'];
    public const ALLOWED_CHILD_INPUT_MODES = ['shared_and_item', 'item_only'];
    public const ALLOWED_MERGE_MODES = ['concat_text', 'json_array', 'json_flatten', 'ai_reduce'];

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
        $this->repo = new GeneratorRepository($this->pdo);
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        if (self::$schemaReady) return;

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `swarmish_templates` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `description` TEXT DEFAULT NULL,
                `split_mode` VARCHAR(32) NOT NULL DEFAULT 'ai_split',
                `split_generator_config_id` VARCHAR(100) DEFAULT NULL,
                `split_instructions` TEXT DEFAULT NULL,
                `split_model_override` VARCHAR(100) DEFAULT NULL,
                `target_type` VARCHAR(40) NOT NULL DEFAULT 'splash_template',
                `target_id` VARCHAR(100) NOT NULL DEFAULT '',
                `routes_json` LONGTEXT DEFAULT NULL,
                `child_input_mode` VARCHAR(32) NOT NULL DEFAULT 'shared_and_item',
                `child_prompt_template` TEXT DEFAULT NULL,
                `child_wtf_input_key` VARCHAR(100) DEFAULT 'batch_item',
                `child_wtf_shared_key` VARCHAR(100) DEFAULT 'shared_context',
                `child_wtf_output_key` VARCHAR(100) DEFAULT NULL,
                `max_concurrency` INT(11) NOT NULL DEFAULT 2,
                `merge_mode` VARCHAR(32) NOT NULL DEFAULT 'concat_text',
                `merge_separator` VARCHAR(100) NOT NULL DEFAULT '\\n\\n---\\n\\n',
                `merge_generator_config_id` VARCHAR(100) DEFAULT NULL,
                `merge_instructions` TEXT DEFAULT NULL,
                `writeback_context_key` VARCHAR(100) DEFAULT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                KEY `idx_swarmish_tpl_user` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `swarmish_runs` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `template_id` INT(11) NOT NULL,
                `title` VARCHAR(255) DEFAULT NULL,
                `status` VARCHAR(30) NOT NULL DEFAULT 'running',
                `phase` VARCHAR(30) NOT NULL DEFAULT 'splitting',
                `source_text` LONGTEXT DEFAULT NULL,
                `shared_text` LONGTEXT DEFAULT NULL,
                `items_total` INT(11) NOT NULL DEFAULT 0,
                `items_done` INT(11) NOT NULL DEFAULT 0,
                `items_failed` INT(11) NOT NULL DEFAULT 0,
                `final_output_text` LONGTEXT DEFAULT NULL,
                `final_output_json` LONGTEXT DEFAULT NULL,
                `last_error` TEXT DEFAULT NULL,
                `is_generating` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                `finished_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_swarmish_run_user` (`user_id`),
                KEY `idx_swarmish_run_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `swarmish_run_items` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `run_id` INT(11) NOT NULL,
                `user_id` INT(11) NOT NULL,
                `item_index` INT(11) NOT NULL DEFAULT 0,
                `item_key` VARCHAR(100) DEFAULT NULL,
                `item_title` VARCHAR(255) DEFAULT NULL,
                `route_key` VARCHAR(100) DEFAULT NULL,
                `item_json` LONGTEXT DEFAULT NULL,
                `resolved_target_type` VARCHAR(40) DEFAULT NULL,
                `resolved_target_id` VARCHAR(100) DEFAULT NULL,
                `child_run_id` INT(11) DEFAULT NULL,
                `worker_pid` INT(11) DEFAULT NULL,
                `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
                `output_text` LONGTEXT DEFAULT NULL,
                `error_text` TEXT DEFAULT NULL,
                `attempts` INT(11) NOT NULL DEFAULT 0,
                `started_at` TIMESTAMP NULL DEFAULT NULL,
                `finished_at` TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_swarmish_item_run` (`run_id`, `item_index`),
                KEY `idx_swarmish_item_status` (`run_id`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `model_override` VARCHAR(100) DEFAULT NULL AFTER `title`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `fallback_model` VARCHAR(100) DEFAULT NULL AFTER `model_override`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_templates` ADD COLUMN `split_fallback_model` VARCHAR(100) DEFAULT NULL AFTER `split_model_override`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_templates` ADD COLUMN `worker_model_override` VARCHAR(100) DEFAULT NULL AFTER `split_fallback_model`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_templates` ADD COLUMN `worker_fallback_model` VARCHAR(100) DEFAULT NULL AFTER `worker_model_override`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_run_items` ADD COLUMN `progress_text` VARCHAR(255) DEFAULT NULL AFTER `status`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_run_items` ADD COLUMN `progress_log` TEXT DEFAULT NULL AFTER `progress_text`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_req_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `merge_req_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_run_items` ADD COLUMN `req_bytes` INT(11) DEFAULT NULL"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_model_override` VARCHAR(100) DEFAULT NULL AFTER `fallback_model`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_fallback_model` VARCHAR(100) DEFAULT NULL AFTER `split_model_override`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_extra_instructions` TEXT DEFAULT NULL AFTER `split_fallback_model`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_raw_output` LONGTEXT DEFAULT NULL AFTER `split_extra_instructions`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_model_used` VARCHAR(160) DEFAULT NULL AFTER `split_raw_output`"); } catch (\Throwable $e) {}
        try { $this->pdo->exec("ALTER TABLE `swarmish_runs` ADD COLUMN `split_debug_log` TEXT DEFAULT NULL AFTER `split_model_used`"); } catch (\Throwable $e) {}

        self::$schemaReady = true;
    }

    // ── TEMPLATES ────────────────────────────────────────────────────────────

    public function listTemplatesPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $c = $this->pdo->prepare("SELECT COUNT(*) FROM swarmish_templates WHERE user_id = ?");
        $c->execute([$userId]);
        $total = (int)$c->fetchColumn();

        $stmt = $this->pdo->prepare("SELECT * FROM swarmish_templates WHERE user_id = ? ORDER BY updated_at DESC LIMIT ? OFFSET ?");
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
        $stmt = $this->pdo->prepare("SELECT * FROM swarmish_templates WHERE id = ? AND user_id = ?");
        $stmt->execute([$templateId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->hydrateTemplate($row) : null;
    }

    private function hydrateTemplate(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['user_id'] = (int)$row['user_id'];
        $row['max_concurrency'] = max(1, min(6, (int)$row['max_concurrency']));
        $row['routes'] = json_decode((string)($row['routes_json'] ?? '[]'), true) ?: [];
        return $row;
    }

    public function saveTemplate(int $userId, array $tpl): array
    {
        $id = !empty($tpl['id']) ? (int)$tpl['id'] : 0;
        $name = trim((string)($tpl['name'] ?? ''));
        if ($name === '') throw new Exception('Template name is required.');

        $splitMode = in_array($tpl['split_mode'] ?? 'ai_split', self::ALLOWED_SPLIT_MODES, true) ? $tpl['split_mode'] : 'ai_split';
        $targetType = in_array($tpl['target_type'] ?? 'splash_template', self::ALLOWED_TARGET_TYPES, true) ? $tpl['target_type'] : 'splash_template';
        $targetId = trim((string)($tpl['target_id'] ?? ''));
        if ($targetId === '') throw new Exception('Default fan-out target is required.');

        $childInputMode = in_array($tpl['child_input_mode'] ?? 'shared_and_item', self::ALLOWED_CHILD_INPUT_MODES, true) ? $tpl['child_input_mode'] : 'shared_and_item';
        $mergeMode = in_array($tpl['merge_mode'] ?? 'concat_text', self::ALLOWED_MERGE_MODES, true) ? $tpl['merge_mode'] : 'concat_text';
        $maxConcurrency = max(1, min(6, (int)($tpl['max_concurrency'] ?? 2)));

        $routes = $tpl['routes'] ?? [];
        if (is_string($routes)) {
            $routes = json_decode($routes, true) ?: [];
        }
        $cleanRoutes = [];
        foreach ((array)$routes as $rt) {
            if (!is_array($rt)) continue;
            $rk = trim((string)($rt['route_key'] ?? ''));
            $rtType = trim((string)($rt['target_type'] ?? $targetType));
            $rtId = trim((string)($rt['target_id'] ?? ''));
            if ($rk !== '' && $rtId !== '' && in_array($rtType, self::ALLOWED_TARGET_TYPES, true)) {
                $cleanRoutes[] = ['route_key' => $rk, 'target_type' => $rtType, 'target_id' => $rtId];
            }
        }
        $routesJson = json_encode($cleanRoutes, JSON_UNESCAPED_UNICODE);

        $fields = [
            $name,
            trim((string)($tpl['description'] ?? '')),
            $splitMode,
            trim((string)($tpl['split_generator_config_id'] ?? '')) ?: null,
            trim((string)($tpl['split_instructions'] ?? '')) ?: null,
            trim((string)($tpl['split_model_override'] ?? '')) ?: null,
            trim((string)($tpl['split_fallback_model'] ?? '')) ?: null,
            trim((string)($tpl['worker_model_override'] ?? '')) ?: null,
            trim((string)($tpl['worker_fallback_model'] ?? '')) ?: null,
            $targetType,
            $targetId,
            $routesJson,
            $childInputMode,
            trim((string)($tpl['child_prompt_template'] ?? '')) ?: null,
            trim((string)($tpl['child_wtf_input_key'] ?? '')) ?: 'batch_item',
            trim((string)($tpl['child_wtf_shared_key'] ?? '')) ?: 'shared_context',
            trim((string)($tpl['child_wtf_output_key'] ?? '')) ?: null,
            $maxConcurrency,
            $mergeMode,
            (string)($tpl['merge_separator'] ?? "\n\n---\n\n"),
            trim((string)($tpl['merge_generator_config_id'] ?? '')) ?: null,
            trim((string)($tpl['merge_instructions'] ?? '')) ?: null,
            trim((string)($tpl['writeback_context_key'] ?? '')) ?: null,
        ];

        if ($id > 0) {
            $sql = "UPDATE swarmish_templates SET
                name=?, description=?, split_mode=?, split_generator_config_id=?, split_instructions=?, split_model_override=?,
                split_fallback_model=?, worker_model_override=?, worker_fallback_model=?,
                target_type=?, target_id=?, routes_json=?, child_input_mode=?, child_prompt_template=?,
                child_wtf_input_key=?, child_wtf_shared_key=?, child_wtf_output_key=?, max_concurrency=?,
                merge_mode=?, merge_separator=?, merge_generator_config_id=?, merge_instructions=?, writeback_context_key=?
                WHERE id=? AND user_id=?";
            $this->pdo->prepare($sql)->execute(array_merge($fields, [$id, $userId]));
        } else {
            $sql = "INSERT INTO swarmish_templates (
                user_id, name, description, split_mode, split_generator_config_id, split_instructions, split_model_override,
                split_fallback_model, worker_model_override, worker_fallback_model,
                target_type, target_id, routes_json, child_input_mode, child_prompt_template,
                child_wtf_input_key, child_wtf_shared_key, child_wtf_output_key, max_concurrency,
                merge_mode, merge_separator, merge_generator_config_id, merge_instructions, writeback_context_key, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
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
        $this->pdo->prepare("DELETE FROM swarmish_templates WHERE id = ? AND user_id = ?")->execute([$templateId, $userId]);
    }

    // ── RUNS ─────────────────────────────────────────────────────────────────

    public function listRunsPaged(int $userId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $c = $this->pdo->prepare("SELECT COUNT(*) FROM swarmish_runs WHERE user_id = ?");
        $c->execute([$userId]);
        $total = (int)$c->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT r.id, r.template_id, r.title, r.status, r.phase, r.items_total, r.items_done, r.items_failed, r.is_generating, r.created_at, r.updated_at, t.name AS template_name
            FROM swarmish_runs r
            JOIN swarmish_templates t ON t.id = r.template_id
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
            SELECT id, template_id, title, status, phase, items_total, items_done, items_failed, last_error, is_generating
            FROM swarmish_runs WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$runId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;

        $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM swarmish_run_items WHERE run_id = ? AND status = 'running'");
        $cStmt->execute([$runId]);
        $row['items_running'] = (int)$cStmt->fetchColumn();
        return $row;
    }

    public function getRun(int $userId, int $runId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*, t.name AS template_name, t.target_type, t.merge_mode, t.split_mode, t.split_model_override AS tpl_split_model_override, t.split_fallback_model AS tpl_split_fallback_model
            FROM swarmish_runs r
            JOIN swarmish_templates t ON t.id = r.template_id
            WHERE r.id = ? AND r.user_id = ?
        ");
        $stmt->execute([$runId, $userId]);
        $run = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$run) return null;

        $run['id'] = (int)$run['id'];
        $run['is_generating'] = (bool)$run['is_generating'];

        $iStmt = $this->pdo->prepare("SELECT * FROM swarmish_run_items WHERE run_id = ? ORDER BY item_index ASC");
        $iStmt->execute([$runId]);
        $items = $iStmt->fetchAll(PDO::FETCH_ASSOC);
        $spRunQ = $this->pdo->prepare("SELECT status FROM splash_runs WHERE id = ?");
        $spRoleQ = $this->pdo->prepare("SELECT sort_order, role_name, status, req_bytes, req_peak_bytes, api_calls, model_used, LENGTH(output_text) AS out_bytes FROM splash_run_roles WHERE run_id = ? ORDER BY sort_order ASC");
        foreach ($items as &$it) {
            $it['id'] = (int)$it['id'];
            $it['item_index'] = (int)$it['item_index'];
            $it['item_data'] = json_decode((string)($it['item_json'] ?? 'null'), true);
            $it['child_splash_roles'] = [];
            $it['child_run_status'] = null;
            if (($it['resolved_target_type'] ?? '') === 'splash_template' && (int)($it['child_run_id'] ?? 0) > 0) {
                $cid = (int)$it['child_run_id'];
                $spRunQ->execute([$cid]);
                $it['child_run_status'] = $spRunQ->fetchColumn() ?: null;
                $spRoleQ->execute([$cid]);
                $it['child_splash_roles'] = $spRoleQ->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        unset($it);
        $run['items'] = $items;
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
        ?string $fallbackModel = null
    ): array {
        $tpl = $this->getTemplate($userId, $templateId);
        if (!$tpl) throw new Exception("Swarmish template #{$templateId} not found.");

        $runTitle = trim((string)$title) ?: ($tpl['name'] . ' — ' . date('Y-m-d H:i'));
        $shared = ($sharedText !== null) ? $sharedText : $sourceText;
        $cleanModelOv = trim((string)$modelOverride) ?: null;
        $cleanFallback = trim((string)$fallbackModel) ?: null;

        $stmt = $this->pdo->prepare("
            INSERT INTO swarmish_runs (user_id, template_id, title, model_override, fallback_model, status, phase, source_text, shared_text, is_generating)
            VALUES (?, ?, ?, ?, ?, 'running', 'splitting', ?, ?, ?)
        ");
        $stmt->execute([$userId, $templateId, $runTitle, $cleanModelOv, $cleanFallback, $sourceText, $shared, $dispatch ? 1 : 0]);
        $runId = (int)$this->pdo->lastInsertId();

        if ($dispatch) {
            $this->dispatchCoordinator($runId, $userId);
        }

        return $this->getRun($userId, $runId);
    }

    public function retryFailedItems(int $userId, int $runId, ?int $onlyItemId = null): array
    {
        $run = $this->getRun($userId, $runId);
        if (!$run) throw new Exception("Swarmish Run #{$runId} not found.");

        $alreadyActive = $this->isRunActive($runId);

        if ((int)$run['items_total'] === 0 || $run['phase'] === 'splitting') {
            $this->pdo->prepare("UPDATE swarmish_runs SET status='running', phase='splitting', last_error=NULL, is_generating=1, finished_at=NULL WHERE id=? AND user_id=?")
                ->execute([$runId, $userId]);
        } else {
            if ($onlyItemId !== null && $onlyItemId > 0) {
                $this->pdo->prepare("UPDATE swarmish_run_items SET status='pending', error_text=NULL, worker_pid=NULL, finished_at=NULL WHERE id=? AND run_id=? AND status IN ('failed','cancelled','pending','running')")
                    ->execute([$onlyItemId, $runId]);
            } else {
                $resetStatuses = $alreadyActive ? "'failed','cancelled'" : "'failed','cancelled','running'";
                $this->pdo->prepare("UPDATE swarmish_run_items SET status='pending', error_text=NULL, worker_pid=NULL, finished_at=NULL WHERE run_id=? AND status IN ({$resetStatuses})")
                    ->execute([$runId]);
            }
            $this->refreshRunCounters($runId);
            $this->pdo->prepare("UPDATE swarmish_runs SET status='running', phase='fanning', last_error=NULL, is_generating=1, finished_at=NULL WHERE id=? AND user_id=?")
                ->execute([$runId, $userId]);
        }

        if (!$alreadyActive) {
            $this->dispatchCoordinator($runId, $userId);
        }
        return $this->getRun($userId, $runId);
    }

    public function resplitRun(
        int $userId,
        int $runId,
        ?string $modelOverride = null,
        ?string $fallbackModel = null,
        string $extraInstructions = ''
    ): array {
        $run = $this->getRun($userId, $runId);
        if (!$run) throw new Exception("Swarmish Run #{$runId} not found.");

        $cleanModel = ($modelOverride !== null && trim($modelOverride) !== '') ? trim($modelOverride) : null;
        $cleanFb = ($fallbackModel !== null && trim($fallbackModel) !== '') ? trim($fallbackModel) : null;
        $cleanExtra = trim($extraInstructions) !== '' ? trim($extraInstructions) : null;

        // Flip to 'running' + 'splitting' FIRST (never pass through 'cancelled' so WTF never observes a transient cancelled state)
        $this->pdo->prepare("
            UPDATE swarmish_runs
            SET status = 'running',
                phase = 'splitting',
                items_total = 0,
                items_done = 0,
                items_failed = 0,
                final_output_text = NULL,
                final_output_json = NULL,
                last_error = NULL,
                split_req_bytes = NULL,
                merge_req_bytes = NULL,
                split_model_override = ?,
                split_fallback_model = ?,
                split_extra_instructions = ?,
                split_raw_output = NULL,
                split_model_used = NULL,
                split_debug_log = NULL,
                is_generating = 1,
                finished_at = NULL
            WHERE id = ? AND user_id = ?
        ")->execute([$cleanModel, $cleanFb, $cleanExtra, $runId, $userId]);

        // Kill any previous coordinator/item workers & child runs, then clear old items
        $this->stopWorkersForResplit($userId, $runId);
        $this->pdo->prepare("DELETE FROM swarmish_run_items WHERE run_id = ? AND user_id = ?")->execute([$runId, $userId]);

        $this->dispatchCoordinator($runId, $userId);
        return $this->getRun($userId, $runId);
    }

    private function stopWorkersForResplit(int $userId, int $runId): void
    {
        $coordPidFile = $this->projectRoot . "/temp/swarmish_pid_{$runId}.pid";
        if (class_exists('\App\Core\ProcessUtils')) {
            \App\Core\ProcessUtils::killPidFile($coordPidFile);
        }
        $itemsSt = $this->pdo->prepare("SELECT worker_pid, resolved_target_type, child_run_id FROM swarmish_run_items WHERE run_id = ? AND status IN ('running','pending')");
        $itemsSt->execute([$runId]);
        $splashEngine = null;
        $wtfExecutor = null;
        foreach ($itemsSt->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $wpid = (int)($it['worker_pid'] ?? 0);
            if ($wpid > 0 && class_exists('\App\Core\ProcessUtils')) {
                \App\Core\ProcessUtils::killPidGraceful($wpid);
            }
            $childId = (int)($it['child_run_id'] ?? 0);
            $targetType = $it['resolved_target_type'] ?? '';
            if ($childId > 0) {
                if ($targetType === 'splash_template') {
                    if (!$splashEngine) $splashEngine = new SplashEngine();
                    try { $splashEngine->cancelRun($userId, $childId); } catch (\Throwable $e) {}
                } elseif ($targetType === 'wtf_workflow') {
                    if (!$wtfExecutor) $wtfExecutor = new \App\Wtf\WorkflowExecutor();
                    try { $wtfExecutor->cancelRun($userId, $childId); } catch (\Throwable $e) {}
                }
            }
        }
    }

    public function stopRun(int $userId, int $runId): array
    {
        // 1. Mark run cancelled immediately
        $this->pdo->prepare("UPDATE swarmish_runs SET status='cancelled', is_generating=0, finished_at=NOW() WHERE id=? AND user_id=?")
            ->execute([$runId, $userId]);

        // 2. Kill coordinator process
        $coordPidFile = $this->projectRoot . "/temp/swarmish_pid_{$runId}.pid";
        if (class_exists('\App\Core\ProcessUtils')) {
            \App\Core\ProcessUtils::killPidFile($coordPidFile);
        }

        // 3. Kill all active item worker processes
        $itemsSt = $this->pdo->prepare("SELECT id, worker_pid, resolved_target_type, child_run_id FROM swarmish_run_items WHERE run_id = ? AND status IN ('running','pending')");
        $itemsSt->execute([$runId]);
        $splashEngine = null;
        $wtfExecutor = null;

        foreach ($itemsSt->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $wpid = (int)($it['worker_pid'] ?? 0);
            if ($wpid > 0 && class_exists('\App\Core\ProcessUtils')) {
                \App\Core\ProcessUtils::killPidGraceful($wpid);
            }
            // Cascade stop into child Splash or WTF run
            $childId = (int)($it['child_run_id'] ?? 0);
            $targetType = $it['resolved_target_type'] ?? '';
            if ($childId > 0) {
                if ($targetType === 'splash_template') {
                    if (!$splashEngine) $splashEngine = new SplashEngine();
                    try { $splashEngine->cancelRun($userId, $childId); } catch (\Throwable $e) {}
                } elseif ($targetType === 'wtf_workflow') {
                    if (!$wtfExecutor) $wtfExecutor = new \App\Wtf\WorkflowExecutor();
                    try { $wtfExecutor->cancelRun($userId, $childId); } catch (\Throwable $e) {}
                }
            }
        }

        // 4. Mark all unfinished items failed/cancelled & refresh counters
        $this->pdo->prepare("UPDATE swarmish_run_items SET status='failed', error_text='Cancelled by user', worker_pid=NULL, finished_at=NOW() WHERE run_id=? AND status IN ('running','pending')")
            ->execute([$runId]);
        $this->refreshRunCounters($runId);

        return $this->getRun($userId, $runId);
    }

    public function dispatchCoordinator(int $runId, int $userId, ?int $itemId = null): void
    {
        $payload = ['run_id' => $runId, 'user_id' => $userId];
        if ($itemId !== null && $itemId > 0) {
            $payload['item_id'] = $itemId;
        }

        $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? (getenv('WORDNET_PYAPI_URL') ?: 'http://127.0.0.1:8009'), '/');

        $ch = curl_init($pyapiUrl . '/aiprovider/swarmish_bg');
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
            throw new Exception("PyAPI dispatch failed for /aiprovider/swarmish_bg: " . ($err ?: "HTTP {$code}"));
        }
    }

    // ── EXECUTION PHASES (Called by bash/swarmish_bg_runner.php) ─────────────

    public function executeSplit(int $userId, int $runId): void
    {
        $run = $this->getRun($userId, $runId);
        if (!$run) throw new Exception("Run #{$runId} not found.");
        $tpl = $this->getTemplate($userId, (int)$run['template_id']);
        if (!$tpl) throw new Exception("Template #{$run['template_id']} not found.");

        $items = [];
        if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(__DIR__ . '/PolliTelemetry.php')) {
            require_once __DIR__ . '/PolliTelemetry.php';
        }
        if ($tpl['split_mode'] === 'json_array') {
            $parsed = $this->parseJsonItems((string)$run['source_text']);
            if ($parsed === null) {
                throw new Exception("split_mode='json_array' failed: source_text is not valid JSON array or {items:[...]}.");
            }
            $items = $parsed;
        } else {
            $this->phaseReqBytes = 0;
            $hasShared = trim((string)($run['shared_text'] ?? '')) !== '';
            $swCtx = ['user_id' => $userId, 'module_key' => 'swarmish', 'module_run_id' => (string)$runId, 'sub_ref' => 'split'];
            if (empty(\App\Service\PolliTelemetry::getContext()['wtf_run_id'])) {
                $swCtx = array_merge($swCtx, \App\Service\PolliTelemetry::getInstance()->resolveWtfStepForModule('swarmish_run', 'swarmish_run_id', $runId));
            }
            \App\Service\PolliTelemetry::pushContext($swCtx);
            try {
                $splitModelOv = !empty($run['split_model_override']) ? $run['split_model_override'] : ($run['model_override'] ?? null);
                $splitFbOv = !empty($run['split_fallback_model']) ? $run['split_fallback_model'] : ($run['fallback_model'] ?? null);
                $extraSplitInstr = trim((string)($run['split_extra_instructions'] ?? ''));
                $items = $this->callAiSplitter($userId, $tpl, (string)$run['source_text'], $splitModelOv, $splitFbOv, $hasShared, $extraSplitInstr, $runId);
            } finally {
                \App\Service\PolliTelemetry::popContext();
            }
            $this->pdo->prepare("UPDATE swarmish_runs SET split_req_bytes=? WHERE id=?")->execute([$this->phaseReqBytes ?: null, $runId]);
        }

        $this->pdo->prepare("DELETE FROM swarmish_run_items WHERE run_id = ?")->execute([$runId]);

        $ins = $this->pdo->prepare("
            INSERT INTO swarmish_run_items (run_id, user_id, item_index, item_key, item_title, route_key, item_json, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
        ");

        foreach (array_values($items) as $idx => $it) {
            if (!is_array($it)) {
                $it = ['key' => 'ITEM_' . ($idx + 1), 'title' => 'Item ' . ($idx + 1), 'brief' => (string)$it];
            }
            $key = substr((string)($it['key'] ?? $it['id'] ?? ('ITEM_' . ($idx + 1))), 0, 100);
            $title = substr((string)($it['title'] ?? $it['name'] ?? $key), 0, 255);
            $routeKey = isset($it['route_key']) ? substr((string)$it['route_key'], 0, 100) : null;
            $ins->execute([$runId, $userId, $idx, $key, $title, $routeKey, json_encode($it, JSON_UNESCAPED_UNICODE)]);
        }

        $total = count($items);
        $this->pdo->prepare("UPDATE swarmish_runs SET items_total=?, items_done=0, items_failed=0, phase='fanning' WHERE id=?")
            ->execute([$total, $runId]);
    }

    public function executeSingleItem(int $userId, int $runId, int $itemId): void
    {
        $run = $this->getRun($userId, $runId);
        $tpl = $run ? $this->getTemplate($userId, (int)$run['template_id']) : null;
        if (!$run || !$tpl) throw new Exception("Run or template missing.");

        $st = $this->pdo->prepare("SELECT * FROM swarmish_run_items WHERE id = ? AND run_id = ?");
        $st->execute([$itemId, $runId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) throw new Exception("Item #{$itemId} not found.");

        $this->pdo->prepare("UPDATE swarmish_run_items SET status='running', progress_text='Starting...', progress_log=NULL, output_text=NULL, worker_pid=?, attempts=attempts+1, started_at=NOW(), error_text=NULL WHERE id=?")
            ->execute([getmypid(), $itemId]);

        if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(__DIR__ . '/PolliTelemetry.php')) {
            require_once __DIR__ . '/PolliTelemetry.php';
        }
        $swItemTel = false;
        if (class_exists('\App\Service\PolliTelemetry', false)) {
            $swCtx = ['user_id' => $userId, 'module_key' => 'swarmish', 'module_run_id' => (string)$runId, 'sub_ref' => "item:{$itemId}"];
            if (empty(\App\Service\PolliTelemetry::getContext()['wtf_run_id'])) {
                $swCtx = array_merge($swCtx, \App\Service\PolliTelemetry::getInstance()->resolveWtfStepForModule('swarmish_run', 'swarmish_run_id', $runId));
            }
            \App\Service\PolliTelemetry::pushContext($swCtx);
            $swItemTel = true;
        }
        try {
            // Resolve target (Dynamic Route Table -> fallback to default target)
            $targetType = $tpl['target_type'];
            $targetId = $tpl['target_id'];
            $itemRoute = trim((string)($item['route_key'] ?? ''));
            if ($itemRoute !== '' && !empty($tpl['routes'])) {
                foreach ($tpl['routes'] as $rt) {
                    if (strcasecmp($rt['route_key'], $itemRoute) === 0) {
                        $targetType = $rt['target_type'];
                        $targetId = $rt['target_id'];
                        break;
                    }
                }
            }

            $this->pdo->prepare("UPDATE swarmish_run_items SET resolved_target_type=?, resolved_target_id=? WHERE id=?")
                ->execute([$targetType, $targetId, $itemId]);

            $itemData = json_decode((string)($item['item_json'] ?? '{}'), true) ?: [];
            $sharedText = ($tpl['child_input_mode'] === 'shared_and_item') ? (string)($run['shared_text'] ?? '') : '';
            $formattedPrompt = $this->formatChildPrompt($tpl, $sharedText, $itemData);

            $outputText = '';
            $childRunId = null;

            if ($targetType === 'splash_template') {
                $splashEngine = new SplashEngine();
                $existingChildId = (int)($item['child_run_id'] ?? 0);
                $spRun = ($existingChildId > 0) ? $splashEngine->getRun($userId, $existingChildId) : null;
                $externalSplashDriver = false;

                if ($spRun && $spRun['status'] === 'done') {
                    $childRunId = $existingChildId;
                    $totalRoles = count($spRun['roles'] ?? []);
                    foreach ($spRun['roles'] ?? [] as $r) {
                        if ($r['status'] === 'done') {
                            $rNum = (int)$r['sort_order'] + 1;
                            $bytes = strlen((string)($r['output_text'] ?? ''));
                            $this->updateItemProgress($itemId, "Splash #{$childRunId} · Role {$rNum}/{$totalRoles} done", "Role {$rNum}/{$totalRoles} done: {$r['role_name']} ({$bytes} B)");
                        }
                    }
                } elseif ($spRun && $spRun['status'] === 'running') {
                    $childRunId = $existingChildId;
                    $totalRoles = count($spRun['roles'] ?? []);
                    $externalSplashDriver = !empty($spRun['is_generating']);
                    $this->updateItemProgress($itemId, "Splash #{$childRunId} · Attached...", "Attached to running Splash #{$childRunId}");
                    foreach ($spRun['roles'] ?? [] as $r) {
                        if ($r['status'] === 'done') {
                            $rNum = (int)$r['sort_order'] + 1;
                            $bytes = strlen((string)($r['output_text'] ?? ''));
                            $this->updateItemProgress($itemId, "Splash #{$childRunId} · Role {$rNum}/{$totalRoles} done", "Role {$rNum}/{$totalRoles} done: {$r['role_name']} ({$bytes} B)");
                        }
                    }
                } elseif ($spRun && in_array($spRun['status'], ['failed', 'cancelled'], true)) {
                    $spRun = $splashEngine->resumeRun($userId, $existingChildId);
                    $childRunId = $existingChildId;
                    $totalRoles = count($spRun['roles'] ?? []);
                    foreach ($spRun['roles'] ?? [] as $r) {
                        if ($r['status'] === 'done') {
                            $rNum = (int)$r['sort_order'] + 1;
                            $bytes = strlen((string)($r['output_text'] ?? ''));
                            $this->updateItemProgress($itemId, "Splash #{$childRunId} · Role {$rNum}/{$totalRoles} done", "Role {$rNum}/{$totalRoles} done: {$r['role_name']} ({$bytes} B)");
                        }
                    }
                    $this->updateItemProgress($itemId, "Splash #{$childRunId} · Resuming...", "Resumed Splash #{$childRunId} from failed role");
                } else {
                    $spRun = $splashEngine->startRun($userId, (int)$targetId, $formattedPrompt, "Swarmish #{$runId}: {$item['item_title']}");
                    $childRunId = (int)$spRun['id'];
                    $this->pdo->prepare("UPDATE swarmish_run_items SET child_run_id=? WHERE id=?")->execute([$childRunId, $itemId]);
                    $totalRoles = count($spRun['roles'] ?? []);
                    $this->updateItemProgress($itemId, "Splash #{$childRunId} · Starting ({$totalRoles} roles)", "Started Splash #{$childRunId}");
                }

                $loggedRoles = [];
                foreach ($spRun['roles'] ?? [] as $r) {
                    if ($r['status'] === 'done') $loggedRoles[(int)$r['id']] = true;
                }

                while ($spRun['status'] === 'running') {
                    if (!$this->isRunActive($runId)) throw new Exception('Parent run cancelled.');
                    foreach ($spRun['roles'] ?? [] as $r) {
                        if (in_array($r['status'], ['pending', 'active'], true)) {
                            $rNum = (int)$r['sort_order'] + 1;
                            $this->updateItemProgress($itemId, "Splash #{$childRunId} · Role {$rNum}/{$totalRoles}: {$r['role_name']}");
                            break;
                        }
                    }
                    if ($externalSplashDriver && !empty($spRun['is_generating'])) {
                        sleep(2);
                        $spRun = $splashEngine->getRun($userId, $childRunId) ?: $spRun;
                    } else {
                        $externalSplashDriver = false;
                        $effWorkerModel = !empty($run['model_override']) ? $run['model_override'] : ($tpl['worker_model_override'] ?? null);
                        $effWorkerFb = !empty($run['fallback_model']) ? $run['fallback_model'] : ($tpl['worker_fallback_model'] ?? null);
                        $spRun = $splashEngine->runNextRole($userId, $childRunId, $effWorkerModel, $effWorkerFb);
                    }
                    foreach ($spRun['roles'] ?? [] as $r) {
                        $rid = (int)$r['id'];
                        if ($r['status'] === 'done' && empty($loggedRoles[$rid])) {
                            $loggedRoles[$rid] = true;
                            $rNum = (int)$r['sort_order'] + 1;
                            $bytes = strlen((string)($r['output_text'] ?? ''));
                            $reqB = (int)($r['req_bytes'] ?? 0);
                            $reqStr = $reqB > 0 ? ("↑ " . round($reqB / 1024, 1) . " KB -> ") : "";
                            $this->updateItemProgress($itemId, "Splash #{$childRunId} · Role {$rNum}/{$totalRoles} done", "Role {$rNum}/{$totalRoles} done: {$r['role_name']} ({$reqStr}↓ " . round($bytes / 1024, 1) . " KB)");
                        }
                    }
                }
                $childReqSum = 0;
                foreach ($spRun['roles'] ?? [] as $r) {
                    $childReqSum += (int)($r['req_bytes'] ?? 0);
                }
                if ($childReqSum > 0) {
                    $this->pdo->prepare("UPDATE swarmish_run_items SET req_bytes=? WHERE id=?")->execute([$childReqSum, $itemId]);
                }
                if ($spRun['status'] !== 'done') {
                    $partial = $this->collectPartialSplashOutput($spRun);
                    if ($partial !== '') {
                        $this->pdo->prepare("UPDATE swarmish_run_items SET output_text=? WHERE id=?")->execute([$partial, $itemId]);
                    }
                    throw new Exception("Splash Run #{$childRunId} ended with '{$spRun['status']}': " . ($spRun['last_error'] ?? ''));
                }
                $outputText = (string)($spRun['final_output_text'] ?? '');
            } elseif ($targetType === 'wtf_workflow') {
                $executor = new WorkflowExecutor();
                $itemKey = $tpl['child_wtf_input_key'] ?: 'batch_item';
                $sharedKey = $tpl['child_wtf_shared_key'] ?: 'shared_context';
                $childCtx = [$itemKey => $itemData];
                if ($sharedText !== '') $childCtx[$sharedKey] = $sharedText;

                $wfRun = $executor->startRun($userId, (int)$targetId, "Swarmish #{$runId}: {$item['item_title']}", $childCtx, true);
                $childRunId = (int)$wfRun['id'];
                $this->pdo->prepare("UPDATE swarmish_run_items SET child_run_id=? WHERE id=?")->execute([$childRunId, $itemId]);
                $totalSteps = count($wfRun['steps'] ?? []);
                $this->updateItemProgress($itemId, "WTF #{$childRunId} · Starting ({$totalSteps} steps)", "Started WTF Run #{$childRunId}");
                $lastStepSig = '';

                while (in_array($wfRun['status'], ['running', 'pending', 'paused'], true)) {
                    if (!$this->isRunActive($runId)) throw new Exception('Parent run cancelled.');
                    foreach ($wfRun['steps'] ?? [] as $si => $s) {
                        if ($s['status'] === 'active' || $s['status'] === 'pending') {
                            $sig = "Step " . ($si + 1) . "/{$totalSteps}: {$s['label']}";
                            if ($sig !== $lastStepSig) {
                                $lastStepSig = $sig;
                                $this->updateItemProgress($itemId, "WTF #{$childRunId} · {$sig}", $sig);
                            }
                            break;
                        }
                    }
                    sleep(2);
                    $wfRun = $executor->getRun($userId, $childRunId);
                    if (!$wfRun) throw new Exception("WTF Child Run #{$childRunId} disappeared.");
                }
                if ($wfRun['status'] !== 'done') {
                    throw new Exception("WTF Sub-Workflow #{$childRunId} ended with status '{$wfRun['status']}'.");
                }

                $outKey = $tpl['child_wtf_output_key'] ?? '';
                if ($outKey !== '' && isset($wfRun['context'][$outKey])) {
                    $val = $wfRun['context'][$outKey];
                    $outputText = is_string($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE);
                } else {
                    $lastStep = end($wfRun['steps']);
                    $outputText = (string)($lastStep['result_summary'] ?? json_encode($wfRun['context'], JSON_UNESCAPED_UNICODE));
                }
            } elseif ($targetType === 'generator_config') {
                $this->updateItemProgress($itemId, "Generator: {$targetId}...", "Calling generator '{$targetId}'");
                $effWorkerModel = !empty($run['model_override']) ? $run['model_override'] : ($tpl['worker_model_override'] ?? null);
                $effWorkerFb = !empty($run['fallback_model']) ? $run['fallback_model'] : ($tpl['worker_fallback_model'] ?? null);
                $this->phaseReqBytes = 0;
                $outputText = $this->runChunkedPromptWithRetry($userId, $targetId, $effWorkerModel, $formattedPrompt, $effWorkerFb);
                $itemReqBytes = $this->phaseReqBytes;
                $this->pdo->prepare("UPDATE swarmish_run_items SET req_bytes=? WHERE id=?")->execute([$itemReqBytes ?: null, $itemId]);
                $this->updateItemProgress($itemId, "Generator done", "Generator finished (↑ " . round($itemReqBytes / 1024, 1) . " KB -> ↓ " . round(strlen($outputText) / 1024, 1) . " KB)");
            } else {
                throw new Exception("Unsupported target_type '{$targetType}'.");
            }

            $this->updateItemProgress($itemId, 'Completed', 'Completed (' . strlen($outputText) . ' B)');
            $this->pdo->prepare("UPDATE swarmish_run_items SET status='done', output_text=?, worker_pid=NULL, finished_at=NOW() WHERE id=?")
                ->execute([$outputText, $itemId]);
        } catch (\Throwable $e) {
            $errorMsg = $e->getMessage();
            $rescued = false;
            if (empty($GLOBALS['spw_in_superfish']) && class_exists('\App\Service\SuperfishEngine')) {
                $sf = new \App\Service\SuperfishEngine();
                if ($sf->shouldTrigger($userId, 'swarmish', 'on_failure')) {
                    $this->updateItemProgress($itemId, "Invoking Superfish 🐳 rescue...", "Item failed ({$errorMsg}) -> Superfish rescue started");
                    $inc = $sf->rescueOrQaSync($userId, 'swarmish', (string)$runId, "Item #{$item['item_index']}: {$item['item_title']}", 'on_failure', $errorMsg, [
                        'item_id' => $itemId,
                        'item_key' => $item['item_key'],
                        'child_run_id' => $item['child_run_id'] ?? null,
                    ]);
                    if ($inc && in_array($inc['status'], ['rescued', 'qa_fixed'], true)) {
                        $this->updateItemProgress($itemId, "Rescued by Superfish 🐳", "Superfish successfully rescued item output");
                        $rescued = true;
                    }
                }
            }

            if (!$rescued) {
                $this->updateItemProgress($itemId, 'Failed', 'FAILED: ' . $errorMsg);
                $this->pdo->prepare("UPDATE swarmish_run_items SET status='failed', error_text=?, worker_pid=NULL, finished_at=NOW() WHERE id=?")
                    ->execute([$errorMsg, $itemId]);
            }
        } finally {
            if ($swItemTel) {
                \App\Service\PolliTelemetry::popContext();
            }
        }
    }

    public function executeMerge(int $userId, int $runId): void
    {
        $run = $this->getRun($userId, $runId);
        $tpl = $this->getTemplate($userId, (int)$run['template_id']);
        $items = $run['items'] ?? [];

        $mode = $tpl['merge_mode'] ?? 'concat_text';
        $sep = str_replace(['\\n', '\\t'], ["\n", "\t"], (string)($tpl['merge_separator'] ?? "\n\n---\n\n"));

        $finalText = '';
        $finalJson = null;

        if ($mode === 'json_array') {
            $arr = [];
            foreach ($items as $it) {
                $raw = (string)($it['output_text'] ?? '');
                $dec = json_decode($raw, true);
                $arr[] = ($dec !== null) ? $dec : $raw;
            }
            $finalJson = json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $finalText = $finalJson;
        } elseif ($mode === 'json_flatten') {
            $flat = [];
            foreach ($items as $it) {
                $dec = $this->parseAnyJson((string)($it['output_text'] ?? ''));
                if (is_array($dec)) {
                    if (isset($dec['sketches']) && is_array($dec['sketches'])) {
                        $flat = array_merge($flat, $dec['sketches']);
                    } elseif (array_is_list($dec)) {
                        $flat = array_merge($flat, $dec);
                    } else {
                        $flat[] = $dec;
                    }
                }
            }
            $finalJson = json_encode($flat, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $finalText = $finalJson;
        } elseif ($mode === 'ai_reduce') {
            $chunks = [];
            foreach ($items as $it) {
                $chunks[] = "### {$it['item_key']}: {$it['item_title']}\n" . (string)($it['output_text'] ?? '');
            }
            $combined = implode($sep, $chunks);
            $instr = trim((string)($tpl['merge_instructions'] ?? 'Synthesize and unify the item outputs below into a single cohesive document.'));
            $prompt = "{$instr}\n\n═══ ITEM OUTPUTS ═══\n{$combined}";

            $runModelOv = !empty($run['model_override']) ? $run['model_override'] : ($tpl['worker_model_override'] ?? null);
            $runModelFb = !empty($run['fallback_model']) ? $run['fallback_model'] : ($tpl['worker_fallback_model'] ?? null);
            $chunkNote = "\n\nDELIVERY RULE: Aim for ~1,800-2,400 words per response. If you need more length, end cleanly with [[SAGE_MORE]] on its own line to continue seamlessly.";
            $this->phaseReqBytes = 0;
            if (!class_exists('\App\Service\PolliTelemetry', false) && is_file(__DIR__ . '/PolliTelemetry.php')) {
                require_once __DIR__ . '/PolliTelemetry.php';
            }
            $swMergeTel = false;
            if (class_exists('\App\Service\PolliTelemetry', false)) {
                $swCtx = ['user_id' => $userId, 'module_key' => 'swarmish', 'module_run_id' => (string)$runId, 'sub_ref' => 'merge'];
                if (empty(\App\Service\PolliTelemetry::getContext()['wtf_run_id'])) {
                    $swCtx = array_merge($swCtx, \App\Service\PolliTelemetry::getInstance()->resolveWtfStepForModule('swarmish_run', 'swarmish_run_id', $runId));
                }
                \App\Service\PolliTelemetry::pushContext($swCtx);
                $swMergeTel = true;
            }
            try {
                $finalText = $this->runChunkedPromptWithRetry(
                    $userId,
                    $tpl['merge_generator_config_id'] ?? null,
                    $runModelOv,
                    $prompt . $chunkNote,
                    $runModelFb
                );
            } finally {
                if ($swMergeTel) \App\Service\PolliTelemetry::popContext();
            }
            $this->pdo->prepare("UPDATE swarmish_runs SET merge_req_bytes=? WHERE id=?")->execute([$this->phaseReqBytes ?: null, $runId]);
        } else {
            // concat_text
            $parts = [];
            foreach ($items as $it) {
                $parts[] = "## {$it['item_key']} — {$it['item_title']}\n\n" . trim((string)($it['output_text'] ?? ''));
            }
            $finalText = implode($sep, $parts);
        }

        $this->pdo->prepare("
            UPDATE swarmish_runs
            SET status='done', phase='done', final_output_text=?, final_output_json=?, is_generating=0, finished_at=NOW()
            WHERE id=?
        ")->execute([$finalText, $finalJson, $runId]);
    }

    public function refreshRunCounters(int $runId): array
    {
        $row = $this->pdo->query("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status='done' THEN 1 ELSE 0 END) AS done_cnt,
                SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) AS fail_cnt,
                SUM(CASE WHEN status='running' THEN 1 ELSE 0 END) AS run_cnt,
                SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pend_cnt
            FROM swarmish_run_items WHERE run_id = " . (int)$runId)->fetch(PDO::FETCH_ASSOC);

        $this->pdo->prepare("UPDATE swarmish_runs SET items_total=?, items_done=?, items_failed=? WHERE id=?")
            ->execute([(int)$row['total'], (int)$row['done_cnt'], (int)$row['fail_cnt'], $runId]);

        return array_map('intval', $row);
    }

    public function isRunActive(int $runId): bool
    {
        $st = $this->pdo->prepare("SELECT status, is_generating FROM swarmish_runs WHERE id = ?");
        $st->execute([$runId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r && $r['status'] === 'running' && (int)$r['is_generating'] === 1;
    }

    // ── PRIVATE HELPERS ──────────────────────────────────────────────────────

    private function collectPartialSplashOutput(array $spRun): string
    {
        $doneRoles = array_values(array_filter($spRun['roles'] ?? [], fn($r) => $r['status'] === 'done' && trim((string)($r['output_text'] ?? '')) !== ''));
        if (empty($doneRoles)) return '';
        $total = count($spRun['roles'] ?? []);
        $parts = ["=== PARTIAL SPLASH OUTPUT (" . count($doneRoles) . "/{$total} roles completed on Splash Run #{$spRun['id']}) ==="];
        foreach ($doneRoles as $dr) {
            $num = (int)$dr['sort_order'] + 1;
            $parts[] = "## ROLE {$num}: {$dr['role_name']}\n\n" . trim((string)$dr['output_text']);
        }
        return implode("\n\n---\n\n", $parts);
    }

    /**
     * Keeps a Swarmish item's progress_log, status, and output_text synchronized
     * when its linked child Splash run is restarted or advanced from splash.php UI.
     */
    public function syncSplashProgressToItem(int $splashRunId): void
    {
        if ($splashRunId <= 0) return;

        $st = $this->pdo->prepare("
            SELECT id, run_id, user_id, status
            FROM swarmish_run_items
            WHERE resolved_target_type = 'splash_template' AND child_run_id = ?
            ORDER BY id DESC LIMIT 1
        ");
        $st->execute([$splashRunId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) return;

        $itemId = (int)$item['id'];
        $swarmishRunId = (int)$item['run_id'];
        $userId = (int)$item['user_id'];

        $splashEngine = new SplashEngine();
        $spRun = $splashEngine->getRun($userId, $splashRunId);
        if (!$spRun) return;

        $roles = $spRun['roles'] ?? [];
        $totalRoles = count($roles);
        $doneCount = 0;
        $activeText = null;
        $logLines = ["[" . date('H:i:s') . "] Synced Splash #{$splashRunId} ({$totalRoles} roles)"];

        $syncReqTotal = 0;
        foreach ($roles as $r) {
            $rNum = (int)$r['sort_order'] + 1;
            $syncReqTotal += (int)($r['req_bytes'] ?? 0);
            if ($r['status'] === 'done') {
                $doneCount++;
                $bytes = strlen((string)($r['output_text'] ?? ''));
                $reqB = (int)($r['req_bytes'] ?? 0);
                $reqStr = $reqB > 0 ? ("↑ " . round($reqB / 1024, 1) . " KB -> ") : "";
                $ts = !empty($r['finished_at']) ? date('H:i:s', strtotime((string)$r['finished_at'])) : date('H:i:s');
                $logLines[] = "[{$ts}] Role {$rNum}/{$totalRoles} done: {$r['role_name']} ({$reqStr}↓ " . round($bytes / 1024, 1) . " KB)";
            } elseif ($r['status'] === 'active' || ($activeText === null && $r['status'] === 'pending')) {
                $activeText = "Splash #{$splashRunId} · Role {$rNum}/{$totalRoles}: {$r['role_name']}";
            } elseif ($r['status'] === 'failed') {
                $ts = !empty($r['finished_at']) ? date('H:i:s', strtotime((string)$r['finished_at'])) : date('H:i:s');
                $logLines[] = "[{$ts}] Role {$rNum}/{$totalRoles} FAILED: {$r['role_name']} — " . ($r['error_text'] ?? '');
            }
        }

        if ($spRun['status'] === 'done') {
            $logLines[] = '[' . date('H:i:s') . "] Completed ({$doneCount}/{$totalRoles} roles, " . strlen((string)($spRun['final_output_text'] ?? '')) . ' B)';
            $this->pdo->prepare("
                UPDATE swarmish_run_items
                SET status='done', progress_text=?, progress_log=?, output_text=?, req_bytes=COALESCE(NULLIF(?, 0), req_bytes), error_text=NULL, worker_pid=NULL, finished_at=NOW()
                WHERE id=?
            ")->execute([
                "Completed ({$doneCount}/{$totalRoles} roles via Splash)",
                implode("\n", $logLines),
                (string)($spRun['final_output_text'] ?? ''),
                $syncReqTotal,
                $itemId,
            ]);
            $counts = $this->refreshRunCounters($swarmishRunId);
            $coordAlive = $this->isCoordinatorAlive($swarmishRunId);

            if (!$coordAlive) {
                if ($counts['pend_cnt'] === 0 && $counts['run_cnt'] === 0 && $counts['fail_cnt'] === 0 && $counts['total'] > 0) {
                    $this->pdo->prepare("UPDATE swarmish_runs SET status='running', phase='merging', last_error=NULL, is_generating=1, finished_at=NULL WHERE id=? AND status != 'cancelled'")
                        ->execute([$swarmishRunId]);
                    $this->executeMerge($userId, $swarmishRunId);
                    $this->syncSwarmishStatusToWtf($swarmishRunId, "Swarmish #{$swarmishRunId} completed after Splash #{$splashRunId} retry.");
                } elseif ($counts['pend_cnt'] > 0) {
                    $this->pdo->prepare("UPDATE swarmish_runs SET status='running', phase='fanning', last_error=NULL, is_generating=1, finished_at=NULL WHERE id=? AND status != 'cancelled'")
                        ->execute([$swarmishRunId]);
                    try { $this->dispatchCoordinator($swarmishRunId, $userId); } catch (\Throwable $e) {}
                    $this->syncSwarmishStatusToWtf($swarmishRunId, "Swarmish #{$swarmishRunId} resumed remaining items via Splash #{$splashRunId}.");
                } elseif ($counts['fail_cnt'] > 0) {
                    $this->pdo->prepare("UPDATE swarmish_runs SET last_error=? WHERE id=?")
                        ->execute(["{$counts['fail_cnt']} item(s) still failed.", $swarmishRunId]);
                }
            }
            return;
        }

        if ($spRun['status'] === 'running') {
            $pText = $activeText ?: "Splash #{$splashRunId} · {$doneCount}/{$totalRoles} done";
            $this->pdo->prepare("
                UPDATE swarmish_run_items
                SET status='running', progress_text=?, progress_log=?, error_text=NULL, finished_at=NULL
                WHERE id=?
            ")->execute([mb_substr($pText, 0, 255), implode("\n", $logLines), $itemId]);
            $this->refreshRunCounters($swarmishRunId);
            $this->pdo->prepare("
                UPDATE swarmish_runs
                SET status='running', phase='fanning', last_error=NULL, finished_at=NULL
                WHERE id=? AND status IN ('failed','running','done')
            ")->execute([$swarmishRunId]);
            $this->syncSwarmishStatusToWtf($swarmishRunId, "Swarmish #{$swarmishRunId} resumed via Splash #{$splashRunId}...");
            return;
        }

        if (in_array($spRun['status'], ['failed', 'cancelled'], true)) {
            $partial = $this->collectPartialSplashOutput($spRun);
            $errMsg = "Splash Run #{$splashRunId} ended with '{$spRun['status']}': " . ($spRun['last_error'] ?? '');
            $logLines[] = '[' . date('H:i:s') . '] FAILED: ' . $errMsg;
            $this->pdo->prepare("
                UPDATE swarmish_run_items
                SET status='failed', progress_text=?, progress_log=?, output_text=COALESCE(NULLIF(?, ''), output_text), error_text=?, worker_pid=NULL, finished_at=NOW()
                WHERE id=?
            ")->execute([
                "Failed ({$doneCount}/{$totalRoles} done)",
                implode("\n", $logLines),
                $partial,
                $errMsg,
                $itemId,
            ]);
            $counts = $this->refreshRunCounters($swarmishRunId);
            if (!$this->isCoordinatorAlive($swarmishRunId) && $counts['pend_cnt'] === 0 && $counts['run_cnt'] === 0 && $counts['fail_cnt'] > 0) {
                $this->pdo->prepare("UPDATE swarmish_runs SET status='failed', phase='failed', last_error=?, is_generating=0, finished_at=NOW() WHERE id=? AND status != 'cancelled'")
                    ->execute(["{$counts['fail_cnt']} item(s) failed: {$errMsg}", $swarmishRunId]);
            }
        }
    }

    public function isCoordinatorAlive(int $swarmishRunId): bool
    {
        $pidFile = $this->projectRoot . "/temp/swarmish_pid_{$swarmishRunId}.pid";
        if (!is_file($pidFile)) return false;
        $pid = (int)trim((string)@file_get_contents($pidFile));
        return $pid > 0 && file_exists("/proc/{$pid}");
    }

    public function syncSplashStatusToWtf(int $splashRunId, string $summary = ''): void
    {
        if ($splashRunId <= 0) return;
        $this->reviveMatchingWtfSteps('splash_run', 'splash_run_id', $splashRunId, $summary ?: "Splash #{$splashRunId} resumed.");
    }

    public function syncSwarmishStatusToWtf(int $swarmishRunId, string $summary = '', bool $allowRewindFromDone = false): void
    {
        if ($swarmishRunId <= 0) return;
        $this->reviveMatchingWtfSteps('swarmish_run', 'swarmish_run_id', $swarmishRunId, $summary ?: "Swarmish #{$swarmishRunId} resumed.", $allowRewindFromDone);
    }

    private function reviveMatchingWtfSteps(string $handlerKey, string $jsonKey, int $childId, string $summary, bool $allowRewindFromDone = false): void
    {
        try {
            $stepStatuses = $allowRewindFromDone ? "'failed', 'active', 'rescuing', 'done'" : "'failed', 'active', 'rescuing'";
            $runStatuses = $allowRewindFromDone ? "'failed', 'cancelled', 'running', 'paused', 'done'" : "'failed', 'running', 'paused'";
            $jsonPath = '$.' . preg_replace('/[^a-zA-Z0-9_]/', '', $jsonKey);
            $st = $this->pdo->prepare("
                SELECT s.id AS step_id, s.run_id AS wtf_run_id, s.sort_order, s.user_id, s.status AS step_status, s.result_json, r.status AS run_status
                FROM wtf_run_steps s
                JOIN wtf_runs r ON r.id = s.run_id
                WHERE s.handler_key = ?
                  AND (
                      CAST(JSON_UNQUOTE(JSON_EXTRACT(s.result_json, ?)) AS UNSIGNED) = ?
                      OR s.result_json LIKE ?
                  )
                  AND r.status IN ({$runStatuses})
                  AND s.status IN ({$stepStatuses})
                ORDER BY s.id DESC
            ");
            $st->execute([$handlerKey, $jsonPath, $childId, '%"' . $jsonKey . '"%' . $childId . '%']);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $resData = json_decode((string)($row['result_json'] ?? '{}'), true);
                if (!is_array($resData) || (int)($resData[$jsonKey] ?? 0) !== $childId) continue;

                $stepId = (int)$row['step_id'];
                $wtfRunId = (int)$row['wtf_run_id'];
                $sortOrder = (int)$row['sort_order'];
                $uid = (int)$row['user_id'];

                if ($allowRewindFromDone && $row['step_status'] === 'done' && $row['run_status'] !== 'running') {
                    // Reset downstream steps so WTF re-runs them with the new Swarmish split output
                    $this->pdo->prepare("
                        UPDATE wtf_run_steps
                        SET status = 'pending', result_summary = NULL, result_json = NULL, error_text = NULL, started_at = NULL, finished_at = NULL, attempts = 0
                        WHERE run_id = ? AND sort_order > ?
                    ")->execute([$wtfRunId, $sortOrder]);
                }

                if (in_array($row['step_status'], ['failed', 'rescuing'], true) || ($allowRewindFromDone && $row['step_status'] === 'done' && $row['run_status'] !== 'running') || in_array($row['run_status'], ['failed', 'cancelled'], true)) {
                    // Clear any leftover Superfish rescuing incident for this WTF step
                    try {
                        $this->pdo->prepare("
                            UPDATE superfish_incidents
                            SET status = 'failed', is_generating = 0, resolution_summary = COALESCE(NULLIF(resolution_summary,''), 'Superseded by manual child rerun.'), finished_at = COALESCE(finished_at, NOW())
                            WHERE module_key = 'wtf' AND target_run_id = ? AND is_generating = 1
                        ")->execute([(string)$wtfRunId]);
                    } catch (\Throwable $ignore) {}

                    $this->pdo->prepare("
                        UPDATE wtf_run_steps
                        SET status = 'active', error_text = NULL, finished_at = NULL, result_summary = ?
                        WHERE id = ?
                    ")->execute([$summary, $stepId]);

                    $runStatusGuard = $allowRewindFromDone ? "" : " AND status != 'cancelled'";
                    $this->pdo->prepare("
                        UPDATE wtf_runs
                        SET status = 'running', current_step_id = ?, finished_at = NULL
                        WHERE id = ?{$runStatusGuard}
                    ")->execute([$stepId, $wtfRunId]);

                    $this->pdo->prepare("
                        INSERT INTO wtf_run_events (run_id, user_id, step_id, event_type, message, ts)
                        VALUES (?, ?, ?, 'step_retried', ?, ?)
                    ")->execute([$wtfRunId, $uid, $stepId, $summary, (int)round(microtime(true) * 1000)]);

                    // Cascade revival upward if this WTF run was launched via sub_workflow
                    $this->reviveMatchingWtfSteps('sub_workflow', 'sub_run_id', $wtfRunId, $summary, $allowRewindFromDone);
                }
            }
        } catch (\Throwable $e) {
            $wtfLog = $this->projectRoot . '/wtflogs/swarmish_bg.log';
            @file_put_contents($wtfLog, '[' . date('Y-m-d H:i:s') . "] reviveMatchingWtfSteps({$handlerKey}, {$childId}) error: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }

    private function updateItemProgress(int $itemId, string $progressText, ?string $appendLine = null): void
    {
        if ($appendLine !== null && trim($appendLine) !== '') {
            $curStmt = $this->pdo->prepare("SELECT progress_log FROM swarmish_run_items WHERE id = ?");
            $curStmt->execute([$itemId]);
            $curLog = (string)($curStmt->fetchColumn() ?: '');
            $lines = $curLog !== '' ? explode("\n", $curLog) : [];
            $lines[] = '[' . date('H:i:s') . '] ' . trim($appendLine);
            if (count($lines) > 100) {
                $lines = array_slice($lines, -100);
            }
            $newLog = implode("\n", $lines);
            $this->pdo->prepare("UPDATE swarmish_run_items SET progress_text=?, progress_log=? WHERE id=?")
                ->execute([mb_substr($progressText, 0, 255), $newLog, $itemId]);
        } else {
            $this->pdo->prepare("UPDATE swarmish_run_items SET progress_text=? WHERE id=?")
                ->execute([mb_substr($progressText, 0, 255), $itemId]);
        }
    }

    private function formatChildPrompt(array $tpl, string $sharedText, array $itemData): string
    {
        $itemPretty = json_encode($itemData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $custom = trim((string)($tpl['child_prompt_template'] ?? ''));
        if ($custom !== '') {
            return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($sharedText, $itemPretty, $itemData) {
                $k = trim($m[1]);
                if ($k === 'shared') return $sharedText;
                if ($k === 'item') return $itemPretty;
                $val = $itemData;
                foreach (explode('.', $k) as $seg) {
                    if (is_array($val) && array_key_exists($seg, $val)) $val = $val[$seg];
                    else return '';
                }
                return is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string)$val;
            }, $custom);
        }

        $parts = [];
        if ($sharedText !== '') {
            $parts[] = "═══ SHARED WORLD / CONTEXT ═══\n{$sharedText}";
        }
        $parts[] = "═══ ASSIGNED WORK ITEM ═══\n{$itemPretty}";
        return implode("\n\n", $parts);
    }

    private function splitLog(int $runId, string $msg): void
    {
        $logFile = $this->projectRoot . '/wtflogs/swarmish_bg.log';
        if (!is_dir(dirname($logFile))) @mkdir(dirname($logFile), 0777, true);
        @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . "] [Run:{$runId}:Split] {$msg}\n", FILE_APPEND);
    }

    private function saveSplitDiagnostics(int $runId, ?string $modelUsed, ?string $rawOutput, array $debugLines): void
    {
        if ($runId <= 0) return;
        try {
            $this->pdo->prepare("UPDATE swarmish_runs SET split_model_used=?, split_raw_output=?, split_debug_log=? WHERE id=?")
                ->execute([
                    $modelUsed,
                    $rawOutput,
                    implode("\n", $debugLines),
                    $runId,
                ]);
        } catch (\Throwable $e) {}
    }

    private function callAiSplitter(int $userId, array $tpl, string $sourceText, ?string $runModelOverride = null, ?string $runFallbackModel = null, bool $hasShared = true, string $extraInstructions = '', int $runId = 0): array
    {
        $instr = trim((string)($tpl['split_instructions'] ?? 'Split the source text into discrete work items (e.g. episodes or scenes).'));
        if (trim($extraInstructions) !== '') {
            $instr .= "\n\n[RERUN / SPECIFIC SPLITTER GUIDANCE]:\n" . trim($extraInstructions);
        }
        $routeHint = '';
        if (!empty($tpl['routes'])) {
            $keys = implode(', ', array_map(fn($r) => $r['route_key'], $tpl['routes']));
            $routeHint = "\n- Optional \"route_key\" per item from allowed values: [{$keys}].";
        }

        $isSharedAndItem = (($tpl['child_input_mode'] ?? 'shared_and_item') === 'shared_and_item');
        if ($isSharedAndItem && $hasShared) {
            $brevityRule = "- Conciseness (CRITICAL): Downstream workers ALREADY receive Shared Context separately! Keep each item's `brief` concise (~150-350 words: episode scope, key beats, character list, page target)—NEVER copy large shared lore verbatim into `brief`.";
        } elseif ($isSharedAndItem && !$hasShared) {
            $brevityRule = "- Self-contained briefs (IMPORTANT): No separate Shared Context is attached for downstream workers—they receive ONLY the item you produce here. Include the essential details, character specifics, and beats each worker needs to execute independently.";
        } else {
            $brevityRule = "- Do NOT repeat full shared worldbuilding lore inside each item; extract only per-item specifics.";
        }

        $cardinalityRule = "Match the source's natural episode/project count. "
            . "If the source specifies a multi-episode season or arc (even if described as 'one continuous story' across N episodes, e.g. 3 episodes), output N separate items (1 item per episode: EP01, EP02, EP03, ...). "
            . "Only output 1 item if the source is genuinely a single standalone episode/one-shot.";

        $userPrompt = "Analyze the SOURCE TEXT and output ONLY raw valid JSON (no markdown code fences) matching this exact structure:\n"
            . "{\"items\": [{\"key\": \"EP01\", \"title\": \"Short Title\", \"brief\": \"Concise focused scope/beats for this item\"}]}\n"
            . "Rules:\n- Cardinality: {$cardinalityRule}\n"
            . "{$brevityRule}{$routeHint}\n"
            . "- Specific instructions: {$instr}\n\n"
            . "═══ SOURCE TEXT ═══\n{$sourceText}\n═══ END SOURCE TEXT ═══\n\n"
            . "FINAL SPLITTER CHECKLIST (CRITICAL — READ AFTER SOURCE TEXT):\n"
            . "1. Scan the source text above for the exact episode/chapter count (e.g. 'three episodes', EP01/EP02/EP03, etc.).\n"
            . "2. Output 1 object in `items` per episode/chapter ({$cardinalityRule}).\n"
            . "3. Specific instructions: {$instr}\n"
            . "4. Respond ONLY with raw valid closed JSON: {\"items\": [...]}.";

        $effectiveSplitModel = $runModelOverride ?: ($tpl['split_model_override'] ?? null);
        $effectiveSplitFallback = $runFallbackModel ?: ($tpl['split_fallback_model'] ?? null);
        $modelForCap = $effectiveSplitModel ?: \App\Core\AIProvider::DEFAULT_MODEL;
        $modelCap = class_exists('\App\Core\AIProvider') && method_exists('\App\Core\AIProvider', 'getPollinationsMaxTokensForModel')
            ? \App\Core\AIProvider::getPollinationsMaxTokensForModel($modelForCap)
            : 65536;

        $lastRaw = '';
        $debugLines = [
            'src_bytes=' . strlen($sourceText) . ', prompt_bytes=' . strlen($userPrompt) . ', model=' . ($effectiveSplitModel ?: ($tpl['split_generator_config_id'] ?: $modelForCap)) . ($effectiveSplitFallback ? ", fallback={$effectiveSplitFallback}" : '')
        ];
        $this->splitLog($runId, $debugLines[0]);

        for ($splitTry = 1; $splitTry <= 2; $splitTry++) {
            $curPrompt = $userPrompt;
            // Keep splitter max_tokens bounded so 400KB+ source prompts don't exceed context_length = input + max_tokens
            $maxTok = ($splitTry === 1) ? min(8192, $modelCap) : min(16384, $modelCap);
            if ($splitTry === 2) {
                $curPrompt .= "\n\nCRITICAL RETRY NOTE: Your previous output was truncated or invalid JSON. Keep EVERY item's `brief` under 200 words and return ONLY complete, valid, closed JSON with NO markdown fences.";
            }

            $t0 = microtime(true);
            try {
                if (!empty($tpl['split_generator_config_id'])) {
                    $lastRaw = $this->callGeneratorPrompt($userId, $tpl['split_generator_config_id'], $curPrompt, $effectiveSplitModel, true, $effectiveSplitFallback, $maxTok);
                } else {
                    $lastRaw = $this->callRawModelWithRetry($modelForCap, [
                        ['role' => 'system', 'content' => 'You are a precise structured JSON splitter. Output ONLY raw valid closed JSON with no markdown fences and no commentary.'],
                        ['role' => 'user', 'content' => $curPrompt],
                    ], ['jsonMode' => true, 'max_tokens' => $maxTok, 'timeout' => 310], $effectiveSplitFallback);
                }
            } catch (\Throwable $callEx) {
                $dt = round(microtime(true) - $t0, 2);
                $errLine = "try={$splitTry} max_tokens={$maxTok} dur={$dt}s ERROR: " . $callEx->getMessage();
                $debugLines[] = $errLine;
                $this->splitLog($runId, $errLine);
                $this->saveSplitDiagnostics($runId, $modelForCap, $lastRaw !== '' ? $lastRaw : $callEx->getMessage(), $debugLines);
                if ($splitTry >= 2) {
                    throw $callEx;
                }
                continue;
            }

            $dt = round(microtime(true) - $t0, 2);
            $items = $this->parseJsonItems($lastRaw);
            $cnt = is_array($items) ? count($items) : 0;
            $statLine = "try={$splitTry} max_tokens={$maxTok} dur={$dt}s raw_bytes=" . strlen($lastRaw) . " parsed_items={$cnt}";
            $debugLines[] = $statLine;
            $this->splitLog($runId, $statLine);

            if ($items !== null && !empty($items)) {
                $this->saveSplitDiagnostics($runId, $modelForCap, $lastRaw, $debugLines);
                return $items;
            }
        }

        $this->saveSplitDiagnostics($runId, $modelForCap, $lastRaw, $debugLines);
        throw new Exception("AI Splitter returned invalid JSON after 2 attempts. Raw output starts: " . mb_substr(trim($lastRaw), 0, 240));
    }

    private function runChunkedPromptWithRetry(int $userId, ?string $configId, ?string $modelOverride, string $userPrompt, ?string $fallbackModel = null): string
    {
        $conv = [['role' => 'user', 'content' => $userPrompt]];
        $chunks = [];
        for ($c = 1; $c <= 6; $c++) {
            $raw = !empty($configId)
                ? $this->callGeneratorPrompt($userId, $configId, $conv, $modelOverride, false, $fallbackModel)
                : $this->callRawModelWithRetry($modelOverride ?: \App\Core\AIProvider::DEFAULT_MODEL, $conv, ['max_tokens' => 16384, 'timeout' => 310], $fallbackModel);

            $trimmed = trim($raw);
            $hasMore = (bool)preg_match('/\[\[(?:SAGE_MORE|WRISH_MORE|SPLASH_MORE)\]\][\s\*_`~]*$/i', $trimmed);
            $clean = trim((string)preg_replace('/[\*_`~]*\[\[(?:SAGE_MORE|SAGE_DONE|WRISH_MORE|SPLASH_MORE)\]\][\*_`~]*\s*$/i', '', $trimmed));
            if ($clean !== '') $chunks[] = $clean;
            if (!$hasMore || $c >= 6) break;

            $conv[] = ['role' => 'assistant', 'content' => $clean];
            $conv[] = ['role' => 'user', 'content' => 'Continue seamlessly from where you left off without repeating earlier text. End with [[SAGE_MORE]] only if another chunk is needed.'];
        }
        return trim((string)preg_replace('/[\*_`~]*\[\[(?:SAGE_MORE|SAGE_DONE|WRISH_MORE|SPLASH_MORE)\]\][\*_`~]*/i', '', implode("\n\n", $chunks)));
    }

    private function callRawModelWithRetry(string $model, array $messages, array $opts, ?string $fallbackModel = null): string
    {
        $opts['timeout'] = $opts['timeout'] ?? 310;

        $runPhase = function (string $m) use ($messages, $opts): string {
            $lastEx = null;
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                try {
                    $reqPayloadJson = json_encode(['model' => $m, 'messages' => $messages], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    $this->phaseReqBytes += is_string($reqPayloadJson) ? strlen($reqPayloadJson) : 0;
                    return $this->spw->getAIProvider()->sendMessage($m, $messages, $opts);
                } catch (\Throwable $e) {
                    $lastEx = $e;
                    $errStr = $e->getMessage();
                    $isFilter = \App\Core\AIProvider::isContentFilterError($errStr);
                    $transient = \App\Core\AIProvider::isTransientError($errStr);
                    if ((!$transient && !$isFilter) || $attempt >= 3) throw $e;
                    sleep($isFilter ? 2 : ($attempt * 4));
                }
            }
            throw $lastEx ?? new Exception('AI call failed after retries.');
        };

        try {
            return $runPhase($model);
        } catch (\Throwable $primaryEx) {
            $fb = trim((string)$fallbackModel);
            if ($fb !== '' && strcasecmp($fb, $model) !== 0) {
                return $runPhase($fb);
            }
            throw $primaryEx;
        }
    }

    private function callGeneratorPrompt(int $userId, string $configId, string|array $userPromptOrMessages, ?string $modelOverride = null, bool $jsonMode = false, ?string $fallbackModel = null, ?int $maxTokensCap = null): string
    {
        $rec = $this->repo->findActiveForUser($configId, $userId);
        if (!$rec) throw new Exception("Generator config '{$configId}' not found.");

        $sysParts = [];
        if ($rec->systemRole) $sysParts[] = $rec->systemRole;
        if (!empty($rec->instructions)) $sysParts[] = "═══ RULES & PROTOCOLS ═══\n" . implode("\n\n", $rec->instructions);

        $messages = [];
        if (!empty($sysParts)) $messages[] = ['role' => 'system', 'content' => implode("\n\n", $sysParts)];
        if (is_array($userPromptOrMessages)) {
            foreach ($userPromptOrMessages as $m) $messages[] = $m;
        } else {
            $messages[] = ['role' => 'user', 'content' => $userPromptOrMessages];
        }

        $opts = [];
        if (isset($rec->parameters['temperature'])) $opts['temperature'] = (float)$rec->parameters['temperature']['default'];
        $cfgMaxTok = isset($rec->parameters['max_tokens']) ? (int)$rec->parameters['max_tokens']['default'] : 16384;
        $opts['max_tokens'] = ($maxTokensCap !== null && $maxTokensCap > 0) ? min($cfgMaxTok, $maxTokensCap) : $cfgMaxTok;
        $opts['timeout'] = 310;
        if ($jsonMode) $opts['jsonMode'] = true;

        $model = $modelOverride ?: $rec->model;
        return $this->callRawModelWithRetry($model, $messages, $opts, $fallbackModel);
    }

    private function parseJsonItems(string $raw): ?array
    {
        $dec = $this->parseAnyJson($raw);
        if (!is_array($dec)) return null;
        if (isset($dec['items']) && is_array($dec['items'])) return $dec['items'];
        if (array_is_list($dec)) return $dec;
        return null;
    }

    private function parseAnyJson(string $raw): mixed
    {
        $cleaned = trim($raw);
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
        $cleaned = preg_replace('/\s*```$/', '', $cleaned);
        $cleaned = trim($cleaned);
        if ($cleaned === '') return null;

        $dec = json_decode($cleaned, true);
        if (json_last_error() === JSON_ERROR_NONE) return $dec;

        $firstObj = strpos($cleaned, '{');
        $firstArr = strpos($cleaned, '[');
        $start = ($firstObj !== false && ($firstArr === false || $firstObj < $firstArr)) ? $firstObj : $firstArr;
        if ($start === false) return null;
        $endChar = ($start === $firstObj) ? '}' : ']';
        $end = strrpos($cleaned, $endChar);
        if ($end === false || $end <= $start) return null;

        $dec = json_decode(substr($cleaned, $start, $end - $start + 1), true);
        return (json_last_error() === JSON_ERROR_NONE) ? $dec : null;
    }
}