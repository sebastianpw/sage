<?php
// public/splashu_api.php
// ─────────────────────────────────────────────────────────────────────────────
// SPLASHU — API
// Mirrors WrishEngine/Wrish API architecture exactly, adapted for Splash
// preconfigured templates and generator roles.
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/SplashEngine.php';

use App\Service\SplashEngine;
use App\Service\GeneratorRepository;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

global $spw;
if (!isset($pdo)) {
    $pdo = $spw->getPDO();
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';
$engine = new SplashEngine();
$repo = new GeneratorRepository($pdo);

// Helper for calling generator directly with role config (Used for select_room initialization)
function callRoleGenerator(int $userId, string $configId, array $conversationMessages, $spw, GeneratorRepository $repo, ?string $modelOverride = null): string {
    $rec = $repo->findActiveForUser($configId, $userId);
    if (!$rec) {
        throw new Exception("Generator config '{$configId}' not found or inactive.");
    }
    $sysParts = [];
    if ($rec->systemRole) $sysParts[] = $rec->systemRole;
    if (!empty($rec->instructions)) $sysParts[] = "═══ RULES & PROTOCOLS ═══\n" . implode("\n\n", $rec->instructions);

    $messages = [['role' => 'system', 'content' => implode("\n\n", $sysParts)]];
    foreach ($conversationMessages as $msg) {
        $messages[] = ['role' => $msg['role'], 'content' => $msg['content']];
    }
    $aiOptions = [];
    if (isset($rec->parameters['temperature'])) $aiOptions['temperature'] = (float)$rec->parameters['temperature']['default'];
    $aiOptions['max_tokens'] = isset($rec->parameters['max_tokens']) ? (int)$rec->parameters['max_tokens']['default'] : 65536;

    $model = $modelOverride ?: $rec->model;
    return $spw->getAIProvider()->sendMessage($model, $messages, $aiOptions);
}

// Zero-touch table creations and migrations
$pdo->exec("
    CREATE TABLE IF NOT EXISTS splashu_settings (
        user_id INT(11) NOT NULL,
        model_override VARCHAR(100) DEFAULT NULL,
        mute_notifications TINYINT(1) DEFAULT 0,
        last_read_msg_id INT(11) DEFAULT 0,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS splashu_sessions (
        session_id VARCHAR(50) NOT NULL,
        user_id INT(11) NOT NULL,
        title VARCHAR(255) DEFAULT NULL,
        template_id INT(11) DEFAULT NULL,
        is_generating TINYINT(1) DEFAULT 0,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (session_id),
        KEY idx_splashu_sessions_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS splashu_conversation (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        session_id VARCHAR(50) DEFAULT 'default',
        role VARCHAR(50) DEFAULT NULL,
        content MEDIUMTEXT DEFAULT NULL,
        display_content MEDIUMTEXT DEFAULT NULL,
        ts BIGINT(20) DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_splashu_conv_user (user_id),
        KEY idx_splashu_conv_session (session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS splashu_plans (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        session_id VARCHAR(50) NOT NULL,
        template_id INT(11) DEFAULT NULL,
        title VARCHAR(255) DEFAULT NULL,
        premise MEDIUMTEXT DEFAULT NULL,
        global_model_override VARCHAR(100) DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'active',
        PRIMARY KEY (id),
        KEY idx_splashu_plans_user (user_id),
        KEY idx_splashu_plans_session (session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS splashu_plan_steps (
        id INT(11) NOT NULL AUTO_INCREMENT,
        plan_id INT(11) NOT NULL,
        user_id INT(11) NOT NULL,
        step_order INT(11) NOT NULL DEFAULT 0,
        title VARCHAR(255) NOT NULL,
        purpose TEXT DEFAULT NULL,
        generator_config_id VARCHAR(255) DEFAULT NULL,
        prompt_instructions MEDIUMTEXT DEFAULT NULL,
        model_override VARCHAR(100) DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        result_summary MEDIUMTEXT DEFAULT NULL,
        completed_at TIMESTAMP NULL DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_splashu_steps_plan (plan_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");
$pdo->exec("
    CREATE TABLE IF NOT EXISTS splashu_session_settings (
        session_id VARCHAR(50) NOT NULL,
        user_id INT(11) NOT NULL,
        auto_advance TINYINT(1) DEFAULT 0,
        source_text LONGTEXT DEFAULT NULL,
        offline_mode TINYINT(1) DEFAULT 0,
        overwrite_done TINYINT(1) DEFAULT 0,
        model_override VARCHAR(100) DEFAULT NULL,
        mute_notifications TINYINT(1) DEFAULT 0,
        PRIMARY KEY (session_id),
        KEY idx_splashu_settings_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");

try { $pdo->exec("ALTER TABLE splashu_sessions ADD COLUMN is_generating TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE splashu_session_settings ADD COLUMN model_override VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE splashu_session_settings ADD COLUMN mute_notifications TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE splashu_plans ADD COLUMN template_id INT(11) DEFAULT NULL AFTER session_id"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE splashu_plans ADD COLUMN global_model_override VARCHAR(100) DEFAULT NULL AFTER premise"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE splashu_plan_steps ADD COLUMN model_override VARCHAR(100) DEFAULT NULL AFTER prompt_instructions"); } catch (\Exception $e) {}

function splashuReconcileStaleFlags(PDO $pdo, int $userId): void {
    try {
        $st = $pdo->prepare("SELECT session_id FROM splashu_sessions WHERE user_id = ? AND is_generating = 1 AND updated_at < (NOW() - INTERVAL 2 MINUTE)");
        $st->execute([$userId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            $pidFile = PROJECT_ROOT . "/temp/splashu_pid_{$sid}.pid";
            $alive = false;
            if (is_file($pidFile)) {
                $pid = (int)trim((string)@file_get_contents($pidFile));
                if ($pid > 0 && ((is_file("/proc/{$pid}/status")) || (function_exists('posix_kill') && @posix_kill($pid, 0)))) {
                    $alive = true;
                }
            }
            if (!$alive) {
                $pdo->prepare("UPDATE splashu_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")->execute([$sid, $userId]);
            }
        }
    } catch (\Throwable $e) {}
}

function splashuLoadPipelineRunAsChat(PDO $pdo, SplashEngine $engine, int $userId, int $runId): ?array {
    $run = $engine->getRun($userId, $runId);
    if (!$run) return null;

    $tpl = $engine->getTemplate($userId, (int)$run['template_id']);
    $conv = [];
    if (!empty($run['source_text'])) {
        $conv[] = [
            'id' => 1,
            'role' => 'user',
            'content' => $run['source_text'],
            'display_content' => $run['source_text'],
            'ts' => strtotime((string)($run['created_at'] ?? 'now')) * 1000,
        ];
    }

    $steps = [];
    foreach ($run['roles'] ?? [] as $i => $r) {
        $status = $r['status'];
        if (!in_array($status, ['pending', 'active', 'done'], true)) {
            $status = ($status === 'failed') ? 'pending' : 'pending';
        }
        $steps[] = [
            'id' => (int)$r['id'],
            'step_order' => $i + 1,
            'title' => $r['role_name'],
            'purpose' => $r['prompt_instructions'] ?? '',
            'generator_config_id' => $r['generator_config_id'] ?? null,
            'model_override' => $r['model_override'] ?? null,
            'status' => $status,
            'result_summary' => $r['output_text'] ?? (!empty($r['error_text']) ? ('ERROR: ' . $r['error_text']) : null),
        ];

        if (!empty($r['output_text']) || !empty($r['error_text'])) {
            $msgText = !empty($r['output_text']) ? $r['output_text'] : ("ERROR in Role {$r['role_name']}: " . $r['error_text']);
            $conv[] = [
                'id' => 100 + $i,
                'role' => 'assistant',
                'content' => $msgText,
                'display_content' => null,
                'ts' => strtotime((string)($r['finished_at'] ?? $r['started_at'] ?? $run['updated_at'] ?? 'now')) * 1000,
            ];
        }
    }

    $plan = [
        'id' => 'pipeline_' . $runId,
        'template_id' => (int)$run['template_id'],
        'title' => $run['title'] ?: ($run['template_name'] ?? 'Pipeline Run'),
        'premise' => 'Pipeline Run #' . $runId . ' (' . ($run['status'] ?? 'running') . ')',
        'global_model_override' => $tpl['global_model_override'] ?? null,
        'status' => ($run['status'] === 'done') ? 'completed' : 'active',
        'steps' => $steps,
    ];

    $isLive = ($run['status'] === 'running');
    return [
        'conversation' => $conv,
        'plan' => $plan,
        'is_generating' => false,
        'is_pipeline_run' => true,
        'pipeline_run' => [
            'id' => (int)$run['id'],
            'status' => $run['status'],
            'title' => $run['title'],
            'last_error' => $run['last_error'] ?? null,
            'is_live' => $isLive,
        ],
    ];
}

function loadSplashuPlan(PDO $pdo, int $userId, string $sessionId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM splashu_plans WHERE user_id = ? AND session_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId, $sessionId]);
    $planRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$planRow) return null;

    $templateId = $planRow['template_id'] ?? null;
    if (!$templateId) {
        $tStmt = $pdo->prepare("SELECT template_id FROM splashu_sessions WHERE session_id = ? AND user_id = ? LIMIT 1");
        $tStmt->execute([$sessionId, $userId]);
        $templateId = $tStmt->fetchColumn() ?: null;
    }

    $globalOverride = $planRow['global_model_override'] ?? null;
    if (!$globalOverride && $templateId) {
        $gStmt = $pdo->prepare("SELECT global_model_override FROM splash_templates WHERE id = ?");
        $gStmt->execute([$templateId]);
        $globalOverride = $gStmt->fetchColumn() ?: null;
    }

    $stmt = $pdo->prepare("SELECT * FROM splashu_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
    $stmt->execute([$planRow['id']]);
    $steps = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Fallback: populate model_override from template role if existing database row was NULL
    if ($templateId) {
        $trStmt = $pdo->prepare("SELECT model_override FROM splash_template_roles WHERE template_id = ? AND sort_order = ? LIMIT 1");
        foreach ($steps as &$st) {
            if (empty($st['model_override'])) {
                $trStmt->execute([$templateId, (int)$st['step_order'] - 1]);
                $mo = $trStmt->fetchColumn();
                if ($mo) {
                    $st['model_override'] = $mo;
                }
            }
        }
        unset($st);
    }

    return [
        'id' => $planRow['id'],
        'template_id' => $templateId,
        'title' => $planRow['title'],
        'premise' => $planRow['premise'],
        'global_model_override' => $globalOverride,
        'status' => $planRow['status'],
        'steps' => $steps,
    ];
}

function determineNextSplashuTurn(PDO $pdo, int $userId, string $sessionId): array {
    $plan = loadSplashuPlan($pdo, $userId, $sessionId);
    if (!$plan) return ['kind' => 'select_room'];

    $stmt = $pdo->prepare("SELECT * FROM splashu_session_settings WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
    $settings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $overwriteDone = !empty($settings['overwrite_done']);

    foreach ($plan['steps'] as $step) {
        if (in_array($step['status'], ['active', 'pending', 'failed'], true)) {
            return ['kind' => 'step', 'step' => $step];
        }
    }

    if ($overwriteDone) {
        $stmt = $pdo->prepare("SELECT MAX(step_order) FROM splashu_plan_steps WHERE plan_id = ?");
        $stmt->execute([$plan['id']]);
        $maxOrder = (int)$stmt->fetchColumn();

        // SURGICAL FIX: Do NOT inherit config for Manual Continuation steps
        $pdo->prepare("INSERT INTO splashu_plan_steps (plan_id, user_id, step_order, title, purpose, generator_config_id, prompt_instructions, model_override, status) VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL, 'active')")
            ->execute([$plan['id'], $userId, $maxOrder + 1, 'Manual Continuation ' . ($maxOrder + 1), 'Manual continuation step']);
        
        $pdo->prepare("UPDATE splashu_plans SET status='active' WHERE id=?")->execute([$plan['id']]);
        return determineNextSplashuTurn($pdo, $userId, $sessionId);
    }

    return ['kind' => 'done'];
}

try {
    switch ($action) {
        
        case 'check_unread':
            $stmt = $pdo->prepare("SELECT last_read_msg_id, mute_notifications FROM splashu_settings WHERE user_id = ?");
            $stmt->execute([$userId]);
            $set = $stmt->fetch(PDO::FETCH_ASSOC);
            $lastRead = (int)($set['last_read_msg_id'] ?? 0);
            $mute = (int)($set['mute_notifications'] ?? 0);
            if ($mute) { echo json_encode(['success' => true, 'unread' => 0]); exit; }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM splashu_conversation WHERE user_id = ? AND role = 'assistant' AND id > ?");
            $stmt->execute([$userId, $lastRead]);
            echo json_encode(['success' => true, 'unread' => (int)$stmt->fetchColumn()]);
            break;

        case 'mark_read':
            $stmt = $pdo->prepare("SELECT MAX(id) FROM splashu_conversation WHERE user_id = ?");
            $stmt->execute([$userId]);
            $maxId = (int)$stmt->fetchColumn();
            if ($maxId > 0) {
                $stmt = $pdo->prepare("UPDATE splashu_settings SET last_read_msg_id = ? WHERE user_id = ?");
                $stmt->execute([$maxId, $userId]);
            }
            echo json_encode(['success' => true]);
            break;

        case 'list_templates':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
            $result = $engine->listTemplatesPaged($userId, $page, $limit);
            echo json_encode(['success' => true] + $result);
            break;
        
        case 'list_pipeline_runs':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 15));
            $pr = $engine->listRunsPaged($userId, $page, $limit);
            $liveCnt = (int)$pdo->query("SELECT COUNT(*) FROM splash_runs WHERE user_id = " . (int)$userId . " AND status = 'running'")->fetchColumn();
            echo json_encode(['success' => true, 'live_count' => $liveCnt] + $pr);
            break;

        case 'load_state':
            splashuReconcileStaleFlags($pdo, (int)$userId);
            $stmt = $pdo->prepare("SELECT session_id as id, title, updated_at, is_generating FROM splashu_sessions WHERE user_id = ? ORDER BY updated_at DESC");
            $stmt->execute([$userId]);
            $chatSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $currentSessionId = $chatSessions[0]['id'] ?? null;

            $stmt = $pdo->prepare("SELECT * FROM splashu_settings WHERE user_id = ?");
            $stmt->execute([$userId]);
            $globalSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $sessSettingsRow = [];
            $isGenerating = false;
            if ($currentSessionId) {
                $stmt = $pdo->prepare("SELECT * FROM splashu_session_settings WHERE user_id = ? AND session_id = ?");
                $stmt->execute([$userId, $currentSessionId]);
                $sessSettingsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                
                $stmt = $pdo->prepare("SELECT is_generating FROM splashu_sessions WHERE session_id = ? AND user_id = ?");
                $stmt->execute([$currentSessionId, $userId]);
                $isGenerating = (bool)$stmt->fetchColumn();
            }
            $settings = [
                'autoAdvance' => (bool)($sessSettingsRow['auto_advance'] ?? 0),
                'sourceText' => $sessSettingsRow['source_text'] ?? '',
                'offlineMode' => (bool)($sessSettingsRow['offline_mode'] ?? 0),
                'overwriteDone' => (bool)($sessSettingsRow['overwrite_done'] ?? 0),
                'modelOverride' => $sessSettingsRow['model_override'] ?? $globalSettings['model_override'] ?? '',
                'muteNotifications' => (bool)($sessSettingsRow['mute_notifications'] ?? $globalSettings['mute_notifications'] ?? 0)
            ];

            $plan = $currentSessionId ? loadSplashuPlan($pdo, $userId, $currentSessionId) : null;

            $conversation = [];
            if ($currentSessionId) {
                $stmt = $pdo->prepare("SELECT * FROM splashu_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
                $stmt->execute([$userId, $currentSessionId]);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $conversation[] = [
                        'id' => (int)$row['id'],
                        'role' => $row['role'],
                        'content' => $row['content'],
                        'display_content' => $row['display_content'],
                        'ts' => (int)$row['ts']
                    ];
                }
            }

            echo json_encode([
                'success' => true,
                'state' => [
                    'settings' => $settings,
                    'chat_sessions' => $chatSessions,
                    'chat_session_id' => $currentSessionId,
                    'plan' => $plan,
                    'conversation' => $conversation,
                    'is_generating' => $isGenerating
                ]
            ]);
            break;

        case 'list_chat_sessions':
            splashuReconcileStaleFlags($pdo, (int)$userId);
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
            $offset = ($page - 1) * $limit;

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM splashu_sessions WHERE user_id = ?");
            $countStmt->execute([$userId]);
            $total = (int)$countStmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT session_id as id, title, updated_at, is_generating FROM splashu_sessions WHERE user_id = ? ORDER BY updated_at DESC LIMIT ? OFFSET ?");
            $stmt->bindValue(1, $userId, PDO::PARAM_INT);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
            $stmt->bindValue(3, $offset, PDO::PARAM_INT);
            $stmt->execute();
            $chatSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'chat_sessions' => $chatSessions,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => max(1, (int)ceil($total / $limit)),
            ]);
            break;

        case 'save_settings':
            $s = $data['settings'] ?? [];
            $sessionId = $data['chat_session_id'] ?? '';
            if ($sessionId) {
                $stmt = $pdo->prepare("
                    INSERT INTO splashu_session_settings (session_id, user_id, auto_advance, source_text, offline_mode, overwrite_done, model_override, mute_notifications)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    auto_advance=VALUES(auto_advance), source_text=VALUES(source_text), offline_mode=VALUES(offline_mode), overwrite_done=VALUES(overwrite_done), model_override=VALUES(model_override), mute_notifications=VALUES(mute_notifications)
                ");
                $stmt->execute([
                    $sessionId,
                    $userId,
                    !empty($s['autoAdvance']) ? 1 : 0,
                    $s['sourceText'] ?? '',
                    !empty($s['offlineMode']) ? 1 : 0,
                    !empty($s['overwriteDone']) ? 1 : 0,
                    $s['modelOverride'] ?? '',
                    !empty($s['muteNotifications']) ? 1 : 0
                ]);
            }
            $stmt = $pdo->prepare("
                INSERT INTO splashu_settings (user_id, model_override, mute_notifications)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                model_override=VALUES(model_override), mute_notifications=VALUES(mute_notifications)
            ");
            $stmt->execute([
                $userId,
                $s['modelOverride'] ?? '',
                !empty($s['muteNotifications']) ? 1 : 0
            ]);
            echo json_encode(['success' => true]);
            break;

        case 'rename_chat':
            $sessionId = $data['session_id'] ?? '';
            $title = $data['title'] ?? '';
            if ($sessionId && $title) {
                $pdo->prepare("UPDATE splashu_sessions SET title = ? WHERE session_id = ? AND user_id = ?")->execute([$title, $sessionId, $userId]);
            }
            echo json_encode(['success' => true]);
            break;

        case 'delete_chat':
            $sessionId = $data['session_id'] ?? '';
            $stmt = $pdo->prepare("SELECT id FROM splashu_plans WHERE user_id = ? AND session_id = ?");
            $stmt->execute([$userId, $sessionId]);
            $planIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if ($planIds) {
                $in = str_repeat('?,', count($planIds) - 1) . '?';
                $pdo->prepare("DELETE FROM splashu_plan_steps WHERE plan_id IN ($in)")->execute($planIds);
            }
            $pdo->prepare("DELETE FROM splashu_plans WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
            $pdo->prepare("DELETE FROM splashu_sessions WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
            $pdo->prepare("DELETE FROM splashu_conversation WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
            $pdo->prepare("DELETE FROM splashu_session_settings WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
            echo json_encode(['success' => true]);
            break;

        case 'load_chat':
            splashuReconcileStaleFlags($pdo, (int)$userId);
            $sessionId = $_GET['session_id'] ?? '';
            if (str_starts_with($sessionId, 'splash_run:')) {
                $prId = (int)substr($sessionId, strlen('splash_run:'));
                $prData = splashuLoadPipelineRunAsChat($pdo, $engine, (int)$userId, $prId);
                if (!$prData) {
                    echo json_encode(['error' => "Pipeline run #{$prId} not found."]);
                    break;
                }
                echo json_encode(['success' => true] + $prData);
                break;
            }
            $stmt = $pdo->prepare("SELECT * FROM splashu_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
            $stmt->execute([$userId, $sessionId]);
            $conversation = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $conversation[] = [
                    'id' => (int)$row['id'],
                    'role' => $row['role'],
                    'content' => $row['content'],
                    'display_content' => $row['display_content'],
                    'ts' => (int)$row['ts']
                ];
            }
            $plan = loadSplashuPlan($pdo, $userId, $sessionId);

            $stmt = $pdo->prepare("SELECT * FROM splashu_settings WHERE user_id = ?");
            $stmt->execute([$userId]);
            $globalSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $stmt = $pdo->prepare("SELECT * FROM splashu_session_settings WHERE user_id = ? AND session_id = ?");
            $stmt->execute([$userId, $sessionId]);
            $sessSettingsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $settings = [
                'autoAdvance' => (bool)($sessSettingsRow['auto_advance'] ?? 0),
                'sourceText' => $sessSettingsRow['source_text'] ?? '',
                'offlineMode' => (bool)($sessSettingsRow['offline_mode'] ?? 0),
                'overwriteDone' => (bool)($sessSettingsRow['overwrite_done'] ?? 0),
                'modelOverride' => $sessSettingsRow['model_override'] ?? $globalSettings['model_override'] ?? '',
                'muteNotifications' => (bool)($sessSettingsRow['mute_notifications'] ?? $globalSettings['mute_notifications'] ?? 0)
            ];

            $stmt = $pdo->prepare("SELECT is_generating FROM splashu_sessions WHERE session_id = ? AND user_id = ?");
            $stmt->execute([$sessionId, $userId]);
            $isGenerating = (bool)$stmt->fetchColumn();

            echo json_encode(['success' => true, 'conversation' => $conversation, 'plan' => $plan, 'settings' => $settings, 'is_generating' => $isGenerating]);
            break;

        case 'next_turn_info':
            $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
            if (str_starts_with($sessionId, 'splash_run:')) {
                $prId = (int)substr($sessionId, strlen('splash_run:'));
                $pr = $engine->getRun($userId, $prId);
                $kind = ($pr && $pr['status'] === 'done') ? 'done' : 'step';
                echo json_encode(['success' => true, 'turn' => ['kind' => $kind]]);
                break;
            }
            $turn = determineNextSplashuTurn($pdo, $userId, $sessionId);
            echo json_encode(['success' => true, 'turn' => $turn]);
            break;

        case 'select_room':
            $sessionId = $data['chat_session_id'] ?? '';
            $templateId = (int)($data['template_id'] ?? 0);
            $settings = $data['settings'] ?? [];
            if (!$sessionId || $templateId <= 0) throw new Exception("Missing session or template.");

            $template = $engine->getTemplate($userId, $templateId);
            if (!$template) throw new Exception("Room template not found.");

            $stmt = $pdo->prepare("
                INSERT INTO splashu_sessions (session_id, user_id, title, template_id, updated_at)
                VALUES (?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE title = VALUES(title), template_id = VALUES(template_id), updated_at = NOW()
            ");
            $stmt->execute([$sessionId, $userId, 'Room: ' . $template['name'], $templateId]);

            $globalOverride = trim($template['global_model_override'] ?? '') ?: null;

            $stmt = $pdo->prepare("INSERT INTO splashu_plans (user_id, session_id, template_id, title, premise, global_model_override, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$userId, $sessionId, $templateId, $template['name'], $template['description'], $globalOverride]);
            $planId = (int)$pdo->lastInsertId();

            $sStmt = $pdo->prepare("
                INSERT INTO splashu_plan_steps (plan_id, user_id, step_order, title, purpose, generator_config_id, prompt_instructions, model_override, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $roles = $template['roles'] ?? [];
            foreach ($roles as $i => $r) {
                $roleModelOverride = trim($r['model_override'] ?? '') ?: null;
                $sStmt->execute([
                    $planId, $userId, $i + 1,
                    $r['role_name'],
                    $r['prompt_instructions'] ?? '',
                    $r['generator_config_id'],
                    $r['prompt_instructions'] ?? '',
                    $roleModelOverride,
                    $i === 0 ? 'active' : 'pending'
                ]);
            }

            $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            $aiText = "Writers' Room **" . $template['name'] . "** initialized with " . count($roles) . " roles ready in chain.";

            $nowMs = (int)round(microtime(true) * 1000);
            $pdo->prepare("INSERT INTO splashu_conversation (user_id, session_id, role, content, display_content, ts) VALUES (?, ?, 'user', ?, ?, ?)")
                ->execute([$userId, $sessionId, 'Selected room template #' . $templateId, 'Selected Room: ' . $template['name'], $nowMs]);
            $pdo->prepare("INSERT INTO splashu_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)")
                ->execute([$userId, $sessionId, $aiText, (int)round(microtime(true) * 1000)]);

            echo json_encode(['success' => true, 'turn_type' => 'room_selected', 'ai_text' => $aiText, 'plan' => $plan]);
            break;

        case 'stop_waiting':
            $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
            if ($sessionId) {
                if (str_starts_with($sessionId, 'splash_run:')) {
                    $pipeRunId = (int)substr($sessionId, strlen('splash_run:'));
                    if ($pipeRunId > 0) $engine->cancelRun($userId, $pipeRunId);
                } else {
                    $pdo->prepare("UPDATE splashu_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")->execute([$sessionId, $userId]);
                    $pdo->prepare("UPDATE splashu_plan_steps SET status='pending' WHERE user_id=? AND status='active' AND plan_id IN (SELECT id FROM splashu_plans WHERE session_id=?)")
                        ->execute([$userId, $sessionId]);
                    $pidFile = PROJECT_ROOT . "/temp/splashu_pid_{$sessionId}.pid";
                    if (class_exists('\App\Core\ProcessUtils')) {
                        \App\Core\ProcessUtils::killPidFile($pidFile);
                    } else {
                        if (is_file($pidFile)) {
                            $pid = (int)trim((string)@file_get_contents($pidFile));
                            @unlink($pidFile);
                            if ($pid > 0) @exec("kill -9 " . escapeshellarg($pid) . " 2>/dev/null");
                        }
                    }
                }
            }
            echo json_encode(['success' => true]);
            break;

        case 'cancel_pipeline_run':
            $runId = (int)($data['run_id'] ?? $_GET['run_id'] ?? 0);
            if ($runId > 0) $engine->cancelRun($userId, $runId);
            echo json_encode(['success' => true]);
            break;

        case 'run_step':
            $sessionId = $data['chat_session_id'] ?? '';
            $userInput = $data['message'] ?? null;
            $settings = $data['settings'] ?? [];
            if (!$sessionId) throw new Exception("Missing session_id.");

            $turn = determineNextSplashuTurn($pdo, $userId, $sessionId);
            if ($turn['kind'] === 'done') {
                echo json_encode(['success' => true, 'turn_type' => 'done', 'ai_text' => 'Room chain is already complete.', 'plan' => loadSplashuPlan($pdo, $userId, $sessionId)]);
                exit;
            }
            if ($turn['kind'] === 'select_room') {
                throw new Exception("Please select a room template first.");
            }

            if (empty($settings['offlineMode'])) {
                // Write request to temp file for Background Processor
                $reqFile = PROJECT_ROOT . "/temp/splashu_req_{$sessionId}.json";
                if (!is_dir(dirname($reqFile))) mkdir(dirname($reqFile), 0777, true);
                file_put_contents($reqFile, json_encode([
                    'user_id' => $userId,
                    'session_id' => $sessionId,
                    'message' => $userInput,
                    'settings' => $settings
                ]));

                $pdo->prepare("UPDATE splashu_sessions SET is_generating = 1, updated_at = NOW() WHERE session_id = ? AND user_id = ?")
                    ->execute([$sessionId, $userId]);

                // TRIGGER ASYNC GENERATION VIA PYAPI
                $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
                $ch = curl_init($pyapiUrl . '/aiprovider/splashu_bg');
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                    'session_id' => $sessionId,
                    'user_id' => $userId
                ]));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                curl_exec($ch);
                curl_close($ch);

                echo json_encode(['success' => true, 'status' => 'processing']);
                exit;
            } else {
                throw new Exception("Offline Mode routing shouldn't reach API run_step directly.");
            }
            break;

        case 'retry_failed_step':
            $sessionId = $data['chat_session_id'] ?? '';
            $stepOrder = (int)($data['step_order'] ?? 0);
            if (!$sessionId) throw new Exception("Missing chat_session_id.");
            $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            if (!$plan) throw new Exception("No active plan.");
            if ($stepOrder > 0) {
                $pdo->prepare("UPDATE splashu_plan_steps SET status='active', result_summary=NULL, outputs_json=NULL, completed_at=NULL WHERE plan_id=? AND step_order=?")
                    ->execute([$plan['id'], $stepOrder]);
            } else {
                $pdo->prepare("UPDATE splashu_plan_steps SET status='active', result_summary=NULL, outputs_json=NULL, completed_at=NULL WHERE plan_id=? AND status='failed'")
                    ->execute([$plan['id']]);
            }
            $pdo->prepare("UPDATE splashu_plans SET status='active' WHERE id=?")->execute([$plan['id']]);
            echo json_encode(['success' => true, 'plan' => loadSplashuPlan($pdo, $userId, $sessionId)]);
            break;

        case 'rewind_turn':
            $sessionId = $data['chat_session_id'] ?? '';
            if (!$sessionId) throw new Exception("Missing session_id.");
            
            $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            if ($plan) {
                $lastDoneStep = null;
                $currentActiveStep = null;
                foreach ($plan['steps'] as $s) {
                    if ($s['status'] === 'done') $lastDoneStep = $s;
                    if ($s['status'] === 'active') $currentActiveStep = $s;
                }
                
                if ($lastDoneStep) {
                    if ($currentActiveStep) {
                        $pdo->prepare("UPDATE splashu_plan_steps SET status='pending' WHERE id=?")->execute([$currentActiveStep['id']]);
                    }
                    $pdo->prepare("UPDATE splashu_plan_steps SET status='active', result_summary=NULL, completed_at=NULL WHERE id=?")->execute([$lastDoneStep['id']]);
                    $pdo->prepare("UPDATE splashu_plans SET status='active' WHERE id=?")->execute([$plan['id']]);
                } else {
                    $pdo->prepare("DELETE FROM splashu_plan_steps WHERE plan_id=?")->execute([$plan['id']]);
                    $pdo->prepare("DELETE FROM splashu_plans WHERE id=?")->execute([$plan['id']]);
                }
            }

            $stmtUser = $pdo->prepare("SELECT id, display_content, content FROM splashu_conversation WHERE session_id=? AND user_id=? AND role='user' ORDER BY id DESC LIMIT 1");
            $stmtUser->execute([$sessionId, $userId]);
            $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);
            $originalPrompt = $userRow ? ($userRow['display_content'] ?: $userRow['content']) : null;

            $stmtAst = $pdo->prepare("SELECT id FROM splashu_conversation WHERE session_id=? AND user_id=? AND role='assistant' ORDER BY id DESC LIMIT 1");
            $stmtAst->execute([$sessionId, $userId]);
            $astId = $stmtAst->fetchColumn();

            if ($astId) {
                $idsToDelete = [$astId];
                if ($userRow) $idsToDelete[] = $userRow['id'];
                $placeholders = implode(',', array_fill(0, count($idsToDelete), '?'));
                $pdo->prepare("DELETE FROM splashu_conversation WHERE id IN ($placeholders)")->execute($idsToDelete);
            }

            echo json_encode(['success' => true, 'original_prompt' => $originalPrompt]);
            break;

        case 'export_step_prompt':
            $sessionId = $data['chat_session_id'] ?? '';
            $userInput = $data['message'] ?? null;
            $settings = $data['settings'] ?? [];
            if (!$sessionId) throw new Exception("Missing session_id.");

            $turn = determineNextSplashuTurn($pdo, $userId, $sessionId);
            if ($turn['kind'] === 'done' || $turn['kind'] === 'select_room') throw new Exception("No active step to export.");

            $step = $turn['step'];
            $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            $stmt = $pdo->prepare("SELECT step_order, title, result_summary, outputs_json FROM splashu_plan_steps WHERE plan_id = ? AND step_order < ? ORDER BY step_order ASC");
            $stmt->execute([$step['plan_id'], $step['step_order']]);
            $priorSteps = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $sourceText = $settings['sourceText'] ?? '';
            $promptParts = [];
            $wiringJson = null;
            if (!empty($plan['template_id'])) {
                $wSt = $pdo->prepare("SELECT wiring_json FROM splash_templates WHERE id = ?");
                $wSt->execute([(int)$plan['template_id']]);
                $wiringJson = $wSt->fetchColumn();
            }
            $graph = !empty($wiringJson) ? json_decode((string)$wiringJson, true) : null;
            $targetNodeId = (int)$step['step_order'];
            $roleNode = null;
            $incomingWires = [];
            if (!empty($graph['nodes'])) {
                foreach ($graph['nodes'] as $gn) { if (($gn['id'] ?? null) === $targetNodeId) { $roleNode = $gn; break; } }
                foreach ($graph['links'] ?? [] as $gl) { if (($gl['to'] ?? null) === $targetNodeId) $incomingWires[] = $gl; }
            }

            if (!empty($incomingWires)) {
                foreach ($incomingWires as $w) {
                    $fromNodeId = (int)$w['from'];
                    $fromSlotIdx = (int)$w['fromSlot'];
                    $toSlotIdx = (int)$w['toSlot'];
                    $inputSlotName = $roleNode['inputs'][$toSlotIdx]['name'] ?? 'input';
                    $slotContent = '';
                    if ($fromNodeId === 0) {
                        $slotContent = $sourceText;
                    } else {
                        $prevStep = null;
                        foreach ($priorSteps as $ps) { if ((int)$ps['step_order'] === $fromNodeId) { $prevStep = $ps; break; } }
                        if ($prevStep && !empty($prevStep['result_summary'])) {
                            $outputsMap = !empty($prevStep['outputs_json']) ? (json_decode((string)$prevStep['outputs_json'], true) ?: []) : [];
                            $fromNodeObj = null;
                            foreach ($graph['nodes'] as $gn) { if (($gn['id'] ?? null) === $fromNodeId) { $fromNodeObj = $gn; break; } }
                            $fromSlotName = $fromNodeObj['outputs'][$fromSlotIdx]['name'] ?? 'output_draft';
                            if (!empty($outputsMap[$fromSlotName])) $slotContent = $outputsMap[$fromSlotName];
                            elseif (preg_match('/=== BOX:\s*' . preg_quote($fromSlotName, '/') . '\s*===\s*(.*?)(?==== BOX:|$)/s', $prevStep['result_summary'], $bm)) $slotContent = trim($bm[1]);
                            else $slotContent = $prevStep['result_summary'];
                        }
                    }
                    if (trim($slotContent) !== '') $promptParts[] = "═══ SCOPED INPUT: " . strtoupper($inputSlotName) . " ═══\n" . trim($slotContent);
                }
            } else {
                if ($sourceText !== '') {
                    $promptParts[] = "═══ ORIGINAL SOURCE LORE / PLOT ═══\n" . $sourceText . "\n═════════════════════════════════════";
                }
                if (!empty($priorSteps)) {
                    $promptParts[] = "═══ PRIOR WRITERS' ROOM OUTPUTS ═══";
                    foreach ($priorSteps as $ps) {
                        $promptParts[] = "--- Role: " . $ps['title'] . " ---\n" . ($ps['result_summary'] ?? '');
                    }
                    $promptParts[] = "═════════════════════════════════════";
                }
            }

            if (!empty($step['prompt_instructions'])) {
                $promptParts[] = "YOUR ROLE INSTRUCTIONS:\n" . $step['prompt_instructions'];
            }
            $declaredOutputs = $roleNode['outputs'] ?? [];
            if (count($declaredOutputs) > 1) {
                $boxNames = array_map(fn($o) => "=== BOX: " . $o['name'] . " ===", $declaredOutputs);
                $promptParts[] = "OUTPUT PACKAGING RULE:\nFormat your final response into these exact labeled boxes:\n"
                    . implode("\n(content)\n", $boxNames) . "\n(content)";
            }
            if ($userInput !== null && $userInput !== '') {
                $promptParts[] = "ADDITIONAL SHOWRUNNER INSTRUCTIONS:\n" . $userInput;
            }
            $promptText = implode("\n\n", $promptParts);

            $genConfigId = $step['generator_config_id'] ?? null;
            
            $fullContext = "";
            if ($genConfigId) {
                $genRec = $repo->findActiveForUser($genConfigId, $userId);
                if ($genRec) {
                    $fullContext .= "=== AI INSTRUCTIONS (ROLE: {$step['title']}) ===\n\n";
                    if ($genRec->systemRole) $fullContext .= $genRec->systemRole . "\n\n";
                    if (!empty($genRec->instructions)) {
                        $fullContext .= "--- RULES & PROTOCOLS ---\n" . implode("\n\n", $genRec->instructions) . "\n\n";
                    }
                    $fullContext .= "=== END AI INSTRUCTIONS ===\n\n";
                }
            }

            $fullContext .= "--- CONVERSATION LOG ---\n\n";
            $stmt = $pdo->prepare("SELECT role, display_content, content FROM splashu_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
            $stmt->execute([$userId, $sessionId]);
            while ($msg = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $role = strtoupper($msg['role']);
                $text = $msg['display_content'] ?: $msg['content'];
                $fullContext .= "[{$role}]:\n{$text}\n\n";
            }
            
            $effectiveModel = !empty($settings['modelOverride'])
                ? $settings['modelOverride']
                : (!empty($step['model_override']) ? $step['model_override'] : ($plan['global_model_override'] ?? null));
            if (!$effectiveModel && $genConfigId) {
                $genRec = $repo->findActiveForUser($genConfigId, $userId);
                if ($genRec) $effectiveModel = $genRec->model;
            }

            $modelToUse = $effectiveModel ?: ($genConfigId ? "generator: {$genConfigId}" : "Manual Continuation Model");
            $fullContext .= "\n--- NEXT ROLE PROMPT (run externally using {$modelToUse}) ---\n\n" . $promptText;

            echo json_encode(['success' => true, 'prompt_text' => $promptText, 'full_context' => $fullContext]);
            break;

        case 'inject_step':
            $sessionId = $data['chat_session_id'] ?? '';
            $injectedAiText = $data['injected_ai_text'] ?? '';
            if (!$sessionId || !$injectedAiText) throw new Exception("Missing data.");

            $turn = determineNextSplashuTurn($pdo, $userId, $sessionId);
            if ($turn['kind'] === 'done' || $turn['kind'] === 'select_room') throw new Exception("No active step.");

            $step = $turn['step'];
            $nowMs = (int)round(microtime(true) * 1000);
            $pdo->prepare("INSERT INTO splashu_conversation (user_id, session_id, role, content, display_content, ts) VALUES (?, ?, 'user', ?, ?, ?)")
                ->execute([$userId, $sessionId, '(injected external response)', '(Injected External Response)', $nowMs]);
            $pdo->prepare("INSERT INTO splashu_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)")
                ->execute([$userId, $sessionId, $injectedAiText, (int)round(microtime(true) * 1000)]);

            $pdo->prepare("UPDATE splashu_plan_steps SET status='done', result_summary=?, completed_at=NOW() WHERE id=?")->execute([$injectedAiText, $step['id']]);

            $nextStmt = $pdo->prepare("SELECT id FROM splashu_plan_steps WHERE plan_id=? AND step_order > ? ORDER BY step_order ASC LIMIT 1");
            $nextStmt->execute([$step['plan_id'], $step['step_order']]);
            $nextId = $nextStmt->fetchColumn();

            if ($nextId) {
                $pdo->prepare("UPDATE splashu_plan_steps SET status='active' WHERE id=?")->execute([$nextId]);
            } else {
                $pdo->prepare("UPDATE splashu_plans SET status='completed' WHERE id=?")->execute([$step['plan_id']]);
            }

            $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            echo json_encode(['success' => true, 'turn_type' => 'step_completed', 'ai_text' => $injectedAiText, 'plan' => $plan]);
            break;

        case 'replace_last_response':
            $sessionId = $data['chat_session_id'] ?? '';
            $newText = $data['new_text'] ?? '';
            if (!$sessionId || $newText === '') throw new Exception("Missing data.");

            $stmt = $pdo->prepare("SELECT id FROM splashu_conversation WHERE user_id = ? AND session_id = ? AND role = 'assistant' ORDER BY id DESC LIMIT 1");
            $stmt->execute([$userId, $sessionId]);
            $id = $stmt->fetchColumn();
            if (!$id) {
                echo json_encode(['error' => 'No assistant message found']);
                exit;
            }
            $pdo->prepare("UPDATE splashu_conversation SET content = ? WHERE id = ? AND user_id = ?")->execute([$newText, $id, $userId]);
            echo json_encode(['success' => true]);
            break;

        case 'export_full_result':
            $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
            if (str_starts_with($sessionId, 'splash_run:')) {
                $prId = (int)substr($sessionId, strlen('splash_run:'));
                $prData = splashuLoadPipelineRunAsChat($pdo, $engine, (int)$userId, $prId);
                $plan = $prData['plan'] ?? null;
            } else {
                $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            }
            $output = "SPLASHU SESSION SCRIPT EXPORT\nSession ID: " . $sessionId . "\n\n";
            if ($plan) {
                foreach ($plan['steps'] as $s) {
                    $output .= "========================================\n";
                    $output .= "ROLE " . $s['step_order'] . ": " . $s['title'] . "\n";
                    $output .= "========================================\n\n";
                    $output .= ($s['result_summary'] ?? '(No output)') . "\n\n";
                }
            }
            echo json_encode(['success' => true, 'export_text' => $output]);
            break;
        case 'rollback_to_step':
            $sessionId = $data['chat_session_id'] ?? '';
            $targetStepOrder = (int)($data['step_order'] ?? 0);
            if (!$sessionId || $targetStepOrder <= 0) throw new Exception("Missing session or step order.");

            $plan = loadSplashuPlan($pdo, $userId, $sessionId);
            if (!$plan) throw new Exception("No active plan found.");

            // 1. Fetch the original prompt for the target step before we delete it
            $originalPrompt = '';
            $stmt = $pdo->prepare("SELECT result_summary FROM splashu_plan_steps WHERE plan_id=? AND step_order >= ? AND result_summary IS NOT NULL ORDER BY step_order ASC");
            $stmt->execute([$plan['id'], $targetStepOrder]);
            $summariesToDrop = $stmt->fetchAll(PDO::FETCH_COLUMN);

            foreach ($summariesToDrop as $index => $summary) {
                // Find the assistant message with this exact content
                $stmt = $pdo->prepare("SELECT id FROM splashu_conversation WHERE session_id=? AND user_id=? AND role='assistant' AND content=? LIMIT 1");
                $stmt->execute([$sessionId, $userId, $summary]);
                $astId = $stmt->fetchColumn();
                
                if ($astId) {
                    // Find the user message immediately preceding it
                    $stmt = $pdo->prepare("SELECT id, display_content, content FROM splashu_conversation WHERE session_id=? AND user_id=? AND id < ? AND role='user' ORDER BY id DESC LIMIT 1");
                    $stmt->execute([$sessionId, $userId, $astId]);
                    $usrRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($index === 0 && $usrRow) {
                        $originalPrompt = $usrRow['display_content'] ?: $usrRow['content'];
                    }
                    
                    if ($usrRow) {
                        $pdo->prepare("DELETE FROM splashu_conversation WHERE id IN (?, ?)")->execute([$astId, $usrRow['id']]);
                    } else {
                        $pdo->prepare("DELETE FROM splashu_conversation WHERE id = ?")->execute([$astId]);
                    }
                }
            }
            
            // 2. Clean up any trailing errors or system messages newer than the last kept assistant message
            $stmt = $pdo->prepare("SELECT MAX(id) FROM splashu_conversation WHERE session_id=? AND user_id=? AND role='assistant'");
            $stmt->execute([$sessionId, $userId]);
            $lastKeptId = $stmt->fetchColumn();
            if ($lastKeptId) {
                 $pdo->prepare("DELETE FROM splashu_conversation WHERE session_id=? AND user_id=? AND id > ?")->execute([$sessionId, $userId, $lastKeptId]);
            }

            // 3. Reset the Plan Steps
            $pdo->prepare("UPDATE splashu_plan_steps SET status='pending', result_summary=NULL, completed_at=NULL WHERE plan_id=? AND step_order > ?")
                ->execute([$plan['id'], $targetStepOrder]);
            $pdo->prepare("UPDATE splashu_plan_steps SET status='active', result_summary=NULL, completed_at=NULL WHERE plan_id=? AND step_order = ?")
                ->execute([$plan['id'], $targetStepOrder]);
            $pdo->prepare("UPDATE splashu_plans SET status='active' WHERE id=?")
                ->execute([$plan['id']]);
            
            // 4. Ensure generating lock is cleared and run is active
            $pdo->prepare("UPDATE splashu_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
                ->execute([$sessionId, $userId]);

            echo json_encode(['success' => true, 'original_prompt' => $originalPrompt]);
            break;
        default:
            echo json_encode(['error' => "Unknown action '{$action}'"]);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
