<?php
// ============================================================================
// File: public/kg_manager_api.php
// Backend Engine for AI Knowledge Graph Agent (Upgraded with Async Tool Calling,
// Recipes & Tool Profiles)
// ============================================================================
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/AgentToolService.php';
require_once dirname(__DIR__) . '/src/Service/RecipeEngine.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { echo json_encode(['success' => false, 'error' => 'Unauthorized']); exit; }

global $spw;
$pdo = $spw->getPDO();

// --- Zero-Touch DB Provisioning (Unified Agent Tables + ID Reservations) ---
$pdo->exec("
CREATE TABLE IF NOT EXISTS `agent_chat_sessions` (
  `id` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `module` varchar(50) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `lore` longtext DEFAULT NULL,
  `model` varchar(100) DEFAULT 'openai',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_agent_sess_user_mod` (`user_id`, `module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `agent_chat_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` varchar(50) NOT NULL,
  `role` varchar(50) DEFAULT NULL,
  `content` mediumtext DEFAULT NULL,
  `operations_log` mediumtext DEFAULT NULL,
  `ts` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_agent_msg_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `agent_session_items` (
  `session_id` varchar(50) NOT NULL,
  `item_id` int(11) NOT NULL,
  `created_at` timestamp DEFAULT current_timestamp(),
  PRIMARY KEY (`session_id`, `item_id`),
  KEY `idx_agent_item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `kg_id_reservations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `project_name` varchar(255) NOT NULL,
  `target_table` varchar(50) NOT NULL DEFAULT 'kg_nodes',
  `start_id` int(11) NOT NULL,
  `end_id` int(11) NOT NULL,
  `current_id` int(11) NOT NULL,
  `created_at` timestamp DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// Zero-touch migrations
try { $pdo->exec("ALTER TABLE kg_id_reservations ADD COLUMN target_table VARCHAR(50) NOT NULL DEFAULT 'kg_nodes' AFTER project_name"); } catch(\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN agent_mode TINYINT(1) DEFAULT 1"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN tool_protocol VARCHAR(20) DEFAULT 'auto'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN tool_profile VARCHAR(32) DEFAULT 'kg'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN max_steps INT(11) DEFAULT 15"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN max_seconds INT(11) DEFAULT 300"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN is_generating TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_sessions ADD COLUMN plan_json MEDIUMTEXT DEFAULT NULL"); } catch (\Exception $e) {}

try { $pdo->exec("ALTER TABLE agent_chat_messages ADD COLUMN tool_calls_json MEDIUMTEXT DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_messages ADD COLUMN tool_call_id VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE agent_chat_messages ADD COLUMN tool_name VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';
$modulePrefix = 'kg';

function generateUUID() {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000, mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
}

function normalizeKgToolProtocol($val): string {
    $v = strtolower(trim((string)$val));
    return in_array($v, ['auto', 'native', 'prompt'], true) ? $v : 'auto';
}

function normalizeKgToolProfile($val): string {
    $v = strtolower(trim((string)$val));
    return in_array($v, ['full', 'production', 'kg', 'readonly'], true) ? $v : 'kg';
}

function formatKgMessageRow(array $row): array {
    return [
        'id' => (int)$row['id'],
        'role' => $row['role'],
        'content' => $row['content'] ?? '',
        'operations_log' => $row['operations_log'] ?? null,
        'tool_calls' => !empty($row['tool_calls_json']) ? (json_decode($row['tool_calls_json'], true) ?: []) : [],
        'tool_call_id' => $row['tool_call_id'] ?? null,
        'tool_name' => $row['tool_name'] ?? null,
        'ts' => (int)$row['ts'],
    ];
}

function getSessions($pdo, $userId) {
    $stmt = $pdo->prepare("SELECT id, title, updated_at FROM agent_chat_sessions WHERE user_id = ? AND module = 'kg' ORDER BY updated_at DESC");
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function ensureSession($pdo, $userId, ?string $sessionId, string $titleHint = 'New KG Session'): string {
    if ($sessionId) {
        $stmt = $pdo->prepare("SELECT id FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg'");
        $stmt->execute([$sessionId, $userId]);
        if ($stmt->fetchColumn()) return $sessionId;
    }
    $newId = ($sessionId && preg_match('/^[a-zA-Z0-9_-]{8,50}$/', $sessionId)) ? $sessionId : generateUUID();
    $stmt = $pdo->prepare("INSERT INTO agent_chat_sessions (id, user_id, module, title, lore, agent_mode, tool_protocol, tool_profile, max_steps, max_seconds) VALUES (?, ?, 'kg', ?, '', 1, 'auto', 'kg', 15, 300)");
    $stmt->execute([$newId, $userId, $titleHint]);
    return $newId;
}

function getSessionKgState($pdo, ?string $sessionId) {
    $reservations = $pdo->query("SELECT * FROM kg_id_reservations ORDER BY FIELD(target_table,'kg_categories','kg_nodes','kg_node_items'), start_id LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    $sessionNodes = [];
    if ($sessionId) {
        $stmt = $pdo->prepare("
            SELECT n.id, n.name, n.node_type 
            FROM agent_session_items i
            JOIN kg_nodes n ON i.item_id = n.id
            WHERE i.session_id = ?
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([$sessionId]);
        $sessionNodes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    return [
        'reservations' => $reservations,
        'session_nodes' => $sessionNodes
    ];
}

function writeResponse($pdo, $userId, $sessionId, $extra = []) {
    return array_merge([
        'success' => true,
        'session_id' => $sessionId,
        'sessions' => getSessions($pdo, $userId),
        'data_state' => getSessionKgState($pdo, $sessionId),
    ], $extra);
}

function triggerKgBgRunner(string $sessionId, int $userId): void {
    $pyapiUrl = rtrim((string)(getenv('WORDNET_PYAPI_URL') ?: ($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009')), '/');
    $ch = curl_init($pyapiUrl . '/aiprovider/chatty_bg');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'session_id' => 'kg__' . $sessionId,
        'user_id' => $userId,
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $resp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = ($resp !== false && $httpCode >= 200 && $httpCode < 300);
    if ($ok) {
        $dec = json_decode((string)$resp, true);
        if (is_array($dec) && (!empty($dec['error']) || (isset($dec['ok']) && $dec['ok'] === false))) {
            $ok = false;
        }
    }

    if (!$ok) {
        $runner = dirname(__DIR__) . '/bash/kg_agent_bg_runner.php';
        $logFile = dirname(__DIR__) . '/temp/kg_agent_bg.log';
        if (!is_dir(dirname($logFile))) {
            @mkdir(dirname($logFile), 0777, true);
        }
        $phpBin = (PHP_SAPI === 'cli' && defined('PHP_BINARY') && PHP_BINARY) ? PHP_BINARY : 'php';
        $cmd = 'nohup ' . escapeshellarg($phpBin) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($sessionId) . ' ' . (int)$userId . ' </dev/null >> ' . escapeshellarg($logFile) . ' 2>&1 &';
        @exec($cmd);
    }
}

try {
    // ── TOOL CRUD ENDPOINTS (Shared AgentToolService) ────────────────────────
    if (in_array($action, ['list_tools', 'save_tool', 'toggle_tool', 'delete_tool', 'seed_tools', 'list_generator_configs'], true)) {
        $toolService = new \App\Service\AgentToolService();

        if ($action === 'list_tools') {
            $tools = $toolService->listTools((int)$userId, false);
            echo json_encode(['success' => true, 'tools' => $tools]);
            exit;
        }
        if ($action === 'save_tool') {
            $tool = $toolService->saveTool((int)$userId, $data['tool'] ?? []);
            echo json_encode(['success' => true, 'tool' => $tool]);
            exit;
        }
        if ($action === 'toggle_tool') {
            $tool = $toolService->toggleTool((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => true, 'tool' => $tool]);
            exit;
        }
        if ($action === 'delete_tool') {
            $ok = $toolService->deleteTool((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => $ok]);
            exit;
        }
        if ($action === 'seed_tools') {
            $count = $toolService->seedDefaultTools((int)$userId, false);
            $tools = $toolService->listTools((int)$userId, false);
            echo json_encode(['success' => true, 'added' => $count, 'tools' => $tools]);
            exit;
        }
        if ($action === 'list_generator_configs') {
            $stmt = $pdo->prepare("SELECT config_id, title, model FROM generator_config WHERE active = 1 AND (user_id = ? OR is_public = 1) ORDER BY title ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'configs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            exit;
        }
    }

    // ── RECIPE CRUD ENDPOINTS (Shared RecipeEngine) ──────────────────────────
    if (in_array($action, ['list_recipes', 'save_recipe', 'toggle_recipe', 'delete_recipe', 'sync_recipes'], true)) {
        $recipeEngine = new \App\Service\RecipeEngine();

        if ($action === 'list_recipes') {
            $recipes = $recipeEngine->listRecipes((int)$userId, false);
            echo json_encode(['success' => true, 'recipes' => $recipes]);
            exit;
        }
        if ($action === 'save_recipe') {
            $recipe = $recipeEngine->saveRecipe((int)$userId, $data['recipe'] ?? []);
            echo json_encode(['success' => true, 'recipe' => $recipe]);
            exit;
        }
        if ($action === 'toggle_recipe') {
            $recipe = $recipeEngine->toggleRecipe((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => true, 'recipe' => $recipe]);
            exit;
        }
        if ($action === 'delete_recipe') {
            $ok = $recipeEngine->deleteRecipe((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => $ok]);
            exit;
        }
        if ($action === 'sync_recipes') {
            $recipeEngine->syncSystemRecipes(true);
            $recipes = $recipeEngine->listRecipes((int)$userId, false);
            echo json_encode(['success' => true, 'recipes' => $recipes]);
            exit;
        }
    }

    if ($action === 'load_state') {
        $sessionId = $_GET['session_id'] ?? $data['session_id'] ?? null;
        $sessions = getSessions($pdo, $userId);
        if (!$sessionId && !empty($sessions)) {
            $sessionId = $sessions[0]['id'];
        }

        $chat = [];
        $lore = '';
        $model = \App\Core\AIProvider::getDefaultModel();
        $agentMode = true;
        $toolProtocol = 'auto';
        $toolProfile = 'kg';
        $maxSteps = 15;
        $maxSeconds = 300;
        $isGenerating = false;
        $plan = null;

        if ($sessionId) {
            $stmt = $pdo->prepare("SELECT * FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg'");
            $stmt->execute([$sessionId, $userId]);
            $sess = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($sess) {
                $lore = $sess['lore'] ?: '';
                $model = $sess['model'] ?: $model;
                $agentMode = array_key_exists('agent_mode', $sess) ? (bool)$sess['agent_mode'] : true;
                $toolProtocol = $sess['tool_protocol'] ?? 'auto';
                $toolProfile = $sess['tool_profile'] ?? 'kg';
                $maxSteps = (int)($sess['max_steps'] ?? 15);
                $maxSeconds = (int)($sess['max_seconds'] ?? 300);
                $isGenerating = (bool)($sess['is_generating'] ?? false);
                $plan = !empty($sess['plan_json']) ? (json_decode($sess['plan_json'], true) ?: null) : null;

                $mStmt = $pdo->prepare("SELECT * FROM agent_chat_messages WHERE session_id = ? ORDER BY id ASC");
                $mStmt->execute([$sessionId]);
                while ($row = $mStmt->fetch(PDO::FETCH_ASSOC)) {
                    $chat[] = formatKgMessageRow($row);
                }
            } else {
                $sessionId = null;
            }
        }

        echo json_encode([
            'success' => true,
            'session_id' => $sessionId,
            'sessions' => $sessions,
            'data_state' => getSessionKgState($pdo, $sessionId),
            'settings' => [
                'lore' => $lore,
                'model' => $model,
                'agent_mode' => $agentMode,
                'tool_protocol' => $toolProtocol,
                'tool_profile' => $toolProfile,
                'max_steps' => $maxSteps,
                'max_seconds' => $maxSeconds,
            ],
            'plan' => $plan,
            'is_generating' => $isGenerating,
            'chat' => $chat,
        ]);
        exit;
    }

    if ($action === 'list_sessions') {
        $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
        $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 12));
        $offset = ($page - 1) * $limit;

        $cStmt = $pdo->prepare("SELECT COUNT(*) FROM agent_chat_sessions WHERE user_id = ? AND module = 'kg'");
        $cStmt->execute([$userId]);
        $total = (int)$cStmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT id, title, updated_at FROM agent_chat_sessions WHERE user_id = ? AND module = 'kg' ORDER BY updated_at DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        echo json_encode([
            'success' => true,
            'sessions' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ]);
        exit;
    }

    if ($action === 'load_chat') {
        $sessionId = $_GET['session_id'] ?? $data['session_id'] ?? null;
        $chat = [];
        $settings = [
            'lore' => '',
            'model' => \App\Core\AIProvider::getDefaultModel(),
            'agent_mode' => true,
            'tool_protocol' => 'auto',
            'tool_profile' => 'kg',
            'max_steps' => 15,
            'max_seconds' => 300,
        ];
        $isGenerating = false;
        $plan = null;

        if ($sessionId) {
            $sStmt = $pdo->prepare("SELECT * FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg'");
            $sStmt->execute([$sessionId, $userId]);
            $sess = $sStmt->fetch(PDO::FETCH_ASSOC);
            if ($sess) {
                $settings = [
                    'lore' => $sess['lore'] ?: '',
                    'model' => $sess['model'] ?: $settings['model'],
                    'agent_mode' => array_key_exists('agent_mode', $sess) ? (bool)$sess['agent_mode'] : true,
                    'tool_protocol' => $sess['tool_protocol'] ?? 'auto',
                    'tool_profile' => $sess['tool_profile'] ?? 'kg',
                    'max_steps' => (int)($sess['max_steps'] ?? 15),
                    'max_seconds' => (int)($sess['max_seconds'] ?? 300),
                ];
                $isGenerating = (bool)($sess['is_generating'] ?? false);
                $plan = !empty($sess['plan_json']) ? (json_decode($sess['plan_json'], true) ?: null) : null;

                $stmt = $pdo->prepare("SELECT * FROM agent_chat_messages WHERE session_id = ? ORDER BY id ASC");
                $stmt->execute([$sessionId]);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $chat[] = formatKgMessageRow($row);
                }
            }
        }
        echo json_encode([
            'success' => true,
            'chat' => $chat,
            'settings' => $settings,
            'plan' => $plan,
            'is_generating' => $isGenerating,
            'data_state' => getSessionKgState($pdo, $sessionId),
        ]);
        exit;
    }

    if ($action === 'stop_waiting') {
        $sessionId = $data['session_id'] ?? $_GET['session_id'] ?? '';
        if ($sessionId) {
            $pdo->prepare("UPDATE agent_chat_sessions SET is_generating = 0 WHERE id = ? AND user_id = ? AND module = 'kg'")
                ->execute([$sessionId, $userId]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'save_settings') {
        $s = $data['settings'] ?? [];
        $lore = trim((string)($data['lore'] ?? $s['lore'] ?? ''));
        $model = trim((string)($data['model'] ?? $s['model'] ?? \App\Core\AIProvider::getDefaultModel()));
        $agentMode = array_key_exists('agent_mode', $s) ? (!empty($s['agent_mode']) ? 1 : 0) : 1;
        $toolProtocol = normalizeKgToolProtocol($s['tool_protocol'] ?? 'auto');
        $toolProfile = normalizeKgToolProfile($s['tool_profile'] ?? 'kg');
        $maxSteps = max(1, min(100, (int)($s['max_steps'] ?? 15)));
        $maxSeconds = max(10, min(1800, (int)($s['max_seconds'] ?? 300)));

        $sessionId = ensureSession($pdo, $userId, $data['session_id'] ?? null);
        $pdo->prepare("
            UPDATE agent_chat_sessions
            SET lore = ?, model = ?, agent_mode = ?, tool_protocol = ?, tool_profile = ?, max_steps = ?, max_seconds = ?
            WHERE id = ? AND user_id = ? AND module = 'kg'
        ")->execute([$lore, $model, $agentMode, $toolProtocol, $toolProfile, $maxSteps, $maxSeconds, $sessionId, $userId]);

        echo json_encode(writeResponse($pdo, $userId, $sessionId));
        exit;
    }

    if ($action === 'rename_session') {
        $sessionId = $data['session_id'] ?? '';
        $title = trim((string)($data['title'] ?? ''));
        if ($sessionId && $title !== '') {
            $pdo->prepare("UPDATE agent_chat_sessions SET title = ? WHERE id = ? AND user_id = ? AND module = 'kg'")->execute([$title, $sessionId, $userId]);
        }
        echo json_encode(['success' => true, 'sessions' => getSessions($pdo, $userId)]);
        exit;
    }

    if ($action === 'delete_session') {
        $sessionId = $data['session_id'] ?? '';
        $pdo->prepare("DELETE FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg'")->execute([$sessionId, $userId]);
        $pdo->prepare("DELETE FROM agent_chat_messages WHERE session_id = ?")->execute([$sessionId]);
        $pdo->prepare("DELETE FROM agent_session_items WHERE session_id = ?")->execute([$sessionId]);
        echo json_encode(['success' => true, 'sessions' => getSessions($pdo, $userId)]);
        exit;
    }

    if ($action === 'delete_msg') {
        $msgId = (int)($data['msg_id'] ?? 0);
        $sessionId = $data['session_id'] ?? '';
        if ($msgId && $sessionId) {
            $pdo->prepare("DELETE FROM agent_chat_messages WHERE id = ? AND session_id = ?")->execute([$msgId, $sessionId]);
            $pdo->prepare("UPDATE agent_chat_sessions SET is_generating = 0 WHERE id = ? AND user_id = ? AND module = 'kg'")->execute([$sessionId, $userId]);
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'link_node') {
        $sessionId = ensureSession($pdo, $userId, $data['session_id'] ?? null);
        $id = (int)($data['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("INSERT IGNORE INTO agent_session_items (session_id, item_id) VALUES (?, ?)")->execute([$sessionId, $id]);
        }
        echo json_encode(writeResponse($pdo, $userId, $sessionId));
        exit;
    }

    if ($action === 'unlink_node') {
        $sessionId = $data['session_id'] ?? null;
        $id = (int)($data['id'] ?? 0);
        if ($id > 0 && $sessionId) {
            $pdo->prepare("DELETE FROM agent_session_items WHERE session_id = ? AND item_id = ?")->execute([$sessionId, $id]);
        }
        echo json_encode(writeResponse($pdo, $userId, $sessionId));
        exit;
    }

    if ($action === 'branch_chat') {
        $oldSessionId = $data['old_session_id'] ?? '';
        $msgId = (int)($data['msg_id'] ?? 0);
        if (!$oldSessionId || !$msgId) throw new Exception("Missing parameters");

        $stmt = $pdo->prepare("SELECT title, lore, model, agent_mode, tool_protocol, tool_profile, max_steps, max_seconds, plan_json FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg'");
        $stmt->execute([$oldSessionId, $userId]);
        $sess = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sess) throw new Exception("Session not found");

        $newSessionId = generateUUID();
        $newTitle = ($sess['title'] ?: 'KG Session') . ' (Branch)';

        $pdo->prepare("
            INSERT INTO agent_chat_sessions (id, user_id, module, title, lore, model, agent_mode, tool_protocol, tool_profile, max_steps, max_seconds, plan_json, is_generating)
            VALUES (?, ?, 'kg', ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
        ")->execute([
            $newSessionId,
            $userId,
            $newTitle,
            $sess['lore'],
            $sess['model'],
            (int)($sess['agent_mode'] ?? 1),
            $sess['tool_protocol'] ?? 'auto',
            $sess['tool_profile'] ?? 'kg',
            (int)($sess['max_steps'] ?? 15),
            (int)($sess['max_seconds'] ?? 300),
            $sess['plan_json'] ?? null,
        ]);

        $pdo->prepare("
            INSERT INTO agent_chat_messages (session_id, role, content, operations_log, tool_calls_json, tool_call_id, tool_name, ts)
            SELECT ?, role, content, operations_log, tool_calls_json, tool_call_id, tool_name, ts
            FROM agent_chat_messages
            WHERE session_id = ? AND id <= ?
            ORDER BY id ASC
        ")->execute([$newSessionId, $oldSessionId, $msgId]);

        $pdo->prepare("INSERT IGNORE INTO agent_session_items (session_id, item_id, created_at) SELECT ?, item_id, created_at FROM agent_session_items WHERE session_id = ?")
            ->execute([$newSessionId, $oldSessionId]);

        echo json_encode(['success' => true, 'new_session_id' => $newSessionId]);
        exit;
    }

    if ($action === 'export_chat') {
        $sessionId = $_GET['session_id'] ?? '';
        $stmt = $pdo->prepare("SELECT title FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg'");
        $stmt->execute([$sessionId, $userId]);
        $title = $stmt->fetchColumn() ?: 'Untitled Session';

        $output = "KG AGENT EXPORT\nSession: {$title}\n\n";
        $stmt = $pdo->prepare("SELECT role, content, tool_calls_json, tool_name FROM agent_chat_messages WHERE session_id = ? ORDER BY id ASC");
        $stmt->execute([$sessionId]);
        while ($msg = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $role = strtoupper((string)$msg['role']);
            if ($role === 'TOOL') {
                $role = 'TOOL:' . strtoupper((string)($msg['tool_name'] ?? 'unknown'));
            }
            $text = (string)($msg['content'] ?? '');
            if (!empty($msg['tool_calls_json'])) {
                $text .= ($text !== '' ? "\n" : '') . "[TOOL_CALLS]: " . $msg['tool_calls_json'];
            }
            $output .= "[{$role}]:\n{$text}\n\n";
        }
        echo json_encode(['success' => true, 'export_text' => $output]);
        exit;
    }

    if ($action === 'retry_message') {
        $sessionId = $data['session_id'] ?? '';
        $msgId = (int)($data['msg_id'] ?? 0);
        if (!$sessionId || !$msgId) throw new Exception("Missing session or message id");

        $pdo->prepare("DELETE FROM agent_chat_messages WHERE session_id = ? AND id > ?")->execute([$sessionId, $msgId]);
        $pdo->prepare("UPDATE agent_chat_sessions SET is_generating = 1, updated_at = NOW() WHERE id = ? AND user_id = ? AND module = 'kg'")
            ->execute([$sessionId, $userId]);

        triggerKgBgRunner($sessionId, (int)$userId);
        echo json_encode(['success' => true, 'status' => 'processing']);
        exit;
    }

    if ($action === 'send_message') {
        $sessionId = $data['session_id'] ?? null;
        $userMsg = trim((string)($data['message'] ?? ''));
        $settings = $data['settings'] ?? [];
        if ($userMsg === '') throw new Exception("Empty message");

        $titleHint = mb_substr(trim(preg_replace('/=== FILE:.*?===.*?====================/s', '', $userMsg)), 0, 40) ?: 'New KG Session';
        $sessionId = ensureSession($pdo, $userId, $sessionId, $titleHint);

        if (!empty($settings)) {
            $agentMode = array_key_exists('agent_mode', $settings) ? (!empty($settings['agent_mode']) ? 1 : 0) : 1;
            $toolProtocol = normalizeKgToolProtocol($settings['tool_protocol'] ?? 'auto');
            $toolProfile = normalizeKgToolProfile($settings['tool_profile'] ?? 'kg');
            $maxSteps = max(1, min(100, (int)($settings['max_steps'] ?? 15)));
            $maxSeconds = max(10, min(1800, (int)($settings['max_seconds'] ?? 300)));
            $model = trim((string)($settings['model'] ?? \App\Core\AIProvider::getDefaultModel()));
            $lore = trim((string)($settings['lore'] ?? ''));

            $pdo->prepare("
                UPDATE agent_chat_sessions
                SET lore = ?, model = ?, agent_mode = ?, tool_protocol = ?, tool_profile = ?, max_steps = ?, max_seconds = ?
                WHERE id = ? AND user_id = ? AND module = 'kg'
            ")->execute([$lore, $model, $agentMode, $toolProtocol, $toolProfile, $maxSteps, $maxSeconds, $sessionId, $userId]);
        }

        $tsMs = (int)round(microtime(true) * 1000);
        $stmt = $pdo->prepare("INSERT INTO agent_chat_messages (session_id, role, content, ts) VALUES (?, 'user', ?, ?)");
        $stmt->execute([$sessionId, $userMsg, $tsMs]);
        $userMsgId = (int)$pdo->lastInsertId();

        $cStmt = $pdo->prepare("SELECT COUNT(*) FROM agent_chat_messages WHERE session_id = ?");
        $cStmt->execute([$sessionId]);
        if ((int)$cStmt->fetchColumn() <= 1) {
            $pdo->prepare("UPDATE agent_chat_sessions SET title = ?, is_generating = 1, updated_at = NOW() WHERE id = ? AND module = 'kg'")
                ->execute([$titleHint, $sessionId]);
        } else {
            $pdo->prepare("UPDATE agent_chat_sessions SET is_generating = 1, updated_at = NOW() WHERE id = ? AND module = 'kg'")
                ->execute([$sessionId]);
        }

        triggerKgBgRunner($sessionId, (int)$userId);

        echo json_encode(writeResponse($pdo, $userId, $sessionId, [
            'user_msg_id' => $userMsgId,
            'status' => 'processing',
        ]));
        exit;
    }

    if ($action === 'fetch_tree') {
        $cats = $pdo->query("SELECT id, parent_id, name FROM kg_categories ORDER BY sort_order ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $nodes = $pdo->query("SELECT id, category_id, name, node_type FROM kg_nodes WHERE status='active' ORDER BY sort_order ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
        
        $tree = [];
        foreach ($cats as $c) {
            $tree[] = [
                'id'     => 'c_' . $c['id'],
                'parent' => $c['parent_id'] ? 'c_' . $c['parent_id'] : '#',
                'text'   => $c['name'] . " <span style='opacity:0.5;font-size:0.8em'>#" . $c['id'] . "</span>",
                'type'   => 'folder',
                'data'   => ['db_id' => $c['id'], 'type' => 'category']
            ];
        }
        foreach ($nodes as $n) {
            $tree[] = [
                'id'     => 'n_' . $n['id'],
                'parent' => $n['category_id'] ? 'c_' . $n['category_id'] : '#',
                'text'   => $n['name'] . " <span style='opacity:0.5;font-size:0.8em'>#" . $n['id'] . "</span>",
                'type'   => 'node',
                'data'   => ['db_id' => $n['id'], 'type' => 'node', 'node_type' => $n['node_type']]
            ];
        }
        echo json_encode(['success' => true, 'tree' => $tree]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action']);

} catch (\Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
