<?php
// public/splash_api.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/SplashEngine.php';
require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';

use App\Service\SplashEngine;

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { echo json_encode(['error' => 'Unauthorized']); exit; }

global $pdo;

// Zero-touch migrations for Async, Overrides & Fallback Models
try { $pdo->exec("ALTER TABLE splash_templates ADD COLUMN global_model_override VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_templates ADD COLUMN global_fallback_model VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_templates ADD COLUMN auto_advance TINYINT(1) DEFAULT 1"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_template_roles ADD COLUMN model_override VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_template_roles ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_runs ADD COLUMN auto_advance TINYINT(1) DEFAULT 1"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_runs ADD COLUMN is_generating TINYINT(1) DEFAULT 0"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_runs ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE splash_run_roles ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}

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

$engine = new SplashEngine();

try {
    switch ($action) {
        case 'list_generators':
            $stmt = $pdo->prepare("SELECT id, config_id, title FROM generator_config WHERE (user_id = ? OR is_public = 1) AND active = 1 ORDER BY title ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'generators' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'list_templates':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
            $result = $engine->listTemplatesPaged($userId, $page, $limit);
            echo json_encode(['success' => true] + $result);
            break;

        case 'get_template':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $tpl = $engine->getTemplate($userId, $id);
            echo json_encode($tpl ? ['success' => true, 'template' => $tpl] : ['error' => 'Not found']);
            break;

        case 'save_template':
            $tpl = $engine->saveTemplate($userId, $data['template'] ?? []);
            echo json_encode(['success' => true, 'template' => $tpl]);
            break;

        case 'copy_template':
            $id = (int)($data['id'] ?? 0);
            $newTpl = $engine->copyTemplate($userId, $id);
            echo json_encode(['success' => true, 'template' => $newTpl]);
            break;

        case 'delete_template':
            $id = (int)($data['id'] ?? 0);
            $engine->deleteTemplate($userId, $id);
            echo json_encode(['success' => true]);
            break;

        case 'list_runs':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
            $result = $engine->listRunsPaged($userId, $page, $limit);
            echo json_encode(['success' => true] + $result);
            break;

        case 'get_run':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $run = $engine->getRun($userId, $id);
            if ($run) {
                try {
                    $tel = \App\Service\PolliTelemetry::getInstance();
                    $tel->syncIfStale(20);
                    $bd = $tel->getSplashRunBreakdown($id, $run['created_at'] ?? null, $run['finished_at'] ?? null);
                    $run['polli_summary'] = $bd['run_summary'];
                    $run['polli_requests'] = $bd['requests'];
                    foreach ($run['roles'] as &$rr) {
                        $rr['polli'] = $bd['by_role'][(int)$rr['sort_order']] ?? null;
                    }
                    unset($rr);
                } catch (\Throwable $e) {}
            }
            echo json_encode($run ? ['success' => true, 'run' => $run] : ['error' => 'Not found']);
            break;

        case 'sync_polli_usage':
            $force = !isset($data['force']) || !empty($data['force']);
            $tel = \App\Service\PolliTelemetry::getInstance();
            $syncRes = $tel->syncUsage($force, 500);
            echo json_encode(['success' => true, 'sync' => $syncRes]);
            break;

        case 'start_run':
            $templateId = (int)($data['template_id'] ?? 0);
            $sourceText = $data['source_text'] ?? '';
            $title = $data['title'] ?? null;
            
            $run = $engine->startRun($userId, $templateId, $sourceText, $title);
            
            // If the run was set to auto_advance, trigger the background task immediately
            if (!empty($run['auto_advance'])) {
                $pdo->prepare("UPDATE splash_runs SET is_generating=1 WHERE id=? AND user_id=?")->execute([$run['id'], $userId]);
                
                $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
                $ch = curl_init($pyapiUrl . '/aiprovider/splash_bg');
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['run_id' => $run['id'], 'user_id' => $userId]));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                curl_exec($ch);
                curl_close($ch);
            }
            
            echo json_encode(['success' => true, 'run' => $engine->getRun($userId, $run['id'])]);
            break;

        case 'trigger_next_role':
            $runId = (int)($data['run_id'] ?? 0);
            
            // Lock UI and trigger background pipeline
            $pdo->prepare("UPDATE splash_runs SET is_generating=1 WHERE id=? AND user_id=?")->execute([$runId, $userId]);
            try {
                require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
                $swSync = new \App\Service\SwarmishEngine();
                $swSync->syncSplashProgressToItem($runId);
                $swSync->syncSplashStatusToWtf($runId, "Splash #{$runId} triggered next role...");
            } catch (\Throwable $e) {}
            
            $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
            $ch = curl_init($pyapiUrl . '/aiprovider/splash_bg');
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['run_id' => $runId, 'user_id' => $userId]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_exec($ch);
            curl_close($ch);

            echo json_encode(['success' => true, 'status' => 'processing']);
            break;

        case 'resume_run':
            $runId = (int)($data['run_id'] ?? $_GET['run_id'] ?? 0);
            $run = $engine->resumeRun($userId, $runId);
            try {
                require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
                $swSync = new \App\Service\SwarmishEngine();
                $swSync->syncSplashProgressToItem($runId);
                $swSync->syncSplashStatusToWtf($runId, "Splash #{$runId} resumed from Splash UI.");
            } catch (\Throwable $e) {}
            
            if (!empty($run['auto_advance'])) {
                $pdo->prepare("UPDATE splash_runs SET is_generating=1 WHERE id=? AND user_id=?")->execute([$runId, $userId]);
                
                $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
                $ch = curl_init($pyapiUrl . '/aiprovider/splash_bg');
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['run_id' => $runId, 'user_id' => $userId]));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                curl_exec($ch);
                curl_close($ch);
            }
            
            echo json_encode(['success' => true, 'run' => $engine->getRun($userId, $runId)]);
            break;

        case 'rollback_to_role':
            $runId = (int)($data['run_id'] ?? 0);
            $sortOrder = (int)($data['sort_order'] ?? 0);
            $extraInstructions = (string)($data['extra_instructions'] ?? '');
            $modelOverride = array_key_exists('model_override', $data) ? (string)$data['model_override'] : null;
            $fallbackModel = array_key_exists('fallback_model', $data) ? (string)$data['fallback_model'] : null;
            $run = $engine->rollbackToRole($userId, $runId, $sortOrder, $extraInstructions, $modelOverride, $fallbackModel);
            try {
                require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
                $swSync = new \App\Service\SwarmishEngine();
                $swSync->syncSplashProgressToItem($runId);
                $swSync->syncSplashStatusToWtf($runId, "Splash #{$runId} rolled back & rerun from Splash UI.");
            } catch (\Throwable $e) {}
            if (!empty($run['auto_advance'])) {
                $pdo->prepare("UPDATE splash_runs SET is_generating=1 WHERE id=? AND user_id=?")->execute([$runId, $userId]);
                $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
                $ch = curl_init($pyapiUrl . '/aiprovider/splash_bg');
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['run_id' => $runId, 'user_id' => $userId]));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                curl_exec($ch);
                curl_close($ch);
            }
            echo json_encode(['success' => true, 'run' => $engine->getRun($userId, $runId)]);
            break;

        case 'ai_wire':
            $templateId = (int)($data['template_id'] ?? 0);
            $model = trim((string)($data['model'] ?? 'openai'));
            $instruction = trim((string)($data['instruction'] ?? ''));
            $curNodes = $data['nodes'] ?? [];
            $curLinks = $data['links'] ?? [];

            if ($instruction === '') throw new Exception('Please enter wiring instructions.');
            if (!is_array($curNodes) || empty($curNodes)) throw new Exception('No nodes provided.');

            // Hydrate brief role/generator context so the AI knows each role's actual purpose
            $roleSummaries = [];
            $tpl = $templateId > 0 ? $engine->getTemplate($userId, $templateId) : null;
            if ($tpl && !empty($tpl['roles'])) {
                $cfgIds = array_values(array_unique(array_filter(array_map(fn($r) => $r['generator_config_id'] ?? '', $tpl['roles']))));
                $cfgMap = [];
                if (!empty($cfgIds)) {
                    $ph = implode(',', array_fill(0, count($cfgIds), '?'));
                    $gSt = $pdo->prepare("SELECT config_id, title, system_role FROM generator_config WHERE config_id IN ({$ph})");
                    $gSt->execute($cfgIds);
                    foreach ($gSt->fetchAll(PDO::FETCH_ASSOC) as $gr) {
                        $cfgMap[$gr['config_id']] = $gr;
                    }
                }
                foreach ($tpl['roles'] as $r) {
                    $cid = $r['generator_config_id'] ?? '';
                    $g = $cfgMap[$cid] ?? null;
                    $roleSummaries[] = [
                        'node_id' => (int)$r['sort_order'] + 1,
                        'role_name' => $r['role_name'],
                        'config_title' => $g['title'] ?? $cid,
                        'system_role_preview' => mb_substr(preg_replace('/\s+/', ' ', (string)($g['system_role'] ?? '')), 0, 260, 'UTF-8'),
                        'prompt_instructions' => mb_substr(preg_replace('/\s+/', ' ', (string)($r['prompt_instructions'] ?? '')), 0, 200, 'UTF-8'),
                    ];
                }
            }

            $compactNodes = array_map(fn($n) => [
                'id' => (int)$n['id'],
                'title' => $n['title'] ?? ('Node ' . $n['id']),
                'is_source' => !empty($n['is_source']),
                'inputs' => $n['inputs'] ?? [],
                'outputs' => $n['outputs'] ?? [],
            ], $curNodes);

            $sysPrompt = "You are a SAGE Splash Visual Wiring Architect.\n"
                . "Your job is to return valid JSON wiring (`nodes` slots + `links`) for a Splash Writers' Room template based on the user's request.\n\n"
                . "RULES:\n"
                . "1. Keep all existing node IDs (`0` = Source Lore, `1..N` = Roles). Do NOT add or remove nodes.\n"
                . "2. You may customize each role node's `inputs` (each `{\"name\": \"...\", \"type\": \"source|draft|script|characters|audit|sketches|text\"}`) and `outputs` (usually keep 1 output `output_draft` unless the user explicitly asks to split outputs into multiple `=== BOX: ===` ports; keep the final role as 1 output!).\n"
                . "3. Remember: at runtime, any node with >=1 incoming link receives ONLY its wired inputs; a node with 0 incoming links falls back to classic previous-step mode.\n"
                . "4. Every link in `links` must have `{\"from\": <node_id>, \"fromSlot\": <0-based output idx>, \"to\": <node_id>, \"toSlot\": <0-based input idx>}` with `from != to`, valid slot bounds, and no duplicate `(to, toSlot)`.\n"
                . "5. Output ONLY raw valid JSON matching:\n"
                . "{\"summary\": \"1-2 sentence explanation\", \"nodes\": [{\"id\": 0, \"inputs\": [], \"outputs\": [...]}], \"links\": [{\"from\": 0, \"fromSlot\": 0, \"to\": 1, \"toSlot\": 0}]}";

            $userMsg = "ROLE DESCRIPTIONS:\n" . json_encode($roleSummaries, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                . "\n\nCURRENT NODES:\n" . json_encode($compactNodes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                . "\n\nCURRENT LINKS:\n" . json_encode($curLinks, JSON_UNESCAPED_UNICODE)
                . "\n\nUSER WIRING REQUEST:\n" . $instruction;

            global $spw;
            $raw = $spw->getAIProvider()->sendMessage($model, [
                ['role' => 'system', 'content' => $sysPrompt],
                ['role' => 'user', 'content' => $userMsg],
            ], ['jsonMode' => true, 'temperature' => 0.2, 'max_tokens' => 16384, 'timeout' => 180]);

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

            // Merge returned slots back onto original nodes (preserving role_id, sort_order, title, color)
            $aiNodeMap = [];
            foreach (($parsed['nodes'] ?? []) as $an) {
                if (isset($an['id'])) $aiNodeMap[(int)$an['id']] = $an;
            }
            $allowedTypes = ['source', 'draft', 'script', 'characters', 'audit', 'sketches', 'text'];
            $finalNodes = [];
            $curY = 24;
            $nodeSlotCounts = [];
            foreach ($curNodes as $orig) {
                $nid = (int)$orig['id'];
                $aiN = $aiNodeMap[$nid] ?? null;
                if (empty($orig['is_source']) && $aiN) {
                    if (!empty($aiN['inputs']) && is_array($aiN['inputs'])) {
                        $orig['inputs'] = array_values(array_map(fn($sl) => [
                            'name' => preg_replace('/[^a-z0-9_-]/', '_', strtolower(trim((string)($sl['name'] ?? 'input')))) ?: 'input',
                            'type' => in_array($sl['type'] ?? '', $allowedTypes, true) ? $sl['type'] : 'text',
                        ], $aiN['inputs']));
                    }
                    if (!empty($aiN['outputs']) && is_array($aiN['outputs'])) {
                        $orig['outputs'] = array_values(array_map(fn($sl) => [
                            'name' => preg_replace('/[^a-z0-9_-]/', '_', strtolower(trim((string)($sl['name'] ?? 'output')))) ?: 'output',
                            'type' => in_array($sl['type'] ?? '', $allowedTypes, true) ? $sl['type'] : 'draft',
                        ], $aiN['outputs']));
                    }
                }
                $orig['x'] = 55;
                $orig['y'] = $curY;
                $rowsCnt = max(count($orig['inputs'] ?? []), count($orig['outputs'] ?? []), 1);
                $h = 34 + 8 + ($rowsCnt * 28) + (($rowsCnt - 1) * 4) + (!empty($orig['is_source']) ? 10 : 42);
                $curY += $h + 46;

                $nodeSlotCounts[$nid] = ['in' => count($orig['inputs'] ?? []), 'out' => count($orig['outputs'] ?? [])];
                $finalNodes[] = $orig;
            }

            // Validate & deduplicate links
            $finalLinks = [];
            $seenTargetSlots = [];
            $lid = 1000;
            foreach ((array)$parsed['links'] as $lk) {
                $from = (int)($lk['from'] ?? -1);
                $to = (int)($lk['to'] ?? -1);
                $fromSlot = (int)($lk['fromSlot'] ?? 0);
                $toSlot = (int)($lk['toSlot'] ?? 0);
                if ($from === $to || !isset($nodeSlotCounts[$from]) || !isset($nodeSlotCounts[$to])) continue;
                if ($fromSlot < 0 || $fromSlot >= $nodeSlotCounts[$from]['out']) continue;
                if ($toSlot < 0 || $toSlot >= $nodeSlotCounts[$to]['in']) continue;
                $tKey = "{$to}_{$toSlot}";
                if (isset($seenTargetSlots[$tKey])) continue;
                $seenTargetSlots[$tKey] = true;
                $finalLinks[] = ['id' => $lid++, 'from' => $from, 'fromSlot' => $fromSlot, 'to' => $to, 'toSlot' => $toSlot];
            }

            echo json_encode([
                'success' => true,
                'summary' => (string)($parsed['summary'] ?? ('Applied ' . count($finalLinks) . ' AI wire(s).')),
                'nodes' => $finalNodes,
                'links' => $finalLinks,
            ]);
            break;

        case 'save_wiring':
            $templateId = (int)($data['template_id'] ?? 0);
            $wiring = $data['wiring'] ?? [];
            $wiringArr = is_string($wiring) ? (json_decode($wiring, true) ?: []) : (is_array($wiring) ? $wiring : []);
            $wiringJson = is_string($wiring) ? $wiring : json_encode($wiringArr, JSON_UNESCAPED_UNICODE);
            $pdo->prepare("UPDATE splash_templates SET wiring_json = ? WHERE id = ? AND user_id = ?")
                ->execute([$wiringJson, $templateId, $userId]);

            $tplCheck = $engine->getTemplate($userId, $templateId);
            if ($tplCheck) {
                $srcOrders = [];
                foreach ($wiringArr['links'] ?? [] as $lk) {
                    if ((int)($lk['from'] ?? -1) === 0 && (int)($lk['to'] ?? 0) > 0) {
                        $srcOrders[] = (int)$lk['to'] - 1;
                    }
                }
                $pdo->prepare("UPDATE splash_template_roles SET receive_source = 0 WHERE template_id = ?")->execute([$templateId]);
                if (!empty($srcOrders)) {
                    $srcOrders = array_values(array_unique($srcOrders));
                    $ph = implode(',', array_fill(0, count($srcOrders), '?'));
                    $pdo->prepare("UPDATE splash_template_roles SET receive_source = 1 WHERE template_id = ? AND sort_order IN ({$ph})")
                        ->execute(array_merge([$templateId], $srcOrders));
                }
            }
            echo json_encode(['success' => true]);
            break;

        case 'export_template_blueprint':
            $templateId = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $incCfgRaw = $_GET['include_configs'] ?? $data['include_configs'] ?? 1;
            $incSpecRaw = $_GET['include_spec'] ?? $data['include_spec'] ?? 1;
            $includeConfigs = !in_array($incCfgRaw, [0, '0', false, 'false', ''], true);
            $includeSpec = !in_array($incSpecRaw, [0, '0', false, 'false', ''], true);
            $tpl = $engine->getTemplate($userId, $templateId);
            if (!$tpl) throw new Exception("Splash template #{$templateId} not found.");

            $wiringObj = !empty($tpl['wiring_json']) ? json_decode((string)$tpl['wiring_json'], true) : null;
            $hasCustomWiring = !empty($wiringObj['nodes']);
            if (!$hasCustomWiring) {
                $wiringObj = sageDefaultSplashWiring($tpl);
            }

            $genConfigs = [];
            if ($includeConfigs) {
                $cfgIds = array_values(array_unique(array_filter(array_map(fn($r) => $r['generator_config_id'] ?? '', $tpl['roles'] ?? []))));
                if (!empty($cfgIds)) {
                    $ph = implode(',', array_fill(0, count($cfgIds), '?'));
                    $gSt = $pdo->prepare("SELECT id, config_id, user_id, title, model, system_role, instructions, parameters, output_schema, examples FROM generator_config WHERE config_id IN ({$ph}) ORDER BY id ASC");
                    $gSt->execute($cfgIds);
                    foreach ($gSt->fetchAll(PDO::FETCH_ASSOC) as $gRow) {
                        $gRow['instructions'] = json_decode((string)($gRow['instructions'] ?? '[]'), true) ?: [];
                        $gRow['parameters'] = json_decode((string)($gRow['parameters'] ?? '{}'), true) ?: [];
                        $gRow['output_schema'] = json_decode((string)($gRow['output_schema'] ?? '[]'), true) ?: [];
                        $genConfigs[$gRow['config_id']] = $gRow;
                    }
                }
            }

            $blueprint = [
                'exported_at' => gmdate('Y-m-d H:i:s') . ' UTC',
                'splash_template' => [
                    'id' => (int)$tpl['id'],
                    'name' => $tpl['name'],
                    'description' => $tpl['description'],
                    'global_model_override' => $tpl['global_model_override'] ?? null,
                    'auto_advance' => (int)($tpl['auto_advance'] ?? 1),
                    'has_saved_wiring' => $hasCustomWiring,
                    'roles' => array_map(fn($r) => [
                        'id' => (int)$r['id'],
                        'sort_order' => (int)$r['sort_order'],
                        'node_id' => (int)$r['sort_order'] + 1,
                        'role_name' => $r['role_name'],
                        'generator_config_id' => $r['generator_config_id'],
                        'model_override' => $r['model_override'] ?? null,
                        'prompt_instructions' => $r['prompt_instructions'] ?? '',
                    ], $tpl['roles'] ?? []),
                    'wiring_json' => $wiringObj,
                ],
                'generator_configs' => $genConfigs,
            ];

            $md = "# SAGE Splash Room Blueprint: {$tpl['name']} (ID #{$tpl['id']})\n\n";
            if ($includeSpec) $md .= sageBuildWiringSpecMarkdown() . "\n\n";
            $md .= "## Full Splash Blueprint JSON\n\n```json\n" . json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n```\n";

            echo json_encode(['success' => true, 'filename' => "splash_blueprint_{$tpl['id']}.md", 'markdown' => $md, 'blueprint' => $blueprint]);
            break;

        case 'stop_waiting':
            $runId = (int)($data['run_id'] ?? 0);
            if ($runId > 0) {
                $engine->cancelRun($userId, $runId);
                try {
                    require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
                    (new \App\Service\SwarmishEngine())->syncSplashProgressToItem($runId);
                } catch (\Throwable $e) {}
            }
            echo json_encode(['success' => true]);
            break;

        case 'cancel_run':
            $id = (int)($data['id'] ?? 0);
            $engine->cancelRun($userId, $id);
            if ($id > 0) {
                try {
                    require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
                    (new \App\Service\SwarmishEngine())->syncSplashProgressToItem($id);
                } catch (\Throwable $e) {}
            }
            echo json_encode(['success' => true]);
            break;

        default:
            echo json_encode(['error' => "Unknown action '{$action}'"]);
    }
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}