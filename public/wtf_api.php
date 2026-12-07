<?php
// public/wtf_api.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow — API
// Thin HTTP layer over App\Wtf\WorkflowExecutor. This file knows about
// sessions/auth/PDO wiring only — all orchestration logic lives in the
// executor, all execution behavior lives in registered handlers.
//
// v2 CHANGE: added a small set of READ-ONLY actions (list_log_files,
// fetch_log_file, get_global_locks, release_lock, cleanup_locks, heartbeat)
// that mirror the equivalent actions in scheduler_forge_api.php. These exist
// purely so the WTF header's cloned "Logs" and "Locks" buttons/modals have
// something to call without WTF needing to know anything about scheduler
// internals beyond reading the same tables/files Scheduler Forge already
// reads. Nothing about workflow/run orchestration below this comment block
// changed from the previous version.
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Wtf/StepHandlerInterface.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/ManualHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/NoopDelayHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SchedulerTaskHandler.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/WrishEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/WrishRunHandler.php';
require_once dirname(__DIR__) . '/src/Service/SqlishEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SqlishRunHandler.php';
require_once dirname(__DIR__) . '/src/Service/SplashEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SplashRunHandler.php';



require_once dirname(__DIR__) . '/src/Wtf/Handlers/SubWorkflowHandler.php';
require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/SwarmishRunHandler.php';
require_once dirname(__DIR__) . '/src/Service/AgentishEngine.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/AgentishRunHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/MdDocHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/FrameBatchHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/ComicPublishHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/Handlers/NarseqPdfHandler.php';
require_once dirname(__DIR__) . '/src/Wtf/HandlerRegistry.php';


require_once dirname(__DIR__) . '/src/Wtf/WorkflowExecutor.php';
require_once dirname(__DIR__) . '/src/Core/TaskLockManager.php';
require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
require_once dirname(__DIR__) . '/src/Service/ContinuityJsonRepairService.php';

use App\Wtf\WorkflowExecutor;
use App\Core\TaskLockManager;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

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

function sageBuildWiringSpecMarkdown(): string {
    return <<<'MD'
## SAGE Splash Visual Wiring & MariaDB SQL Contract

### 1. How `splash_templates.wiring_json` Works at Runtime (`SplashEngine::runNextRole`)
- `wiring_json` shape: `{"nodes": [...], "links": [...]}`
- **Node `0`** (`is_source: true`): Source Lore (`outputs: [{"name":"source_lore","type":"source"}]`). Represents `splash_runs.source_text` (in Swarmish, this is `SHARED WORLD / CONTEXT` + `ASSIGNED WORK ITEM`).
- **Nodes `1..N`** (`id = sort_order + 1`): Each node maps to `splash_template_roles` where `sort_order = node.id - 1`.
  - `inputs`: array of `{"name": "<slot_name>", "type": "<color_type>"}`
  - `outputs`: array of `{"name": "<slot_name>", "type": "<color_type>"}`
  - Allowed visual slot `type` colors: `source`, `draft`, `script`, `characters`, `audit`, `sketches`, `text`.
- **Links**: `{"id": <int>, "from": <node_id>, "fromSlot": <0-based_output_idx>, "to": <node_id>, "toSlot": <0-based_input_idx>}`.
- **Scoped Input Delivery**:
  - If a role node has **>= 1 incoming link**, `SplashEngine` skips the classic full-lore + previous-draft dump and injects **ONLY** each wired slot in order:
    `═══ SCOPED INPUT: <INPUT_SLOT_NAME_UPPERCASE> ═══`
    `<content>`
  - If a role node has **0 incoming links**, `SplashEngine` falls back to classic mode (`ORIGINAL SOURCE LORE` + `CURRENT DRAFT`).
- **Multi-Output Box Packaging (`=== BOX: ===`)**:
  - If a role node declares **`> 1` output slots** (e.g. `script_draft`, `character_sheet`), `SplashEngine` automatically appends:
    `OUTPUT PACKAGING RULE: You must format your final response into these exact labeled boxes: === BOX: <slot_name> === ...`
  - On completion, `SplashEngine` parses `/=== BOX:\s*([a-zA-Z0-9_-]+)\s*===\s*(.*?)(?==== BOX:|$)/s` into `splash_run_roles.outputs_json` and routes each box to its downstream wired input!
  - **IMPORTANT FINAL-ROLE RULE**: `splash_runs.final_output_text` uses the final role's full `output_text`, so keep the **final** role in a room as a single output slot (`output_draft`) unless downstream expects `=== BOX: ===` markers.

### 2. MariaDB SQL Update Rules
- `splash_templates.wiring_json` holds raw JSON (`{"nodes":[...],"links":[...]}`).
- `generator_config.instructions` holds a JSON array of instruction strings (`["Rule 1", "Rule 2"]`).
- `generator_config.parameters` & `output_schema` hold JSON objects/arrays.
- Escape single quotes in SQL string literals as `''` (and ensure valid JSON so `JSON_VALID(...) = 1`).
MD;
}

function sageDefaultSplashWiring(array $tpl): array {
    $nodes = [[
        'id' => 0, 'title' => 'Source Lore', 'color' => '#d946ef', 'is_source' => true,
        'x' => 55, 'y' => 24, 'inputs' => [], 'outputs' => [['name' => 'source_lore', 'type' => 'source']],
    ]];
    $links = [];
    $curY = 160;
    $lastFrom = 0;
    foreach ($tpl['roles'] ?? [] as $idx => $r) {
        $nid = $idx + 1;
        $nodes[] = [
            'id' => $nid, 'role_id' => (int)$r['id'], 'sort_order' => (int)$r['sort_order'],
            'title' => "Role " . ($idx + 1) . ": " . $r['role_name'], 'color' => '#2dd4bf',
            'x' => 55, 'y' => $curY,
            'inputs' => [['name' => 'input_draft', 'type' => 'draft']],
            'outputs' => [['name' => 'output_draft', 'type' => 'draft']],
        ];
        $links[] = ['id' => $nid, 'from' => $lastFrom, 'fromSlot' => 0, 'to' => $nid, 'toSlot' => 0];
        $curY += 165;
        $lastFrom = $nid;
    }
    return ['nodes' => $nodes, 'links' => $links];
}

$executor = new WorkflowExecutor();

function wtfCleanLegacyStepTimestamps(PDO $pdo): void {
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $wfRows = $pdo->query("SELECT id, steps_json FROM wtf_workflows WHERE steps_json LIKE '%(%:%:%)%'")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($wfRows)) {
            $updWf = $pdo->prepare("UPDATE wtf_workflows SET steps_json = ? WHERE id = ?");
            foreach ($wfRows as $row) {
                $steps = json_decode((string)$row['steps_json'], true);
                if (!is_array($steps)) continue;
                $changed = false;
                foreach ($steps as &$st) {
                    if (!empty($st['label']) && is_string($st['label'])) {
                        $clean = preg_replace('/\s*\(\d{2}:\d{2}:\d{2}\)$/', '', $st['label']);
                        if ($clean !== null && $clean !== $st['label']) {
                            $st['label'] = trim($clean);
                            $changed = true;
                        }
                    }
                }
                unset($st);
                if ($changed) {
                    $updWf->execute([json_encode($steps, JSON_UNESCAPED_UNICODE), (int)$row['id']]);
                }
            }
        }

        $stepRows = $pdo->query("SELECT id, label FROM wtf_run_steps WHERE label LIKE '%(%:%:%)'")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($stepRows)) {
            $updStep = $pdo->prepare("UPDATE wtf_run_steps SET label = ? WHERE id = ?");
            foreach ($stepRows as $sr) {
                $clean = preg_replace('/\s*\(\d{2}:\d{2}:\d{2}\)$/', '', (string)$sr['label']);
                if ($clean !== null && $clean !== $sr['label']) {
                    $updStep->execute([trim($clean), (int)$sr['id']]);
                }
            }
        }
    } catch (\Throwable $e) {}
}

wtfCleanLegacyStepTimestamps($pdo);

function wtfEnsureAsyncAiJobsTable(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS `async_ai_jobs` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) NOT NULL,
      `job_type` varchar(64) NOT NULL,
      `status` varchar(32) NOT NULL DEFAULT 'pending',
      `model` varchar(120) DEFAULT NULL,
      `fallback_model` varchar(120) DEFAULT NULL,
      `input_payload` longtext DEFAULT NULL,
      `result_json` longtext DEFAULT NULL,
      `error_text` text DEFAULT NULL,
      `progress_msg` varchar(255) DEFAULT NULL,
      `pid` int(11) DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
      `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
      `finished_at` timestamp NULL DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_async_ai_user_status` (`user_id`,`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");
    $ready = true;
}

// tailFile() — identical small helper to the one in scheduler_forge_api.php,
// duplicated here rather than shared so wtf_api.php has no path dependency
// on the /api/ subfolder or its file layout.
function wtfTailFile($filepath, $lines = 200) {
    $f = @fopen($filepath, "r");
    if (!$f) return ["[Error] Cannot open log file"];
    $buffer = '';
    $chunkSize = 4096;
    if (fseek($f, 0, SEEK_END) === -1) {
        fclose($f);
        return ["[Error] Unable to seek"];
    }
    $pos = ftell($f);
    $lineCount = 0;
    $linesInBuffer = [];
    while ($pos > 0 && $lineCount < $lines) {
        $read = min($chunkSize, $pos);
        $pos -= $read;
        if (fseek($f, $pos) === -1) break;
        $chunk = @fread($f, $read);
        if ($chunk === false) break;
        $buffer = $chunk . $buffer;
        $linesInBuffer = explode("\n", $buffer);
        $lineCount = count($linesInBuffer) - 1;
    }
    fclose($f);
    $result = array_filter(array_slice($linesInBuffer, -$lines), fn($l) => trim($l) !== '');
    return $result ?: ["[Info] Log file is empty."];
}

function wtfEnsureTelemetryColumns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    $wanted = [
        'wrish_plans' => [
            'req_bytes' => 'INT(11) DEFAULT NULL',
            'model_used' => 'VARCHAR(100) DEFAULT NULL',
        ],
        'wrish_plan_steps' => [
            'req_bytes' => 'INT(11) DEFAULT NULL',
            'req_peak_bytes' => 'INT(11) DEFAULT NULL',
            'api_calls' => 'INT(11) NOT NULL DEFAULT 0',
            'model_used' => 'VARCHAR(100) DEFAULT NULL',
        ],
        'splash_run_roles' => [
            'req_bytes' => 'INT(11) DEFAULT NULL',
            'req_peak_bytes' => 'INT(11) DEFAULT NULL',
            'api_calls' => 'INT(11) NOT NULL DEFAULT 0',
            'model_used' => 'VARCHAR(100) DEFAULT NULL',
        ],
        'swarmish_runs' => [
            'split_req_bytes' => 'INT(11) DEFAULT NULL',
            'merge_req_bytes' => 'INT(11) DEFAULT NULL',
        ],
        'swarmish_run_items' => [
            'req_bytes' => 'INT(11) DEFAULT NULL',
        ],
        'agentish_runs' => [
            'req_total_bytes' => 'INT(11) DEFAULT NULL',
            'req_peak_bytes' => 'INT(11) DEFAULT NULL',
        ],
        'agentish_run_events' => [
            'req_bytes' => 'INT(11) DEFAULT NULL',
            'resp_bytes' => 'INT(11) DEFAULT NULL',
            'model_used' => 'VARCHAR(100) DEFAULT NULL',
        ],
    ];

    try {
        $tblList = implode(',', array_map(fn($t) => $pdo->quote($t), array_keys($wanted)));
        $st = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$tblList})");
        $existing = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[$row['TABLE_NAME']][$row['COLUMN_NAME']] = true;
        }
        foreach ($wanted as $tbl => $cols) {
            if (empty($existing[$tbl])) continue;
            foreach ($cols as $col => $def) {
                if (empty($existing[$tbl][$col])) {
                    try {
                        $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN `{$col}` {$def}");
                    } catch (\Throwable $e) {}
                }
            }
        }
    } catch (\Throwable $e) {}
}

function wtfEnrichStepsWithSubTrees(PDO $pdo, int $userId, array $steps, array $run, ?array &$polliSummaryOut = null): array {
    wtfEnsureTelemetryColumns($pdo);
    $runCtx = is_array($run['context'] ?? null) ? $run['context'] : [];
    $totalCtxBytes = strlen((string)json_encode($runCtx, JSON_UNESCAPED_UNICODE));

    $polliBreakdown = ['run_summary' => null, 'by_step' => [], 'by_sub_ref' => []];
    if (!empty($run['id'])) {
        try {
            $tel = \App\Service\PolliTelemetry::getInstance();
            $tel->syncIfStale(20);
            $polliBreakdown = $tel->getWtfRunBreakdown((int)$run['id'], $run['created_at'] ?? null, $run['finished_at'] ?? null);
        } catch (\Throwable $e) {}
    }
    $polliSummaryOut = $polliBreakdown['run_summary'];
    $polliByStep = $polliBreakdown['by_step'] ?? [];
    $polliBySub = $polliBreakdown['by_sub_ref'] ?? [];

    foreach ($steps as &$s) {
        $hk = (string)$s['handler_key'];
        $resData = is_array($s['result'] ?? null) ? $s['result'] : [];
        $cfg = is_array($s['config'] ?? null) ? $s['config'] : [];
        $subTree = null;

        // Compute WTF Step Context I/O sizes
        $inKeys = [];
        foreach (['source_text_context_key', 'shared_text_context_key', 'initial_message_context_key', 'doc_id_context_key'] as $ck) {
            foreach (explode(',', (string)($cfg[$ck] ?? '')) as $p) {
                $p = trim($p);
                if ($p !== '') $inKeys[] = $p;
            }
        }
        if ($hk === 'wrish_run' && empty($cfg['initial_message_context_key']) && empty($cfg['initial_message'])) {
            foreach (['user_prompt', 'prompt', 'initial_message', 'story'] as $ak) {
                if (!empty($runCtx[$ak])) { $inKeys[] = $ak; break; }
            }
        }
        $ctxInputs = [];
        foreach (array_values(array_unique($inKeys)) as $ik) {
            $val = $runCtx[$ik] ?? null;
            if ($val === null && $ik === 'source_text' && isset($runCtx['prompt'])) $val = $runCtx['prompt'];
            elseif ($val === null && $ik === 'prompt' && isset($runCtx['source_text'])) $val = $runCtx['source_text'];
            if ($val === null) continue;
            $str = is_string($val) ? $val : (string)json_encode($val, JSON_UNESCAPED_UNICODE);
            $ctxInputs[] = ['key' => $ik, 'bytes' => strlen($str)];
        }
        $ctxOutputs = [];
        $wbKey = trim((string)($cfg['writeback_context_key'] ?? ''));
        if ($wbKey !== '' && array_key_exists($wbKey, $runCtx)) {
            $ov = $runCtx[$wbKey];
            $ostr = is_string($ov) ? $ov : (string)json_encode($ov, JSON_UNESCAPED_UNICODE);
            $ctxOutputs[] = ['key' => $wbKey, 'bytes' => strlen($ostr)];
        }
        $s['context_io'] = [
            'inputs' => $ctxInputs,
            'outputs' => $ctxOutputs,
            'total_ctx_bytes' => $totalCtxBytes,
        ];

        if ($hk === 'wrish_run') {
            $sid = $resData['wrish_session_id'] ?? ($cfg['wrish_session_id'] ?? null);
            if ($sid) {
                $wPlanSt = $pdo->prepare("SELECT id, title, premise, status, req_bytes, model_used FROM wrish_plans WHERE session_id = ? ORDER BY id DESC LIMIT 1");
                $wPlanSt->execute([$sid]);
                $wPlan = $wPlanSt->fetch(PDO::FETCH_ASSOC);
                if ($wPlan) {
                    $wpStepsSt = $pdo->prepare("SELECT step_order, title, status, req_bytes, req_peak_bytes, api_calls, model_used, LENGTH(result_summary) AS out_bytes FROM wrish_plan_steps WHERE plan_id = ? ORDER BY step_order ASC");
                    $wpStepsSt->execute([$wPlan['id']]);
                    $wSteps = $wpStepsSt->fetchAll(PDO::FETCH_ASSOC);

                    $planOutSt = $pdo->prepare("SELECT LENGTH(content) FROM wrish_conversation WHERE session_id = ? AND role = 'assistant' ORDER BY id ASC LIMIT 1");
                    $planOutSt->execute([$sid]);
                    $planOutBytes = (int)($planOutSt->fetchColumn() ?: 0);

                    $totReq = (int)($wPlan['req_bytes'] ?? 0);
                    $peakReq = $totReq;
                    foreach ($wSteps as $ws) {
                        $totReq += (int)($ws['req_bytes'] ?? 0);
                        $peakReq = max($peakReq, (int)($ws['req_peak_bytes'] ?? $ws['req_bytes'] ?? 0));
                    }
                    $subTree = [
                        'type' => 'wrish',
                        'session_id' => $sid,
                        'plan_title' => $wPlan['title'],
                        'plan_req_bytes' => $wPlan['req_bytes'] !== null ? (int)$wPlan['req_bytes'] : null,
                        'plan_out_bytes' => $planOutBytes,
                        'plan_model' => $wPlan['model_used'] ?? null,
                        'total_req_bytes' => $totReq,
                        'peak_req_bytes' => $peakReq,
                        'steps' => $wSteps,
                    ];
                }
            }
        } elseif ($hk === 'splash_run') {
            $spRunId = (int)($resData['splash_run_id'] ?? 0);
            if ($spRunId > 0) {
                $spSt = $pdo->prepare("SELECT id, title, status, last_error FROM splash_runs WHERE id = ?");
                $spSt->execute([$spRunId]);
                $spRun = $spSt->fetch(PDO::FETCH_ASSOC);
                if ($spRun) {
                    $spRolesSt = $pdo->prepare("SELECT sort_order, role_name, status, req_bytes, req_peak_bytes, api_calls, model_used, LENGTH(output_text) AS out_bytes, error_text FROM splash_run_roles WHERE run_id = ? ORDER BY sort_order ASC");
                    $spRolesSt->execute([$spRunId]);
                    $roles = $spRolesSt->fetchAll(PDO::FETCH_ASSOC);
                    $totReq = 0;
                    $peakReq = 0;
                    foreach ($roles as $sr) {
                        $totReq += (int)($sr['req_bytes'] ?? 0);
                        $peakReq = max($peakReq, (int)($sr['req_peak_bytes'] ?? $sr['req_bytes'] ?? 0));
                    }
                    $subTree = [
                        'type' => 'splash',
                        'run_id' => $spRunId,
                        'status' => $spRun['status'],
                        'total_req_bytes' => $totReq,
                        'peak_req_bytes' => $peakReq,
                        'roles' => $roles,
                    ];
                }
            }
        } elseif ($hk === 'swarmish_run') {
            $swRunId = (int)($resData['swarmish_run_id'] ?? 0);
            if ($swRunId > 0) {
                $swSt = $pdo->prepare("SELECT id, title, status, phase, items_total, items_done, items_failed, split_req_bytes, merge_req_bytes, split_model_used, split_debug_log, split_raw_output FROM swarmish_runs WHERE id = ?");
                $swSt->execute([$swRunId]);
                $swRun = $swSt->fetch(PDO::FETCH_ASSOC);
                if ($swRun) {
                    $itemsSt = $pdo->prepare("SELECT id, item_index, item_key, item_title, status, progress_text, progress_log, resolved_target_type, child_run_id, req_bytes, LENGTH(output_text) AS out_bytes FROM swarmish_run_items WHERE run_id = ? ORDER BY item_index ASC");
                    $itemsSt->execute([$swRunId]);
                    $swItems = $itemsSt->fetchAll(PDO::FETCH_ASSOC);
                    $spRoleQ = $pdo->prepare("SELECT sort_order, role_name, status, req_bytes, req_peak_bytes, api_calls, model_used, LENGTH(output_text) AS out_bytes FROM splash_run_roles WHERE run_id = ? ORDER BY sort_order ASC");
                    $totReq = (int)($swRun['split_req_bytes'] ?? 0) + (int)($swRun['merge_req_bytes'] ?? 0);
                    $peakReq = max((int)($swRun['split_req_bytes'] ?? 0), (int)($swRun['merge_req_bytes'] ?? 0));
                    foreach ($swItems as &$swIt) {
                        $swIt['child_splash_roles'] = [];
                        $itemReq = (int)($swIt['req_bytes'] ?? 0);
                        if (($swIt['resolved_target_type'] ?? '') === 'splash_template' && (int)($swIt['child_run_id'] ?? 0) > 0) {
                            $spRoleQ->execute([(int)$swIt['child_run_id']]);
                            $cRoles = $spRoleQ->fetchAll(PDO::FETCH_ASSOC);
                            $swIt['child_splash_roles'] = $cRoles;
                            $cSum = 0;
                            foreach ($cRoles as $cr) {
                                $cSum += (int)($cr['req_bytes'] ?? 0);
                                $peakReq = max($peakReq, (int)($cr['req_peak_bytes'] ?? $cr['req_bytes'] ?? 0));
                            }
                            if ($cSum > 0) $itemReq = $cSum;
                            $swIt['req_bytes'] = $itemReq ?: null;
                        } else {
                            $peakReq = max($peakReq, $itemReq);
                        }
                        $totReq += $itemReq;
                    }
                    unset($swIt);
                    $subTree = [
                        'type' => 'swarmish',
                        'run_id' => $swRunId,
                        'phase' => $swRun['phase'],
                        'split_req_bytes' => $swRun['split_req_bytes'] !== null ? (int)$swRun['split_req_bytes'] : null,
                        'merge_req_bytes' => $swRun['merge_req_bytes'] !== null ? (int)$swRun['merge_req_bytes'] : null,
                        'split_model_used' => $swRun['split_model_used'] ?? null,
                        'split_debug_log' => $swRun['split_debug_log'] ?? null,
                        'split_raw_output' => $swRun['split_raw_output'] ?? null,
                        'total_req_bytes' => $totReq,
                        'peak_req_bytes' => $peakReq,
                        'counts' => "{$swRun['items_done']}/{$swRun['items_total']} done" . ($swRun['items_failed'] > 0 ? " ({$swRun['items_failed']} failed)" : ''),
                        'items' => $swItems,
                    ];
                }
            }
        } elseif ($hk === 'agentish_run') {
            $agRunId = (int)($resData['agentish_run_id'] ?? 0);
            if ($agRunId > 0) {
                $agSt = $pdo->prepare("SELECT id, status, steps_taken, elapsed_seconds, req_total_bytes, req_peak_bytes FROM agentish_runs WHERE id = ?");
                $agSt->execute([$agRunId]);
                $agRun = $agSt->fetch(PDO::FETCH_ASSOC);
                if ($agRun) {
                    $evSt = $pdo->prepare("SELECT id, event_type, tool_name, tool_calls_json, req_bytes, resp_bytes, model_used, CHAR_LENGTH(content) AS content_bytes FROM agentish_run_events WHERE run_id = ? AND event_type = 'assistant' ORDER BY id ASC");
                    $evSt->execute([$agRunId]);
                    $turns = [];
                    foreach ($evSt->fetchAll(PDO::FETCH_ASSOC) as $idx => $tr) {
                        $tcs = !empty($tr['tool_calls_json']) ? (json_decode((string)$tr['tool_calls_json'], true) ?: []) : [];
                        $tNames = array_values(array_filter(array_map(fn($tc) => $tc['function']['name'] ?? '', $tcs)));
                        $turns[] = [
                            'turn' => $idx + 1,
                            'label' => !empty($tNames) ? ('Tools: ' . implode(', ', $tNames)) : 'Final Answer',
                            'req_bytes' => $tr['req_bytes'] !== null ? (int)$tr['req_bytes'] : null,
                            'resp_bytes' => $tr['resp_bytes'] !== null ? (int)$tr['resp_bytes'] : (int)$tr['content_bytes'],
                            'model_used' => $tr['model_used'] ?? null,
                        ];
                    }
                    $subTree = [
                        'type' => 'agentish',
                        'run_id' => $agRunId,
                        'status' => $agRun['status'],
                        'steps_taken' => (int)$agRun['steps_taken'],
                        'elapsed_seconds' => (float)$agRun['elapsed_seconds'],
                        'req_total_bytes' => (int)($agRun['req_total_bytes'] ?? 0),
                        'req_peak_bytes' => (int)($agRun['req_peak_bytes'] ?? 0),
                        'turns' => $turns,
                    ];
                }
            }
        }

        if ($hk === 'frame_batch') {
            $mId = (int)($resData['map_run_id'] ?? 0);
            if ($mId > 0) {
                $qRow = $pdo->query("
                    SELECT COUNT(*) AS total,
                           SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) AS completed,
                           SUM(CASE WHEN status='processing' THEN 1 ELSE 0 END) AS processing,
                           SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
                           SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) AS failed
                    FROM map_run_queue WHERE map_run_id = {$mId}
                ")->fetch(PDO::FETCH_ASSOC);
                if ($qRow) {
                    $subTree = [
                        'type' => 'frame_batch',
                        'map_run_id' => $mId,
                        'total' => (int)$qRow['total'],
                        'completed' => (int)$qRow['completed'],
                        'processing' => (int)$qRow['processing'],
                        'pending' => (int)$qRow['pending'],
                        'failed' => (int)$qRow['failed'],
                        'rewrite_history' => $resData['rewrite_history'] ?? [],
                    ];
                }
            }
        }
        if ($hk === 'comic_publish') {
            if (!empty($resData['series_id']) || !empty($resData['pdf_urls'])) {
                $subTree = [
                    'type' => 'comic_publish',
                    'series_id' => (int)($resData['series_id'] ?? 0),
                    'cinemagic_id' => (int)($resData['cinemagic_id'] ?? 0),
                    'sequence_id' => (int)($resData['sequence_id'] ?? 0),
                    'pdf_job_db_id' => (int)($resData['pdf_job_db_id'] ?? 0),
                    'pdf_urls' => $resData['pdf_urls'] ?? [],
                ];
            }
        }
        if ($hk === 'narseq_pdf') {
            if (!empty($resData['pyapi_job_id']) || !empty($resData['pdf_urls'])) {
                $subTree = [
                    'type'         => 'narseq_pdf',
                    'source_type'  => (string)($resData['source_type'] ?? ''),
                    'source_id'    => (int)($resData['source_id'] ?? 0),
                    'source_title' => (string)($resData['source_title'] ?? ''),
                    'frames_count' => (int)($resData['frames_count'] ?? 0),
                    'pyapi_job_id' => (string)($resData['pyapi_job_id'] ?? ''),
                    'download_url' => (string)($resData['download_url'] ?? ''),
                    'pdf_urls'     => $resData['pdf_urls'] ?? [],
                ];
            }
        }
        $sId = (int)$s['id'];
        $s['polli'] = $polliByStep[$sId] ?? null;

        // Attach matched Pollinations cost/tokens onto individual sub_tree items
        if ($subTree && !empty($polliBySub)) {
            $stype = $subTree['type'] ?? '';
            if ($stype === 'wrish' && !empty($subTree['session_id'])) {
                $sid = (string)$subTree['session_id'];
                if (isset($polliBySub["{$sId}|wrish|{$sid}|plan"])) {
                    $subTree['plan_polli'] = $polliBySub["{$sId}|wrish|{$sid}|plan"];
                }
                foreach ($subTree['steps'] ?? [] as &$ws) {
                    $k = "{$sId}|wrish|{$sid}|step:" . (int)$ws['step_order'];
                    if (isset($polliBySub[$k])) $ws['polli'] = $polliBySub[$k];
                }
                unset($ws);
            } elseif ($stype === 'splash' && !empty($subTree['run_id'])) {
                $spId = (string)$subTree['run_id'];
                foreach ($subTree['roles'] ?? [] as &$sr) {
                    $k = "{$sId}|splash|{$spId}|role:" . (int)$sr['sort_order'];
                    if (isset($polliBySub[$k])) $sr['polli'] = $polliBySub[$k];
                }
                unset($sr);
            } elseif ($stype === 'swarmish' && !empty($subTree['run_id'])) {
                $swId = (string)$subTree['run_id'];
                if (isset($polliBySub["{$sId}|swarmish|{$swId}|split"])) $subTree['split_polli'] = $polliBySub["{$sId}|swarmish|{$swId}|split"];
                if (isset($polliBySub["{$sId}|swarmish|{$swId}|merge"])) $subTree['merge_polli'] = $polliBySub["{$sId}|swarmish|{$swId}|merge"];
                foreach ($subTree['items'] ?? [] as &$swIt) {
                    $itId = (int)$swIt['id'];
                    $itSum = ['calls' => 0, 'cost_pollen' => 0.0, 'has_cost' => false, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'cached_tokens' => 0];
                    $prefix = "{$sId}|";
                    foreach ($polliBySub as $sk => $sv) {
                        if ($sk === "{$sId}|swarmish|{$swId}|item:{$itId}" || (!empty($swIt['child_run_id']) && str_starts_with($sk, "{$sId}|splash|{$swIt['child_run_id']}|"))) {
                            $itSum['calls'] += $sv['calls'];
                            $itSum['cost_pollen'] += $sv['cost_pollen'];
                            if ($sv['has_cost']) $itSum['has_cost'] = true;
                            $itSum['prompt_tokens'] += $sv['prompt_tokens'];
                            $itSum['completion_tokens'] += $sv['completion_tokens'];
                            $itSum['cached_tokens'] += $sv['cached_tokens'];
                        }
                    }
                    if ($itSum['calls'] > 0) $swIt['polli'] = $itSum;
                    if (!empty($swIt['child_run_id']) && !empty($swIt['child_splash_roles'])) {
                        foreach ($swIt['child_splash_roles'] as &$cr) {
                            $rOrder = (int)$cr['sort_order'];
                            $crK1 = "{$sId}|splash|{$swIt['child_run_id']}|item:{$itId}|role:{$rOrder}";
                            $crK2 = "{$sId}|splash|{$swIt['child_run_id']}|role:{$rOrder}";
                            if (isset($polliBySub[$crK1])) $cr['polli'] = $polliBySub[$crK1];
                            elseif (isset($polliBySub[$crK2])) $cr['polli'] = $polliBySub[$crK2];
                        }
                        unset($cr);
                    }
                }
                unset($swIt);
            } elseif ($stype === 'agentish' && !empty($subTree['run_id'])) {
                $agId = (string)$subTree['run_id'];
                foreach ($subTree['turns'] ?? [] as &$tr) {
                    $k = "{$sId}|agentish|{$agId}|turn:" . (int)$tr['turn'];
                    if (isset($polliBySub[$k])) $tr['polli'] = $polliBySub[$k];
                }
                unset($tr);
            }
        }

        $s['sub_tree'] = $subTree;
    }
    unset($s);
    return $steps;
}

function wtfReconcileActiveChildRuns(\App\Wtf\WorkflowExecutor $executor, PDO $pdo, int $userId, array $run): array {
    if (!in_array(($run['status'] ?? ''), ['failed', 'cancelled'], true)) {
        return $run;
    }
    $revived = false;
    foreach ($run['steps'] ?? [] as $s) {
        $hk = (string)($s['handler_key'] ?? '');
        $resData = is_array($s['result'] ?? null) ? $s['result'] : [];
        if ($hk === 'swarmish_run' && !empty($resData['swarmish_run_id'])) {
            $swId = (int)$resData['swarmish_run_id'];
            $st = $pdo->prepare("SELECT status FROM swarmish_runs WHERE id = ?");
            $st->execute([$swId]);
            if ($st->fetchColumn() === 'running') {
                (new \App\Service\SwarmishEngine())->syncSwarmishStatusToWtf($swId, "Auto-resumed: Swarmish Run #{$swId} is active.", true);
                $revived = true;
                break;
            }
        } elseif ($hk === 'splash_run' && !empty($resData['splash_run_id'])) {
            $spId = (int)$resData['splash_run_id'];
            $st = $pdo->prepare("SELECT status FROM splash_runs WHERE id = ?");
            $st->execute([$spId]);
            if ($st->fetchColumn() === 'running') {
                $swEng = new \App\Service\SwarmishEngine();
                $swEng->syncSplashStatusToWtf($spId, "Auto-resumed: Splash Run #{$spId} is active.");
                // Also revive directly if parent was cancelled
                $pdo->prepare("UPDATE wtf_run_steps SET status='active', error_text=NULL, finished_at=NULL WHERE id=?")->execute([(int)$s['id']]);
                $pdo->prepare("UPDATE wtf_runs SET status='running', current_step_id=?, finished_at=NULL WHERE id=?")->execute([(int)$s['id'], (int)$run['id']]);
                $revived = true;
                break;
            }
        }
    }
    if ($revived) {
        $fresh = $executor->getRun($userId, (int)$run['id']);
        if ($fresh) return $fresh;
    }
    return $run;
}

try {
    switch ($action) {

        case 'validate_repair_continuity_json':
            $rawInput = $data['raw_payload'] ?? '';
            $reqModel = trim((string)($data['model'] ?? 'openai'));
            $reqFallback = trim((string)($data['fallback_model'] ?? ''));

            if (is_array($rawInput)) {
                $norm = \App\Service\ContinuityJsonRepairService::normalizeSchema($rawInput);
                if ($norm['ok']) {
                    echo json_encode([
                        'ok' => true,
                        'status' => 'done',
                        'repaired' => false,
                        'method' => 'none',
                        'data' => $norm['data'],
                        'stats' => $norm['stats'],
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['ok' => false, 'status' => 'failed', 'error' => $norm['error']]);
                }
                break;
            }

            $rawStr = trim((string)$rawInput);
            if ($rawStr === '') {
                echo json_encode(['ok' => false, 'status' => 'failed', 'error' => 'Continuity JSON payload is empty.']);
                break;
            }
            if (strlen($rawStr) > 163840) {
                echo json_encode(['ok' => false, 'status' => 'failed', 'error' => 'Payload exceeds 160 KB size limit.']);
                break;
            }

            // Stage 1: Instant deterministic repair (~5ms, 0 tokens)
            $det = \App\Service\ContinuityJsonRepairService::tryParseAndNormalize($rawStr);
            if ($det['ok']) {
                echo json_encode([
                    'ok' => true,
                    'status' => 'done',
                    'repaired' => !empty($det['repaired']),
                    'method' => !empty($det['repaired']) ? 'deterministic' : 'none',
                    'data' => $det['data'],
                    'stats' => $det['stats'],
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            // Stage 2 Gate: Fail fast if input is not structurally Continuity JSON
            if (!\App\Service\ContinuityJsonRepairService::looksLikeContinuityJson($rawStr)) {
                echo json_encode([
                    'ok' => false,
                    'status' => 'failed',
                    'error' => 'This does not look like Continuity JSON. Copy the AI Instructions above, generate JSON with an AI, and paste it here. (' . $det['error'] . ')',
                ]);
                break;
            }

            // Stage 2: Queue async PyAPI background job
            wtfEnsureAsyncAiJobsTable($pdo);
            $insJob = $pdo->prepare("
                INSERT INTO async_ai_jobs (user_id, job_type, status, model, fallback_model, input_payload, progress_msg)
                VALUES (?, 'continuity_repair', 'running', ?, ?, ?, 'Queued for async AI repair...')
            ");
            $insJob->execute([
                (int)$userId,
                $reqModel !== '' ? $reqModel : 'openai',
                $reqFallback !== '' ? $reqFallback : null,
                json_encode(['raw_payload' => $rawStr], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
            $jobId = (int)$pdo->lastInsertId();

            $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
            $ch = curl_init($pyapiUrl . '/aiprovider/async_ai_bg');
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['job_id' => $jobId, 'user_id' => (int)$userId]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            $pyResp = curl_exec($ch);
            $pyCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $pyErr = curl_error($ch);
            curl_close($ch);

            if ($pyResp === false || $pyCode < 200 || $pyCode >= 300) {
                $errTxt = 'Failed to reach PyAPI async_ai_bg (' . ($pyErr ?: "HTTP {$pyCode}") . '). Restart PyAPI if newly patched.';
                $pdo->prepare("UPDATE async_ai_jobs SET status = 'failed', error_text = ?, finished_at = NOW() WHERE id = ?")
                    ->execute([$errTxt, $jobId]);
                echo json_encode(['ok' => false, 'status' => 'failed', 'error' => $errTxt]);
                break;
            }

            echo json_encode([
                'ok' => true,
                'status' => 'processing',
                'job_id' => $jobId,
                'progress_msg' => 'Queued for async AI repair...',
            ]);
            break;

        case 'poll_async_ai_job':
            wtfEnsureAsyncAiJobsTable($pdo);
            $jobId = (int)($_GET['job_id'] ?? $data['job_id'] ?? 0);
            if ($jobId <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Invalid job_id']);
                break;
            }
            $st = $pdo->prepare("SELECT id, job_type, status, progress_msg, result_json, error_text, updated_at FROM async_ai_jobs WHERE id = ? AND user_id = ? LIMIT 1");
            $st->execute([$jobId, (int)$userId]);
            $job = $st->fetch(PDO::FETCH_ASSOC);
            if (!$job) {
                echo json_encode(['ok' => false, 'error' => "Async job #{$jobId} not found."]);
                break;
            }
            $resData = !empty($job['result_json']) ? json_decode((string)$job['result_json'], true) : null;
            echo json_encode([
                'ok' => true,
                'job_id' => (int)$job['id'],
                'status' => $job['status'],
                'progress_msg' => $job['progress_msg'] ?? '',
                'result' => $resData,
                'error' => $job['error_text'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'cancel_async_ai_job':
            wtfEnsureAsyncAiJobsTable($pdo);
            $jobId = (int)($data['job_id'] ?? $_GET['job_id'] ?? 0);
            if ($jobId > 0) {
                $pdo->prepare("UPDATE async_ai_jobs SET status = 'cancelled', finished_at = NOW() WHERE id = ? AND user_id = ? AND status IN ('pending','running')")
                    ->execute([$jobId, (int)$userId]);
                $pidFile = dirname(__DIR__) . "/temp/async_ai_pid_{$jobId}.pid";
                if (is_file($pidFile)) {
                    $pid = (int)trim((string)@file_get_contents($pidFile));
                    @unlink($pidFile);
                    if ($pid > 0) @exec("kill -9 " . escapeshellarg((string)$pid) . " 2>/dev/null");
                }
            }
            echo json_encode(['ok' => true]);
            break;

        case 'monitor_runs':
            $summaryOnly = !empty($_GET['summary_only']) || !empty($data['summary_only']);
            $activeCount = (int)$pdo->query("SELECT COUNT(*) FROM wtf_runs WHERE user_id = " . (int)$userId . " AND status IN ('running','pending','paused')")->fetchColumn();

            if ($summaryOnly) {
                $latestSt = $pdo->prepare("SELECT id, title, status, updated_at FROM wtf_runs WHERE user_id = ? ORDER BY id DESC LIMIT 1");
                $latestSt->execute([$userId]);
                $latest = $latestSt->fetch(PDO::FETCH_ASSOC);
                echo json_encode(['success' => true, 'active_count' => $activeCount, 'latest_run' => $latest ?: null]);
                break;
            }

            // Fetch recent runs (active first, then latest)
            $rSt = $pdo->prepare("
                SELECT r.id, r.workflow_id, r.title, r.status, r.current_step_id, r.auto_advance, r.created_at, r.updated_at, r.finished_at, w.title AS workflow_title
                FROM wtf_runs r
                JOIN wtf_workflows w ON w.id = r.workflow_id
                WHERE r.user_id = ?
                ORDER BY (r.status IN ('running','pending','paused')) DESC, r.id DESC
                LIMIT 15
            ");
            $rSt->execute([$userId]);
            $runs = $rSt->fetchAll(PDO::FETCH_ASSOC);

            $selectedRunId = (int)($_GET['run_id'] ?? $data['run_id'] ?? 0);
            if ($selectedRunId <= 0 && !empty($runs)) {
                $selectedRunId = (int)$runs[0]['id'];
            }

            $detail = null;
            if ($selectedRunId > 0) {
                $run = $executor->getRun($userId, $selectedRunId);
                if ($run) {
                    $run = wtfReconcileActiveChildRuns($executor, $pdo, (int)$userId, $run);
                    foreach ($runs as &$rItem) {
                        if ((int)$rItem['id'] === (int)$run['id']) {
                            $rItem['status'] = $run['status'];
                            $rItem['current_step_id'] = $run['current_step_id'] ?? null;
                        }
                    }
                    unset($rItem);
                    $polliSummary = null;
                    $enrichedSteps = wtfEnrichStepsWithSubTrees($pdo, (int)$userId, $run['steps'] ?? [], $run, $polliSummary);
                    $stepsOut = [];
                    foreach ($enrichedSteps as $s) {
                        $sId = (int)$s['id'];
                        $sfInfo = null;
                        if ($s['status'] === 'rescuing') {
                            $sfSt = $pdo->prepare("SELECT id, status, steps_taken, elapsed_seconds, resolution_summary FROM superfish_incidents WHERE module_key = 'wtf' AND target_run_id = ? ORDER BY id DESC LIMIT 1");
                            $sfSt->execute([(string)$run['id']]);
                            $sfInfo = $sfSt->fetch(PDO::FETCH_ASSOC);
                        }

                        $stepsOut[] = [
                            'id' => $sId,
                            'order' => (int)$s['sort_order'] + 1,
                            'step_key' => $s['step_key'],
                            'label' => $s['label'],
                            'handler_key' => (string)$s['handler_key'],
                            'status' => $s['status'],
                            'attempts' => (int)$s['attempts'],
                            'result_summary' => $s['result_summary'],
                            'error_text' => $s['error_text'],
                            'context_io' => $s['context_io'] ?? null,
                            'sub_tree' => $s['sub_tree'] ?? null,
                            'polli' => $s['polli'] ?? null,
                            'superfish' => $sfInfo,
                        ];
                    }

                    $detail = [
                        'id' => (int)$run['id'],
                        'workflow_id' => (int)$run['workflow_id'],
                        'title' => $run['title'],
                        'status' => $run['status'],
                        'auto_advance' => (bool)$run['auto_advance'],
                        'current_step_id' => $run['current_step_id'] ? (int)$run['current_step_id'] : null,
                        'created_at' => $run['created_at'],
                        'updated_at' => $run['updated_at'],
                        'finished_at' => $run['finished_at'],
                        'polli_summary' => $polliSummary,
                        'steps' => $stepsOut,
                    ];
                }
            }

            echo json_encode([
                'success' => true,
                'active_count' => $activeCount,
                'runs' => $runs,
                'selected_run' => $detail,
            ]);
            break;

        case 'ai_wire':
            $model = trim((string)($data['model'] ?? 'openai'));
            $instruction = trim((string)($data['instruction'] ?? ''));
            $curNodes = $data['nodes'] ?? [];
            $curLinks = $data['links'] ?? [];

            if ($instruction === '') throw new Exception('Please enter wiring instructions.');
            if (!is_array($curNodes) || empty($curNodes)) throw new Exception('No workflow nodes provided.');

            $compactNodes = array_map(fn($n) => [
                'id' => (int)$n['id'],
                'title' => $n['title'] ?? ('Step ' . ($n['id'] + 1)),
                'handler' => $n['handler'] ?? '',
                'inputs' => array_map(fn($i) => $i['name'], $n['inputs'] ?? []),
                'outputs' => array_map(fn($o) => $o['name'], $n['outputs'] ?? []),
            ], $curNodes);

            $sysPrompt = "You are a SAGE WTF Workflow Visual Wiring Architect.\n"
                . "Return valid JSON `links` connecting step outputs to downstream step inputs based on the user's request.\n\n"
                . "RULES:\n"
                . "1. Do NOT invent or change node IDs or port names—only connect existing `outputs` to existing `inputs`.\n"
                . "2. Each link must have `{\"from\": <node_id>, \"fromSlot\": <0-based output index>, \"to\": <node_id>, \"toSlot\": <0-based input index>}` with `from != to` and no duplicate `(to, toSlot)`.\n"
                . "3. For `swarmish_run` nodes: `split_input` feeds Phase 1 (Splitter), while `shared_1` / `shared_*` feed Phase 2 child workers (never fed to Splitter).\n"
                . "4. Note: Steps with `inputs: []` or `outputs: []` (like `manual`, `noop_delay`, `scheduler_task`) cannot be wired with data ports.\n"
                . "5. Output ONLY raw valid JSON: {\"summary\": \"...\", \"links\": [{\"from\": 0, \"fromSlot\": 0, \"to\": 1, \"toSlot\": 0}]}";

            $userMsg = "WORKFLOW STEPS & PORTS:\n" . json_encode($compactNodes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                . "\n\nCURRENT LINKS:\n" . json_encode($curLinks, JSON_UNESCAPED_UNICODE)
                . "\n\nUSER WIRING REQUEST:\n" . $instruction;

            global $spw;
            $raw = $spw->getAIProvider()->sendMessage($model, [
                ['role' => 'system', 'content' => $sysPrompt],
                ['role' => 'user', 'content' => $userMsg],
            ], ['jsonMode' => true, 'temperature' => 0.2, 'max_tokens' => 8192, 'timeout' => 180]);

            $cleaned = trim((string)$raw);
            $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
            $cleaned = preg_replace('/\s*```$/', '', $cleaned);
            $parsed = json_decode(trim($cleaned), true);
            if (!is_array($parsed)) {
                $s = strpos($cleaned, '{');
                $e = strrpos($cleaned, '}');
                if ($s !== false && $e !== false && $e > $s) {
                    $parsed = json_decode(substr($cleaned, $s, $e - $s + 1), true);
                }
            }
            if (!is_array($parsed) || !isset($parsed['links'])) {
                throw new Exception("AI returned invalid wiring JSON. Preview: " . mb_substr($cleaned, 0, 200));
            }

            $nodeMap = [];
            foreach ($curNodes as $cn) {
                $nodeMap[(int)$cn['id']] = $cn;
            }
            $finalLinks = [];
            $seenTargets = [];
            $lid = 1000;
            foreach ((array)$parsed['links'] as $lk) {
                $from = (int)($lk['from'] ?? -1);
                $to = (int)($lk['to'] ?? -1);
                $fromSlot = (int)($lk['fromSlot'] ?? 0);
                $toSlot = (int)($lk['toSlot'] ?? 0);
                if ($from === $to || !isset($nodeMap[$from]) || !isset($nodeMap[$to])) continue;
                if ($fromSlot < 0 || $fromSlot >= count($nodeMap[$from]['outputs'] ?? [])) continue;
                if ($toSlot < 0 || $toSlot >= count($nodeMap[$to]['inputs'] ?? [])) continue;
                $tKey = "{$to}_{$toSlot}";
                if (isset($seenTargets[$tKey])) continue;
                $seenTargets[$tKey] = true;
                $existingKey = trim((string)($nodeMap[$from]['outputs'][$fromSlot]['key'] ?? ''));
                $linkKey = $existingKey !== '' ? $existingKey : "wire_step{$from}_out";
                $finalLinks[] = ['id' => $lid++, 'from' => $from, 'fromSlot' => $fromSlot, 'to' => $to, 'toSlot' => $toSlot, 'key' => $linkKey];
            }

            echo json_encode([
                'success' => true,
                'summary' => (string)($parsed['summary'] ?? ('Applied ' . count($finalLinks) . ' AI wire(s).')),
                'links' => $finalLinks,
            ]);
            break;

        case 'export_workflow_blueprint':
            $wfId = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $incCfgRaw = $_GET['include_configs'] ?? $data['include_configs'] ?? 1;
            $incSpecRaw = $_GET['include_spec'] ?? $data['include_spec'] ?? 1;
            $includeConfigs = !in_array($incCfgRaw, [0, '0', false, 'false', ''], true);
            $includeSpec = !in_array($incSpecRaw, [0, '0', false, 'false', ''], true);
            $wf = $executor->getWorkflow($userId, $wfId);
            if (!$wf) throw new Exception("Workflow #{$wfId} not found.");

            $resolvedSwarmish = [];
            $resolvedSplash = [];
            $resolvedAgentish = [];
            $resolvedSqlish = [];
            $resolvedDocs = [];
            $neededGenIds = [];

            $collectGen = function ($cid) use (&$neededGenIds) {
                $cid = trim((string)$cid);
                if ($cid !== '' && !in_array($cid, $neededGenIds, true)) $neededGenIds[] = $cid;
            };

            $splashEngine = new \App\Service\SplashEngine();
            $swarmishEngine = new \App\Service\SwarmishEngine();

            $inspectSplash = function (int $spId) use (&$resolvedSplash, $splashEngine, $userId, $collectGen) {
                if ($spId <= 0 || isset($resolvedSplash[$spId])) return;
                $sp = $splashEngine->getTemplate($userId, $spId);
                if (!$sp) return;
                $wiringObj = !empty($sp['wiring_json']) ? json_decode((string)$sp['wiring_json'], true) : null;
                $hasWiring = !empty($wiringObj['nodes']);
                if (!$hasWiring) $wiringObj = sageDefaultSplashWiring($sp);
                foreach ($sp['roles'] ?? [] as $r) $collectGen($r['generator_config_id'] ?? '');
                $resolvedSplash[$spId] = [
                    'id' => (int)$sp['id'],
                    'name' => $sp['name'],
                    'description' => $sp['description'],
                    'global_model_override' => $sp['global_model_override'] ?? null,
                    'auto_advance' => (int)($sp['auto_advance'] ?? 1),
                    'has_saved_wiring' => $hasWiring,
                    'roles' => array_map(fn($r) => [
                        'id' => (int)$r['id'],
                        'sort_order' => (int)$r['sort_order'],
                        'node_id' => (int)$r['sort_order'] + 1,
                        'role_name' => $r['role_name'],
                        'generator_config_id' => $r['generator_config_id'],
                        'model_override' => $r['model_override'] ?? null,
                        'prompt_instructions' => $r['prompt_instructions'] ?? '',
                    ], $sp['roles'] ?? []),
                    'wiring_json' => $wiringObj,
                ];
            };

            foreach ($wf['steps'] ?? [] as $s) {
                $hk = (string)($s['handler_key'] ?? '');
                $cfg = is_array($s['config'] ?? null) ? $s['config'] : [];

                if ($hk === 'wrish_run') {
                    $collectGen('wrish_showrunner_v1');
                    $collectGen('wrish_step_titles_v1');
                    $collectGen('wrish_step_validator_v1');
                } elseif ($hk === 'splash_run') {
                    $inspectSplash((int)($cfg['template_id'] ?? 0));
                } elseif ($hk === 'swarmish_run') {
                    $swId = (int)($cfg['template_id'] ?? 0);
                    if ($swId > 0 && !isset($resolvedSwarmish[$swId])) {
                        $sw = $swarmishEngine->getTemplate($userId, $swId);
                        if ($sw) {
                            $resolvedSwarmish[$swId] = $sw;
                            $collectGen($sw['split_generator_config_id'] ?? '');
                            $collectGen($sw['merge_generator_config_id'] ?? '');
                            if (($sw['target_type'] ?? '') === 'splash_template') {
                                $inspectSplash((int)$sw['target_id']);
                            }
                            foreach ($sw['routes'] ?? [] as $rt) {
                                if (($rt['target_type'] ?? '') === 'splash_template') $inspectSplash((int)$rt['target_id']);
                                elseif (($rt['target_type'] ?? '') === 'generator_config') $collectGen($rt['target_id'] ?? '');
                            }
                        }
                    }
                } elseif ($hk === 'agentish_run') {
                    $agId = (int)($cfg['template_id'] ?? 0);
                    if ($agId > 0 && !isset($resolvedAgentish[$agId])) {
                        $agSt = $pdo->prepare("SELECT * FROM agentish_templates WHERE id = ?");
                        $agSt->execute([$agId]);
                        if ($agRow = $agSt->fetch(PDO::FETCH_ASSOC)) $resolvedAgentish[$agId] = $agRow;
                    }
                } elseif ($hk === 'sqlish_run') {
                    $sqId = (int)($cfg['template_id'] ?? 0);
                    if ($sqId > 0 && !isset($resolvedSqlish[$sqId])) {
                        $sqSt = $pdo->prepare("SELECT * FROM sqlish_op_templates WHERE id = ?");
                        $sqSt->execute([$sqId]);
                        if ($sqRow = $sqSt->fetch(PDO::FETCH_ASSOC)) $resolvedSqlish[$sqId] = $sqRow;
                    }
                } elseif ($hk === 'md_doc') {
                    $docId = (int)($cfg['doc_id'] ?? 0);
                    if ($docId > 0 && !isset($resolvedDocs[$docId])) {
                        $dSt = $pdo->prepare("SELECT id, name, category_id, CHAR_LENGTH(content) AS bytes FROM documentations WHERE id = ?");
                        $dSt->execute([$docId]);
                        if ($dRow = $dSt->fetch(PDO::FETCH_ASSOC)) $resolvedDocs[$docId] = $dRow;
                    }
                }
            }

            $genConfigs = [];
            if ($includeConfigs && !empty($neededGenIds)) {
                $ph = implode(',', array_fill(0, count($neededGenIds), '?'));
                $gSt = $pdo->prepare("SELECT id, config_id, user_id, title, model, system_role, instructions, parameters, output_schema, examples FROM generator_config WHERE config_id IN ({$ph}) ORDER BY id ASC");
                $gSt->execute($neededGenIds);
                foreach ($gSt->fetchAll(PDO::FETCH_ASSOC) as $gRow) {
                    $gRow['instructions'] = json_decode((string)($gRow['instructions'] ?? '[]'), true) ?: [];
                    $gRow['parameters'] = json_decode((string)($gRow['parameters'] ?? '{}'), true) ?: [];
                    $gRow['output_schema'] = json_decode((string)($gRow['output_schema'] ?? '[]'), true) ?: [];
                    $genConfigs[$gRow['config_id']] = $gRow;
                }
            }

            $blueprint = [
                'exported_at' => gmdate('Y-m-d H:i:s') . ' UTC',
                'wtf_workflow' => [
                    'id' => (int)$wf['id'],
                    'title' => $wf['title'],
                    'description' => $wf['description'],
                    'steps' => $wf['steps'],
                ],
                'md_docs_referenced' => array_values($resolvedDocs),
                'swarmish_templates' => array_values($resolvedSwarmish),
                'splash_templates' => array_values($resolvedSplash),
                'agentish_templates' => array_values($resolvedAgentish),
                'sqlish_templates' => array_values($resolvedSqlish),
                'generator_configs' => $genConfigs,
            ];

            $md = "# SAGE WTF System Blueprint: {$wf['title']} (Workflow #{$wf['id']})\n\n";
            if ($includeSpec) $md .= sageBuildWiringSpecMarkdown() . "\n\n";
            $md .= "## Complete Recursive Workflow & Generator Blueprint JSON\n\n```json\n" . json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n```\n";

            echo json_encode(['success' => true, 'filename' => "wtf_blueprint_{$wf['id']}.md", 'markdown' => $md, 'blueprint' => $blueprint]);
            break;

        // ── Workflows (templates) ────────────────────────────────────────────
        case 'list_workflows':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
            $result = $executor->listWorkflowsPaged($userId, $page, $limit);
            echo json_encode(['success' => true] + $result);
            break;

        case 'get_workflow':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $wf = $executor->getWorkflow($userId, $id);
            echo json_encode($wf ? ['success' => true, 'workflow' => $wf] : ['error' => 'Not found']);
            break;

        case 'save_workflow':
            $wf = $executor->saveWorkflow($userId, $data['workflow'] ?? []);
            echo json_encode(['success' => true, 'workflow' => $wf]);
            break;

        case 'clone_workflow':
            $id = (int)($data['id'] ?? 0);
            $orig = $executor->getWorkflow($userId, $id);
            if (!$orig) throw new Exception("Workflow not found.");
            $orig['title'] = $orig['title'] . ' (Copy)';
            $orig['id'] = null; // force insert
            $wf = $executor->saveWorkflow($userId, $orig);
            echo json_encode(['success' => true, 'workflow' => $wf]);
            break;

        case 'delete_workflow':
            $executor->deleteWorkflow($userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => true]);
            break;

        case 'available_handlers':
            $registry = new \App\Wtf\HandlerRegistry();
            echo json_encode(['success' => true, 'handlers' => $registry->availableKeys()]);
            break;

        // ── Runs ─────────────────────────────────────────────────────────────
        case 'list_runs':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
            $result = $executor->listRunsPaged($userId, $page, $limit);
            echo json_encode(['success' => true] + $result);
            break;

        case 'get_run':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $run = $executor->getRun($userId, $id);
            if ($run) {
                $run = wtfReconcileActiveChildRuns($executor, $pdo, (int)$userId, $run);
            }
            if ($run && !empty($run['steps'])) {
                $polliSummary = null;
                $run['steps'] = wtfEnrichStepsWithSubTrees($pdo, (int)$userId, $run['steps'], $run, $polliSummary);
                $run['polli_summary'] = $polliSummary;
            }
            echo json_encode($run ? ['success' => true, 'run' => $run] : ['error' => 'Not found']);
            break;

        case 'sync_polli_usage':
            $force = !isset($data['force']) || !empty($data['force']);
            $tel = \App\Service\PolliTelemetry::getInstance();
            $syncRes = $tel->syncUsage($force, 500);
            $runId = (int)($_GET['run_id'] ?? $data['run_id'] ?? 0);
            $breakdown = $runId > 0 ? $tel->getWtfRunBreakdown($runId) : null;
            echo json_encode(['success' => true, 'sync' => $syncRes, 'breakdown' => $breakdown]);
            break;

        case 'get_run_polli_requests':
            $runId = (int)($_GET['run_id'] ?? $data['run_id'] ?? 0);
            $tel = \App\Service\PolliTelemetry::getInstance();
            $run = $executor->getRun($userId, $runId);
            if (!$run) throw new Exception("Run #{$runId} not found.");
            echo json_encode(['success' => true] + $tel->getWtfRunBreakdown($runId, $run['created_at'] ?? null, $run['finished_at'] ?? null));
            break;

        case 'get_run_events':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            echo json_encode(['success' => true, 'events' => $executor->getRunEvents($userId, $id)]);
            break;

        case 'export_run':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $run = $executor->getRun($userId, $id);
            if (!$run) throw new Exception("Run not found.");
            $events = $executor->getRunEvents($userId, $id);
            echo json_encode(['success' => true, 'export' => [
                'run' => $run,
                'events' => $events
            ]]);
            break;

        case 'start_run':
            $run = $executor->startRun(
                $userId,
                (int)($data['workflow_id'] ?? 0),
                $data['title'] ?? null,
                $data['context'] ?? [],
                !empty($data['auto_advance'])
            );
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'advance_run':
            // Only ever called by the UI for a MANUAL (auto_advance=0) run,
            // via the explicit "Proceed" button. Auto-advance runs are driven
            // exclusively by the scheduler heartbeat
            // (App\Wtf\WorkflowExecutor::advanceAllAutoRuns(), called from
            // App\Core\TaskRunnerScheduler) — the frontend never calls this
            // action on a timer or automatically for those runs. This
            // endpoint itself doesn't need to enforce that distinction; it's
            // a UI-side contract (see wtf.php), and advance() is safe to call
            // idempotently regardless of who calls it.
            $run = $executor->advance($userId, (int)($data['run_id'] ?? 0));
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'complete_step':
            $run = $executor->completeStepManually(
                $userId,
                (int)($data['run_id'] ?? 0),
                (int)($data['step_id'] ?? 0),
                $data['note'] ?? ''
            );
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'skip_step':
            $run = $executor->skipStep(
                $userId,
                (int)($data['run_id'] ?? 0),
                (int)($data['step_id'] ?? 0),
                $data['reason'] ?? ''
            );
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'retry_step':
            $run = $executor->retryStep($userId, (int)($data['run_id'] ?? 0), (int)($data['step_id'] ?? 0));
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'rewind_to_step':
            $run = $executor->rewindToStep($userId, (int)($data['run_id'] ?? 0), (int)($data['step_id'] ?? 0));
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'pause_run':
            $run = $executor->pauseRun($userId, (int)($data['run_id'] ?? 0));
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'resume_run':
            $run = $executor->resumeRun($userId, (int)($data['run_id'] ?? 0));
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'cancel_run':
            $run = $executor->cancelRun($userId, (int)($data['run_id'] ?? 0));
            echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'add_note':
            $executor->addNote(
                $userId,
                (int)($data['run_id'] ?? 0),
                $data['note'] ?? '',
                isset($data['step_id']) ? (int)$data['step_id'] : null
            );
            echo json_encode(['success' => true]);
            break;

        // ── Extras ───────────────────────────────────────────────────────────
        case 'list_wrish_sessions':
            $stmt = $pdo->prepare("SELECT session_id, title FROM wrish_chat_sessions WHERE user_id = ? ORDER BY updated_at DESC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'sessions' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'list_wrish_generator_configs':
            $stmt = $pdo->prepare("
                SELECT id, config_id, title, model
                FROM generator_config
                WHERE active = 1 AND (user_id = ? OR is_public = 1)
                ORDER BY (config_id LIKE 'wrish_%') DESC, title ASC
            ");
            $stmt->execute([$userId]);
            $defSt = $pdo->prepare("SELECT generator_config_id FROM wrish_settings WHERE user_id = ? LIMIT 1");
            $defSt->execute([$userId]);
            $defCfg = trim((string)($defSt->fetchColumn() ?: '')) ?: \App\Service\WrishEngine::CREATIVE_CONFIG_ID;
            echo json_encode(['success' => true, 'configs' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'global_default' => $defCfg]);
            break;

        case 'list_scheduler_refs':
            $tasks = $pdo->query("SELECT id, name, args FROM scheduled_tasks ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            $wrappers = $pdo->query("SELECT id, task_id, name, fixed_args FROM task_wrappers ORDER BY display_order ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'tasks' => $tasks, 'wrappers' => $wrappers]);
            break;
            
        case 'list_sqlish_templates':
            $stmt = $pdo->prepare("SELECT id, name, target_table, operation_type FROM sqlish_op_templates WHERE user_id = ? AND is_active = 1 ORDER BY name ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'templates' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'list_splash_templates':
            $stmt = $pdo->prepare("SELECT id, name FROM splash_templates WHERE user_id = ? AND is_active = 1 ORDER BY name ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'templates' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'list_swarmish_templates':
            $swEngine = new \App\Service\SwarmishEngine();
            $stmt = $pdo->prepare("SELECT id, name, target_type FROM swarmish_templates WHERE user_id = ? AND is_active = 1 ORDER BY name ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'templates' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'list_agentish_templates':
            $agEngine = new \App\Service\AgentishEngine();
            $stmt = $pdo->prepare("SELECT id, name, tool_profile, recipe_slug, kickstarter_id FROM agentish_templates WHERE user_id = ? AND is_active = 1 ORDER BY name ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'templates' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'list_kickstarters':
            $kickstarters = [];
            try {
                $stmt = $pdo->prepare("SELECT id, slug, title, description, fields_json, prompt_template, is_default FROM chatty_kickstarters WHERE user_id = ? AND is_enabled = 1 ORDER BY is_default DESC, id ASC");
                $stmt->execute([$userId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $kr) {
                    $kr['id'] = (int)$kr['id'];
                    $kr['is_default'] = (bool)$kr['is_default'];
                    $kr['fields'] = json_decode((string)($kr['fields_json'] ?? '[]'), true) ?: [];
                    unset($kr['fields_json']);
                    $kickstarters[] = $kr;
                }
            } catch (\Throwable $e) {}
            echo json_encode(['success' => true, 'kickstarters' => $kickstarters]);
            break;

        case 'search_narseq_pdf_refs':
            $mode = strtolower(trim((string)($_GET['mode'] ?? $data['mode'] ?? 'sequence')));
            $q    = trim((string)($_GET['q'] ?? $data['q'] ?? ''));

            if ($mode === 'map_run') {
                if ($q !== '') {
                    $st = $pdo->prepare("
                        SELECT id, note, entity_type, created_at
                        FROM map_runs
                        WHERE entity_type = 'sketches' AND (note LIKE ? OR id = ?)
                        ORDER BY (id = ?) DESC, id DESC
                        LIMIT 30
                    ");
                    $st->execute(["%{$q}%", (int)$q, (int)$q]);
                } else {
                    $st = $pdo->query("
                        SELECT id, note, entity_type, created_at
                        FROM map_runs
                        WHERE entity_type = 'sketches'
                        ORDER BY id DESC
                        LIMIT 30
                    ");
                }
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
                $counts = [];
                if (!empty($rows)) {
                    $ids = array_map(fn($r) => (int)$r['id'], $rows);
                    $in  = implode(',', array_fill(0, count($ids), '?'));
                    $cSt = $pdo->prepare("SELECT map_run_id, COUNT(*) AS cnt FROM frames WHERE map_run_id IN ({$in}) GROUP BY map_run_id");
                    $cSt->execute($ids);
                    foreach ($cSt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $counts[(int)$c['map_run_id']] = (int)$c['cnt'];
                    }
                }
                $items = array_map(fn($r) => [
                    'id'    => (int)$r['id'],
                    'label' => $r['note'] ?: 'No note',
                    'meta'  => substr((string)$r['created_at'], 0, 10) . ' · ' . ($counts[(int)$r['id']] ?? 0) . ' fr',
                ], $rows);
            } else {
                if ($q !== '') {
                    $st = $pdo->prepare("
                        SELECT id, name, JSON_LENGTH(sequence_data) AS item_count, created_at
                        FROM narrative_sequences
                        WHERE (name LIKE ? OR description LIKE ? OR id = ?)
                        ORDER BY (id = ?) DESC, id DESC
                        LIMIT 30
                    ");
                    $st->execute(["%{$q}%", "%{$q}%", (int)$q, (int)$q]);
                } else {
                    $st = $pdo->query("
                        SELECT id, name, JSON_LENGTH(sequence_data) AS item_count, created_at
                        FROM narrative_sequences
                        ORDER BY id DESC
                        LIMIT 30
                    ");
                }
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
                $items = array_map(fn($r) => [
                    'id'    => (int)$r['id'],
                    'label' => $r['name'] ?: 'Untitled Sequence',
                    'meta'  => substr((string)($r['created_at'] ?? ''), 0, 10) . ' · ' . (int)($r['item_count'] ?? 0) . ' items',
                ], $rows);
            }

            echo json_encode(['success' => true, 'mode' => $mode, 'items' => $items]);
            break;

        case 'list_narseq_pdf_refs':
            $seqs = $pdo->query("
                SELECT id, name, JSON_LENGTH(sequence_data) AS item_count
                FROM narrative_sequences
                ORDER BY id DESC
                LIMIT 100
            ")->fetchAll(PDO::FETCH_ASSOC);
            $mapRuns = $pdo->query("
                SELECT mr.id, mr.note, mr.entity_type,
                       (SELECT COUNT(*) FROM frames f WHERE f.map_run_id = mr.id) AS frame_count
                FROM map_runs mr
                WHERE mr.entity_type = 'sketches'
                ORDER BY mr.id DESC
                LIMIT 100
            ")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'sequences' => $seqs, 'map_runs' => $mapRuns]);
            break;

        case 'list_comic_publish_refs':
            $seriesList = $pdo->query("SELECT id, title, pdf_layout, pdf_page_size, status FROM cinemagic_series ORDER BY id DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
            $cmList = $pdo->query("SELECT id, name FROM cinemagics ORDER BY id DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
            $catList = $pdo->query("SELECT id, name FROM narrative_sequence_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'series' => $seriesList, 'cinemagics' => $cmList, 'categories' => $catList]);
            break;

        case 'list_frame_provider_config':
            $eps = $pdo->query("SELECT id, endpoint_code, provider_name FROM worker_img_api_endpoint WHERE is_enabled = 1 ORDER BY provider_name ASC, endpoint_code ASC")->fetchAll(PDO::FETCH_ASSOC);
            $defs = $pdo->query("SELECT d.scope, d.endpoint_id, d.model_override, d.width_override, d.height_override, e.provider_name, e.endpoint_code FROM worker_img_provider_default d JOIN worker_img_api_endpoint e ON e.id = d.endpoint_id")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'endpoints' => $eps, 'defaults' => $defs]);
            break;

        case 'list_md_docs':
            $cats = $pdo->query("SELECT id, name FROM documentation_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            $docs = $pdo->query("
                SELECT d.id, d.name, d.category_id, c.name AS category_name, d.type, CHAR_LENGTH(d.content) AS content_len
                FROM documentations d
                LEFT JOIN documentation_categories c ON c.id = d.category_id
                WHERE d.is_active = 1
                ORDER BY d.id DESC
            ")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'categories' => $cats, 'docs' => $docs]);
            break;

        case 'get_md_doc':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            if ($id <= 0) throw new Exception("Valid 'id' required.");
            $stmt = $pdo->prepare("
                SELECT d.id, d.name, d.category_id, c.name AS category_name, d.type, d.content
                FROM documentations d
                LEFT JOIN documentation_categories c ON c.id = d.category_id
                WHERE d.id = ? AND d.is_active = 1
                LIMIT 1
            ");
            $stmt->execute([$id]);
            $doc = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode($doc ? ['success' => true, 'doc' => $doc] : ['error' => "MD Document #{$id} not found."]);
            break;

        // ── Cloned Scheduler Forge — Logs viewer (read-only) ────────────────
        // Same table/file access as scheduler_forge_api.php's list_log_files /
        // fetch_log_file actions. WTF only ever reads here — no writes, no
        // deletes, no admin actions on logs.
        case 'list_log_files':
            clearstatcache(true);
            $rootDir = dirname(__DIR__);
            $wtfLogsDir = $rootDir . '/wtflogs';
            $sysLogsDir = $rootDir . '/logs';

            $collect = function (string $dir, string $prefix, bool $excludeErr): array {
                if (!is_dir($dir)) return [];
                $out = [];
                foreach (scandir($dir) ?: [] as $f) {
                    $full = $dir . '/' . $f;
                    if (!is_file($full) || !preg_match('/\.log$/i', $f)) continue;
                    if ($excludeErr && stripos($f, 'err') !== false) continue;
                    $out[] = ['rel' => $prefix . $f, 'mtime' => (int)@filemtime($full)];
                }
                return $out;
            };

            $combined = array_merge(
                $collect($sysLogsDir, 'logs/', true),
                $collect($wtfLogsDir, 'wtflogs/', false)
            );
            usort($combined, fn($a, $b) => ($b['mtime'] <=> $a['mtime']) ?: strcmp($a['rel'], $b['rel']));
            $files = array_map(fn($x) => $x['rel'], $combined);

            echo json_encode(['success' => true, 'files' => $files]);
            break;

        case 'fetch_log_file':
            $rawFile = trim((string)($_GET['file'] ?? $data['file'] ?? ''));
            $rootDir = dirname(__DIR__);
            $filepath = '';

            if (str_starts_with($rawFile, 'wtflogs/')) {
                $filepath = $rootDir . '/wtflogs/' . basename(substr($rawFile, 8));
            } elseif (str_starts_with($rawFile, 'logs/')) {
                $filepath = $rootDir . '/logs/' . basename(substr($rawFile, 5));
            } else {
                $bn = basename($rawFile);
                if ($bn !== '' && is_file($rootDir . '/wtflogs/' . $bn)) {
                    $filepath = $rootDir . '/wtflogs/' . $bn;
                } elseif ($bn !== '') {
                    $filepath = $rootDir . '/logs/' . $bn;
                }
            }

            if ($filepath === '' || !is_file($filepath)) {
                echo json_encode(['success' => true, 'content' => "[Info] No valid log file found yet."]);
            } else {
                $lines = wtfTailFile($filepath, 200);
                echo json_encode(['success' => true, 'content' => implode("\n", $lines)]);
            }
            break;

        // ── Cloned Scheduler Forge — Global Locks manager ───────────────────
        // Same table access as scheduler_forge_api.php's get_global_locks /
        // release_lock / cleanup_locks actions, reusing App\Core\TaskLockManager
        // so lock semantics (owner tokens, force-release, expiry) stay
        // identical to the scheduler's own UI — no separate lock logic here.
        case 'get_global_locks':
            $stmt = $pdo->query("
                SELECT l.id, l.task_id, l.lock_key, l.acquired_at, l.expires_at, l.pid, l.hostname, l.status, l.run_id, t.name as task_name,
                TIMESTAMPDIFF(SECOND, l.acquired_at, NOW()) as age_seconds,
                TIMESTAMPDIFF(SECOND, NOW(), l.expires_at) as ttl_seconds
                FROM task_locks l
                LEFT JOIN scheduled_tasks t ON l.task_id = t.id
                WHERE l.status = 'active'
                ORDER BY l.acquired_at DESC
            ");
            $locks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'locks' => $locks]);
            break;

        case 'release_lock':
            $lockManager = new TaskLockManager();
            $lockId = (int)($data['lock_id'] ?? 0);
            $ok = $lockManager->forceReleaseLock($lockId);
            echo json_encode(['success' => (bool)$ok]);
            break;

        case 'cleanup_locks':
            $lockManager = new TaskLockManager();
            $count = $lockManager->cleanupExpiredLocks();
            echo json_encode(['success' => true, 'count' => $count]);
            break;

        case 'scheduler_heartbeat':
            $stmt = $pdo->query("SELECT last_seen FROM scheduler_heartbeat WHERE id = 1");
            $heartbeat = $stmt->fetchColumn();
            echo json_encode([
                'success' => true,
                'last_seen' => $heartbeat,
                'server_time' => gmdate('Y-m-d H:i:s'),
            ]);
            break;

        default:
            echo json_encode(['error' => "Unknown action '{$action}'"]);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}