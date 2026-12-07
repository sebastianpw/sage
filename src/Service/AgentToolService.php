<?php
// src/Service/AgentToolService.php
// ─────────────────────────────────────────────────────────────────────────────
// Reusable Tool Registry & Safe Execution Layer.
// Auto-discovers App\Service\Tools\*ToolProvider classes and automatically
// seeds/syncs tool schemas via schema_hash while preserving user toggles
// (is_enabled, autoload) and manual CRUD customizations (schema_hash='custom').
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\Service\Tools\ToolProviderInterface;

class AgentToolService
{
    public const ALLOWED_TYPES = [
        'builtin',
        'shell_template',
        'sql_query',
        'http_webhook',
        'generator_config',
        'php_service',
    ];

    public const ALLOWED_AUTOLOAD = [
        'always',
        'on_demand',
    ];

    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private array $syncedUsers = [];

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
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `agent_tools` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL,
                `name` VARCHAR(64) NOT NULL,
                `description` TEXT NOT NULL,
                `tool_type` VARCHAR(32) NOT NULL DEFAULT 'builtin',
                `category` VARCHAR(64) NOT NULL DEFAULT 'general',
                `parameters_json` LONGTEXT NOT NULL,
                `handler_config_json` LONGTEXT DEFAULT NULL,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `autoload` VARCHAR(20) NOT NULL DEFAULT 'always',
                `is_builtin` TINYINT(1) NOT NULL DEFAULT 0,
                `requires_approval` TINYINT(1) NOT NULL DEFAULT 0,
                `schema_hash` VARCHAR(32) DEFAULT NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_agent_tool_user_name` (`user_id`, `name`),
                KEY `idx_agent_tools_user_enabled` (`user_id`, `is_enabled`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        try {
            $this->pdo->exec("ALTER TABLE `agent_tools` ADD COLUMN `category` VARCHAR(64) NOT NULL DEFAULT 'general' AFTER `tool_type`");
        } catch (\Throwable $e) {}

        try {
            $this->pdo->exec("ALTER TABLE `agent_tools` ADD COLUMN `autoload` VARCHAR(20) NOT NULL DEFAULT 'always' AFTER `is_enabled`");
        } catch (\Throwable $e) {}

        try {
            $this->pdo->exec("ALTER TABLE `agent_tools` ADD COLUMN `schema_hash` VARCHAR(32) DEFAULT NULL AFTER `requires_approval`");
        } catch (\Throwable $e) {}
    }

    /**
     * Discover all *ToolProvider.php classes inside src/Service/Tools/
     * and collect their tool definitions.
     */
    private function getDefaultToolDefinitions(): array
    {
        $iface = __DIR__ . '/Tools/ToolProviderInterface.php';
        if (is_file($iface)) {
            require_once $iface;
        }

        $toolsDir = __DIR__ . '/Tools';
        $files = is_dir($toolsDir) ? (glob($toolsDir . '/*ToolProvider.php') ?: []) : [];
        sort($files);

        $all = [];
        foreach ($files as $file) {
            require_once $file;
            $short = basename($file, '.php');
            $fqcn = 'App\\Service\\Tools\\' . $short;
            if (!class_exists($fqcn)) continue;

            $provider = new $fqcn();
            if ($provider instanceof ToolProviderInterface) {
                foreach ($provider->getDefinitions() as $def) {
                    if (is_array($def) && !empty($def['name'])) {
                        $all[] = $def;
                    }
                }
            }
        }

        return $all;
    }

    /**
     * Automatically inserts any newly discovered provider tools for the user
     * and updates outdated system-managed schemas (where schema_hash != 'custom'),
     * while strictly preserving user-set is_enabled & autoload flags.
     */
    public function syncProviderTools(int $userId, bool $force = false): int
    {
        if (!$force && !empty($this->syncedUsers[$userId])) {
            return 0;
        }

        $defaults = $this->getDefaultToolDefinitions();
        if (empty($defaults)) {
            $this->syncedUsers[$userId] = true;
            return 0;
        }

        $existingStmt = $this->pdo->prepare("SELECT id, name, schema_hash FROM agent_tools WHERE user_id = ?");
        $existingStmt->execute([$userId]);
        $existingByName = [];
        foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existingByName[$row['name']] = $row;
        }

        $insStmt = $this->pdo->prepare("
            INSERT INTO agent_tools
                (user_id, name, description, tool_type, category, parameters_json, handler_config_json, is_enabled, autoload, is_builtin, requires_approval, schema_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
        ");

        $updStmt = $this->pdo->prepare("
            UPDATE agent_tools
            SET description = ?, tool_type = ?, category = ?, parameters_json = ?, handler_config_json = ?, schema_hash = ?
            WHERE id = ? AND user_id = ?
        ");

        $changed = 0;
        foreach ($defaults as $tool) {
            $name = (string)$tool['name'];
            $desc = (string)($tool['description'] ?? '');
            $type = (string)($tool['tool_type'] ?? 'builtin');
            $cat = (string)($tool['category'] ?? 'general');
            $autoload = in_array($tool['autoload'] ?? 'always', self::ALLOWED_AUTOLOAD, true) ? $tool['autoload'] : 'always';
            $enabled = !isset($tool['is_enabled']) || $tool['is_enabled'] ? 1 : 0;
            $isBuiltin = !empty($tool['is_builtin']) ? 1 : 0;

            $paramsJson = json_encode($tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $cfgJson = json_encode($tool['config'] ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $hash = md5($type . '|' . $cat . '|' . $desc . '|' . $paramsJson . '|' . $cfgJson);

            if (!isset($existingByName[$name])) {
                $insStmt->execute([$userId, $name, $desc, $type, $cat, $paramsJson, $cfgJson, $enabled, $autoload, $isBuiltin, $hash]);
                $changed++;
            } else {
                $curHash = $existingByName[$name]['schema_hash'] ?? null;
                if ($curHash !== 'custom' && $curHash !== $hash) {
                    $updStmt->execute([$desc, $type, $cat, $paramsJson, $cfgJson, $hash, (int)$existingByName[$name]['id'], $userId]);
                    $changed++;
                }
            }
        }

        $this->syncedUsers[$userId] = true;
        return $changed;
    }

    public function seedDefaultTools(int $userId, bool $onlyIfEmpty = true): int
    {
        if ($onlyIfEmpty) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM agent_tools WHERE user_id = ?");
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) {
                return 0;
            }
        }
        return $this->syncProviderTools($userId, true);
    }

    public function listTools(int $userId, bool $onlyEnabled = false): array
    {
        $this->syncProviderTools($userId, false);

        $sql = "SELECT * FROM agent_tools WHERE user_id = ?";
        if ($onlyEnabled) {
            $sql .= " AND is_enabled = 1";
        }
        $sql .= " ORDER BY is_builtin DESC, category ASC, name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['user_id'] = (int)$r['user_id'];
            $r['category'] = $r['category'] ?? 'general';
            $r['autoload'] = in_array($r['autoload'] ?? 'always', self::ALLOWED_AUTOLOAD, true) ? $r['autoload'] : 'always';
            $r['is_enabled'] = (bool)$r['is_enabled'];
            $r['is_builtin'] = (bool)$r['is_builtin'];
            $r['requires_approval'] = (bool)$r['requires_approval'];
            $r['parameters'] = json_decode($r['parameters_json'] ?? '{}', true) ?: ['type' => 'object', 'properties' => new \stdClass()];
            $r['handler_config'] = json_decode($r['handler_config_json'] ?? '{}', true) ?: [];
        }
        unset($r);

        return $rows;
    }

    public function getTool(int $userId, int $toolId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM agent_tools WHERE id = ? AND user_id = ?");
        $stmt->execute([$toolId, $userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;

        $r['id'] = (int)$r['id'];
        $r['user_id'] = (int)$r['user_id'];
        $r['category'] = $r['category'] ?? 'general';
        $r['autoload'] = in_array($r['autoload'] ?? 'always', self::ALLOWED_AUTOLOAD, true) ? $r['autoload'] : 'always';
        $r['is_enabled'] = (bool)$r['is_enabled'];
        $r['is_builtin'] = (bool)$r['is_builtin'];
        $r['requires_approval'] = (bool)$r['requires_approval'];
        $r['parameters'] = json_decode($r['parameters_json'] ?? '{}', true) ?: ['type' => 'object', 'properties' => new \stdClass()];
        $r['handler_config'] = json_decode($r['handler_config_json'] ?? '{}', true) ?: [];
        return $r;
    }

    public function saveTool(int $userId, array $data): array
    {
        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $name = trim((string)($data['name'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $toolType = trim((string)($data['tool_type'] ?? 'builtin'));
        $category = preg_replace('/[^a-zA-Z0-9_-]/', '_', trim((string)($data['category'] ?? 'general')));
        if ($category === '') $category = 'general';
        $autoload = trim((string)($data['autoload'] ?? 'always'));
        if (!in_array($autoload, self::ALLOWED_AUTOLOAD, true)) {
            $autoload = 'always';
        }
        $isEnabled = isset($data['is_enabled']) ? ((bool)$data['is_enabled'] ? 1 : 0) : 1;
        $requiresApproval = isset($data['requires_approval']) ? ((bool)$data['requires_approval'] ? 1 : 0) : 0;

        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $name)) {
            throw new Exception("Tool name must be 1-64 characters using only letters, numbers, '_' or '-'.");
        }
        if ($description === '') {
            throw new Exception("Tool description is required so the AI knows when to call it.");
        }
        if (!in_array($toolType, self::ALLOWED_TYPES, true)) {
            throw new Exception("Invalid tool_type '{$toolType}'.");
        }

        $paramsRaw = $data['parameters_json'] ?? '{"type":"object","properties":{}}';
        if (is_array($paramsRaw)) {
            $paramsDecoded = $paramsRaw;
        } else {
            $paramsDecoded = json_decode((string)$paramsRaw, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($paramsDecoded)) {
                throw new Exception("Parameters JSON Schema is invalid JSON: " . json_last_error_msg());
            }
        }
        if (!isset($paramsDecoded['type'])) {
            $paramsDecoded['type'] = 'object';
        }
        if (!isset($paramsDecoded['properties'])) {
            $paramsDecoded['properties'] = new \stdClass();
        }
        $parametersJson = json_encode($paramsDecoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $cfgRaw = $data['handler_config_json'] ?? '{}';
        if (is_array($cfgRaw)) {
            $cfgDecoded = $cfgRaw;
        } else {
            $cfgDecoded = json_decode((string)($cfgRaw ?: '{}'), true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($cfgDecoded)) {
                throw new Exception("Handler Config JSON is invalid JSON: " . json_last_error_msg());
            }
        }
        $handlerConfigJson = json_encode($cfgDecoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if ($id > 0) {
            $existing = $this->getTool($userId, $id);
            if (!$existing) {
                throw new Exception("Tool #{$id} not found.");
            }
            $stmt = $this->pdo->prepare("
                UPDATE agent_tools
                SET name = ?, description = ?, tool_type = ?, category = ?, parameters_json = ?, handler_config_json = ?, is_enabled = ?, autoload = ?, requires_approval = ?, schema_hash = 'custom'
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$name, $description, $toolType, $category, $parametersJson, $handlerConfigJson, $isEnabled, $autoload, $requiresApproval, $id, $userId]);
            return $this->getTool($userId, $id);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO agent_tools
                (user_id, name, description, tool_type, category, parameters_json, handler_config_json, is_enabled, autoload, is_builtin, requires_approval, schema_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'custom')
        ");
        $stmt->execute([$userId, $name, $description, $toolType, $category, $parametersJson, $handlerConfigJson, $isEnabled, $autoload, $requiresApproval]);
        $newId = (int)$this->pdo->lastInsertId();
        return $this->getTool($userId, $newId);
    }

    public function toggleTool(int $userId, int $toolId): ?array
    {
        $stmt = $this->pdo->prepare("UPDATE agent_tools SET is_enabled = NOT is_enabled WHERE id = ? AND user_id = ?");
        $stmt->execute([$toolId, $userId]);
        return $this->getTool($userId, $toolId);
    }

    public function deleteTool(int $userId, int $toolId): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM agent_tools WHERE id = ? AND user_id = ?");
        $stmt->execute([$toolId, $userId]);
        return $stmt->rowCount() > 0;
    }

    public function toOpenAITools(array $tools): array
    {
        $out = [];
        foreach ($tools as $t) {
            if (empty($t['is_enabled'])) continue;
            $params = $t['parameters'] ?? (json_decode($t['parameters_json'] ?? '{}', true) ?: []);
            if (empty($params) || !is_array($params)) {
                $params = ['type' => 'object', 'properties' => new \stdClass()];
            }
            if (isset($params['properties']) && is_array($params['properties']) && empty($params['properties'])) {
                $params['properties'] = new \stdClass();
            }
            $out[] = [
                'type' => 'function',
                'function' => [
                    'name' => $t['name'],
                    'description' => $t['description'],
                    'parameters' => $params,
                ],
            ];
        }
        return $out;
    }

    public function executeTool(int $userId, string $toolName, array $arguments, array $runContext = []): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM agent_tools WHERE user_id = ? AND name = ? AND is_enabled = 1 LIMIT 1");
        $stmt->execute([$userId, $toolName]);
        $tool = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$tool) {
            return [
                'ok' => false,
                'error' => "Tool '{$toolName}' not found or is disabled.",
            ];
        }

        $config = json_decode($tool['handler_config_json'] ?? '{}', true) ?: [];
        $type = $tool['tool_type'] ?? 'builtin';

        try {
            switch ($type) {
                case 'builtin':
                    $builtinKey = $config['builtin_key'] ?? $toolName;
                    return $this->executeBuiltin($userId, $builtinKey, $arguments, $config, $runContext);

                case 'shell_template':
                    return $this->executeShellTemplate($config, $arguments);

                case 'sql_query':
                    return $this->executeSqlQuery($config, $arguments);

                case 'http_webhook':
                    return $this->executeHttpWebhook($config, $arguments);

                case 'generator_config':
                    return $this->executeGeneratorConfig($userId, $config, $arguments);

                case 'php_service':
                    return $this->executePhpService($config, $arguments);

                default:
                    return ['ok' => false, 'error' => "Unsupported tool_type '{$type}'."];
            }
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    // ── Built-in tool implementations ────────────────────────────────────────

    private function executeBuiltin(int $userId, string $key, array $args, array $config, array $runContext): array
    {
        switch ($key) {
            case 'search_tools':
                $q = trim((string)($args['query'] ?? ''));
                $category = trim((string)($args['category'] ?? ''));
                $onlyOnDemand = !empty($args['only_on_demand']);
                $stmt = $this->pdo->prepare("
                    SELECT name, tool_type, category, autoload, description
                    FROM agent_tools
                    WHERE user_id = ? AND is_enabled = 1
                    ORDER BY autoload ASC, category ASC, name ASC
                ");
                $stmt->execute([$userId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $matches = [];
                foreach ($rows as $r) {
                    if ($onlyOnDemand && ($r['autoload'] ?? 'always') !== 'on_demand') continue;
                    if ($category !== '' && strcasecmp((string)$r['category'], $category) !== 0) continue;
                    if ($q !== '') {
                        $hay = strtolower($r['name'] . ' ' . $r['category'] . ' ' . $r['description'] . ' ' . $r['tool_type']);
                        if (!str_contains($hay, strtolower($q))) continue;
                    }
                    $matches[] = [
                        'name' => $r['name'],
                        'category' => $r['category'],
                        'tool_type' => $r['tool_type'],
                        'autoload' => $r['autoload'],
                        'description' => $this->truncateText((string)$r['description'], 240),
                    ];
                    if (count($matches) >= 40) break;
                }
                return [
                    'ok' => true,
                    'count' => count($matches),
                    'tools' => $matches,
                ];

            case 'load_tools':
                $names = $args['names'] ?? [];
                if (is_string($names)) {
                    $names = array_filter(array_map('trim', explode(',', $names)));
                }
                if (!is_array($names) || empty($names)) {
                    return ['ok' => false, 'error' => "'names' array of tool names is required."];
                }
                $cleanNames = array_values(array_unique(array_filter(array_map(fn($n) => trim((string)$n), $names))));
                if (empty($cleanNames)) {
                    return ['ok' => false, 'error' => 'No valid tool names provided.'];
                }
                $placeholders = implode(',', array_fill(0, count($cleanNames), '?'));
                $stmt = $this->pdo->prepare("
                    SELECT name FROM agent_tools
                    WHERE user_id = ? AND is_enabled = 1 AND name IN ($placeholders)
                ");
                $stmt->execute(array_merge([$userId], $cleanNames));
                $found = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $notFound = array_values(array_diff($cleanNames, $found));
                return [
                    'ok' => true,
                    'loaded' => $found,
                    'not_found' => $notFound,
                    'load_tool_names' => $found,
                    'message' => empty($found)
                        ? 'No matching enabled tools found.'
                        : ('Loaded ' . count($found) . ' tool(s) into active session: ' . implode(', ', $found)),
                ];

            case 'manage_plan':
                $steps = $args['steps'] ?? null;
                if (!is_array($steps)) {
                    return ['ok' => false, 'error' => "'steps' array is required."];
                }
                $normalized = [];
                foreach ($steps as $i => $s) {
                    if (!is_array($s)) continue;
                    $status = (string)($s['status'] ?? 'pending');
                    if (!in_array($status, ['pending', 'active', 'done', 'failed', 'skipped'], true)) {
                        $status = 'pending';
                    }
                    $normalized[] = [
                        'id' => (string)($s['id'] ?? ('s' . ($i + 1))),
                        'title' => trim((string)($s['title'] ?? ('Step ' . ($i + 1)))),
                        'status' => $status,
                        'notes' => isset($s['notes']) ? (string)$s['notes'] : '',
                    ];
                }
                $plan = [
                    'title' => trim((string)($args['title'] ?? ($runContext['default_plan_title'] ?? 'Agent Plan'))),
                    'steps' => $normalized,
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ];
                return [
                    'ok' => true,
                    'message' => 'Plan updated (' . count($normalized) . ' steps).',
                    'plan_update' => $plan,
                ];

            case 'ask_human':
                $q = trim((string)($args['question'] ?? ''));
                if ($q === '') {
                    return ['ok' => false, 'error' => "'question' is required."];
                }
                return [
                    'ok' => true,
                    'awaiting_human' => true,
                    'question' => $q,
                ];

            case 'list_files':
                $relPath = trim((string)($args['path'] ?? ''));
                $maxEntries = max(1, min(500, (int)($args['max_entries'] ?? 100)));
                $allowSensitive = !empty($config['allow_sensitive']);
                $abs = $this->resolveProjectPath($relPath, true, $allowSensitive);
                if (!is_dir($abs)) {
                    return ['ok' => false, 'error' => "Directory not found: {$relPath}"];
                }
                $entries = @scandir($abs);
                if ($entries === false) {
                    return ['ok' => false, 'error' => "Cannot read directory: {$relPath}"];
                }
                $items = [];
                foreach ($entries as $e) {
                    if ($e === '.' || $e === '..') continue;
                    if (!$allowSensitive && ($e === 'token' || str_starts_with($e, '.env'))) continue;
                    $full = $abs . '/' . $e;
                    $items[] = [
                        'name' => $e,
                        'type' => is_dir($full) ? 'dir' : 'file',
                        'size' => is_file($full) ? @filesize($full) : null,
                    ];
                    if (count($items) >= $maxEntries) break;
                }
                return [
                    'ok' => true,
                    'path' => $relPath === '' ? '.' : $relPath,
                    'count' => count($items),
                    'entries' => $items,
                ];

            case 'read_file':
                $relPath = trim((string)($args['path'] ?? ''));
                if ($relPath === '') {
                    return ['ok' => false, 'error' => "'path' is required."];
                }
                $allowSensitive = !empty($config['allow_sensitive']);
                $abs = $this->resolveProjectPath($relPath, true, $allowSensitive);
                if (!is_file($abs) || !is_readable($abs)) {
                    return ['ok' => false, 'error' => "File not readable: {$relPath}"];
                }
                $startLine = max(1, (int)($args['start_line'] ?? 1));
                $maxLines = max(1, min(1000, (int)($args['max_lines'] ?? 200)));
                $lines = @file($abs, FILE_IGNORE_NEW_LINES);
                if ($lines === false) {
                    return ['ok' => false, 'error' => "Failed to read file: {$relPath}"];
                }
                $totalLines = count($lines);
                $slice = array_slice($lines, $startLine - 1, $maxLines);
                $content = $this->truncateText(implode("\n", $slice), 16000);
                return [
                    'ok' => true,
                    'path' => $relPath,
                    'total_lines' => $totalLines,
                    'start_line' => $startLine,
                    'returned_lines' => count($slice),
                    'content' => $content,
                ];

            case 'write_file':
                $relPath = trim((string)($args['path'] ?? ''));
                $content = (string)($args['content'] ?? '');
                $mode = ($args['mode'] ?? 'overwrite') === 'append' ? 'append' : 'overwrite';
                if ($relPath === '') {
                    return ['ok' => false, 'error' => "'path' is required."];
                }
                $allowSensitive = !empty($config['allow_sensitive']);
                $abs = $this->resolveProjectPath($relPath, false, $allowSensitive);
                $dir = dirname($abs);
                if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                    return ['ok' => false, 'error' => "Failed to create directory for: {$relPath}"];
                }
                $flags = $mode === 'append' ? FILE_APPEND : 0;
                $bytes = @file_put_contents($abs, $content, $flags);
                if ($bytes === false) {
                    return ['ok' => false, 'error' => "Failed to write file: {$relPath}"];
                }
                return [
                    'ok' => true,
                    'path' => $relPath,
                    'mode' => $mode,
                    'bytes_written' => $bytes,
                ];

            case 'run_shell':
                $command = trim((string)($args['command'] ?? ''));
                if ($command === '') {
                    return ['ok' => false, 'error' => "'command' is required."];
                }
                $maxTimeout = max(5, min(300, (int)($config['max_timeout'] ?? 120)));
                $timeout = max(1, min($maxTimeout, (int)($args['timeout_seconds'] ?? 30)));
                return $this->runCommandWithTimeout($command, $this->projectRoot, $timeout);

            case 'query_db_readonly':
                $sql = trim((string)($args['sql'] ?? ''));
                $limit = max(1, min(200, (int)($args['limit'] ?? 50)));
                return $this->executeReadOnlySql($sql, $limit);

            case 'query_db':
                if (($runContext['tool_profile'] ?? 'full') !== 'full') {
                    return ['ok' => false, 'error' => "query_db is only permitted under the 'full' tool profile. Use domain tools or query_db_readonly instead."];
                }
                $sql = trim((string)($args['sql'] ?? ''));
                $reason = trim((string)($args['write_reason'] ?? ''));
                $limit = max(1, min(200, (int)($args['limit'] ?? 50)));
                if ($sql === '' || $reason === '') {
                    return ['ok' => false, 'error' => "Both 'sql' and 'write_reason' are required."];
                }
                $trimmed = rtrim($sql, " \t\n\r;");
                if (str_contains($trimmed, ';')) {
                    return ['ok' => false, 'error' => 'Multiple SQL statements are not allowed.'];
                }
                if (preg_match('/^\s*(DROP|TRUNCATE|ALTER|CREATE|GRANT|REVOKE|RENAME)\b/i', $trimmed)) {
                    return ['ok' => false, 'error' => 'DDL statements (DROP/TRUNCATE/ALTER/CREATE) are blocked in query_db.'];
                }
                if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\b/i', $trimmed)) {
                    return $this->executeReadOnlySql($trimmed, $limit);
                }
                if (!preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $trimmed)) {
                    return ['ok' => false, 'error' => 'Only SELECT, SHOW, DESCRIBE, EXPLAIN, INSERT, UPDATE, REPLACE, or DELETE statements are allowed.'];
                }
                $stmt = $this->pdo->prepare($trimmed);
                $stmt->execute();
                return [
                    'ok' => true,
                    'write_reason' => $reason,
                    'affected_rows' => $stmt->rowCount(),
                    'last_insert_id' => $this->pdo->lastInsertId() ?: null,
                ];

            case 'http_fetch':
                $url = trim((string)($args['url'] ?? ''));
                $method = strtoupper((string)($args['method'] ?? 'GET'));
                $headers = is_array($args['headers'] ?? null) ? $args['headers'] : [];
                $body = isset($args['body']) ? (string)$args['body'] : null;
                $timeout = max(3, min(120, (int)($config['timeout'] ?? 30)));
                return $this->performHttpRequest($url, $method, $headers, $body, $timeout);

            default:
                return ['ok' => false, 'error' => "Unknown builtin_key '{$key}'."];
        }
    }

    private function executeShellTemplate(array $config, array $args): array
    {
        $template = trim((string)($config['command_template'] ?? ''));
        if ($template === '') {
            return ['ok' => false, 'error' => 'shell_template missing command_template in handler_config.'];
        }
        $cmd = preg_replace_callback('/\{\{([a-zA-Z0-9_.-]+)\}\}/', function ($m) use ($args) {
            $k = $m[1];
            $val = array_key_exists($k, $args) ? $args[$k] : '';
            if (is_array($val)) $val = json_encode($val, JSON_UNESCAPED_UNICODE);
            return escapeshellarg((string)$val);
        }, $template);

        $timeout = max(1, min(300, (int)($config['timeout'] ?? 60)));
        $cwd = $this->projectRoot;
        if (!empty($config['working_dir'])) {
            $cwd = $this->resolveProjectPath((string)$config['working_dir'], true, true);
        }
        return $this->runCommandWithTimeout($cmd, $cwd, $timeout);
    }

    private function executeSqlQuery(array $config, array $args): array
    {
        $sql = trim((string)($config['sql'] ?? ''));
        $allowWrite = !empty($config['allow_write']);
        if ($sql === '') {
            return ['ok' => false, 'error' => 'sql_query missing sql in handler_config.'];
        }

        if (!$allowWrite) {
            $firstWord = strtoupper(strtok(ltrim($sql), " \t\n\r(") ?: '');
            if (!in_array($firstWord, ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN'], true)) {
                return ['ok' => false, 'error' => "Read-only SQL tool only permits SELECT/SHOW/DESCRIBE/EXPLAIN."];
            }
        }

        $stmt = $this->pdo->prepare($sql);
        preg_match_all('/:([a-zA-Z0-9_]+)/', $sql, $matches);
        $bound = [];
        foreach (array_unique($matches[1] ?? []) as $paramName) {
            $bound[':' . $paramName] = $args[$paramName] ?? null;
        }
        $stmt->execute($bound);

        if ($allowWrite && !preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\b/i', $sql)) {
            return [
                'ok' => true,
                'affected_rows' => $stmt->rowCount(),
                'last_insert_id' => $this->pdo->lastInsertId() ?: null,
            ];
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $truncated = count($rows) > 100;
        if ($truncated) {
            $rows = array_slice($rows, 0, 100);
        }
        return [
            'ok' => true,
            'row_count' => count($rows),
            'truncated' => $truncated,
            'rows' => $rows,
        ];
    }

    private function executeHttpWebhook(array $config, array $args): array
    {
        $urlTpl = trim((string)($config['url'] ?? ''));
        if ($urlTpl === '') {
            return ['ok' => false, 'error' => 'http_webhook missing url in handler_config.'];
        }
        $url = preg_replace_callback('/\{\{([a-zA-Z0-9_.-]+)\}\}/', function ($m) use ($args) {
            $k = $m[1];
            return rawurlencode((string)($args[$k] ?? ''));
        }, $urlTpl);

        $method = strtoupper((string)($config['method'] ?? 'POST'));
        $headers = is_array($config['headers'] ?? null) ? $config['headers'] : [];
        $body = null;
        if (isset($config['body_template']) && $config['body_template'] !== '') {
            $body = preg_replace_callback('/\{\{(json:)?([a-zA-Z0-9_.-]+)\}\}/', function ($m) use ($args) {
                $isJson = ($m[1] ?? '') === 'json:';
                $k = $m[2];
                if ($isJson) {
                    return json_encode($args[$k] ?? null, JSON_UNESCAPED_UNICODE);
                }
                $v = $args[$k] ?? '';
                return is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v;
            }, (string)$config['body_template']);
        } elseif (!in_array($method, ['GET', 'HEAD', 'DELETE'], true)) {
            $body = json_encode($args, JSON_UNESCAPED_UNICODE);
            if (!isset($headers['Content-Type']) && !isset($headers['content-type'])) {
                $headers['Content-Type'] = 'application/json';
            }
        }

        $timeout = max(3, min(120, (int)($config['timeout'] ?? 30)));
        return $this->performHttpRequest($url, $method, $headers, $body, $timeout);
    }

    private function executeGeneratorConfig(int $userId, array $config, array $args): array
    {
        $configId = trim((string)($config['config_id'] ?? ''));
        if ($configId === '') {
            return ['ok' => false, 'error' => 'generator_config tool missing config_id in handler_config.'];
        }
        require_once __DIR__ . '/GeneratorRepository.php';
        $repo = new GeneratorRepository($this->pdo);
        $rec = $repo->findActiveForUser($configId, $userId);
        if (!$rec) {
            return ['ok' => false, 'error' => "Generator config '{$configId}' not found or inactive."];
        }

        $sysParts = [];
        if ($rec->systemRole) $sysParts[] = $rec->systemRole;
        if (!empty($rec->instructions)) $sysParts[] = implode("\n\n", $rec->instructions);

        $promptTpl = (string)($config['prompt_template'] ?? '');
        if ($promptTpl !== '') {
            $userContent = preg_replace_callback('/\{\{([a-zA-Z0-9_.-]+)\}\}/', function ($m) use ($args) {
                $k = $m[1];
                $v = $args[$k] ?? '';
                return is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v;
            }, $promptTpl);
        } else {
            $userContent = json_encode(['input' => $args], JSON_UNESCAPED_UNICODE);
        }

        $messages = [];
        if (!empty($sysParts)) {
            $messages[] = ['role' => 'system', 'content' => implode("\n\n", $sysParts)];
        }
        $messages[] = ['role' => 'user', 'content' => $userContent];

        $model = !empty($config['model_override']) ? (string)$config['model_override'] : $rec->model;
        $reply = $this->spw->getAIProvider()->sendMessage($model, $messages, []);

        return [
            'ok' => true,
            'model' => $model,
            'config_id' => $configId,
            'output' => $this->truncateText($reply, 16000),
        ];
    }

    private function executePhpService(array $config, array $arguments): array
    {
        $class = ltrim(trim((string)($config['class'] ?? '')), '\\');
        $method = trim((string)($config['method'] ?? ''));
        $passMode = trim((string)($config['pass_mode'] ?? 'named_params')) ?: 'named_params';

        if ($class === '' || $method === '') {
            return ['ok' => false, 'error' => 'php_service requires both "class" and "method" in handler_config.'];
        }

        if (!str_starts_with($class, 'App\\Service\\') && !str_starts_with($class, 'App\\Wtf\\')) {
            return ['ok' => false, 'error' => "Class '{$class}' is not allowed. Only App\\Service\\* and App\\Wtf\\* classes may be invoked."];
        }

        if (!class_exists($class)) {
            return ['ok' => false, 'error' => "Service class '{$class}' not found."];
        }

        $instance = new $class();
        if (!method_exists($instance, $method)) {
            return ['ok' => false, 'error' => "Method '{$method}' does not exist on '{$class}'."];
        }

        $ref = new \ReflectionMethod($instance, $method);
        if (!$ref->isPublic() || $ref->isConstructor() || $ref->isDestructor()) {
            return ['ok' => false, 'error' => "Method '{$class}::{$method}' is not a callable public service method."];
        }

        if ($passMode === 'args_as_first_param') {
            $callArgs = [$arguments];
        } else {
            $params = $ref->getParameters();
            $callArgs = [];
            foreach ($params as $param) {
                $paramName = $param->getName();
                $snakeName = strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $paramName));
                $hasDirect = array_key_exists($paramName, $arguments);
                $hasSnake = (!$hasDirect && $snakeName !== $paramName && array_key_exists($snakeName, $arguments));

                $typeObj = $param->getType();
                $typeName = ($typeObj instanceof \ReflectionNamedType) ? $typeObj->getName() : null;

                if ($hasDirect || $hasSnake) {
                    $val = $hasDirect ? $arguments[$paramName] : $arguments[$snakeName];
                    if ($val !== null && $typeName !== null) {
                        if ($typeName === 'bool' && (is_bool($val) || is_scalar($val))) {
                            $val = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool)$val;
                        } elseif ($typeName === 'int' && is_numeric($val)) {
                            $val = (int)$val;
                        } elseif ($typeName === 'float' && is_numeric($val)) {
                            $val = (float)$val;
                        } elseif ($typeName === 'string' && is_scalar($val)) {
                            $val = (string)$val;
                        }
                    }
                    $callArgs[] = $val;
                } elseif (count($params) === 1 && $typeName === 'array') {
                    $callArgs[] = $arguments;
                } elseif ($param->isDefaultValueAvailable()) {
                    $callArgs[] = $param->getDefaultValue();
                } elseif ($param->allowsNull()) {
                    $callArgs[] = null;
                } else {
                    throw new Exception("Missing required parameter '{$paramName}' for {$class}::{$method}().");
                }
            }
        }

        $target = $ref->isStatic() ? null : $instance;
        $result = $ref->invokeArgs($target, $callArgs);

        $serialized = json_encode($result, JSON_UNESCAPED_UNICODE);
        if (is_string($serialized) && strlen($serialized) > 24000) {
            return [
                'ok' => true,
                'truncated' => true,
                'result' => $this->truncateText(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: $serialized, 24000),
            ];
        }

        return [
            'ok' => true,
            'result' => $result,
        ];
    }

    // ── Low-level safe helpers ───────────────────────────────────────────────

    private function resolveProjectPath(string $relPath, bool $mustExist = true, bool $allowSensitive = false): string
    {
        $relPath = ltrim(str_replace("\0", '', $relPath), '/');
        if ($relPath === '') {
            return $this->projectRoot;
        }
        if (preg_match('#(^|/)\.\.(/|$)#', $relPath)) {
            throw new Exception("Path traversal ('..') is not allowed.");
        }

        if (!$allowSensitive) {
            if ($relPath === 'token' || str_starts_with($relPath, 'token/') || preg_match('#(^|/)\.env#', $relPath)) {
                throw new Exception("Access to sensitive credentials path '{$relPath}' is blocked.");
            }
        }

        $candidate = $this->projectRoot . '/' . $relPath;
        if ($mustExist) {
            $real = realpath($candidate);
            if ($real === false) {
                throw new Exception("Path does not exist: {$relPath}");
            }
            if ($real !== $this->projectRoot && !str_starts_with($real, $this->projectRoot . '/')) {
                throw new Exception("Resolved path escapes project root.");
            }
            return $real;
        }

        $parentDir = dirname($candidate);
        $realParent = realpath($parentDir);
        if ($realParent !== false) {
            if ($realParent !== $this->projectRoot && !str_starts_with($realParent, $this->projectRoot . '/')) {
                throw new Exception("Target directory escapes project root.");
            }
        }
        return $candidate;
    }

    private function runCommandWithTimeout(string $command, string $cwd, int $timeoutSec): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($command, $descriptors, $pipes, $cwd);
        if (!is_resource($process)) {
            return ['ok' => false, 'error' => 'Failed to start process.'];
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        $timedOut = false;

        while (true) {
            $status = proc_get_status($process);
            $read = [];
            if (!feof($pipes[1])) $read[] = $pipes[1];
            if (!feof($pipes[2])) $read[] = $pipes[2];

            if (!empty($read)) {
                $write = null;
                $except = null;
                @stream_select($read, $write, $except, 0, 200000);
                foreach ($read as $pipe) {
                    $chunk = fread($pipe, 8192);
                    if ($chunk !== false && $chunk !== '') {
                        if ($pipe === $pipes[1]) {
                            if (strlen($stdout) < 64000) $stdout .= $chunk;
                        } else {
                            if (strlen($stderr) < 32000) $stderr .= $chunk;
                        }
                    }
                }
            }

            if (!$status['running']) {
                break;
            }
            if ((microtime(true) - $start) >= $timeoutSec) {
                $timedOut = true;
                @proc_terminate($process, 9);
                break;
            }
            usleep(50000);
        }

        $stdout .= (string)@stream_get_contents($pipes[1]);
        $stderr .= (string)@stream_get_contents($pipes[2]);
        @fclose($pipes[1]);
        @fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($timedOut) {
            return [
                'ok' => false,
                'timed_out' => true,
                'exit_code' => -1,
                'stdout' => $this->truncateText($stdout, 10000),
                'stderr' => $this->truncateText($stderr, 4000),
                'error' => "Command timed out after {$timeoutSec}s.",
            ];
        }

        return [
            'ok' => ($exitCode === 0),
            'exit_code' => $exitCode,
            'stdout' => $this->truncateText($stdout, 12000),
            'stderr' => $this->truncateText($stderr, 4000),
        ];
    }

    private function executeReadOnlySql(string $sql, int $limit): array
    {
        if ($sql === '') {
            return ['ok' => false, 'error' => "'sql' is required."];
        }
        $trimmed = rtrim($sql, " \t\n\r;");
        if (str_contains($trimmed, ';')) {
            return ['ok' => false, 'error' => 'Multiple SQL statements are not allowed.'];
        }
        $firstWord = strtoupper(strtok(ltrim($trimmed), " \t\n\r(") ?: '');
        if (!in_array($firstWord, ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN'], true)) {
            return ['ok' => false, 'error' => 'Only SELECT, SHOW, DESCRIBE, or EXPLAIN queries are allowed.'];
        }
        if (preg_match('/\bINTO\s+(OUTFILE|DUMPFILE)\b/i', $trimmed)) {
            return ['ok' => false, 'error' => 'INTO OUTFILE/DUMPFILE is not allowed.'];
        }

        $stmt = $this->pdo->query($trimmed);
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $total = count($rows);
        if ($total > $limit) {
            $rows = array_slice($rows, 0, $limit);
        }
        return [
            'ok' => true,
            'total_rows' => $total,
            'returned_rows' => count($rows),
            'rows' => $rows,
        ];
    }

    private function performHttpRequest(string $url, string $method, array $headersMap, ?string $body, int $timeout): array
    {
        if (!preg_match('#^https?://#i', $url)) {
            return ['ok' => false, 'error' => 'URL must start with http:// or https://'];
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        $curlHeaders = [];
        foreach ($headersMap as $k => $v) {
            $curlHeaders[] = is_int($k) ? (string)$v : "{$k}: {$v}";
        }
        if (!empty($curlHeaders)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $curlHeaders);
        }
        if ($body !== null && !in_array($method, ['GET', 'HEAD'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false) {
            return ['ok' => false, 'error' => "HTTP error: {$err}"];
        }

        return [
            'ok' => ($code >= 200 && $code < 400),
            'http_code' => $code,
            'body' => $this->truncateText((string)$resp, 14000),
        ];
    }

    private function truncateText(string $text, int $maxChars): string
    {
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }
        return mb_substr($text, 0, $maxChars) . "\n...[truncated]";
    }
}
