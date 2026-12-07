<?php
/**
 * bash/kg_agent_bg_runner.php
 * CLI background worker for long-running AI Knowledge Graph Agent sessions.
 * Drives both classic single-turn chat and multi-step AgentLoopEngine with
 * KG tools pre-loaded, Tool Profiles, Recipes, and live Session Working Set syncing.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require_once dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/AgentToolService.php';
require_once dirname(__DIR__) . '/src/Service/AgentLoopEngine.php';

$sessionId = $argv[1] ?? '';
$userId = (int)($argv[2] ?? 0);

if (!$sessionId || !$userId) {
    die("Missing arguments\n");
}

$kgLogFile = PROJECT_ROOT . '/temp/kg_agent_bg.log';
if (!is_dir(dirname($kgLogFile))) {
    mkdir(dirname($kgLogFile), 0777, true);
}

function kg_bg_log(string $msg): void {
    global $kgLogFile, $sessionId;
    $time = date('Y-m-d H:i:s');
    file_put_contents($kgLogFile, "[$time] [KGSession:$sessionId] $msg\n", FILE_APPEND);
}

function kg_ensure_pdo_alive(\PDO $pdo, $spw): \PDO {
    try {
        $pdo->query("SELECT 1");
        return $pdo;
    } catch (\Exception $e) {
        kg_bg_log("DB connection lost. Attempting reconnect: " . $e->getMessage());
        $dsn = "mysql:host=" . (getenv('DB_HOST') ?: '127.0.0.1') . ";port=" . (getenv('DB_PORT') ?: '3306') . ";dbname=" . $spw->getDbName() . ";charset=utf8mb4";
        return new \PDO($dsn, getenv('DB_USER'), getenv('DB_PASS'), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION
        ]);
    }
}

kg_bg_log("--- Starting KG Agent background job for user $userId ---");

set_time_limit(1800);
ini_set('memory_limit', '1024M');

global $spw;
$pdo = $spw->getPDO();

try {
    $stmt = $pdo->prepare("SELECT * FROM agent_chat_sessions WHERE id = ? AND user_id = ? AND module = 'kg' LIMIT 1");
    $stmt->execute([$sessionId, $userId]);
    $sess = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sess) {
        throw new \Exception("KG Agent session '{$sessionId}' not found for user #{$userId}.");
    }

    $model = $sess['model'] ?: \App\Core\AIProvider::getDefaultModel();
    $lore = trim((string)($sess['lore'] ?? ''));
    $agentMode = array_key_exists('agent_mode', $sess) ? (bool)$sess['agent_mode'] : true;
    $toolProtocol = $sess['tool_protocol'] ?? 'auto';
    $toolProfile = $sess['tool_profile'] ?? 'kg';
    $maxSteps = max(1, min(100, (int)($sess['max_steps'] ?? 15)));
    $maxSeconds = max(10, min(1800, (int)($sess['max_seconds'] ?? 300)));
    $currentPlan = !empty($sess['plan_json']) ? (json_decode($sess['plan_json'], true) ?: null) : null;

    $sysParts = [
        "You are the SAGE Knowledge Graph Agent—an expert lore architect, continuity editor, and narrative graph strategist.",
        "Use the Knowledge Graph tools (kg_list_nodes, kg_get_node, kg_manage_node, kg_manage_edges, kg_traverse_graph, kg_manage_categories, kg_continuity_matrix, kg_narrative_bundle, kg_serve_mini_graph) to inspect, curate, traverse, and edit the Knowledge Graph.",
        "Categories (kg_categories) organize nodes in tree folders for editing convenience, while graph topology and visualization rely on relationships/edges (kg_node_items).",
        "When the user asks to visualize or explore a node visually, call `kg_serve_mini_graph` to render an interactive Mini Graph trigger card in the UI."
    ];

    if ($lore !== '') {
        $sysParts[] = "PROJECT DIRECTIVES & GLOBAL LORE:\n" . $lore;
    }

    $wsStmt = $pdo->prepare("
        SELECT n.id, n.name, n.node_type
        FROM agent_session_items i
        JOIN kg_nodes n ON i.item_id = n.id
        WHERE i.session_id = ?
        ORDER BY i.created_at DESC
        LIMIT 30
    ");
    $wsStmt->execute([$sessionId]);
    $workingSet = $wsStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($workingSet)) {
        $wsLines = array_map(fn($w) => "- #{$w['id']} {$w['name']} ({$w['node_type']})", $workingSet);
        $sysParts[] = "CURRENT SESSION WORKING SET:\n" . implode("\n", $wsLines);
    }

    // Authoritative 3-tier reservation ladder (categories / nodes / node_items per live project)
    $resRows = $pdo->query("SELECT project_name, target_table, start_id, end_id, current_id FROM kg_id_reservations ORDER BY FIELD(target_table,'kg_categories','kg_nodes','kg_node_items'), start_id LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($resRows)) {
        $resLines = array_map(fn($r) => "- {$r['project_name']} [{$r['target_table']}]: {$r['start_id']}-{$r['end_id']} (next free: {$r['current_id']})", $resRows);
        $sysParts[] = "PROJECT ID RESERVATIONS (AUTHORITATIVE — pass explicit IDs inside your active project's reserved range for the target table; never rely on AUTO_INCREMENT):\n" . implode("\n", $resLines);
    }

    $systemPrompt = implode("\n\n", $sysParts);

    kg_bg_log("Mode: " . ($agentMode ? "AGENT (protocol=$toolProtocol, profile=$toolProfile, max_steps=$maxSteps, max_seconds=$maxSeconds)" : "CLASSIC") . " | Model: $model");

    if (!$agentMode) {
        $stmt = $pdo->prepare("SELECT role, content FROM agent_chat_messages WHERE session_id = ? AND role IN ('user','assistant') ORDER BY id ASC");
        $stmt->execute([$sessionId]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $apiMessages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $msg) {
            if (trim((string)$msg['content']) === '') continue;
            $apiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }

        $aiText = $spw->getAIProvider()->sendMessage($model, $apiMessages, ['jsonMode' => false]);
        if (trim((string)$aiText) === '') {
            $aiText = "The AI returned empty text. Please retry or type 'continue'.";
        }

        $pdo = kg_ensure_pdo_alive($pdo, $spw);
        $tsMs = (int)round(microtime(true) * 1000);
        $pdo->prepare("INSERT INTO agent_chat_messages (session_id, role, content, ts) VALUES (?, 'assistant', ?, ?)")
            ->execute([$sessionId, $aiText, $tsMs]);
    } else {
        $toolService = new \App\Service\AgentToolService();
        $enabledTools = $toolService->listTools($userId, true);

        foreach ($enabledTools as &$t) {
            if (($t['category'] ?? '') === 'kg' || str_starts_with((string)($t['name'] ?? ''), 'kg_')) {
                $t['autoload'] = 'always';
            }
        }
        unset($t);

        $stmt = $pdo->prepare("SELECT id, role, content, tool_calls_json, tool_call_id, tool_name FROM agent_chat_messages WHERE session_id = ? ORDER BY id ASC");
        $stmt->execute([$sessionId]);
        $rawHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $apiMessages = [];
        $pendingToolCallMap = [];

        foreach ($rawHistory as $row) {
            $role = $row['role'];
            $content = (string)($row['content'] ?? '');

            if ($role === 'tool') {
                $tcId = (string)($row['tool_call_id'] ?? '');
                $tcName = (string)($row['tool_name'] ?? 'tool');
                if ($tcId !== '' && isset($pendingToolCallMap[$tcId])) {
                    unset($pendingToolCallMap[$tcId]);
                    $apiMessages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $tcId,
                        'name' => $tcName,
                        'content' => $content,
                    ];
                }
                continue;
            }

            if (!empty($pendingToolCallMap)) {
                foreach ($pendingToolCallMap as $orphanId => $orphanName) {
                    $apiMessages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $orphanId,
                        'name' => $orphanName,
                        'content' => '{"ok":false,"error":"Interrupted before tool result was recorded."}',
                    ];
                }
                $pendingToolCallMap = [];
            }

            if ($role === 'assistant') {
                $toolCalls = !empty($row['tool_calls_json']) ? json_decode($row['tool_calls_json'], true) : null;
                if (is_array($toolCalls) && !empty($toolCalls)) {
                    foreach ($toolCalls as $tc) {
                        $tcId = (string)($tc['id'] ?? '');
                        $tcFn = (string)($tc['function']['name'] ?? 'tool');
                        if ($tcId !== '') {
                            $pendingToolCallMap[$tcId] = $tcFn;
                        }
                    }
                    $apiMessages[] = [
                        'role' => 'assistant',
                        'content' => $content !== '' ? $content : null,
                        'tool_calls' => $toolCalls,
                    ];
                } else {
                    $apiMessages[] = [
                        'role' => 'assistant',
                        'content' => $content,
                    ];
                }
            } else {
                $apiMessages[] = [
                    'role' => 'user',
                    'content' => $content,
                ];
            }
        }

        if (!empty($pendingToolCallMap)) {
            foreach ($pendingToolCallMap as $orphanId => $orphanName) {
                $apiMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $orphanId,
                    'name' => $orphanName,
                    'content' => '{"ok":false,"error":"Interrupted before completion."}',
                ];
            }
        }

        $engine = new \App\Service\AgentLoopEngine($spw->getAIProvider(), $toolService);

        $loopResult = $engine->run([
            'user_id' => $userId,
            'model' => $model,
            'system_prompt' => $systemPrompt,
            'messages' => $apiMessages,
            'tools' => $enabledTools,
            'tool_protocol' => $toolProtocol,
            'tool_profile' => $toolProfile,
            'max_steps' => $maxSteps,
            'max_seconds' => $maxSeconds,
            'plan' => $currentPlan,
            'on_assistant_message' => function (string $content, array $toolCalls) use (&$pdo, $spw, $userId, $sessionId) {
                $pdo = kg_ensure_pdo_alive($pdo, $spw);
                $tsMs = (int)round(microtime(true) * 1000);
                $tcJson = !empty($toolCalls) ? json_encode($toolCalls, JSON_UNESCAPED_UNICODE) : null;
                $pdo->prepare("
                    INSERT INTO agent_chat_messages (session_id, role, content, tool_calls_json, ts)
                    VALUES (?, 'assistant', ?, ?, ?)
                ")->execute([$sessionId, $content, $tcJson, $tsMs]);
                $pdo->prepare("UPDATE agent_chat_sessions SET updated_at = NOW() WHERE id = ? AND user_id = ?")
                    ->execute([$sessionId, $userId]);
            },
            'on_tool_result' => function (string $tcId, string $toolName, string $resultJson) use (&$pdo, $spw, $sessionId) {
                $pdo = kg_ensure_pdo_alive($pdo, $spw);
                $tsMs = (int)round(microtime(true) * 1000);
                $pdo->prepare("
                    INSERT INTO agent_chat_messages (session_id, role, content, tool_call_id, tool_name, ts)
                    VALUES (?, 'tool', ?, ?, ?, ?)
                ")->execute([$sessionId, $resultJson, $tcId, $toolName, $tsMs]);

                if (str_starts_with($toolName, 'kg_')) {
                    $decoded = json_decode($resultJson, true);
                    $resPayload = $decoded['result'] ?? $decoded;
                    if (is_array($resPayload) && !empty($resPayload['ok'])) {
                        $op = strtolower((string)($resPayload['operation'] ?? ''));
                        if ($op !== 'archive') {
                            $nodeIdsToPin = [];
                            if (!empty($resPayload['node_id'])) $nodeIdsToPin[] = (int)$resPayload['node_id'];
                            if (!empty($resPayload['node']['id'])) $nodeIdsToPin[] = (int)$resPayload['node']['id'];
                            if (!empty($resPayload['created']) && is_array($resPayload['created'])) {
                                foreach ($resPayload['created'] as $c) {
                                    if (!empty($c['node_id'])) $nodeIdsToPin[] = (int)$c['node_id'];
                                }
                            }
                            if (!empty($nodeIdsToPin)) {
                                $pinStmt = $pdo->prepare("INSERT IGNORE INTO agent_session_items (session_id, item_id) VALUES (?, ?)");
                                foreach (array_unique($nodeIdsToPin) as $pinId) {
                                    if ($pinId > 0) $pinStmt->execute([$sessionId, $pinId]);
                                }
                            }
                        }
                    }
                }
                kg_bg_log("Tool executed: $toolName");
            },
            'on_plan_update' => function (array $plan) use (&$pdo, $spw, $userId, $sessionId) {
                $pdo = kg_ensure_pdo_alive($pdo, $spw);
                $pdo->prepare("UPDATE agent_chat_sessions SET plan_json = ?, updated_at = NOW() WHERE id = ? AND user_id = ?")
                    ->execute([json_encode($plan, JSON_UNESCAPED_UNICODE), $sessionId, $userId]);
                kg_bg_log("Plan updated (" . count($plan['steps'] ?? []) . " steps).");
            },
            'should_stop' => function () use (&$pdo, $spw, $userId, $sessionId): bool {
                $pdo = kg_ensure_pdo_alive($pdo, $spw);
                $st = $pdo->prepare("SELECT is_generating FROM agent_chat_sessions WHERE id = ? AND user_id = ?");
                $st->execute([$sessionId, $userId]);
                return !(bool)$st->fetchColumn();
            },
        ]);

        kg_bg_log("AgentLoop finished: status={$loopResult['status']}, protocol={$loopResult['protocol_used']}, profile={$loopResult['tool_profile']}, steps={$loopResult['steps_taken']}, elapsed={$loopResult['elapsed_seconds']}s");
    }
} catch (\Throwable $e) {
    kg_bg_log("KG Agent Exception: " . $e->getMessage());
    try {
        $pdo = kg_ensure_pdo_alive($pdo, $spw);
        $tsMs = (int)round(microtime(true) * 1000);
        $pdo->prepare("INSERT INTO agent_chat_messages (session_id, role, content, ts) VALUES (?, 'assistant', ?, ?)")
            ->execute([$sessionId, "Error generating response: " . $e->getMessage(), $tsMs]);
    } catch (\Throwable $ex) {}
} finally {
    try {
        $pdo = kg_ensure_pdo_alive($pdo, $spw);
        $pdo->prepare("UPDATE agent_chat_sessions SET is_generating = 0 WHERE id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);
    } catch (\Throwable $ex) {}
}
