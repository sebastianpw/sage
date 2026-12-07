<?php
// public/wrish_api.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/WrishEngine.php';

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

// Zero-touch migrations
try { $pdo->exec("ALTER TABLE wrish_chat_sessions ADD COLUMN is_generating TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_settings ADD COLUMN model_override VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_settings ADD COLUMN mute_notifications TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_settings ADD COLUMN last_read_msg_id INT(11) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_session_settings ADD COLUMN model_override VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_settings ADD COLUMN generator_config_id VARCHAR(255) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_session_settings ADD COLUMN generator_config_id VARCHAR(255) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_settings ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE wrish_session_settings ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}

function wrishReconcileStaleFlags(PDO $pdo, int $userId): void {
    try {
        // 1. Reconcile orphaned wrish-wtf-<wtfRunId>-* runs whose parent wtf_runs is no longer running
        $st = $pdo->prepare("SELECT id, session_id FROM wrish_runs WHERE user_id = ? AND status = 'running' AND session_id LIKE 'wrish-wtf-%'");
        $st->execute([$userId]);
        $parentSt = $pdo->prepare("SELECT status FROM wtf_runs WHERE id = ?");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $wr) {
            if (preg_match('/^wrish-wtf-(\d+)-/', (string)$wr['session_id'], $m)) {
                $parentSt->execute([(int)$m[1]]);
                $pStatus = $parentSt->fetchColumn();
                if ($pStatus !== false && !in_array($pStatus, ['running', 'paused'], true)) {
                    $pdo->prepare("UPDATE wrish_runs SET status='cancelled', finished_at=NOW() WHERE id=?")->execute([(int)$wr['id']]);
                }
            }
        }

        // 2. Clear dead standalone is_generating flags (older than 2m with no live PID file)
        $gSt = $pdo->prepare("SELECT session_id FROM wrish_chat_sessions WHERE user_id = ? AND is_generating = 1 AND updated_at < (NOW() - INTERVAL 2 MINUTE)");
        $gSt->execute([$userId]);
        foreach ($gSt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            $pidFile = PROJECT_ROOT . "/temp/wrish_pid_{$sid}.pid";
            $alive = false;
            if (is_file($pidFile)) {
                $pid = (int)trim((string)@file_get_contents($pidFile));
                if ($pid > 0 && ((is_file("/proc/{$pid}/status")) || (function_exists('posix_kill') && @posix_kill($pid, 0)))) {
                    $alive = true;
                }
            }
            if (!$alive) {
                $pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")->execute([$sid, $userId]);
            }
        }
    } catch (\Throwable $e) {}
}

function wrishEnrichActiveRun(PDO $pdo, ?array $run, ?string $sessionId): ?array {
    if (!$run || !$sessionId) return $run;
    $st = $pdo->prepare("
        SELECT COUNT(*) AS total_steps,
               SUM(CASE WHEN s.status = 'done' THEN 1 ELSE 0 END) AS done_steps
        FROM wrish_plan_steps s
        JOIN wrish_plans p ON s.plan_id = p.id
        WHERE p.session_id = ?
    ");
    $st->execute([$sessionId]);
    $counts = $st->fetch(PDO::FETCH_ASSOC);
    $run['plan_steps_total'] = (int)($counts['total_steps'] ?? 0);
    $run['plan_steps_done'] = (int)($counts['done_steps'] ?? 0);
    return $run;
}

function wrishAppendPendingUserMsg(array &$conversation, ?string $sessionId, bool $isGenerating): void {
    if (!$sessionId || !$isGenerating) return;
    $reqFile = PROJECT_ROOT . "/temp/wrish_req_{$sessionId}.json";
    if (!is_file($reqFile)) return;
    $reqData = json_decode((string)@file_get_contents($reqFile), true);
    if (!is_array($reqData)) return;

    $beforeCount = isset($reqData['conv_count_before']) ? (int)$reqData['conv_count_before'] : 0;
    if (count($conversation) > $beforeCount) return;

    $pendingMsg = trim((string)($reqData['message'] ?? ''));
    if ($pendingMsg === '' && empty($conversation)) {
        $pendingMsg = 'Plan a full season battle plan, then begin.';
    }
    if ($pendingMsg === '') return;

    $conversation[] = [
        'id' => null,
        'role' => 'user',
        'content' => $pendingMsg,
        'display_content' => $pendingMsg,
        'ts' => (int)($reqData['ts'] ?? round(microtime(true) * 1000)),
        'pending' => true,
    ];
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';

// ── LIST GENERATOR CONFIGS ────────────────────────────────────────────────
if ($action === 'list_generator_configs') {
    $stmt = $pdo->prepare("
        SELECT id, config_id, title, model
        FROM generator_config
        WHERE active = 1 AND (user_id = ? OR is_public = 1)
        ORDER BY (config_id LIKE 'wrish_%') DESC, title ASC
    ");
    $stmt->execute([$userId]);
    echo json_encode(['success' => true, 'configs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

// ── LOAD STATE ─────────────────────────────────────────────────────────────
if ($action === 'load_state') {
    wrishReconcileStaleFlags($pdo, (int)$userId);
    // 1. Settings (Global default)
    $stmt = $pdo->prepare("SELECT * FROM wrish_settings WHERE user_id = ?");
    $stmt->execute([$userId]);
    $globalSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    // 2. Pools (loaded but not used in UI anymore, kept for API compat if needed)
    $stmt = $pdo->prepare("SELECT * FROM wrish_pools WHERE user_id = ? ORDER BY id ASC");
    $stmt->execute([$userId]);
    $pools = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // 3. Chat Sessions
    $stmt = $pdo->prepare("
        SELECT session_id AS id, title, updated_at, is_generating,
               (SELECT COUNT(*) FROM wrish_runs wr WHERE wr.session_id = wrish_chat_sessions.session_id AND wr.user_id = wrish_chat_sessions.user_id AND wr.status = 'running') AS has_active_run
        FROM wrish_chat_sessions
        WHERE user_id = ?
        ORDER BY updated_at DESC
    ");
    $stmt->execute([$userId]);
    $chatSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $currentSessionId = $chatSessions[0]['id'] ?? null;
    
    // 1b. Settings (Session specific)
    $sessSettingsRow = [];
    $isGenerating = false;
    if ($currentSessionId) {
        $stmt = $pdo->prepare("SELECT * FROM wrish_session_settings WHERE user_id = ? AND session_id = ?");
        $stmt->execute([$userId, $currentSessionId]);
        $sessSettingsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        
        $stmt = $pdo->prepare("SELECT is_generating FROM wrish_chat_sessions WHERE session_id = ? AND user_id = ?");
        $stmt->execute([$currentSessionId, $userId]);
        $isGenerating = (bool)$stmt->fetchColumn();
    }
    
    $settings = [
        'depth' => $sessSettingsRow['depth'] ?? $globalSettings['depth'] ?? 'standard',
        'frictionIntensity' => $sessSettingsRow['friction_intensity'] ?? $globalSettings['friction_intensity'] ?? 'medium',
        'autoAdvance' => (bool)($sessSettingsRow['auto_advance'] ?? $globalSettings['auto_advance'] ?? 0),
        'sessionTopic' => $sessSettingsRow['session_topic'] ?? $globalSettings['session_topic'] ?? '',
        'contextExtra' => $sessSettingsRow['context_extra'] ?? $globalSettings['context_extra'] ?? '',
        'offlineMode' => (bool)($sessSettingsRow['offline_mode'] ?? $globalSettings['offline_mode'] ?? 0),
        'overwriteDone' => (bool)($sessSettingsRow['overwrite_done'] ?? $globalSettings['overwrite_done'] ?? 0),
        'modelOverride' => $sessSettingsRow['model_override'] ?? $globalSettings['model_override'] ?? '',
        'fallbackModel' => $sessSettingsRow['fallback_model'] ?? $globalSettings['fallback_model'] ?? '',
        'generatorConfigId' => !empty($sessSettingsRow['generator_config_id']) ? $sessSettingsRow['generator_config_id'] : (!empty($globalSettings['generator_config_id']) ? $globalSettings['generator_config_id'] : \App\Service\WrishEngine::CREATIVE_CONFIG_ID),
        'globalGeneratorConfigId' => !empty($globalSettings['generator_config_id']) ? $globalSettings['generator_config_id'] : \App\Service\WrishEngine::CREATIVE_CONFIG_ID,
        'muteNotifications' => (bool)($sessSettingsRow['mute_notifications'] ?? $globalSettings['mute_notifications'] ?? 0)
    ];
    
    // 4. Plan
    $plan = null;
    if ($currentSessionId) {
        $stmt = $pdo->prepare("SELECT * FROM wrish_plans WHERE user_id = ? AND session_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId, $currentSessionId]);
        $planRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($planRow) {
            $stmt = $pdo->prepare("SELECT * FROM wrish_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
            $stmt->execute([$planRow['id']]);
            $steps = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $plan = [
                'id' => $planRow['id'],
                'title' => $planRow['title'],
                'premise' => $planRow['premise'],
                'status' => $planRow['status'],
                'steps' => $steps
            ];
        }
    }
    
    // 5. Conversation
    $conversation = [];
    if ($currentSessionId) {
        $stmt = $pdo->prepare("SELECT * FROM wrish_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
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

    wrishAppendPendingUserMsg($conversation, $currentSessionId, $isGenerating);

    // 6. Active run
    $activeRun = null;
    if ($currentSessionId) {
        $engine = new \App\Service\WrishEngine();
        $activeRun = wrishEnrichActiveRun($pdo, $engine->getActiveRun($userId, $currentSessionId), $currentSessionId);
    }
    
   echo json_encode([
        'success' => true,
        'state' => [
            'settings' => $settings,
            'pools' => $pools,
            'chat_sessions' => $chatSessions,
            'chat_session_id' => $currentSessionId,
            'plan' => $plan,
            'conversation' => $conversation,
            'active_run' => $activeRun,
            'is_generating' => $isGenerating
        ]
    ]);
    exit;
}

// ── UNREAD NOTIFICATIONS ────────────────────────────────────────────────
if ($action === 'check_unread') {
    $stmt = $pdo->prepare("SELECT last_read_msg_id, mute_notifications FROM wrish_settings WHERE user_id = ?");
    $stmt->execute([$userId]);
    $set = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $lastRead = (int)($set['last_read_msg_id'] ?? 0);
    $mute = (int)($set['mute_notifications'] ?? 0);

    if ($mute) {
        echo json_encode(['success' => true, 'unread' => 0]);
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM wrish_conversation WHERE user_id = ? AND role = 'assistant' AND id > ?");
    $stmt->execute([$userId, $lastRead]);
    $unreadCount = (int)$stmt->fetchColumn();

    echo json_encode(['success' => true, 'unread' => $unreadCount]);
    exit;
}

if ($action === 'mark_read') {
    $stmt = $pdo->prepare("SELECT MAX(id) FROM wrish_conversation WHERE user_id = ?");
    $stmt->execute([$userId]);
    $maxId = (int)$stmt->fetchColumn();
    
    if ($maxId > 0) {
        $stmt = $pdo->prepare("UPDATE wrish_settings SET last_read_msg_id = ? WHERE user_id = ?");
        $stmt->execute([$maxId, $userId]);
    }
    
    echo json_encode(['success' => true]);
    exit;
}

// ── LIST CHAT SESSIONS (paginated) ──────────────────────────────────────────
if ($action === 'list_chat_sessions') {
    wrishReconcileStaleFlags($pdo, (int)$userId);
    $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
    $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
    $offset = ($page - 1) * $limit;

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM wrish_chat_sessions WHERE user_id = ?");
    $countStmt->execute([$userId]);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT session_id AS id, title, updated_at, is_generating,
               (SELECT COUNT(*) FROM wrish_runs wr WHERE wr.session_id = wrish_chat_sessions.session_id AND wr.user_id = wrish_chat_sessions.user_id AND wr.status = 'running') AS has_active_run
        FROM wrish_chat_sessions
        WHERE user_id = ?
        ORDER BY updated_at DESC LIMIT ? OFFSET ?
    ");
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
    exit;
}

// ── SAVE SETTINGS ────────────────────────────────────────────────────────
if ($action === 'save_settings') {
    $s = $data['settings'] ?? [];
    $sessionId = $data['chat_session_id'] ?? '';
    
    if ($sessionId) {
        $stmt = $pdo->prepare("
            INSERT INTO wrish_session_settings (session_id, user_id, depth, session_topic, offline_mode, auto_advance, friction_intensity, context_extra, overwrite_done, model_override, fallback_model, generator_config_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            depth=VALUES(depth), session_topic=VALUES(session_topic), offline_mode=VALUES(offline_mode),
            auto_advance=VALUES(auto_advance), friction_intensity=VALUES(friction_intensity), context_extra=VALUES(context_extra), overwrite_done=VALUES(overwrite_done), model_override=VALUES(model_override), fallback_model=VALUES(fallback_model), generator_config_id=VALUES(generator_config_id)
        ");
        $stmt->execute([
            $sessionId, $userId,
            $s['depth'] ?? 'standard', $s['sessionTopic'] ?? '',
            !empty($s['offlineMode']) ? 1 : 0, !empty($s['autoAdvance']) ? 1 : 0,
            $s['frictionIntensity'] ?? 'medium', $s['contextExtra'] ?? '',
            !empty($s['overwriteDone']) ? 1 : 0, $s['modelOverride'] ?? '',
            $s['fallbackModel'] ?? '',
            trim((string)($s['generatorConfigId'] ?? '')) ?: null
        ]);
    }
    
    if (empty($data['session_only'])) {
    $stmt = $pdo->prepare("
        INSERT INTO wrish_settings (user_id, depth, session_topic, offline_mode, auto_advance, friction_intensity, context_extra, overwrite_done, model_override, fallback_model, generator_config_id, mute_notifications)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
        depth=VALUES(depth), session_topic=VALUES(session_topic), offline_mode=VALUES(offline_mode),
        auto_advance=VALUES(auto_advance), friction_intensity=VALUES(friction_intensity), context_extra=VALUES(context_extra), overwrite_done=VALUES(overwrite_done), model_override=VALUES(model_override), fallback_model=VALUES(fallback_model), generator_config_id=VALUES(generator_config_id), mute_notifications=VALUES(mute_notifications)
    ");
    $stmt->execute([
        $userId,
        $s['depth'] ?? 'standard', $s['sessionTopic'] ?? '',
        !empty($s['offlineMode']) ? 1 : 0, !empty($s['autoAdvance']) ? 1 : 0,
        $s['frictionIntensity'] ?? 'medium', $s['contextExtra'] ?? '',
        !empty($s['overwriteDone']) ? 1 : 0, $s['modelOverride'] ?? '',
        $s['fallbackModel'] ?? '',
        trim((string)($s['generatorConfigId'] ?? '')) ?: null,
        !empty($s['muteNotifications']) ? 1 : 0
    ]);
    }
    echo json_encode(['success' => true]);
    exit;
}
    
// ── SAVE POOL ────────────────────────────────────────────────────────────
if ($action === 'save_pool') {
    $entry = $data['entry'] ?? [];
    if (empty($entry['label'])) { echo json_encode(['error'=>'Missing label']); exit; }
    
    if (!empty($entry['id'])) {
        $stmt = $pdo->prepare("UPDATE wrish_pools SET pool_type=?, label=?, body=?, weight=?, source=? WHERE id=? AND user_id=?");
        $stmt->execute([
            $entry['pool_type'] ?? 'vocabulary',
            $entry['label'],
            $entry['body'] ?? '',
            $entry['weight'] ?? 3,
            $entry['source'] ?? 'human',
            $entry['id'],
            $userId
        ]);
        $entry['id'] = (int)$entry['id'];
    } else {
        $stmt = $pdo->prepare("INSERT INTO wrish_pools (user_id, pool_type, label, body, weight, source) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $userId,
            $entry['pool_type'] ?? 'vocabulary',
            $entry['label'],
            $entry['body'] ?? '',
            $entry['weight'] ?? 3,
            $entry['source'] ?? 'human'
        ]);
        $entry['id'] = (int)$pdo->lastInsertId();
    }
    echo json_encode(['success' => true, 'entry' => $entry]);
    exit;
}

// ── DELETE POOL ──────────────────────────────────────────────────────────
if ($action === 'delete_pool') {
    $id = $data['id'] ?? null;
    if ($id) {
        $pdo->prepare("DELETE FROM wrish_pools WHERE id=? AND user_id=?")->execute([$id, $userId]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── RENAME CHAT ──────────────────────────────────────────────────────────
if ($action === 'rename_chat') {
    $sessionId = $data['session_id'] ?? '';
    $title = $data['title'] ?? '';
    if ($sessionId && $title) {
        $pdo->prepare("UPDATE wrish_chat_sessions SET title = ? WHERE session_id = ? AND user_id = ?")
            ->execute([$title, $sessionId, $userId]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── EXPORT FULL RESULT ───────────────────────────────────────────────────
if ($action === 'export_full_result') {
    $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
    if (!$sessionId) {
        echo json_encode(['error' => 'Missing chat_session_id']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM wrish_plans WHERE user_id = ? AND session_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId, $sessionId]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    $output = "WRISH SESSION EXPORT\n";
    $output .= "Session ID: " . $sessionId . "\n\n";

    $stepBodies = [];
    if ($plan) {
        $output .= "Plan Title: " . $plan['title'] . "\n";
        if (!empty($plan['premise'])) {
            $output .= "Premise: " . $plan['premise'] . "\n";
        }
        $output .= "\n--- STEPS ---\n\n";

        $stmt = $pdo->prepare("SELECT * FROM wrish_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
        $stmt->execute([$plan['id']]);
        $steps = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($steps as $step) {
            $summaryText = (string)($step['result_summary'] ?? '');
            if (trim($summaryText) !== '') {
                $stepBodies[trim($summaryText)] = true;
            }
            $output .= "========================================\n";
            $output .= "STEP " . $step['step_order'] . ": " . $step['title'] . "\n";
            if (!empty($step['purpose'])) {
                $output .= "PURPOSE: " . $step['purpose'] . "\n";
            }
            $output .= "========================================\n\n";
            $output .= ($summaryText !== '' ? $summaryText : '(No result yet)') . "\n\n";
        }
    } else {
        $output .= "No battle plan found for this session.\n\n";
    }

    $logEntries = [];
    $stmt = $pdo->prepare("SELECT role, display_content, content FROM wrish_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
    $stmt->execute([$userId, $sessionId]);
    while ($msg = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $role = strtoupper((string)$msg['role']);
        $text = (string)($msg['display_content'] ?: $msg['content']);
        if ($role === 'USER' && ($mPos = strrpos($text, "\n\nQUERY:\n")) !== false) {
            $text = substr($text, $mPos + 9);
        }
        // Skip assistant replies already included verbatim under --- STEPS ---
        if ($role === 'ASSISTANT' && isset($stepBodies[trim($text)])) {
            continue;
        }
        $logEntries[] = "[{$role}]:\n{$text}";
    }

    if (!empty($logEntries)) {
        $output .= "\n--- CONVERSATION LOG (User Prompts & Initial Plan) ---\n\n";
        $output .= implode("\n\n", $logEntries) . "\n\n";
    }

    echo json_encode(['success' => true, 'export_text' => $output]);
    exit;
}
    
// ── SAVE PLAN ────────────────────────────────────────────────────────────
if ($action === 'save_plan') {
    $chatSessionId = $data['chat_session_id'] ?? '';
    $plan = $data['plan'] ?? [];
    if (!$chatSessionId || !$plan) {
        echo json_encode(['error' => 'Missing data']); exit;
    }
    
    $planId = $plan['id'] ?? null;
    
    $pdo->beginTransaction();
    try {
        if ($planId) {
            $stmt = $pdo->prepare("UPDATE wrish_plans SET title=?, premise=?, status=? WHERE id=? AND user_id=?");
            $stmt->execute([$plan['title'] ?? '', $plan['premise'] ?? '', $plan['status'] ?? 'active', $planId, $userId]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO wrish_plans (user_id, session_id, title, premise, status) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$userId, $chatSessionId, $plan['title'] ?? '', $plan['premise'] ?? '', $plan['status'] ?? 'active']);
            $planId = $pdo->lastInsertId();
        }
        
        $pdo->prepare("DELETE FROM wrish_plan_steps WHERE plan_id = ?")->execute([$planId]);
        
        if (!empty($plan['steps'])) {
            $sStmt = $pdo->prepare("INSERT INTO wrish_plan_steps (plan_id, user_id, step_order, title, purpose, status, result_summary) VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach ($plan['steps'] as $s) {
                $sStmt->execute([
                    $planId,
                    $userId,
                    $s['step_order'] ?? 0,
                    $s['title'] ?? '',
                    $s['purpose'] ?? '',
                    $s['status'] ?? 'pending',
                    $s['result_summary'] ?? ''
                ]);
            }
        }
        $pdo->commit();
        echo json_encode(['success' => true, 'plan_id' => $planId]);
    } catch(Exception $e) {
        $pdo->rollBack();
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── SAVE CONVERSATION ────────────────────────────────────────────────────
if ($action === 'save_conversation') {
    $chatSessionId = $data['chat_session_id'] ?? 'default';
    $chatSessionTitle = $data['chat_session_title'] ?? 'New Session';
    $conversation = $data['conversation'] ?? [];
    
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO wrish_chat_sessions (session_id, user_id, title, updated_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE title = VALUES(title), updated_at = NOW()
        ");
        $stmt->execute([$chatSessionId, $userId, $chatSessionTitle]);
        
        $pdo->prepare("DELETE FROM wrish_conversation WHERE user_id = ? AND session_id = ?")->execute([$userId, $chatSessionId]);
        
        if (!empty($conversation)) {
            $convStmt = $pdo->prepare("
                INSERT INTO wrish_conversation (user_id, session_id, role, content, display_content, protocol, ts)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($conversation as $msg) {
                $convStmt->execute([
                    $userId,
                    $chatSessionId,
                    $msg['role'] ?? '',
                    $msg['content'] ?? '',
                    $msg['display_content'] ?? null,
                    $msg['protocol'] ?? null,
                    $msg['ts'] ?? time() * 1000
                ]);
            }
        }
        $pdo->commit();
        echo json_encode(['success' => true]);
    } catch(Exception $e) {
        $pdo->rollBack();
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── STOP WAITING / CANCEL GENERATION ────────────────────────────────────
if ($action === 'stop_waiting') {
    $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
    if ($sessionId) {
        $pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);

        $pidFile = PROJECT_ROOT . "/temp/wrish_pid_{$sessionId}.pid";
        if (file_exists($pidFile)) {
            $pid = (int)trim(file_get_contents($pidFile));
            if ($pid > 0) {
                if (function_exists('posix_kill')) {
                    @posix_kill($pid, SIGTERM);
                } else {
                    @exec("kill -15 " . escapeshellarg($pid) . " 2>/dev/null");
                }
            }
            @unlink($pidFile);
        }

        $reqFile = PROJECT_ROOT . "/temp/wrish_req_{$sessionId}.json";
        if (file_exists($reqFile)) {
            @unlink($reqFile);
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── LOAD CHAT ────────────────────────────────────────────────────────────
if ($action === 'load_chat') {
    wrishReconcileStaleFlags($pdo, (int)$userId);
    $sessionId = $_GET['session_id'] ?? '';
    
    $stmt = $pdo->prepare("SELECT * FROM wrish_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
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
    
    $plan = null;
    $stmt = $pdo->prepare("SELECT * FROM wrish_plans WHERE user_id = ? AND session_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId, $sessionId]);
    $planRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($planRow) {
        $stmt = $pdo->prepare("SELECT * FROM wrish_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
        $stmt->execute([$planRow['id']]);
        $steps = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $plan = [
            'id' => $planRow['id'],
            'title' => $planRow['title'],
            'premise' => $planRow['premise'],
            'status' => $planRow['status'],
            'steps' => $steps
        ];
    }

    $stmt = $pdo->prepare("SELECT * FROM wrish_session_settings WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
    $sessSettingsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    $stmt = $pdo->prepare("SELECT * FROM wrish_settings WHERE user_id = ?");
    $stmt->execute([$userId]);
    $globalSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    $settings = [
        'depth' => $sessSettingsRow['depth'] ?? $globalSettings['depth'] ?? 'standard',
        'frictionIntensity' => $sessSettingsRow['friction_intensity'] ?? $globalSettings['friction_intensity'] ?? 'medium',
        'autoAdvance' => (bool)($sessSettingsRow['auto_advance'] ?? $globalSettings['auto_advance'] ?? 0),
        'sessionTopic' => $sessSettingsRow['session_topic'] ?? $globalSettings['session_topic'] ?? '',
        'contextExtra' => $sessSettingsRow['context_extra'] ?? $globalSettings['context_extra'] ?? '',
        'offlineMode' => (bool)($sessSettingsRow['offline_mode'] ?? $globalSettings['offline_mode'] ?? 0),
        'overwriteDone' => (bool)($sessSettingsRow['overwrite_done'] ?? $globalSettings['overwrite_done'] ?? 0),
        'modelOverride' => $sessSettingsRow['model_override'] ?? $globalSettings['model_override'] ?? '',
        'fallbackModel' => $sessSettingsRow['fallback_model'] ?? $globalSettings['fallback_model'] ?? '',
        'generatorConfigId' => !empty($sessSettingsRow['generator_config_id']) ? $sessSettingsRow['generator_config_id'] : (!empty($globalSettings['generator_config_id']) ? $globalSettings['generator_config_id'] : \App\Service\WrishEngine::CREATIVE_CONFIG_ID),
        'globalGeneratorConfigId' => !empty($globalSettings['generator_config_id']) ? $globalSettings['generator_config_id'] : \App\Service\WrishEngine::CREATIVE_CONFIG_ID,
        'muteNotifications' => (bool)($sessSettingsRow['mute_notifications'] ?? $globalSettings['mute_notifications'] ?? 0)
    ];

    $engine = new \App\Service\WrishEngine();
    $activeRun = wrishEnrichActiveRun($pdo, $engine->getActiveRun($userId, $sessionId), $sessionId);
    
    $stmt = $pdo->prepare("SELECT is_generating FROM wrish_chat_sessions WHERE session_id = ? AND user_id = ?");
    $stmt->execute([$sessionId, $userId]);
    $isGenerating = (bool)$stmt->fetchColumn();

    wrishAppendPendingUserMsg($conversation, $sessionId, $isGenerating);

    echo json_encode(['success' => true, 'conversation' => $conversation, 'plan' => $plan, 'active_run' => $activeRun, 'settings' => $settings, 'is_generating' => $isGenerating]);
    exit;
}
   
// ── DELETE CHAT ──────────────────────────────────────────────────────────
if ($action === 'delete_chat') {
    $sessionId = $data['session_id'] ?? '';
    
    // Cleanup plan steps first
    $stmt = $pdo->prepare("SELECT id FROM wrish_plans WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
    $planIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if ($planIds) {
        $in = str_repeat('?,', count($planIds) - 1) . '?';
        $pdo->prepare("DELETE FROM wrish_plan_steps WHERE plan_id IN ($in)")->execute($planIds);
    }
    
    $pdo->prepare("DELETE FROM wrish_plans WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
    $pdo->prepare("DELETE FROM wrish_chat_sessions WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
    $pdo->prepare("DELETE FROM wrish_conversation WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
    $pdo->prepare("DELETE FROM wrish_session_settings WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);

    $pidFile = PROJECT_ROOT . "/temp/wrish_pid_{$sessionId}.pid";
    if (file_exists($pidFile)) {
        $pid = (int)trim(file_get_contents($pidFile));
        if ($pid > 0) {
            if (function_exists('posix_kill')) {
                @posix_kill($pid, SIGTERM);
            } else {
                @exec("kill -15 " . escapeshellarg($pid) . " 2>/dev/null");
            }
        }
        @unlink($pidFile);
    }

    $reqFile = PROJECT_ROOT . "/temp/wrish_req_{$sessionId}.json";
    if (file_exists($reqFile)) {
        @unlink($reqFile);
    }
    
    echo json_encode(['success' => true]);
    exit;
}

// ── REWIND / RETRY LAST TURN (API & EXPORT MODE) ─────────────────────────
if ($action === 'rewind_turn') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        if (!$sessionId) {
            echo json_encode(['error' => 'Missing chat_session_id']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $originalPrompt = $engine->rewindLastTurn($userId, $sessionId);
        
        echo json_encode([
            'success' => true, 
            'original_prompt' => $originalPrompt
        ]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── ROLLBACK TO SPECIFIC STEP (SPLASHU-STYLE) ───────────────────────────
if ($action === 'rollback_to_step') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        $stepOrder = isset($data['step_order']) ? (int)$data['step_order'] : -1;
        if (!$sessionId || $stepOrder < 0) {
            echo json_encode(['error' => 'Missing chat_session_id or invalid step_order']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $originalPrompt = $engine->rollbackToStep($userId, $sessionId, $stepOrder);
        echo json_encode(['success' => true, 'original_prompt' => $originalPrompt]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── DETERMINE NEXT TURN (NEW, v2) ────────────────────────────────────────
// Tells the UI what the next turn's kind is (plan|step|done) without
// making any AI call — used so the UI can render the right controls
// (e.g. which step is up next) before the human decides whether to run
// it live (API Mode) or export it (Export Mode).
if ($action === 'next_turn_info') {
    try {
        $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
        if (!$sessionId) {
            echo json_encode(['error' => 'Missing chat_session_id']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $turn = $engine->determineNextTurn($userId, $sessionId);
        echo json_encode(['success' => true, 'turn' => $turn]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── RUN STEP (v2 — ASYNC API MODE) ─────────────────────────────────────────────
// Submits a background runner request so Wrish operates asynchronously 
// allowing large context/large response generations to not block the browser.
if ($action === 'run_step') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        if (!$sessionId) {
            echo json_encode(['error' => 'Missing chat_session_id']);
            exit;
        }

        $engine = new \App\Service\WrishEngine();
        $userInput = $data['message'] ?? null;
        $settings = $data['settings'] ?? [];
        $runId = isset($data['run_id']) ? (int)$data['run_id'] : null;

        if (!empty($settings)) {
            $setStmt = $pdo->prepare("
                INSERT INTO wrish_session_settings (session_id, user_id, depth, session_topic, offline_mode, auto_advance, friction_intensity, context_extra, overwrite_done, model_override, fallback_model, generator_config_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                depth=VALUES(depth), session_topic=VALUES(session_topic), offline_mode=VALUES(offline_mode),
                auto_advance=VALUES(auto_advance), friction_intensity=VALUES(friction_intensity), context_extra=VALUES(context_extra), overwrite_done=VALUES(overwrite_done), model_override=VALUES(model_override), fallback_model=VALUES(fallback_model), generator_config_id=VALUES(generator_config_id)
            ");
            $setStmt->execute([
                $sessionId, $userId,
                $settings['depth'] ?? 'standard', $settings['sessionTopic'] ?? '',
                !empty($settings['offlineMode']) ? 1 : 0, !empty($settings['autoAdvance']) ? 1 : 0,
                $settings['frictionIntensity'] ?? 'medium', $settings['contextExtra'] ?? '',
                !empty($settings['overwriteDone']) ? 1 : 0, $settings['modelOverride'] ?? '',
                $settings['fallbackModel'] ?? '',
                trim((string)($settings['generatorConfigId'] ?? '')) ?: null
            ]);
        }

        if (empty($settings['offlineMode'])) {
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM wrish_conversation WHERE user_id = ? AND session_id = ?");
            $cntStmt->execute([$userId, $sessionId]);
            $convCountBefore = (int)$cntStmt->fetchColumn();

            // Write request to temp file
            $reqFile = PROJECT_ROOT . "/temp/wrish_req_{$sessionId}.json";
            if (!is_dir(dirname($reqFile))) mkdir(dirname($reqFile), 0777, true);
            file_put_contents($reqFile, json_encode([
                'user_id' => $userId,
                'session_id' => $sessionId,
                'message' => $userInput,
                'settings' => $settings,
                'run_id' => $runId,
                'conv_count_before' => $convCountBefore,
                'ts' => (int)round(microtime(true) * 1000)
            ]));

            // Upsert the session so the UI polling sees the flag accurately 
            // even on a brand new session that wasn't in DB yet.
            $stmt = $pdo->prepare("
                INSERT INTO wrish_chat_sessions (session_id, user_id, title, is_generating, updated_at)
                VALUES (?, ?, ?, 1, NOW())
                ON DUPLICATE KEY UPDATE is_generating = 1, updated_at = NOW()
            ");
            $title = $userInput ? mb_substr($userInput, 0, 40) : 'New Session';
            $stmt->execute([$sessionId, $userId, $title]);

            // TRIGGER ASYNC GENERATION VIA PYAPI
            $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
            $ch = curl_init($pyapiUrl . '/aiprovider/wrish_bg');
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                'session_id' => $sessionId,
                'user_id' => $userId
            ]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $pyResp = curl_exec($ch);
            $pyHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $pyErr = curl_error($ch);
            curl_close($ch);

            if ($pyResp === false || $pyHttpCode < 200 || $pyHttpCode >= 300) {
                $pdo->prepare("UPDATE wrish_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
                    ->execute([$sessionId, $userId]);
                if (file_exists($reqFile)) {
                    @unlink($reqFile);
                }
                echo json_encode(['error' => 'Failed to reach PyAPI background service: ' . ($pyErr ?: "HTTP {$pyHttpCode}")]);
                exit;
            }

            echo json_encode(['success' => true, 'status' => 'processing']);
            exit;
        } else {
            // Fallback just in case, offlineMode should normally hit exportStepPrompt
            $result = $engine->runStep($userId, $sessionId, $userInput, $settings, $runId);
            echo json_encode(['success' => true] + $result);
            exit;
        }
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── EXPORT STEP PROMPT (v2 — EXPORT MODE, step A) ────────────────────────
// Builds the exact prompt text for whichever turn is next. Zero API calls
// — pure string assembly. $message is the existing message input box's
// text, included exactly where it already sits in the flow.
if ($action === 'export_step_prompt') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        if (!$sessionId) {
            echo json_encode(['error' => 'Missing chat_session_id']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $settings = $data['settings'] ?? [];
        $userInput = $data['message'] ?? null;

        $promptText = $engine->exportStepPrompt($userId, $sessionId, $settings, $userInput);

        // Restore prior behavior: export mode's download must include the
        // full existing package (system/AI instructions + plan + steps +
        // conversation log), not just the bare next-step prompt, so the
        // whole thread/context travels with it.
        $fullContext = "";

        // AI INSTRUCTIONS: the system_role + instructions from the active
        // wrish_showrunner_v1 generator config.
        $stmt = $pdo->prepare("
            SELECT system_role, instructions FROM generator_config
            WHERE config_id = ? AND active = 1 AND (user_id = ? OR user_id IS NULL)
            ORDER BY user_id IS NULL ASC LIMIT 1
        ");
        $resolvedCfgId = $engine->resolveCreativeConfigId($userId, $sessionId, $settings);
        $stmt->execute([$resolvedCfgId, $userId]);
        $genCfg = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($genCfg) {
            $fullContext .= "=== AI INSTRUCTIONS (SYSTEM) ===\n\n";
            if (!empty($genCfg['system_role'])) {
                $fullContext .= $genCfg['system_role'] . "\n\n";
            }
            $instr = json_decode($genCfg['instructions'], true);
            if (is_array($instr) && !empty($instr)) {
                $fullContext .= "--- RULES & PROTOCOLS ---\n" . implode("\n\n", $instr) . "\n\n";
            }
            $fullContext .= "=== END AI INSTRUCTIONS ===\n\n";
        }

        $stmt = $pdo->prepare("SELECT * FROM wrish_plans WHERE user_id = ? AND session_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId, $sessionId]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);

        $fullContext .= "WRISH SESSION EXPORT\n";
        $fullContext .= "Session ID: " . $sessionId . "\n\n";

        $stepBodies = [];
        if ($plan) {
            $fullContext .= "Plan Title: " . $plan['title'] . "\n";
            if (!empty($plan['premise'])) {
                $fullContext .= "Premise: " . $plan['premise'] . "\n";
            }
            $fullContext .= "\n--- STEPS ---\n\n";

            $stmt = $pdo->prepare("SELECT * FROM wrish_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
            $stmt->execute([$plan['id']]);
            $steps = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($steps as $step) {
                $summaryText = (string)($step['result_summary'] ?? '');
                if (trim($summaryText) !== '') {
                    $stepBodies[trim($summaryText)] = true;
                }
                $fullContext .= "========================================\n";
                $fullContext .= "STEP " . $step['step_order'] . ": " . $step['title'] . "\n";
                if (!empty($step['purpose'])) {
                    $fullContext .= "PURPOSE: " . $step['purpose'] . "\n";
                }
                $fullContext .= "========================================\n\n";
                $fullContext .= ($summaryText !== '' ? $summaryText : '(No result yet)') . "\n\n";
            }
        } else {
            $fullContext .= "No battle plan found for this session.\n\n";
        }

        $logEntries = [];
        $stmt = $pdo->prepare("SELECT role, display_content, content FROM wrish_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
        $stmt->execute([$userId, $sessionId]);
        while ($msg = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $role = strtoupper((string)$msg['role']);
            $text = (string)($msg['display_content'] ?: $msg['content']);
            if ($role === 'USER' && ($mPos = strrpos($text, "\n\nQUERY:\n")) !== false) {
                $text = substr($text, $mPos + 9);
            }
            if ($role === 'ASSISTANT' && isset($stepBodies[trim($text)])) {
                continue;
            }
            if ($role === 'USER' && !empty($stepBodies) && str_starts_with(trim($text), 'Write this step now:')) {
                continue;
            }
            $logEntries[] = "[{$role}]:\n{$text}";
        }

        if (!empty($logEntries)) {
            $fullContext .= "\n--- CONVERSATION LOG (Initial Plan & Non-Step Turns) ---\n\n";
            $fullContext .= implode("\n\n", $logEntries) . "\n\n";
        }

        $fullContext .= "\n--- NEXT STEP PROMPT (this is the one to run externally) ---\n\n";
        $fullContext .= $promptText;

        echo json_encode(['success' => true, 'prompt_text' => $promptText, 'full_context' => $fullContext]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── INJECT STEP (v2 — EXPORT MODE, step B) ───────────────────────────────
if ($action === 'inject_step') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        $injectedAiText = $data['injected_ai_text'] ?? '';
        if (!$sessionId || !$injectedAiText) {
            echo json_encode(['error' => 'Missing chat_session_id or injected_ai_text']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $settings = $data['settings'] ?? [];
        $runId = isset($data['run_id']) ? (int)$data['run_id'] : null;

        $result = $engine->injectStep($userId, $sessionId, $settings, $injectedAiText, $runId);
        echo json_encode(['success' => true] + $result);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── REPLACE LAST ASSISTANT MESSAGE (v2 — EXPORT MODE ONLY) ───────────────
if ($action === 'replace_last_response') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        $newText = $data['new_text'] ?? '';
        if (!$sessionId || $newText === '') {
            echo json_encode(['error' => 'Missing chat_session_id or new_text']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $ok = $engine->replaceLastAssistantMessage($userId, $sessionId, $newText);
        echo json_encode($ok ? ['success' => true] : ['error' => 'No assistant message found to replace']);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// ── START / GET / PAUSE / RESUME / CANCEL RUN ────────────────────────────
if ($action === 'start_run') {
    try {
        $sessionId = $data['chat_session_id'] ?? '';
        if (!$sessionId) {
            echo json_encode(['error' => 'Missing chat_session_id']);
            exit;
        }
        $engine = new \App\Service\WrishEngine();
        $autoAdvance = !empty($data['auto_advance']);
        $maxSteps = isset($data['max_steps']) ? (int)$data['max_steps'] : null;
        $run = $engine->startRun($userId, $sessionId, $autoAdvance, $maxSteps);
        echo json_encode(['success' => true, 'run' => $run]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'get_run') {
    $runId = (int)($_GET['run_id'] ?? $data['run_id'] ?? 0);
    $engine = new \App\Service\WrishEngine();
    $run = $engine->getRun($userId, $runId);
    echo json_encode($run ? ['success' => true, 'run' => $run] : ['error' => 'Not found']);
    exit;
}

if ($action === 'pause_run') {
    $runId = (int)($data['run_id'] ?? 0);
    $engine = new \App\Service\WrishEngine();
    $engine->pauseRun($userId, $runId);
    echo json_encode(['success' => true, 'run' => $engine->getRun($userId, $runId)]);
    exit;
}

if ($action === 'resume_run') {
    $runId = (int)($data['run_id'] ?? 0);
    $engine = new \App\Service\WrishEngine();
    $engine->resumeRun($userId, $runId);
    echo json_encode(['success' => true, 'run' => $engine->getRun($userId, $runId)]);
    exit;
}

if ($action === 'cancel_run') {
    $runId = (int)($data['run_id'] ?? 0);
    $engine = new \App\Service\WrishEngine();
    $engine->cancelRun($userId, $runId);
    echo json_encode(['success' => true, 'run' => $engine->getRun($userId, $runId)]);
    exit;
}