<?php
// src/Service/AgentLoopEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// Reusable Multi-Step ReAct Agent Loop Engine.
// Supports dynamic on-demand tool loading, Recipes (with auto-loaded
// required_tools + forbidden_tools), Tool Profiles / Sandboxing ('full',
// 'production', 'kg', 'readonly'), dynamic plan updates, context compaction,
// and automatic Native vs Prompt-based tool calling.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use App\Core\AIProvider;

class AgentLoopEngine
{
    private AIProvider $aiProvider;
    private AgentToolService $toolService;

    public const TOOL_PROFILES = ['full', 'production', 'kg', 'readonly'];

    private const PROFILE_BLOCKED_TOOLS = [
        'full' => [],
        'production' => ['run_shell', 'query_db'],
        'kg' => ['run_shell', 'write_file', 'query_db'],
    ];

    public function __construct(?AIProvider $aiProvider = null, ?AgentToolService $toolService = null)
    {
        global $spw;
        $this->aiProvider = $aiProvider ?? $spw->getAIProvider();
        $this->toolService = $toolService ?? new AgentToolService();
    }

    /**
     * Run the autonomous multi-step tool-calling loop.
     *
     * Additional supported $params:
     *   - tool_profile (string, default 'full') — 'full' | 'production' | 'kg' | 'readonly'
     *   - blocked_tools (array, optional) — extra tool names to block
     */
    public function run(array $params): array
    {
        $userId = (int)($params['user_id'] ?? 0);
        $model = (string)($params['model'] ?? AIProvider::DEFAULT_MODEL);
        $fallbackModel = trim((string)($params['fallback_model'] ?? ''));
        $baseSystemPrompt = trim((string)($params['system_prompt'] ?? ''));
        $messages = $params['messages'] ?? [];
        $toolRows = $params['tools'] ?? [];
        $requestedProtocol = (string)($params['tool_protocol'] ?? 'auto');
        $toolLoading = strtolower(trim((string)($params['tool_loading'] ?? 'manifest')));
        if (!in_array($toolLoading, ['manifest', 'all'], true)) $toolLoading = 'manifest';
        $toolProfile = strtolower(trim((string)($params['tool_profile'] ?? 'full')));
        if (!in_array($toolProfile, self::TOOL_PROFILES, true)) {
            $toolProfile = 'full';
        }
        $maxSteps = max(1, min(200, (int)($params['max_steps'] ?? 15)));
        $maxSeconds = max(10, min(3600, (int)($params['max_seconds'] ?? 300)));
        $nudgeConcludeAt = (int)($params['nudge_conclude_at'] ?? 0);
        $currentPlan = $params['plan'] ?? null;
        $audienceLevel = strtolower(trim((string)($params['audience_level'] ?? 'creator')));
        if (!in_array($audienceLevel, ['creator', 'admin'], true)) $audienceLevel = 'creator';

        $onAssistant = $params['on_assistant_message'] ?? null;
        $onToolResult = $params['on_tool_result'] ?? null;
        $onPlanUpdate = $params['on_plan_update'] ?? null;
        $onAudienceChange = $params['on_audience_change'] ?? null;
        $onTurnMetrics = $params['on_turn_metrics'] ?? null;
        $shouldStop = $params['should_stop'] ?? null;

        // Expose active user ID and audience level to php_service tools
        $prevActiveUserId = $GLOBALS['spw_active_user_id'] ?? null;
        $prevAudienceLevel = $GLOBALS['spw_active_audience_level'] ?? null;
        $GLOBALS['spw_active_user_id'] = $userId;
        $GLOBALS['spw_active_audience_level'] = $audienceLevel;

        try {
            $blockedToolSet = [];
            foreach (self::PROFILE_BLOCKED_TOOLS[$toolProfile] ?? [] as $bt) {
                $blockedToolSet[$bt] = true;
            }
            if (!empty($params['blocked_tools']) && is_array($params['blocked_tools'])) {
                foreach ($params['blocked_tools'] as $bt) {
                    $blockedToolSet[(string)$bt] = true;
                }
            }

            // Partition tools into initially-active ('always') vs 'on_demand', respecting Tool Profile & Loading Mode
            $allToolsByName = [];
            $activeToolNames = [];
            $hasPlanTool = false;
            $hasRecipeTool = false;

            foreach ($toolRows as $tr) {
                if (empty($tr['is_enabled'])) continue;
                $tName = (string)($tr['name'] ?? '');
                if ($tName === '') continue;
                if (!$this->isToolAllowedInProfile($tName, $tr, $toolProfile, $blockedToolSet)) {
                    continue;
                }

                $allToolsByName[$tName] = $tr;
                if ($tName === 'manage_plan') $hasPlanTool = true;
                if ($tName === 'load_recipe' || $tName === 'search_recipes') $hasRecipeTool = true;

                $forceAlways = ($toolLoading === 'all')
                    || ($toolProfile === 'kg' && (($tr['category'] ?? '') === 'kg' || str_starts_with($tName, 'kg_')));
                $forceOnDemand = ($toolLoading === 'manifest') && in_array($tName, ['run_shell', 'query_db'], true);

                if ($forceAlways || (!$forceOnDemand && ($tr['autoload'] ?? 'always') !== 'on_demand')) {
                    $activeToolNames[$tName] = true;
                }
            }

            // Preserve any on_demand tools & loaded recipes already used earlier in this conversation
            $pinnedRecipes = [];
            $applyRecipeMeta = function (array $payload) use (&$pinnedRecipes, &$blockedToolSet, &$activeToolNames, &$allToolsByName): void {
                $r = is_array($payload['result'] ?? null) ? $payload['result'] : $payload;
                if (!empty($r['slug']) && !empty($r['instructions_md'])) {
                    $pinnedRecipes[(string)$r['slug']] = [
                        'title' => (string)($r['title'] ?? $r['slug']),
                        'instructions_md' => (string)$r['instructions_md'],
                    ];
                }
                $forbid = $payload['apply_forbidden_tools'] ?? ($r['apply_forbidden_tools'] ?? null);
                if (is_array($forbid)) {
                    foreach ($forbid as $fb) {
                        $fb = (string)$fb;
                        if ($fb !== '') {
                            $blockedToolSet[$fb] = true;
                            unset($activeToolNames[$fb], $allToolsByName[$fb]);
                        }
                    }
                }
                $loads = $payload['load_tool_names'] ?? ($r['load_tool_names'] ?? null);
                if (is_array($loads)) {
                    foreach ($loads as $ln) {
                        $ln = (string)$ln;
                        if (isset($allToolsByName[$ln]) && !isset($blockedToolSet[$ln])) {
                            $activeToolNames[$ln] = true;
                        }
                    }
                }
            };

            foreach ($messages as $m) {
                if (($m['role'] ?? '') === 'tool' && !empty($m['name']) && isset($allToolsByName[$m['name']])) {
                    $activeToolNames[$m['name']] = true;
                }
                if (($m['role'] ?? '') === 'tool' && ($m['name'] ?? '') === 'load_recipe' && is_string($m['content'] ?? null)) {
                    $dec = json_decode($m['content'], true);
                    if (is_array($dec)) $applyRecipeMeta($dec);
                }
                if (is_string($m['content'] ?? null) && str_contains($m['content'], '<tool_result name="load_recipe">')) {
                    if (preg_match_all('/<tool_result name="load_recipe">\s*(\{[\s\S]*?\})\s*<\/tool_result>/i', $m['content'], $rm)) {
                        foreach ($rm[1] as $rawJson) {
                            $dec = json_decode($rawJson, true);
                            if (is_array($dec)) $applyRecipeMeta($dec);
                        }
                    }
                }
                if (!empty($m['tool_calls']) && is_array($m['tool_calls'])) {
                    foreach ($m['tool_calls'] as $tc) {
                        $fnName = $tc['function']['name'] ?? '';
                        if ($fnName !== '' && isset($allToolsByName[$fnName])) {
                            $activeToolNames[$fnName] = true;
                        }
                    }
                }
            }

            // Build compact manifest (name + short summary) for remaining on-demand tools
            $onDemandManifest = [];
            foreach ($allToolsByName as $tName => $tr) {
                if (!empty($activeToolNames[$tName])) continue;
                $cat = (string)($tr['category'] ?? 'general');
                $rawDesc = preg_replace('/\s+/', ' ', trim((string)($tr['description'] ?? '')));
                $shortDesc = mb_strlen($rawDesc, 'UTF-8') > 110
                    ? (mb_substr($rawDesc, 0, 107, 'UTF-8') . '...')
                    : $rawDesc;
                $onDemandManifest[$cat][] = ['name' => $tName, 'desc' => $shortDesc];
            }

            $recipeIndex = $hasRecipeTool ? $this->fetchCompactRecipeIndex($userId) : [];

            $activeOpenAiTools = $this->buildActiveOpenAiTools($allToolsByName, $activeToolNames);
            $allOpenAiTools = $this->toolService->toOpenAITools(array_values($allToolsByName));
            $effectiveProtocol = $this->resolveProtocol($requestedProtocol, $model, $allOpenAiTools);

            $buildSysPromptFn = function () use (
                $baseSystemPrompt, $hasPlanTool, &$currentPlan, $maxSteps, $maxSeconds,
                $effectiveProtocol, &$allToolsByName, &$activeToolNames, &$onDemandManifest,
                $toolProfile, &$blockedToolSet, $recipeIndex, &$pinnedRecipes, &$audienceLevel
            ): string {
                $activeOpenAi = $this->buildActiveOpenAiTools($allToolsByName, $activeToolNames);
                $activeDomainNames = [];
                foreach (array_keys($activeToolNames) as $an) {
                    if (isset($allToolsByName[$an]) && ($allToolsByName[$an]['category'] ?? 'core') !== 'core') {
                        $activeDomainNames[] = $an;
                    }
                }
                return $this->buildAgentSystemPrompt(
                    $baseSystemPrompt,
                    $hasPlanTool,
                    $currentPlan,
                    $maxSteps,
                    $maxSeconds,
                    $effectiveProtocol === 'prompt' ? $activeOpenAi : [],
                    $onDemandManifest,
                    $toolProfile,
                    array_keys($blockedToolSet),
                    $recipeIndex,
                    $pinnedRecipes,
                    $activeDomainNames,
                    $audienceLevel
                );
            };
            $systemPrompt = $buildSysPromptFn();
            $lastSystemPromptSig = md5($systemPrompt);

            // Normalize message history for the selected protocol
            $workingMessages = [];
            if ($systemPrompt !== '') {
                $workingMessages[] = ['role' => 'system', 'content' => $systemPrompt];
            }
            foreach ($messages as $m) {
                $role = $m['role'] ?? 'user';
                if ($role === 'system') continue;

                if ($effectiveProtocol === 'prompt') {
                    if ($role === 'tool') {
                        $tName = $m['name'] ?? 'tool';
                        $tContent = is_string($m['content'] ?? '') ? $m['content'] : json_encode($m['content'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                        $workingMessages[] = [
                            'role' => 'user',
                            'content' => "<tool_result name=\"{$tName}\">\n{$tContent}\n</tool_result>",
                        ];
                        continue;
                    }
                    if ($role === 'assistant' && !empty($m['tool_calls'])) {
                        $text = trim((string)($m['content'] ?? ''));
                        $tcBlocks = [];
                        foreach ($m['tool_calls'] as $tc) {
                            $fnName = $tc['function']['name'] ?? 'tool';
                            $args = json_decode((string)($tc['function']['arguments'] ?? '{}'), true);
                            if (!is_array($args)) $args = new \stdClass();
                            $tcBlocks[] = "<tool_call>\n" . json_encode(['name' => $fnName, 'arguments' => $args], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n</tool_call>";
                        }
                        $combined = trim(($text !== '' ? $text . "\n\n" : '') . implode("\n", $tcBlocks));
                        $workingMessages[] = ['role' => 'assistant', 'content' => $combined];
                        continue;
                    }
                }

                $workingMessages[] = $m;
            }

            $startTime = microtime(true);
            $stepsTaken = 0;
            $consecutiveErrors = 0;
            $activeModel = $model;
            $usingFallback = false;
            $sageMoreChunks = [];
            $finalMessage = '';
            $status = 'completed';
            $totalReqBytes = 0;
            $peakReqBytes = 0;

            while (true) {
                if ($shouldStop && $shouldStop()) {
                    $status = 'stopped';
                    break;
                }

                $elapsed = microtime(true) - $startTime;
                if ($stepsTaken >= $maxSteps || $elapsed >= $maxSeconds) {
                    $status = 'limit_reached';
                    $reason = $stepsTaken >= $maxSteps
                        ? "step limit ({$maxSteps} steps)"
                        : "time limit (" . round($elapsed) . "s / {$maxSeconds}s)";
                    if (!empty($sageMoreChunks)) {
                        $partialMerged = implode("\n\n", array_filter($sageMoreChunks, fn($c) => $c !== ''));
                        // Defense in depth: never let a chunk sentinel reach the
                        // onAssistant callback (which persists to Superfish /
                        // Agentish event tables).
                        $partialMerged = trim((string)preg_replace('/[\*_`~]*\[\[(?:SAGE_MORE|SAGE_DONE|WRISH_MORE|SPLASH_MORE)\]\][\*_`~]*/i', '', $partialMerged));
                        if ($partialMerged !== '' && $onAssistant) {
                            $onAssistant($partialMerged, []);
                        }
                    }
                    $finalMessage = "Paused: reached the configured {$reason}. Reply \"continue\" to resume from the current state.";
                    if ($onAssistant) {
                        $onAssistant($finalMessage, []);
                    }
                    break;
                }

                $stepsTaken++;
                if ($nudgeConcludeAt > 0 && $stepsTaken === $nudgeConcludeAt) {
                    $workingMessages[] = [
                        'role' => 'user',
                        'content' => "[STEP BUDGET NOTE: Step {$stepsTaken}/{$maxSteps} reached. Stop broad exploration now and conclude with your commit/escalate exit tool and final VERDICT.]",
                    ];
                }

                $newSys = $buildSysPromptFn();
                $newSysSig = md5($newSys);
                if ($newSysSig !== $lastSystemPromptSig && isset($workingMessages[0]) && ($workingMessages[0]['role'] ?? '') === 'system') {
                    $workingMessages[0]['content'] = $newSys;
                    $lastSystemPromptSig = $newSysSig;
                }
                $activeOpenAiTools = $this->buildActiveOpenAiTools($allToolsByName, $activeToolNames);
                $payloadMessages = $this->compactMessages($workingMessages);
                $payloadMessages = $this->applyCacheControl($activeModel, $payloadMessages);

                $turnProtocol = $effectiveProtocol;
                if ($usingFallback && $requestedProtocol === 'auto' && !empty($allOpenAiTools)) {
                    $turnProtocol = $this->detectModelSupportsNativeTools($activeModel) ? 'native' : 'prompt';
                }
                $apiTools = ($turnProtocol === 'native') ? $activeOpenAiTools : [];
                $apiOptions = ($turnProtocol === 'native' && !empty($apiTools)) ? ['tool_choice' => 'auto'] : [];
                $apiOptions['timeout'] = 310;

                $turnReqPayload = ['model' => $activeModel, 'messages' => $payloadMessages];
                if (!empty($apiTools)) $turnReqPayload['tools'] = array_values($apiTools);
                $turnReqJson = json_encode($turnReqPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                $turnReqBytes = is_string($turnReqJson) ? strlen($turnReqJson) : 0;
                $totalReqBytes += $turnReqBytes;
                $peakReqBytes = max($peakReqBytes, $turnReqBytes);

                $alTel = false;
                if (class_exists('\App\Service\PolliTelemetry', false)) {
                    \App\Service\PolliTelemetry::pushContext(['sub_ref' => "turn:{$stepsTaken}"]);
                    $alTel = true;
                }
                try {
                    $resp = $this->aiProvider->sendMessageWithTools($activeModel, $payloadMessages, $apiTools, $apiOptions);
                    $consecutiveErrors = 0;
                    if ($alTel) { \App\Service\PolliTelemetry::popContext(); $alTel = false; }
                    if ($onTurnMetrics) {
                        $respLen = strlen((string)($resp['content'] ?? ''));
                        if (!empty($resp['tool_calls'])) {
                            $respLen += strlen((string)json_encode($resp['tool_calls'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                        }
                        $onTurnMetrics([
                            'model' => $activeModel,
                            'req_bytes' => $turnReqBytes,
                            'resp_bytes' => $respLen,
                            'step' => $stepsTaken,
                            'tool_count' => count($apiTools),
                        ]);
                    }
                } catch (\Throwable $e) {
                    if ($alTel) { \App\Service\PolliTelemetry::popContext(); $alTel = false; }
                    $consecutiveErrors++;
                    $stepsTaken = max(0, $stepsTaken - 1);
                    $errMsg = $e->getMessage();
                    if ($consecutiveErrors >= 3) {
                        if (!$usingFallback && $fallbackModel !== '' && $fallbackModel !== $activeModel) {
                            $activeModel = $fallbackModel;
                            $usingFallback = true;
                            $consecutiveErrors = 0;
                            sleep(2);
                            continue;
                        }
                        $status = 'error';
                        $finalMessage = "Stopped after {$consecutiveErrors} consecutive AI errors ({$activeModel}): " . $errMsg;
                        if ($onAssistant) {
                            $onAssistant($finalMessage, []);
                        }
                        break;
                    }
                    sleep($consecutiveErrors * 4);
                    continue;
                }

                $content = trim((string)($resp['content'] ?? ''));
                $toolCalls = $resp['tool_calls'] ?? [];

                if (empty($toolCalls) && !empty($allOpenAiTools) && $content !== '') {
                    $parsed = $this->extractPromptToolCalls($content);
                    if (!empty($parsed['tool_calls'])) {
                        $toolCalls = $parsed['tool_calls'];
                        $content = $parsed['clean_content'];
                    }
                }

                if (empty($toolCalls)) {
                    if (!$usingFallback && $fallbackModel !== '' && $fallbackModel !== $activeModel && $this->isSafetyRefusalMessage($content)) {
                        $activeModel = $fallbackModel;
                        $usingFallback = true;
                        $consecutiveErrors = 0;
                        $stepsTaken = max(0, $stepsTaken - 1);
                        continue;
                    }
                    // Detection tolerates markdown decoration (* _ ` ~) wrapped
                    // around the sentinel — e.g. **[[SAGE_MORE]]** — which the
                    // previous end-anchored \s*$ pattern missed, silently
                    // terminating the chunk loop after chunk 1.
                    $hasSageMore = (bool)preg_match('/\[\[(?:SAGE_MORE|WRISH_MORE|SPLASH_MORE)\]\][\s\*_`~]*$/i', $content);
                    // Strip also tolerates leading/trailing markdown decoration
                    // so no sentinel variant can survive into the chunk list.
                    $cleanChunk = trim((string)preg_replace('/[\*_`~]*\[\[(?:SAGE_MORE|SAGE_DONE|WRISH_MORE|SPLASH_MORE)\]\][\*_`~]*\s*$/i', '', $content));

                    if ($hasSageMore && count($sageMoreChunks) < 5) {
                        if ($cleanChunk !== '') {
                            $sageMoreChunks[] = $cleanChunk;
                        }
                        $workingMessages[] = ['role' => 'assistant', 'content' => $cleanChunk];
                        $workingMessages[] = [
                            'role' => 'user',
                            'content' => 'Continue seamlessly from the exact point where you left off. Do not repeat headings or text already written. End with [[SAGE_MORE]] on its own line only if another chunk is needed; otherwise finish cleanly.',
                        ];
                        continue;
                    }

                    if (!empty($sageMoreChunks)) {
                        if ($cleanChunk !== '') {
                            $sageMoreChunks[] = $cleanChunk;
                        }
                        $finalMessage = implode("\n\n", $sageMoreChunks);
                        $sageMoreChunks = [];
                    } else {
                        $finalMessage = $cleanChunk !== '' ? $cleanChunk : '(Task completed.)';
                    }
                    // Defense in depth: the onAssistant callback is what
                    // Superfish and Agentish use to persist into their event
                    // tables. Scrub the final message unconditionally here so
                    // no sentinel variant can ever reach the database.
                    $finalMessage = trim((string)preg_replace('/[\*_`~]*\[\[(?:SAGE_MORE|SAGE_DONE|WRISH_MORE|SPLASH_MORE)\]\][\*_`~]*/i', '', $finalMessage));
                    if ($onAssistant) {
                        $onAssistant($finalMessage, []);
                    }
                    $status = 'completed';
                    break;
                }

                $sageMoreChunks = [];

                if ($effectiveProtocol === 'prompt') {
                    $tcBlocks = [];
                    foreach ($toolCalls as $tc) {
                        $fnName = $tc['function']['name'] ?? 'tool';
                        $args = json_decode((string)($tc['function']['arguments'] ?? '{}'), true);
                        if (!is_array($args)) $args = new \stdClass();
                        $tcBlocks[] = "<tool_call>\n" . json_encode(['name' => $fnName, 'arguments' => $args], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n</tool_call>";
                    }
                    $workingMessages[] = [
                        'role' => 'assistant',
                        'content' => trim(($content !== '' ? $content . "\n\n" : '') . implode("\n", $tcBlocks)),
                    ];
                } else {
                    $workingMessages[] = [
                        'role' => 'assistant',
                        'content' => $content !== '' ? $content : null,
                        'tool_calls' => $toolCalls,
                    ];
                }

                if ($onAssistant) {
                    $onAssistant($content, $toolCalls);
                }

                $awaitingHumanQuestion = null;
                $promptToolResultBlocks = [];

                foreach ($toolCalls as $tc) {
                    if ($shouldStop && $shouldStop()) {
                        $status = 'stopped';
                        break 2;
                    }

                    $tcId = (string)($tc['id'] ?? ('call_' . uniqid()));
                    $fn = $tc['function'] ?? [];
                    $toolName = (string)($fn['name'] ?? '');
                    $argsJson = (string)($fn['arguments'] ?? '{}');
                    $decodedArgs = json_decode($argsJson, true);
                    if (!is_array($decodedArgs)) {
                        $decodedArgs = [];
                    }

                    // Enforce tool profile / recipe sandboxing
                    if (isset($blockedToolSet[$toolName]) || !isset($allToolsByName[$toolName])) {
                        $execResult = [
                            'ok' => false,
                            'error' => "Tool '{$toolName}' is not permitted under the active tool profile ('{$toolProfile}') or recipe sandbox. Use domain tools instead.",
                        ];
                    } else {
                        $activeToolNames[$toolName] = true;
                        $execResult = $this->toolService->executeTool($userId, $toolName, $decodedArgs, [
                            'default_plan_title' => 'Agent Plan',
                            'tool_profile' => $toolProfile,
                        ]);
                    }

                    // Normalize nested php_service result hints (load_recipe / load_tools)
                    $nested = is_array($execResult['result'] ?? null) ? $execResult['result'] : [];
                    if ($toolName === 'load_recipe' && !empty($nested['slug']) && !empty($nested['instructions_md'])) {
                        $pinnedRecipes[(string)$nested['slug']] = [
                            'title' => (string)($nested['title'] ?? $nested['slug']),
                            'instructions_md' => (string)$nested['instructions_md'],
                        ];
                    }
                    $loadNames = $execResult['load_tool_names'] ?? ($nested['load_tool_names'] ?? null);
                    $forbidNames = $execResult['apply_forbidden_tools'] ?? ($nested['apply_forbidden_tools'] ?? null);

                    // Apply dynamic recipe forbidden_tools sandboxing
                    if (is_array($forbidNames) && !empty($forbidNames)) {
                        foreach ($forbidNames as $fnForbid) {
                            $fnForbid = (string)$fnForbid;
                            if ($fnForbid !== '') {
                                $blockedToolSet[$fnForbid] = true;
                                unset($activeToolNames[$fnForbid], $allToolsByName[$fnForbid]);
                            }
                        }
                        if (isset($execResult['result']['apply_forbidden_tools'])) unset($execResult['result']['apply_forbidden_tools']);
                        unset($execResult['apply_forbidden_tools']);
                    }

                    // Handle live dynamic tool loading (load_tools or load_recipe)
                    if (is_array($loadNames) && !empty($loadNames)) {
                        $loadedSchemas = [];
                        foreach ($loadNames as $ln) {
                            $ln = (string)$ln;
                            if (isset($allToolsByName[$ln]) && !isset($blockedToolSet[$ln])) {
                                $activeToolNames[$ln] = true;
                                if ($effectiveProtocol === 'prompt') {
                                    $rowSchema = $this->toolService->toOpenAITools([$allToolsByName[$ln]]);
                                    if (!empty($rowSchema[0]['function'])) {
                                        $loadedSchemas[] = $rowSchema[0]['function'];
                                    }
                                }
                            }
                        }
                        unset($execResult['load_tool_names']);
                        if (isset($execResult['result']['load_tool_names'])) unset($execResult['result']['load_tool_names']);
                        if (!empty($loadedSchemas)) {
                            $execResult['loaded_schemas'] = $loadedSchemas;
                        }
                    }

                    if (!empty($execResult['plan_update']) && is_array($execResult['plan_update'])) {
                        $currentPlan = $execResult['plan_update'];
                        if ($onPlanUpdate) {
                            $onPlanUpdate($currentPlan);
                        }
                        unset($execResult['plan_update']);
                    }

                    $audUpd = $execResult['audience_level_update'] ?? ($nested['audience_level_update'] ?? null);
                    if (is_string($audUpd) && in_array($audUpd, ['creator', 'admin'], true)) {
                        $audienceLevel = $audUpd;
                        $GLOBALS['spw_active_audience_level'] = $audienceLevel;
                        if ($onAudienceChange) {
                            $onAudienceChange($audienceLevel);
                        }
                        unset($execResult['audience_level_update']);
                        if (isset($execResult['result']['audience_level_update'])) {
                            unset($execResult['result']['audience_level_update']);
                        }
                    }

                    if (!empty($execResult['awaiting_human']) && !empty($execResult['question'])) {
                        $awaitingHumanQuestion = (string)$execResult['question'];
                    }

                    $resultJson = json_encode($execResult, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                    if ($resultJson === false) {
                        $resultJson = '{"ok":false,"error":"Tool result could not be JSON-encoded."}';
                    }

                    if ($effectiveProtocol === 'prompt') {
                        $promptToolResultBlocks[] = "<tool_result name=\"{$toolName}\">\n{$resultJson}\n</tool_result>";
                    } else {
                        $workingMessages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $tcId,
                            'name' => $toolName,
                            'content' => $resultJson,
                        ];
                    }

                    if ($onToolResult) {
                        $onToolResult($tcId, $toolName, $resultJson);
                    }
                }

                if ($effectiveProtocol === 'prompt' && !empty($promptToolResultBlocks)) {
                    $workingMessages[] = [
                        'role' => 'user',
                        'content' => implode("\n\n", $promptToolResultBlocks) . "\n\nContinue based on the tool result(s) above.",
                    ];
                }

                if ($awaitingHumanQuestion !== null) {
                    $status = 'waiting_human';
                    $finalMessage = $awaitingHumanQuestion;
                    if ($onAssistant) {
                        $onAssistant($finalMessage, []);
                    }
                    break;
                }
            }

            return [
                'status' => $status,
                'final_message' => $finalMessage,
                'steps_taken' => $stepsTaken,
                'elapsed_seconds' => round(microtime(true) - $startTime, 2),
                'protocol_used' => $effectiveProtocol,
                'tool_profile' => $toolProfile,
                'req_total_bytes' => $totalReqBytes,
                'req_peak_bytes' => $peakReqBytes,
                'plan' => $currentPlan,
            ];
        } finally {
            $GLOBALS['spw_active_user_id'] = $prevActiveUserId;
            $GLOBALS['spw_active_audience_level'] = $prevAudienceLevel;
        }
    }

    private function isSafetyRefusalMessage(string $text): bool
    {
        $t = strtolower(trim($text));
        if ($t === '' || mb_strlen($t, 'UTF-8') > 700) return false;
        foreach (['i cannot', "i can't", 'i am unable', 'i apologize', "i'm sorry", 'cannot fulfill', 'violates safety', 'against my safety', 'content policy', 'data_inspection_failed', 'inappropriate content'] as $bad) {
            if (str_contains($t, $bad)) return true;
        }
        return false;
    }

    private function isToolAllowedInProfile(string $name, array $toolRow, string $profile, array $blockedSet): bool
    {
        if (isset($blockedSet[$name])) {
            return false;
        }
        if ($profile !== 'readonly') {
            return true;
        }
        // Readonly profile permits discovery, reading, listing, querying, and delivery cards
        if (in_array($name, ['search_tools', 'load_tools', 'search_recipes', 'load_recipe', 'recipe_get_generator_passes', 'manage_plan', 'ask_human', 'list_files', 'read_file', 'query_db_readonly', 'serve_file_download', 'kg_serve_mini_graph'], true)) {
            return true;
        }
        return (bool)preg_match('/_(list_|get_|fetch_|search_|export_|continuity_matrix|traverse_graph|get_status)/', $name)
            || str_contains($name, '_list_')
            || str_contains($name, '_get_')
            || str_contains($name, '_search_')
            || str_contains($name, '_fetch_');
    }

    private function fetchCompactRecipeIndex(int $userId): array
    {
        try {
            $re = new RecipeEngine();
            $res = $re->searchRecipes(null, null, $userId);
            return $res['recipes'] ?? [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function buildActiveOpenAiTools(array $allToolsByName, array $activeToolNames): array
    {
        $subset = [];
        foreach ($allToolsByName as $name => $tr) {
            if (!empty($activeToolNames[$name])) {
                $subset[] = $tr;
            }
        }
        return $this->toolService->toOpenAITools($subset);
    }

    private function resolveProtocol(string $requested, string $model, array $openAiTools): string
    {
        if (empty($openAiTools)) {
            return 'native';
        }
        if ($requested === 'prompt' || $requested === 'native') {
            return $requested;
        }
        return $this->detectModelSupportsNativeTools($model) ? 'native' : 'prompt';
    }

    private function detectModelSupportsNativeTools(string $model): bool
    {
        $lower = strtolower(trim($model));
        if (str_contains($lower, 'openrouter/') || str_ends_with($lower, ':free')) {
            return true;
        }

        $root = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        $cacheFile = $root . '/temp/pollinations_models_cache.json';
        $catalog = null;

        if (is_readable($cacheFile) && (time() - @filemtime($cacheFile)) < 600) {
            $catalog = json_decode((string)@file_get_contents($cacheFile), true);
        }

        if (!is_array($catalog)) {
            try {
                $ch = curl_init('https://gen.pollinations.ai/text/models');
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
                $resp = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($resp !== false && $code >= 200 && $code < 300) {
                    $decoded = json_decode($resp, true);
                    if (is_array($decoded)) {
                        $catalog = isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : $decoded;
                        if (!is_dir(dirname($cacheFile))) {
                            @mkdir(dirname($cacheFile), 0775, true);
                        }
                        @file_put_contents($cacheFile, json_encode($catalog));
                    }
                }
            } catch (\Throwable $e) {}
        }

        if (is_array($catalog)) {
            foreach ($catalog as $item) {
                if (!is_array($item)) continue;
                $names = [];
                if (!empty($item['name'])) $names[] = strtolower((string)$item['name']);
                if (!empty($item['id'])) $names[] = strtolower((string)$item['id']);
                if (!empty($item['aliases']) && is_array($item['aliases'])) {
                    foreach ($item['aliases'] as $al) {
                        $names[] = strtolower((string)$al);
                    }
                }
                if (in_array($lower, $names, true)) {
                    if (array_key_exists('tools', $item)) {
                        return (bool)$item['tools'];
                    }
                    if (!empty($item['capabilities']) && is_array($item['capabilities'])) {
                        return in_array('tools', $item['capabilities'], true);
                    }
                    return true;
                }
            }
        }

        return true;
    }

    private function extractPromptToolCalls(string $content): array
    {
        $toolCalls = [];
        $clean = preg_replace_callback('/<tool_call>\s*(\{[\s\S]*?\})\s*<\/tool_call>/i', function ($m) use (&$toolCalls) {
            $json = trim($m[1]);
            $decoded = json_decode($json, true);
            if (!is_array($decoded) || empty($decoded['name'])) {
                return $m[0];
            }
            $args = $decoded['arguments'] ?? [];
            if (!is_array($args)) $args = [];
            $idx = count($toolCalls);
            $toolCalls[] = [
                'id' => 'ptc_' . uniqid() . '_' . $idx,
                'type' => 'function',
                'function' => [
                    'name' => (string)$decoded['name'],
                    'arguments' => json_encode($args, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                ],
            ];
            return '';
        }, $content);

        return [
            'tool_calls' => $toolCalls,
            'clean_content' => trim((string)$clean),
        ];
    }

    private function buildAgentSystemPrompt(
        string $baseSystemPrompt,
        bool $hasPlanTool,
        ?array $currentPlan,
        int $maxSteps,
        int $maxSeconds,
        array $promptTools = [],
        array $onDemandManifest = [],
        string $toolProfile = 'full',
        array $blockedTools = [],
        array $recipeIndex = [],
        array $pinnedRecipes = [],
        array $activeDomainTools = [],
        string $audienceLevel = 'creator'
    ): string {
        $parts = [];
        if ($baseSystemPrompt !== '') {
            $parts[] = $baseSystemPrompt;
        }

        $audienceRule = $audienceLevel === 'admin'
            ? "- EXPLANATION STYLE (ADMIN MODE): Provide precise technical details (handler keys, WTF context keys, DB tables, generator configs, file paths, and diagnostics) when explaining or debugging. If the user asks for simpler explanations, call `set_audience_level(level: \"creator\")`."
            : "- EXPLANATION STYLE (CREATOR MODE): Explain concepts, workflows, and progress in friendly, plain language (stories, episodes, pages, visual style, illustrations, PDF downloads). Avoid internal DB table names, PHP class names, file paths, or handler keys unless the user explicitly asks for technical details. Guide new users to the Kickstart button or Studio when helpful. If the user asks for technical/admin details, call `set_audience_level(level: \"admin\")` and answer thoroughly.";

        $agentRules = [
            "AUTONOMOUS MULTI-STEP MODE:",
            "- You have access to tools and can execute multiple steps in sequence to solve complex, long-horizon tasks.",
            "- Budget for this turn: up to {$maxSteps} AI turns and {$maxSeconds} seconds.",
            "- Active Tool Profile: `{$toolProfile}`" . (!empty($blockedTools) ? (" (blocked: " . implode(', ', $blockedTools) . ")") : "") . ".",
            $audienceRule,
            "- SYSTEM OVERVIEW FAST-PATH: When a user asks how the studio/system works, what workflows or Kickstarters exist, or what steps a workflow performs, call `sage_system_overview` first instead of scanning files or running `run_shell`.",
            "- DIRECT WTF WORKFLOW LAUNCH FAST-PATH: If the user asks to start/run a WTF workflow (especially if a workflow ID or title and input/story text or staged `context_files_json` file path are given), call `wtf_start_run` IMMEDIATELY on Turn 1 (or `wtf_list_workflows` once ONLY if the workflow ID is unknown, or `wtf_get_workflow` once ONLY if a staged file's target context key was omitted). If a staged file path is provided, pass `context_files_json` (`{\"<context_key>\": \"<file_path>\"}`) directly without reading the file; otherwise pass the user's text in `prompt` with `auto_advance: true`. Do NOT call `load_recipe`, `manage_plan`, `list_files`, or `read_file` beforehand, and do NOT poll unless the user explicitly asked you to wait for completion—just confirm the started `run_id` and stop.",
            "- TOOL & RECIPE PRIORITY HIERARCHY (STRICT): (1) Unless executing a Direct WTF Workflow Launch above, if an Authoritative Recipe matches the task, call `load_recipe(slug)` FIRST and follow every step faithfully; (2) Always prefer dedicated Domain Tools (`wtf_*`, `queue_*`, `continuity_*`, `cinedit_*`, `cinemagic_*`, `magazine_*`, `kg_*`, `narseq_*`, `cruzz_*`, `superfish_*`) over `run_shell` or raw SQL; (3) NEVER use `run_shell` or `query_db` to bypass domain workflows or mutate managed tables when a domain tool exists.",
            "- Inspect before guessing: use read/search/query tools to verify facts, code, or database state before asserting results.",
            "- Self-evaluate: after making changes or producing work, verify it (e.g., read back files, run checks, query DB) before finishing.",
            "- Only deliver your final plain-text answer (with no tool calls) once the task is complete and verified.",
            "- Long Text Delivery (`[[SAGE_MORE]]`): Upstream gateways enforce a ~4.5-minute timeout per response. If a final non-tool text response would exceed roughly 1,800-2,400 words, deliver a substantial section at a clean break ending with `[[SAGE_MORE]]` on its own final line; the loop will seamlessly continue and merge all chunks. (For large file outputs, write/patch across smaller tool calls rather than one giant `write_file` argument.)"
        ];

        if ($hasPlanTool) {
            $agentRules[] = "- Dynamic Planning: For multi-step tasks, call `manage_plan` early to outline your steps (with one `active` step at a time). Whenever you discover new requirements, hit an error, or complete a step, call `manage_plan` again to update statuses, insert new steps, or adapt downstream steps.";
        }

        if (!empty($activeDomainTools)) {
            $agentRules[] = "";
            $agentRules[] = "ACTIVE DOMAIN TOOLS IN THIS SESSION (PREFERRED — USE THESE DIRECTLY): " . implode(', ', array_map(fn($n) => "`{$n}`", $activeDomainTools));
        }

        if (!empty($pinnedRecipes)) {
            $agentRules[] = "";
            $agentRules[] = "═══ PINNED ACTIVE RECIPES (AUTHORITATIVE SOP — FOLLOW STEP-BY-STEP) ═══";
            foreach ($pinnedRecipes as $slug => $rp) {
                $agentRules[] = "--- RECIPE: {$rp['title']} (`{$slug}`) ---\n" . $rp['instructions_md'];
            }
        }

        if (!empty($recipeIndex)) {
            $agentRules[] = "";
            $agentRules[] = "AUTHORITATIVE WORKFLOW RECIPES (call `load_recipe(slug)` FIRST if your task matches one — it returns the verified step-by-step SOP and auto-loads required tools without needing to test/probe tools):";
            foreach ($recipeIndex as $rc) {
                $agentRules[] = "- `{$rc['slug']}` ({$rc['title']}): {$rc['description']}";
            }
        }

        if (!empty($onDemandManifest)) {
            $agentRules[] = "";
            $agentRules[] = "ON-DEMAND TOOLS MANIFEST (call `load_tools(names=[...])` to activate schemas before invoking any tool below):";
            foreach ($onDemandManifest as $cat => $entries) {
                $agentRules[] = "[{$cat}]:";
                foreach ($entries as $ent) {
                    $agentRules[] = "  - `{$ent['name']}`: {$ent['desc']}";
                }
            }
        }

        if (!empty($promptTools)) {
            $agentRules[] = "";
            $agentRules[] = "TOOL CALLING PROTOCOL (IMPORTANT):";
            $agentRules[] = "To call a tool, output one or more <tool_call> blocks using this EXACT format and wait for <tool_result>:";
            $agentRules[] = "<tool_call>\n{\"name\": \"tool_name\", \"arguments\": {\"arg\": \"value\"}}\n</tool_call>";
            $agentRules[] = "When you have finished all tool calls and are ready to give your final answer to the user, respond in plain text WITHOUT any <tool_call> block.";
            $agentRules[] = "";
            $agentRules[] = "AVAILABLE TOOLS:";
            foreach ($promptTools as $t) {
                $fn = $t['function'] ?? [];
                $name = $fn['name'] ?? '';
                $desc = $fn['description'] ?? '';
                $schema = json_encode($fn['parameters'] ?? new \stdClass(), JSON_UNESCAPED_UNICODE);
                $agentRules[] = "- {$name}: {$desc}\n  Parameters JSON Schema: {$schema}";
            }
        }

        if (!empty($currentPlan['steps'])) {
            $lines = ["CURRENT ACTIVE PLAN:"];
            foreach ($currentPlan['steps'] as $s) {
                $lines[] = "- [{$s['status']}] {$s['id']}: {$s['title']}" . (!empty($s['notes']) ? " ({$s['notes']})" : "");
            }
            $agentRules[] = implode("\n", $lines);
        }

        $parts[] = implode("\n", $agentRules);
        return implode("\n\n", $parts);
    }

    private function compactMessages(array $messages, int $maxTotalChars = 120000): array
    {
        $totalChars = 0;
        foreach ($messages as $m) {
            $c = $m['content'] ?? '';
            $totalChars += is_string($c) ? mb_strlen($c, 'UTF-8') : strlen((string)json_encode($c, JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if ($totalChars <= $maxTotalChars) {
            return $messages;
        }

        $count = count($messages);
        $keepTailStart = max(0, $count - 8);
        $compacted = [];

        foreach ($messages as $idx => $m) {
            if ($idx === 0 || $idx >= $keepTailStart) {
                $compacted[] = $m;
                continue;
            }
            $isToolText = ($m['role'] ?? '') === 'tool' || (is_string($m['content'] ?? null) && str_contains($m['content'], '<tool_result'));
            if ($isToolText && is_string($m['content'] ?? null) && mb_strlen($m['content'], 'UTF-8') > 900) {
                $m['content'] = mb_substr($m['content'], 0, 800, 'UTF-8') . "\n...[older tool output compacted]";
            }
            $compacted[] = $m;
        }

        return $compacted;
    }

    private function applyCacheControl(string $model, array $messages): array
    {
        $isClaudeOrNova = (strpos(strtolower($model), 'claude') !== false || strpos(strtolower($model), 'nova') !== false);
        if (!$isClaudeOrNova || empty($messages)) {
            return $messages;
        }

        if (isset($messages[0]) && $messages[0]['role'] === 'system' && is_string($messages[0]['content'])) {
            $messages[0]['content'] = [
                ['type' => 'text', 'text' => $messages[0]['content'], 'cache_control' => ['type' => 'ephemeral']]
            ];
        }

        return $messages;
    }
}