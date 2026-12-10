<?php
/**
 * chatty_bg_runner.php
 * CLI background worker for long-running Chatty AI generation requests.
 * Supports both classic single-turn chat and multi-step Agent + Tool Calling mode
 * with Tool Profiles & Recipes.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

$sessionId = $argv[1] ?? '';
$userId = (int)($argv[2] ?? 0);

if (!$sessionId || !$userId) {
    die("Missing arguments\n");
}

if (str_starts_with($sessionId, 'kg__')) {
    $argv[1] = substr($sessionId, 4);
    require __DIR__ . '/kg_agent_bg_runner.php';
    exit(0);
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Service/AgentToolService.php';
require_once dirname(__DIR__) . '/src/Service/AgentLoopEngine.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/StudioHelperService.php';

$logFile = PROJECT_ROOT . '/temp/chatty_bg.log';
if (!is_dir(dirname($logFile))) {
    mkdir(dirname($logFile), 0777, true);
}

function bg_log($msg) {
    global $logFile, $sessionId;
    $time = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$time] [Session:$sessionId] $msg\n", FILE_APPEND);
}

function ensure_pdo_alive(\PDO $pdo, $spw): \PDO {
    try {
        $pdo->query("SELECT 1");
        return $pdo;
    } catch (\Exception $e) {
        bg_log("DB connection lost. Attempting to reconnect: " . $e->getMessage());
        $dsn = "mysql:host=" . (getenv('DB_HOST') ?: '127.0.0.1') . ";port=" . (getenv('DB_PORT') ?: '3306') . ";dbname=" . $spw->getDbName() . ";charset=utf8mb4";
        return new \PDO($dsn, getenv('DB_USER'), getenv('DB_PASS'), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION
        ]);
    }
}

bg_log("--- Starting background job for user $userId ---");

set_time_limit(3600);
ini_set('memory_limit', '1024M');

global $spw;
$pdo = $spw->getPDO();

$chTel = false;
if (is_file(dirname(__DIR__) . '/src/Service/PolliTelemetry.php')) {
    require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
    \App\Service\PolliTelemetry::pushContext([
        'user_id' => $userId,
        'module_key' => 'chatty',
        'module_run_id' => $sessionId,
    ]);
    $chTel = true;
}

try {
    bg_log("Fetching settings...");
    $stmt = $pdo->prepare("SELECT * FROM chatty_session_settings WHERE session_id = ? AND user_id = ?");
    $stmt->execute([$sessionId, $userId]);
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmtGlobal = $pdo->prepare("SELECT * FROM chatty_settings WHERE user_id = ?");
    $stmtGlobal->execute([$userId]);
    $globalSettings = $stmtGlobal->fetch(PDO::FETCH_ASSOC) ?: [];

    if (!$settings) {
        $settings = $globalSettings;
    }

    $model = $settings['model'] ?? $globalSettings['model'] ?? 'openai';
    $systemPrompt = $settings['system_prompt'] ?? $globalSettings['system_prompt'] ?? '';
    $agentMode = !empty($settings['agent_mode']);
    $toolProtocol = $settings['tool_protocol'] ?? $globalSettings['tool_protocol'] ?? 'auto';
    $toolProfile = $settings['tool_profile'] ?? $globalSettings['tool_profile'] ?? 'full';
    $toolLoading = $settings['tool_loading'] ?? $globalSettings['tool_loading'] ?? 'manifest';
    $maxSteps = max(1, min(200, (int)($settings['max_steps'] ?? $globalSettings['max_steps'] ?? 15)));
    $maxSeconds = max(10, min(3600, (int)($settings['max_seconds'] ?? $globalSettings['max_seconds'] ?? 300)));
    $audienceLevel = in_array(strtolower((string)($settings['audience_level'] ?? $globalSettings['audience_level'] ?? 'creator')), ['creator', 'admin'], true)
        ? strtolower((string)($settings['audience_level'] ?? $globalSettings['audience_level'] ?? 'creator'))
        : 'creator';
    $fallbackModel = trim((string)($settings['fallback_model'] ?? $globalSettings['fallback_model'] ?? ''));
    $generatorConfigId = trim((string)($settings['generator_config_id'] ?? ''));
    $sessionKind = 'chat';
    try {
        $skSt = $pdo->prepare("SELECT COALESCE(session_kind, 'chat') FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ? LIMIT 1");
        $skSt->execute([$sessionId, $userId]);
        $sessionKind = (string)($skSt->fetchColumn() ?: 'chat');
    } catch (\Throwable $e) {}

    if ($generatorConfigId !== '') {
        \App\Service\StudioHelperService::ensureDefaultGeneratorConfigs($pdo);
        $genRepo = new \App\Service\GeneratorRepository($pdo);
        $genRec = $genRepo->findActiveForUser($generatorConfigId, $userId);
        if ($genRec) {
            $gParts = [];
            if (trim($genRec->systemRole) !== '') $gParts[] = trim($genRec->systemRole);
            if (!empty($genRec->instructions)) {
                $gParts[] = implode("\n", array_map(fn($ins) => '- ' . trim((string)$ins), $genRec->instructions));
            }
            $genSys = implode("\n\n", $gParts);
            $systemPrompt = trim($genSys . ($systemPrompt !== '' ? "\n\n" . $systemPrompt : ''));
            if (trim((string)$model) === '' && trim($genRec->model) !== '') {
                $model = trim($genRec->model);
            }
            bg_log("Loaded generator_config: {$generatorConfigId} (session_kind={$sessionKind})");
        }
    }

    bg_log("Mode: " . ($agentMode ? "AGENT (protocol=$toolProtocol, profile=$toolProfile, audience=$audienceLevel, max_steps=$maxSteps, max_seconds=$maxSeconds)" : "CLASSIC") . " | Model: $model");

    if (!$agentMode) {
        bg_log("Loading conversation history...");
        $stmt = $pdo->prepare("SELECT role, content FROM chatty_conversation WHERE user_id = ? AND session_id = ? AND role IN ('user','assistant') ORDER BY id ASC");
        $stmt->execute([$userId, $sessionId]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $audRule = $audienceLevel === 'admin'
            ? "EXPLANATION STYLE: Technical/Admin mode — be precise and include technical details when helpful."
            : "EXPLANATION STYLE: Creator mode — keep explanations friendly, accessible, and free of unnecessary internal jargon unless asked.";
        $effectiveSys = trim(($systemPrompt ? $systemPrompt . "\n\n" : '') . $audRule);

        $apiMessages = [];
        if ($effectiveSys !== '') {
            $apiMessages[] = ['role' => 'system', 'content' => $effectiveSys];
        }

        $firstUserIdx = -1;
        foreach ($history as $msg) {
            if (trim((string)$msg['content']) === '') continue;
            $apiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
            if ($firstUserIdx === -1 && $msg['role'] === 'user') {
                $firstUserIdx = count($apiMessages) - 1;
            }
        }

        $isClaudeOrNova = (strpos(strtolower($model), 'claude') !== false || strpos(strtolower($model), 'nova') !== false);

        if ($isClaudeOrNova) {
            if (isset($apiMessages[0]) && $apiMessages[0]['role'] === 'system') {
                $apiMessages[0]['content'] = [
                    ['type' => 'text', 'text' => $apiMessages[0]['content'], 'cache_control' => ['type' => 'ephemeral']]
                ];
            }
            if ($firstUserIdx !== -1 && $firstUserIdx !== 0) {
                $apiMessages[$firstUserIdx]['content'] = [
                    ['type' => 'text', 'text' => $apiMessages[$firstUserIdx]['content'], 'cache_control' => ['type' => 'ephemeral']]
                ];
            }
            $historyCount = count($apiMessages);
            $secondToLastIdx = $historyCount - 2;
            if ($secondToLastIdx > $firstUserIdx && $secondToLastIdx > 0) {
                $apiMessages[$secondToLastIdx]['content'] = [
                    ['type' => 'text', 'text' => $apiMessages[$secondToLastIdx]['content'], 'cache_control' => ['type' => 'ephemeral']]
                ];
            }
        }

        bg_log("Sending request to AI Provider (Model: $model)...");
        $aiProvider = $spw->getAIProvider();
        $startTime = microtime(true);
        $aiText = $aiProvider->sendMessage($model, $apiMessages, ['jsonMode' => false]);
        $elapsed = round(microtime(true) - $startTime, 2);
        bg_log("AI Provider responded in {$elapsed}s. Response length: " . strlen($aiText));

        if (trim((string)$aiText) === '') {
            $aiText = "The network connection timed out or the AI returned empty text. Your document was saved to the chat. Please type 'continue' to fetch the response.";
            bg_log("Warning: AI text was empty.");
        }

        $pdo = ensure_pdo_alive($pdo, $spw);
        try {
            bg_log("Saving response to database...");
            $tsMs = (int)round(microtime(true) * 1000);
            $stmt = $pdo->prepare("INSERT INTO chatty_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)");
            $stmt->execute([$userId, $sessionId, $aiText, $tsMs]);
            bg_log("Successfully inserted response into DB. Job done.");
        } catch (\Exception $e) {
            bg_log("FAILED to insert into DB: " . $e->getMessage());
            $emergencyFile = PROJECT_ROOT . "/temp/emergency_chat_{$sessionId}.txt";
            file_put_contents($emergencyFile, $aiText);
            bg_log("Emergency saved response to: $emergencyFile");
        }
    } else {
        $toolService = new \App\Service\AgentToolService();
        $enabledTools = $toolService->listTools($userId, true);
        bg_log("Loaded " . count($enabledTools) . " enabled tool(s).");
        if (in_array($sessionKind, ['studio_style', 'studio_story'], true)) {
            $allowedStudioTools = ['studio_generate_style_previews', 'studio_propose_order_text', 'serve_map_run_gallery'];
            $scopedTools = [];
            foreach ($enabledTools as $et) {
                if (in_array($et['name'] ?? '', $allowedStudioTools, true)) {
                    $et['autoload'] = 'always';
                    $scopedTools[] = $et;
                }
            }
            $enabledTools = $scopedTools;
            $toolLoading = 'all';
            $toolProfile = 'production';
            $maxSteps = min($maxSteps, 10);
            bg_log("Scoped Studio helper tools (" . count($enabledTools) . " active)");
        }

        $planStmt = $pdo->prepare("SELECT plan_json FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
        $planStmt->execute([$sessionId, $userId]);
        $planRaw = $planStmt->fetchColumn();
        $currentPlan = $planRaw ? (json_decode($planRaw, true) ?: null) : null;

        $stmt = $pdo->prepare("SELECT id, role, content, tool_calls_json, tool_call_id, tool_name FROM chatty_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
        $stmt->execute([$userId, $sessionId]);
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
            'fallback_model' => $fallbackModel,
            'system_prompt' => $systemPrompt,
            'messages' => $apiMessages,
            'tools' => $enabledTools,
            'tool_protocol' => $toolProtocol,
            'tool_profile' => $toolProfile,
            'tool_loading' => $toolLoading,
            'audience_level' => $audienceLevel,
            'max_steps' => $maxSteps,
            'max_seconds' => $maxSeconds,
            'plan' => $currentPlan,
            'on_audience_change' => function (string $newLevel) use (&$pdo, $spw, $userId, $sessionId) {
                $pdo = ensure_pdo_alive($pdo, $spw);
                $pdo->prepare("UPDATE chatty_session_settings SET audience_level = ? WHERE session_id = ? AND user_id = ?")
                    ->execute([$newLevel, $sessionId, $userId]);
                $pdo->prepare("UPDATE chatty_settings SET audience_level = ? WHERE user_id = ?")
                    ->execute([$newLevel, $userId]);
                bg_log("Audience level updated by agent to: {$newLevel}");
            },
            'on_assistant_message' => function (string $content, array $toolCalls) use (&$pdo, $spw, $userId, $sessionId) {
                $pdo = ensure_pdo_alive($pdo, $spw);
                $tsMs = (int)round(microtime(true) * 1000);
                $tcJson = !empty($toolCalls) ? json_encode($toolCalls, JSON_UNESCAPED_UNICODE) : null;
                $ins = $pdo->prepare("
                    INSERT INTO chatty_conversation (user_id, session_id, role, content, tool_calls_json, ts)
                    VALUES (?, ?, 'assistant', ?, ?, ?)
                ");
                $ins->execute([$userId, $sessionId, $content, $tcJson, $tsMs]);
                $pdo->prepare("UPDATE chatty_chat_sessions SET updated_at = NOW() WHERE session_id = ? AND user_id = ?")
                    ->execute([$sessionId, $userId]);
            },
            'on_tool_result' => function (string $tcId, string $toolName, string $resultJson) use (&$pdo, $spw, $userId, $sessionId) {
                $pdo = ensure_pdo_alive($pdo, $spw);
                $tsMs = (int)round(microtime(true) * 1000);
                $ins = $pdo->prepare("
                    INSERT INTO chatty_conversation (user_id, session_id, role, content, tool_call_id, tool_name, ts)
                    VALUES (?, ?, 'tool', ?, ?, ?, ?)
                ");
                $ins->execute([$userId, $sessionId, $resultJson, $tcId, $toolName, $tsMs]);
                bg_log("Tool executed: $toolName");
            },
            'on_plan_update' => function (array $plan) use (&$pdo, $spw, $userId, $sessionId) {
                $pdo = ensure_pdo_alive($pdo, $spw);
                $upd = $pdo->prepare("UPDATE chatty_chat_sessions SET plan_json = ?, updated_at = NOW() WHERE session_id = ? AND user_id = ?");
                $upd->execute([json_encode($plan, JSON_UNESCAPED_UNICODE), $sessionId, $userId]);
                bg_log("Plan updated (" . count($plan['steps'] ?? []) . " steps).");
            },
            'should_stop' => function () use (&$pdo, $spw, $userId, $sessionId): bool {
                $pdo = ensure_pdo_alive($pdo, $spw);
                $st = $pdo->prepare("SELECT is_generating FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
                $st->execute([$sessionId, $userId]);
                return !(bool)$st->fetchColumn();
            },
        ]);

        bg_log("AgentLoop finished: status={$loopResult['status']}, protocol={$loopResult['protocol_used']}, profile={$loopResult['tool_profile']}, steps={$loopResult['steps_taken']}, elapsed={$loopResult['elapsed_seconds']}s");
    }

} catch (\Exception $e) {
    $aiText = "Error generating response: " . $e->getMessage();
    bg_log("AI Provider Exception: " . $e->getMessage());
    try {
        $pdo = ensure_pdo_alive($pdo, $spw);
        $tsMs = (int)round(microtime(true) * 1000);
        $stmt = $pdo->prepare("INSERT INTO chatty_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)");
        $stmt->execute([$userId, $sessionId, $aiText, $tsMs]);
    } catch (\Throwable $ex) {}
} finally {
    if (!empty($chTel)) \App\Service\PolliTelemetry::popContext();
    try {
        $pdo = ensure_pdo_alive($pdo, $spw);
        $stmt = $pdo->prepare("UPDATE chatty_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?");
        $stmt->execute([$sessionId, $userId]);
    } catch (\Throwable $ex) {}
}
