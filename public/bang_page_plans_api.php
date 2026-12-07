<?php
/**
 * public/bang_page_plans_api.php
 * Lean, high-speed API for BANG! Page Panel Plans (narrative_sequence_panel_configs)
 * and Reusable Page Templates / Template Packs (bang_page_templates).
 */
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

use App\Core\FramesManager;
use App\Core\SpwBase;

$spw = SpwBase::getInstance();
$pdo = $spw->getPDO();

_ensurePanelConfigsTable($pdo);
_ensureTemplatesTable($pdo);

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {

        // ═════════════════════════════════════════════════════════════════════
        // PAGE TEMPLATES & TEMPLATE PACKS CRUD
        // ═════════════════════════════════════════════════════════════════════

        case 'list_templates': {
            $q          = trim($_GET['q'] ?? '');
            $pack       = trim($_GET['pack_name'] ?? '');
            $panelCount = isset($_GET['panel_count']) && $_GET['panel_count'] !== '' ? (int)$_GET['panel_count'] : 0;

            $where  = ['1=1'];
            $params = [];

            if ($q !== '') {
                $where[]  = '(name LIKE ? OR template_key LIKE ? OR pack_name LIKE ? OR description LIKE ?)';
                $like     = "%$q%";
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
            if ($pack !== '') {
                $where[]  = 'pack_name = ?';
                $params[] = $pack;
            }
            if ($panelCount > 0) {
                $where[]  = 'panel_count = ?';
                $params[] = $panelCount;
            }

            $wc = implode(' AND ', $where);
            $stmt = $pdo->prepare("
                SELECT *
                FROM bang_page_templates
                WHERE $wc
                ORDER BY pack_name ASC, panel_count ASC, name ASC, id ASC
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as &$r) {
                $r['id']            = (int)$r['id'];
                $r['panel_count']   = (int)$r['panel_count'];
                $r['canvas_width']  = (int)$r['canvas_width'];
                $r['canvas_height'] = (int)$r['canvas_height'];
                $r['stroke_width']  = (float)$r['stroke_width'];
                $r['is_system']     = (int)$r['is_system'];
                $tData = json_decode($r['template_json'], true) ?: [];
                $r['items'] = $tData['items'] ?? [];
                $val = _validateTemplateItems($r['items'], $r['canvas_width'], $r['canvas_height']);
                $r['errors']   = $val['errors'];
                $r['warnings'] = $val['warnings'];
                unset($r['template_json']);
            }
            unset($r);

            $packs = $pdo->query("SELECT DISTINCT pack_name FROM bang_page_templates WHERE pack_name IS NOT NULL AND pack_name != '' ORDER BY pack_name ASC")->fetchAll(PDO::FETCH_COLUMN);

            echo json_encode([
                'success'   => true,
                'templates' => $rows,
                'packs'     => $packs,
            ]);
            break;
        }

        case 'get_template': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT * FROM bang_page_templates WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Template not found');

            $tData = json_decode($row['template_json'], true) ?: [];
            $items = $tData['items'] ?? [];
            $val   = _validateTemplateItems($items, (int)$row['canvas_width'], (int)$row['canvas_height']);

            $row['id']            = (int)$row['id'];
            $row['panel_count']   = (int)$row['panel_count'];
            $row['canvas_width']  = (int)$row['canvas_width'];
            $row['canvas_height'] = (int)$row['canvas_height'];
            $row['stroke_width']  = (float)$row['stroke_width'];
            $row['items']         = $items;

            echo json_encode([
                'success'  => true,
                'template' => $row,
                'errors'   => $val['errors'],
                'warnings' => $val['warnings'],
            ]);
            break;
        }

        case 'save_template': {
            $id          = (int)($_POST['id'] ?? 0);
            $templateKey = trim($_POST['template_key'] ?? '');
            $name        = trim($_POST['name'] ?? '');
            $packName    = trim($_POST['pack_name'] ?? 'Custom') ?: 'Custom';
            $description = trim($_POST['description'] ?? '');
            $canvasW     = max(64, (int)($_POST['canvas_width'] ?? 1024));
            $canvasH     = max(64, (int)($_POST['canvas_height'] ?? 1536));
            $bgColor     = trim($_POST['bg_color'] ?? '#000000');
            $borderStyle = trim($_POST['border_style'] ?? 'borderless');
            $strokeColor = trim($_POST['stroke_color'] ?? '#222222');
            $strokeWidth = (float)($_POST['stroke_width'] ?? 2.0);
            $itemsRaw    = $_POST['items_json'] ?? '[]';

            if ($name === '') throw new Exception('Template name is required');
            if ($templateKey === '') {
                $templateKey = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', $name));
                $templateKey = trim($templateKey, '_') ?: ('tpl_' . time());
            } else {
                $templateKey = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $templateKey);
            }

            $decodedItems = json_decode($itemsRaw, true);
            if (!is_array($decodedItems)) {
                throw new Exception('Invalid items JSON');
            }
            if (isset($decodedItems['items']) && is_array($decodedItems['items'])) {
                $decodedItems = $decodedItems['items'];
            }

            $cleanItems = _normalizeTemplateItems($decodedItems);
            $panelCount = count(array_filter($cleanItems, fn($it) => ($it['type'] ?? 'panel') === 'panel'));
            if ($panelCount <= 0) {
                throw new Exception('Template must contain at least 1 panel slot');
            }

            $templateJson = json_encode([
                'template_key' => $templateKey,
                'canvas'       => ['w' => $canvasW, 'h' => $canvasH, 'bg' => $bgColor],
                'border_style' => $borderStyle,
                'stroke_color' => $strokeColor,
                'stroke_width' => $strokeWidth,
                'items'        => $cleanItems,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE bang_page_templates
                    SET template_key = ?, name = ?, pack_name = ?, description = ?,
                        panel_count = ?, canvas_width = ?, canvas_height = ?,
                        bg_color = ?, border_style = ?, stroke_color = ?, stroke_width = ?,
                        template_json = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $templateKey, $name, $packName, $description ?: null,
                    $panelCount, $canvasW, $canvasH,
                    $bgColor, $borderStyle, $strokeColor, $strokeWidth,
                    $templateJson, $id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO bang_page_templates (
                        template_key, name, pack_name, description, panel_count,
                        canvas_width, canvas_height, bg_color, border_style, stroke_color, stroke_width, template_json
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        name = VALUES(name),
                        pack_name = VALUES(pack_name),
                        description = VALUES(description),
                        panel_count = VALUES(panel_count),
                        canvas_width = VALUES(canvas_width),
                        canvas_height = VALUES(canvas_height),
                        bg_color = VALUES(bg_color),
                        border_style = VALUES(border_style),
                        stroke_color = VALUES(stroke_color),
                        stroke_width = VALUES(stroke_width),
                        template_json = VALUES(template_json),
                        id = LAST_INSERT_ID(id)
                ");
                $stmt->execute([
                    $templateKey, $name, $packName, $description ?: null, $panelCount,
                    $canvasW, $canvasH, $bgColor, $borderStyle, $strokeColor, $strokeWidth, $templateJson
                ]);
                $id = (int)$pdo->lastInsertId();
            }

            echo json_encode([
                'success' => true,
                'id'      => $id,
                'message' => "Saved template '$name'",
            ]);
            break;
        }

        case 'clone_template': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT * FROM bang_page_templates WHERE id = ?");
            $stmt->execute([$id]);
            $src = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$src) throw new Exception('Template not found');

            $newKey  = $src['template_key'] . '_copy_' . substr((string)time(), -4);
            $newName = $src['name'] . ' (Copy)';
            $pack    = $src['pack_name'] === 'Built-in Presets' ? 'Custom' : ($src['pack_name'] ?: 'Custom');

            $ins = $pdo->prepare("
                INSERT INTO bang_page_templates (
                    template_key, name, pack_name, description, panel_count,
                    canvas_width, canvas_height, bg_color, border_style, stroke_color, stroke_width, template_json, is_system
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
            ");
            $ins->execute([
                $newKey, $newName, $pack, $src['description'], (int)$src['panel_count'],
                (int)$src['canvas_width'], (int)$src['canvas_height'], $src['bg_color'],
                $src['border_style'], $src['stroke_color'], (float)$src['stroke_width'], $src['template_json']
            ]);

            echo json_encode([
                'success' => true,
                'id'      => (int)$pdo->lastInsertId(),
                'message' => "Cloned to '$newName'",
            ]);
            break;
        }

        case 'delete_template': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');
            $pdo->prepare("DELETE FROM bang_page_templates WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Template deleted']);
            break;
        }

        case 'import_template_pack': {
            $rawJson      = trim($_POST['json_text'] ?? '');
            $packOverride = trim($_POST['pack_name_override'] ?? '');
            $overwrite    = ($_POST['overwrite'] ?? '1') === '1';

            if ($rawJson === '') throw new Exception('Template JSON is empty');
            $decoded = json_decode($rawJson, true);
            if (!is_array($decoded)) throw new Exception('Invalid JSON: ' . json_last_error_msg());

            $defaultPack = $packOverride !== ''
                ? $packOverride
                : trim((string)($decoded['pack_name'] ?? $decoded['pack'] ?? 'Imported Pack'));
            if ($defaultPack === '') $defaultPack = 'Imported Pack';

            $templates = [];
            if (isset($decoded['templates']) && is_array($decoded['templates'])) {
                $templates = $decoded['templates'];
            } elseif (isset($decoded[0]) && is_array($decoded[0])) {
                $templates = $decoded;
            } elseif (isset($decoded['items']) || isset($decoded['slots']) || isset($decoded['panels'])) {
                $templates = [$decoded];
            } else {
                throw new Exception('JSON must contain a "templates" array, an array of templates, or a template object with "items"/"slots"');
            }

            if (empty($templates)) throw new Exception('No templates found in JSON');

            $savedCount = 0;
            $skippedCount = 0;
            $savedIds = [];

            foreach ($templates as $idx => $tpl) {
                if (!is_array($tpl)) continue;

                $rawItems = $tpl['items'] ?? $tpl['slots'] ?? $tpl['panels'] ?? [];
                if (!is_array($rawItems) || empty($rawItems)) {
                    $skippedCount++;
                    continue;
                }

                $cleanItems = _normalizeTemplateItems($rawItems);
                $panelCount = count(array_filter($cleanItems, fn($it) => ($it['type'] ?? 'panel') === 'panel'));
                if ($panelCount <= 0) {
                    $skippedCount++;
                    continue;
                }

                $name = trim((string)($tpl['name'] ?? $tpl['title'] ?? ''));
                $key  = trim((string)($tpl['template_key'] ?? $tpl['key'] ?? $tpl['id'] ?? ''));
                if ($name === '' && $key !== '') $name = $key;
                if ($name === '') $name = 'Template ' . ($idx + 1);
                if ($key === '') {
                    $key = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', $name));
                    $key = trim($key, '_') ?: ('tpl_' . time() . '_' . $idx);
                } else {
                    $key = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key);
                }

                $packName = $packOverride !== ''
                    ? $packOverride
                    : trim((string)($tpl['pack_name'] ?? $defaultPack));
                if ($packName === '') $packName = $defaultPack;

                $desc        = trim((string)($tpl['description'] ?? ''));
                $canvasW     = max(64, (int)($tpl['canvas']['w'] ?? $tpl['canvas_width'] ?? 1024));
                $canvasH     = max(64, (int)($tpl['canvas']['h'] ?? $tpl['canvas_height'] ?? 1536));
                $bgColor     = trim((string)($tpl['canvas']['bg'] ?? $tpl['bg_color'] ?? '#000000'));
                $borderStyle = trim((string)($tpl['border_style'] ?? 'borderless'));
                $strokeColor = trim((string)($tpl['stroke_color'] ?? '#222222'));
                $strokeWidth = isset($tpl['stroke_width']) ? (float)$tpl['stroke_width'] : 2.0;

                $tplJsonStr = json_encode([
                    'template_key' => $key,
                    'canvas'       => ['w' => $canvasW, 'h' => $canvasH, 'bg' => $bgColor],
                    'border_style' => $borderStyle,
                    'stroke_color' => $strokeColor,
                    'stroke_width' => $strokeWidth,
                    'items'        => $cleanItems,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $chk = $pdo->prepare("SELECT id FROM bang_page_templates WHERE template_key = ? LIMIT 1");
                $chk->execute([$key]);
                $existingId = $chk->fetchColumn();

                if ($existingId && !$overwrite) {
                    $skippedCount++;
                    continue;
                }

                if ($existingId) {
                    $pdo->prepare("
                        UPDATE bang_page_templates
                        SET name = ?, pack_name = ?, description = ?, panel_count = ?,
                            canvas_width = ?, canvas_height = ?, bg_color = ?,
                            border_style = ?, stroke_color = ?, stroke_width = ?, template_json = ?
                        WHERE id = ?
                    ")->execute([
                        $name, $packName, $desc ?: null, $panelCount,
                        $canvasW, $canvasH, $bgColor,
                        $borderStyle, $strokeColor, $strokeWidth, $tplJsonStr, (int)$existingId
                    ]);
                    $savedIds[] = (int)$existingId;
                } else {
                    $pdo->prepare("
                        INSERT INTO bang_page_templates (
                            template_key, name, pack_name, description, panel_count,
                            canvas_width, canvas_height, bg_color, border_style, stroke_color, stroke_width, template_json
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ")->execute([
                        $key, $name, $packName, $desc ?: null, $panelCount,
                        $canvasW, $canvasH, $bgColor, $borderStyle, $strokeColor, $strokeWidth, $tplJsonStr
                    ]);
                    $savedIds[] = (int)$pdo->lastInsertId();
                }
                $savedCount++;
            }

            echo json_encode([
                'success'   => true,
                'saved'     => $savedCount,
                'skipped'   => $skippedCount,
                'saved_ids' => $savedIds,
                'message'   => "Imported $savedCount template(s) into '$defaultPack'" . ($skippedCount ? " ($skippedCount skipped)" : ''),
            ]);
            break;
        }

        case 'export_template_pack': {
            $id   = (int)($_GET['id'] ?? 0);
            $pack = trim($_GET['pack_name'] ?? '');

            if ($id > 0) {
                $stmt = $pdo->prepare("SELECT * FROM bang_page_templates WHERE id = ?");
                $stmt->execute([$id]);
            } elseif ($pack !== '') {
                $stmt = $pdo->prepare("SELECT * FROM bang_page_templates WHERE pack_name = ? ORDER BY panel_count ASC, name ASC");
                $stmt->execute([$pack]);
            } else {
                $stmt = $pdo->query("SELECT * FROM bang_page_templates ORDER BY pack_name ASC, panel_count ASC, name ASC");
            }

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $outTemplates = [];

            foreach ($rows as $r) {
                $tData = json_decode($r['template_json'], true) ?: [];
                $outTemplates[] = [
                    'template_key' => $r['template_key'],
                    'name'         => $r['name'],
                    'pack_name'    => $r['pack_name'],
                    'description'  => $r['description'],
                    'canvas'       => [
                        'w'  => (int)$r['canvas_width'],
                        'h'  => (int)$r['canvas_height'],
                        'bg' => $r['bg_color'],
                    ],
                    'border_style' => $r['border_style'],
                    'stroke_color' => $r['stroke_color'],
                    'stroke_width' => (float)$r['stroke_width'],
                    'items'        => $tData['items'] ?? [],
                ];
            }

            $exportObj = [
                'schema_version' => '0.1',
                'pack_name'      => $pack !== '' ? $pack : ($id > 0 && !empty($rows[0]['pack_name']) ? $rows[0]['pack_name'] : 'BANG_PAGE_TEMPLATES'),
                'exported_at'    => date('c'),
                'templates'      => $outTemplates,
            ];

            echo json_encode([
                'success' => true,
                'pack'    => $exportObj,
            ]);
            break;
        }

        // ═════════════════════════════════════════════════════════════════════
        // PAGE PLANS CRUD & RENDERING
        // ═════════════════════════════════════════════════════════════════════

        case 'list_configs': {
            $q      = trim($_GET['q'] ?? '');
            $seqId  = (int)($_GET['sequence_id'] ?? 0);
            $page   = max(1, (int)($_GET['page'] ?? 1));
            $limit  = min(50, max(1, (int)($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $limit;

            $where  = ['1=1'];
            $params = [];

            if ($seqId > 0) {
                $where[]  = 'c.narrative_sequence_id = ?';
                $params[] = $seqId;
            }
            if ($q !== '') {
                $where[]  = '(c.page_id LIKE ? OR c.sequence_key LIKE ? OR c.project_code LIKE ? OR ns.name LIKE ?)';
                $like     = "%$q%";
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $wc = implode(' AND ', $where);

            $countStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM narrative_sequence_panel_configs c
                LEFT JOIN narrative_sequences ns ON ns.id = c.narrative_sequence_id
                WHERE $wc
            ");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();

            $stmt = $pdo->prepare("
                SELECT c.*,
                       ns.name AS sequence_name,
                       f.filename AS last_frame_filename
                FROM narrative_sequence_panel_configs c
                LEFT JOIN narrative_sequences ns ON ns.id = c.narrative_sequence_id
                LEFT JOIN frames f ON f.id = c.last_frame_id
                WHERE $wc
                ORDER BY c.sequence_key ASC, c.page_order ASC, c.id DESC
                LIMIT $limit OFFSET $offset
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $batch = _resolveBatchConfigs($pdo, $rows, $spw, false, false);

            foreach ($rows as $idx => &$row) {
                $res = $batch[$idx];
                $row['summary']      = $res['summary'];
                $row['errors']       = $res['errors'];
                $row['warnings']     = $res['warnings'];
                $row['queue_status'] = $res['queue_status'];
                unset($row['config_json'], $row['source_json']);
            }
            unset($row);

            echo json_encode([
                'success' => true,
                'configs' => $rows,
                'total'   => $total,
                'page'    => $page,
                'pages'   => max(1, (int)ceil($total / $limit)),
            ]);
            break;
        }

        case 'get_config': {
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("
                SELECT c.*, ns.name AS sequence_name, f.filename AS last_frame_filename
                FROM narrative_sequence_panel_configs c
                LEFT JOIN narrative_sequences ns ON ns.id = c.narrative_sequence_id
                LEFT JOIN frames f ON f.id = c.last_frame_id
                WHERE c.id = ?
            ");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Config not found');

            $batch = _resolveBatchConfigs($pdo, [$row], $spw, true, true);
            $resolved = $batch[0];
            $row['config_data'] = json_decode($row['config_json'], true);

            echo json_encode([
                'success'      => true,
                'config'       => $row,
                'items'        => $resolved['items'],
                'errors'       => $resolved['errors'],
                'warnings'     => $resolved['warnings'],
                'summary'      => $resolved['summary'],
                'queue_status' => $resolved['queue_status'],
            ]);
            break;
        }

        case 'import_json': {
            $rawJson          = trim($_POST['json_text'] ?? '');
            $linkMode         = $_POST['link_mode'] ?? 'per_page';
            $targetSeqId      = (int)($_POST['narrative_sequence_id'] ?? 0);
            $borderStyle      = trim($_POST['border_style'] ?? 'borderless');
            $strokeColor      = trim($_POST['stroke_color'] ?? '#222222');
            $strokeWidth      = (float)($_POST['stroke_width'] ?? 2.0);
            $overwrite        = ($_POST['overwrite'] ?? '1') === '1';
            $ingestContinuity = ($_POST['ingest_continuity'] ?? '1') === '1';
            $inheritFrames    = ($_POST['inherit_frames'] ?? '1') === '1';

            if ($rawJson === '') throw new Exception('JSON payload is empty');

            $decoded = json_decode($rawJson, true);
            if (!is_array($decoded)) {
                throw new Exception('Invalid JSON: ' . json_last_error_msg());
            }

            $schemaVersion = (string)($decoded['schema_version'] ?? '0.1');
            $projectCode   = trim((string)($decoded['project'] ?? ''));
            $sequenceKey   = trim((string)($decoded['sequence'] ?? ''));
            $topSeqId      = !empty($decoded['narrative_sequence_id']) ? (int)$decoded['narrative_sequence_id'] : 0;

            $pages = [];
            if (isset($decoded['pages']) && is_array($decoded['pages'])) {
                $pages = $decoded['pages'];
            } elseif (isset($decoded['items']) && is_array($decoded['items'])) {
                $pages = [$decoded];
            } else {
                throw new Exception('JSON must contain a "pages" array or a page object with "items"');
            }

            if (empty($pages)) {
                throw new Exception('No pages found in JSON');
            }

            $continuityStats = ['tags_inserted' => 0, 'sketches_inserted' => 0];
            if ($ingestContinuity) {
                $continuityPayload = [];
                $rawTags = $decoded['continuity_tags_new'] ?? $decoded['continuity_tags'] ?? $decoded['new_tags'] ?? null;
                if (is_array($rawTags) && !empty($rawTags)) {
                    $continuityPayload['continuity_tags_new'] = $rawTags;
                }

                $sketchesToIngest = [];
                $seenSketchNames  = [];
                if (!empty($decoded['sketches']) && is_array($decoded['sketches'])) {
                    foreach ($decoded['sketches'] as $skItem) {
                        if (!is_array($skItem)) continue;
                        $sn = trim((string)($skItem['name'] ?? ''));
                        if ($sn !== '') $seenSketchNames[$sn] = true;
                        $sketchesToIngest[] = $skItem;
                    }
                }

                foreach ($pages as $pg) {
                    if (!is_array($pg['items'] ?? null)) continue;
                    foreach ($pg['items'] as $it) {
                        if (!is_array($it) || ($it['type'] ?? 'panel') !== 'panel') continue;
                        $desc = trim((string)($it['description'] ?? $it['prompt'] ?? ''));
                        $sn   = trim((string)($it['sketch_name'] ?? ''));
                        if ($desc !== '' && $sn !== '' && !isset($seenSketchNames[$sn])) {
                            $seenSketchNames[$sn] = true;
                            $skEntry = [
                                'name'        => $sn,
                                'description' => $desc,
                            ];
                            if (isset($it['img2img_frame_id'])) $skEntry['img2img_frame_id'] = $it['img2img_frame_id'];
                            if (isset($it['overrides']))        $skEntry['overrides']        = $it['overrides'];
                            if (isset($it['hard_override']))    $skEntry['hard_override']    = $it['hard_override'];
                            $sketchesToIngest[] = $skEntry;
                        }
                    }
                }

                if (!empty($sketchesToIngest)) {
                    $continuityPayload['sketches'] = $sketchesToIngest;
                }

                if (!empty($continuityPayload)) {
                    require_once dirname(__DIR__) . '/src/Service/ContinuityEngine.php';
                    $cEngine = new \App\Service\ContinuityEngine();
                    $continuityStats = $cEngine->ingestPayload($continuityPayload, $inheritFrames);
                }
            }

            $savedIds = [];
            $results  = [];

            foreach ($pages as $idx => $page) {
                if (!is_array($page)) continue;

                $pageId = trim((string)($page['page_id'] ?? ''));
                if ($pageId === '') {
                    $pageId = ($sequenceKey !== '' ? $sequenceKey . '_' : 'PAGE_') . 'P' . str_pad((string)($idx + 1), 3, '0', STR_PAD_LEFT);
                }

                $canvasW = max(64, (int)($page['canvas']['w'] ?? 1024));
                $canvasH = max(64, (int)($page['canvas']['h'] ?? 1536));
                $bgColor = trim((string)($page['canvas']['bg'] ?? '#000000'));
                $exportW = max(64, (int)($page['export_size']['w'] ?? $canvasW));
                $exportH = max(64, (int)($page['export_size']['h'] ?? $canvasH));

                $pageBorder  = trim((string)($page['border_style'] ?? $borderStyle));
                $pageStroke  = trim((string)($page['stroke_color'] ?? $strokeColor));
                $pageStrokeW = isset($page['stroke_width']) ? (float)$page['stroke_width'] : $strokeWidth;

                $items = [];
                foreach (($page['items'] ?? []) as $it) {
                    if (!is_array($it)) continue;
                    $clean = $it;
                    unset($clean['description'], $clean['prompt'], $clean['overrides'], $clean['hard_override']);
                    if (($clean['type'] ?? 'panel') === 'panel') {
                        $skRow = _resolveSketchRow($pdo, trim((string)($clean['sketch_name'] ?? '')), (int)($clean['sketch_id'] ?? 0));
                        if ($skRow) {
                            $clean['sketch_id'] = (int)$skRow['id'];
                            if (empty($clean['sketch_name'])) {
                                $clean['sketch_name'] = $skRow['name'];
                            }
                        }
                    }
                    $items[] = $clean;
                }

                $pagePayload = [
                    'page_id'     => $pageId,
                    'canvas'      => ['w' => $canvasW, 'h' => $canvasH, 'bg' => $bgColor],
                    'export_size' => ['w' => $exportW, 'h' => $exportH],
                    'items'       => $items,
                ];

                $pageExplicitSeqId = !empty($page['narrative_sequence_id']) ? (int)$page['narrative_sequence_id'] : $topSeqId;

                $seqId = null;
                if ($linkMode === 'single_sequence' && $targetSeqId > 0) {
                    $seqId = $targetSeqId;
                } elseif ($linkMode !== 'none' && $pageExplicitSeqId > 0) {
                    $seqId = $pageExplicitSeqId;
                } elseif ($linkMode === 'per_page') {
                    $seqId = _findOrCreatePageSequence($pdo, $pageId, $projectCode, $sequenceKey, $items);
                }

                $existingId = null;
                if ($overwrite) {
                    if ($seqId) {
                        $findStmt = $pdo->prepare("SELECT id FROM narrative_sequence_panel_configs WHERE page_id = ? AND (narrative_sequence_id = ? OR narrative_sequence_id IS NULL) ORDER BY id DESC LIMIT 1");
                        $findStmt->execute([$pageId, $seqId]);
                    } else {
                        $findStmt = $pdo->prepare("SELECT id FROM narrative_sequence_panel_configs WHERE page_id = ? ORDER BY id DESC LIMIT 1");
                        $findStmt->execute([$pageId]);
                    }
                    $existingId = $findStmt->fetchColumn() ?: null;
                }

                $configJsonStr = json_encode($pagePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                if ($existingId) {
                    $upd = $pdo->prepare("
                        UPDATE narrative_sequence_panel_configs
                        SET narrative_sequence_id = COALESCE(?, narrative_sequence_id),
                            project_code = ?,
                            sequence_key = ?,
                            page_order = ?,
                            schema_version = ?,
                            canvas_width = ?,
                            canvas_height = ?,
                            export_width = ?,
                            export_height = ?,
                            bg_color = ?,
                            border_style = ?,
                            stroke_color = ?,
                            stroke_width = ?,
                            config_json = ?,
                            source_json = ?
                        WHERE id = ?
                    ");
                    $upd->execute([
                        $seqId, $projectCode ?: null, $sequenceKey ?: null, $idx + 1, $schemaVersion,
                        $canvasW, $canvasH, $exportW, $exportH, $bgColor,
                        $pageBorder, $pageStroke, $pageStrokeW,
                        $configJsonStr, $rawJson, (int)$existingId
                    ]);
                    $configId = (int)$existingId;
                } else {
                    $ins = $pdo->prepare("
                        INSERT INTO narrative_sequence_panel_configs (
                            narrative_sequence_id, project_code, sequence_key, page_id, page_order,
                            schema_version, canvas_width, canvas_height, export_width, export_height,
                            bg_color, border_style, stroke_color, stroke_width, config_json, source_json
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $ins->execute([
                        $seqId, $projectCode ?: null, $sequenceKey ?: null, $pageId, $idx + 1,
                        $schemaVersion, $canvasW, $canvasH, $exportW, $exportH,
                        $bgColor, $pageBorder, $pageStroke, $pageStrokeW, $configJsonStr, $rawJson
                    ]);
                    $configId = (int)$pdo->lastInsertId();
                }

                $savedIds[] = $configId;
                $results[]  = [
                    'id'          => $configId,
                    'page_id'     => $pageId,
                    'sequence_id' => $seqId,
                    'updated'     => (bool)$existingId,
                ];
            }

            $extra = '';
            if (($continuityStats['sketches_inserted'] ?? 0) > 0 || ($continuityStats['tags_inserted'] ?? 0) > 0) {
                $extra = " (Continuity: {$continuityStats['sketches_inserted']} sketch(es), {$continuityStats['tags_inserted']} tag(s))";
            }

            echo json_encode([
                'success'          => true,
                'saved_ids'        => $savedIds,
                'results'          => $results,
                'continuity_stats' => $continuityStats,
                'message'          => count($savedIds) . ' page plan(s) imported' . $extra . '.',
            ]);
            break;
        }

        case 'save_config': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $pageId        = trim($_POST['page_id'] ?? '');
            $projectCode   = trim($_POST['project_code'] ?? '');
            $sequenceKey   = trim($_POST['sequence_key'] ?? '');
            $seqId         = isset($_POST['narrative_sequence_id']) && $_POST['narrative_sequence_id'] !== '' ? (int)$_POST['narrative_sequence_id'] : null;
            $canvasW       = max(64, (int)($_POST['canvas_width'] ?? 1024));
            $canvasH       = max(64, (int)($_POST['canvas_height'] ?? 1536));
            $exportW       = max(64, (int)($_POST['export_width'] ?? $canvasW));
            $exportH       = max(64, (int)($_POST['export_height'] ?? $canvasH));
            $bgColor       = trim($_POST['bg_color'] ?? '#000000');
            $borderStyle   = trim($_POST['border_style'] ?? 'borderless');
            $strokeColor   = trim($_POST['stroke_color'] ?? '#222222');
            $strokeWidth   = (float)($_POST['stroke_width'] ?? 2.0);
            $configJsonRaw = $_POST['config_json'] ?? '';

            if ($pageId === '') throw new Exception('page_id is required');
            $decodedCfg = json_decode($configJsonRaw, true);
            if (!is_array($decodedCfg) || !isset($decodedCfg['items']) || !is_array($decodedCfg['items'])) {
                throw new Exception('config_json must be a valid JSON object containing an items array');
            }

            $decodedCfg['page_id']     = $pageId;
            $decodedCfg['canvas']      = ['w' => $canvasW, 'h' => $canvasH, 'bg' => $bgColor];
            $decodedCfg['export_size'] = ['w' => $exportW, 'h' => $exportH];

            $stmt = $pdo->prepare("
                UPDATE narrative_sequence_panel_configs
                SET narrative_sequence_id = ?,
                    project_code = ?,
                    sequence_key = ?,
                    page_id = ?,
                    canvas_width = ?,
                    canvas_height = ?,
                    export_width = ?,
                    export_height = ?,
                    bg_color = ?,
                    border_style = ?,
                    stroke_color = ?,
                    stroke_width = ?,
                    config_json = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $seqId, $projectCode ?: null, $sequenceKey ?: null, $pageId,
                $canvasW, $canvasH, $exportW, $exportH, $bgColor,
                $borderStyle, $strokeColor, $strokeWidth,
                json_encode($decodedCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $id
            ]);

            echo json_encode(['success' => true, 'message' => 'Page plan updated']);
            break;
        }

        case 'set_panel_frame': {
            $id         = (int)($_POST['id'] ?? 0);
            $itemIndex  = (int)($_POST['item_index'] ?? -1);
            $frameId    = (int)($_POST['frame_id'] ?? 0);
            $syncNarSeq = ($_POST['sync_narseq'] ?? '1') === '1';

            if (!$id || $itemIndex < 0) throw new Exception('id and item_index required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Config not found');

            $cfg = json_decode($row['config_json'], true);
            if (!isset($cfg['items'][$itemIndex])) throw new Exception('Panel item not found');

            if ($frameId > 0) {
                $cfg['items'][$itemIndex]['frame_id'] = $frameId;
            } else {
                unset($cfg['items'][$itemIndex]['frame_id']);
            }

            $pdo->prepare("UPDATE narrative_sequence_panel_configs SET config_json = ? WHERE id = ?")
                ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);

            if ($syncNarSeq && !empty($row['narrative_sequence_id'])) {
                $row['config_json'] = json_encode($cfg);
                _syncConfigToNarrativeSequence($pdo, $row, $spw);
            }

            echo json_encode(['success' => true]);
            break;
        }

        case 'update_panel_options': {
            $id        = (int)($_POST['id'] ?? 0);
            $itemIndex = (int)($_POST['item_index'] ?? -1);
            if (!$id || $itemIndex < 0) throw new Exception('id and item_index required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Config not found');

            $cfg = json_decode($row['config_json'], true);
            if (!isset($cfg['items'][$itemIndex])) throw new Exception('Panel item not found');

            $item =& $cfg['items'][$itemIndex];

            if (isset($_POST['fit'])) {
                $fit = $_POST['fit'];
                $item['fit'] = in_array($fit, ['cover', 'contain'], true) ? $fit : 'cover';
            }
            if (isset($_POST['align'])) {
                $item['align'] = trim($_POST['align']) ?: 'center';
                unset($item['focus_x'], $item['focus_y']);
            }
            if (isset($_POST['zoom'])) {
                $z = max(0.1, min(5.0, (float)$_POST['zoom']));
                $item['zoom'] = round($z, 3);
            }
            if (isset($_POST['offset_x'])) {
                $item['offset_x'] = (int)$_POST['offset_x'];
            }
            if (isset($_POST['offset_y'])) {
                $item['offset_y'] = (int)$_POST['offset_y'];
            }
            if (isset($_POST['border_style'])) {
                $bs = trim($_POST['border_style']);
                if ($bs === '') unset($item['border_style']);
                else $item['border_style'] = $bs;
            }
            if (isset($_POST['fill_color'])) {
                $fc = trim($_POST['fill_color']);
                if ($fc === '' || $fc === 'transparent') unset($item['fill_color']);
                else $item['fill_color'] = $fc;
            }
            unset($item);

            $pdo->prepare("UPDATE narrative_sequence_panel_configs SET config_json = ? WHERE id = ?")
                ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);

            echo json_encode(['success' => true]);
            break;
        }

        case 'pull_from_narseq': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Config not found');
            if (empty($row['narrative_sequence_id'])) {
                throw new Exception('No Narrative Sequence linked to this page plan');
            }

            $stSeq = $pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ?");
            $stSeq->execute([(int)$row['narrative_sequence_id']]);
            $seqDataStr = $stSeq->fetchColumn();
            if (!$seqDataStr) throw new Exception('Linked Narrative Sequence not found or empty');

            $seqData = json_decode($seqDataStr, true);
            if (!is_array($seqData)) throw new Exception('Invalid sequence_data');

            $seqFrameQueues = [];
            foreach ($seqData as $entry) {
                if (is_array($entry) && !empty($entry['sketch_id']) && !empty($entry['frame_id'])) {
                    $seqFrameQueues[(int)$entry['sketch_id']][] = (int)$entry['frame_id'];
                }
            }

            $cfg = json_decode($row['config_json'], true) ?: [];
            $updatedCount = 0;

            foreach ($cfg['items'] as &$item) {
                if (!is_array($item) || ($item['type'] ?? 'panel') !== 'panel') continue;
                $sk = _resolveSketchRow($pdo, trim((string)($item['sketch_name'] ?? '')), (int)($item['sketch_id'] ?? 0));
                if (!$sk) continue;
                $sid = (int)$sk['id'];
                $item['sketch_id'] = $sid;
                if (!empty($seqFrameQueues[$sid])) {
                    $item['frame_id'] = array_shift($seqFrameQueues[$sid]);
                    $updatedCount++;
                }
            }
            unset($item);

            $pdo->prepare("UPDATE narrative_sequence_panel_configs SET config_json = ? WHERE id = ?")
                ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);

            echo json_encode([
                'success' => true,
                'updated' => $updatedCount,
                'message' => "Pinned $updatedCount frame(s) from NarSeq #{$row['narrative_sequence_id']}",
            ]);
            break;
        }

        case 'unpin_frames': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT config_json FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $cfgJson = $stmt->fetchColumn();
            if (!$cfgJson) throw new Exception('Config not found');

            $cfg = json_decode($cfgJson, true) ?: [];
            foreach ($cfg['items'] as &$item) {
                if (is_array($item)) {
                    unset($item['frame_id']);
                }
            }
            unset($item);

            $pdo->prepare("UPDATE narrative_sequence_panel_configs SET config_json = ? WHERE id = ?")
                ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);

            echo json_encode([
                'success' => true,
                'message' => 'Cleared pinned frame overrides (panels now follow NarSeq/latest dynamically)',
            ]);
            break;
        }

        case 'enqueue_page_renders': {
            $id          = (int)($_POST['id'] ?? 0);
            $onlyMissing = ($_POST['only_missing'] ?? '1') === '1';
            $noStyles    = ($_POST['no_styles'] ?? '1') === '1' ? 1 : 0;
            $limit       = max(0, (int)($_POST['limit'] ?? 1));
            $priority    = (int)($_POST['priority'] ?? 1);
            $minDim      = max(0, (int)($_POST['min_dim'] ?? 0));
            $modelOver   = trim($_POST['model_override'] ?? '');

            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Config not found');

            $batch    = _resolveBatchConfigs($pdo, [$row], $spw, false, false);
            $resolved = $batch[0];
            $panels   = array_values(array_filter($resolved['items'], fn($it) => ($it['type'] ?? '') === 'panel'));
            usort($panels, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

            $toQueue = [];
            foreach ($panels as $p) {
                if (empty($p['resolved_sketch_id'])) continue;
                if ($onlyMissing && !empty($p['resolved_frame'])) continue;

                $rw = !empty($p['render_w']) ? (int)$p['render_w'] : (int)$p['w'];
                $rh = !empty($p['render_h']) ? (int)$p['render_h'] : (int)$p['h'];

                if ($minDim === 2) {
                    $rw *= 2;
                    $rh *= 2;
                } elseif ($minDim > 0 && min($rw, $rh) > 0 && min($rw, $rh) < $minDim) {
                    $scale = $minDim / min($rw, $rh);
                    $rw = max(64, (int)(round(($rw * $scale) / 8) * 8));
                    $rh = max(64, (int)(round(($rh * $scale) / 8) * 8));
                }

                $toQueue[] = [
                    'sketch_id' => (int)$p['resolved_sketch_id'],
                    'width'     => $rw,
                    'height'    => $rh,
                ];
            }

            if (empty($toQueue)) {
                echo json_encode([
                    'success' => true,
                    'queued'  => 0,
                    'message' => $onlyMissing ? 'All panels already have frames (0 queued).' : 'No valid sketches to queue.',
                ]);
                break;
            }

            $pdo->beginTransaction();

            $note = "BANG! Page Plan: {$row['page_id']} (" . count($toQueue) . " panels)";
            $pdo->prepare("INSERT INTO map_runs (entity_type, note) VALUES ('sketches', ?)")->execute([$note]);
            $mapRunId = (int)$pdo->lastInsertId();

            $insQ = $pdo->prepare("
                INSERT INTO map_run_queue (map_run_id, entity_type, entity_id, asset_type, status, priority, api_provider_config)
                VALUES (?, 'sketches', ?, 'frames', 'pending', ?, ?)
            ");
            $updSk = $pdo->prepare("UPDATE sketches SET active_map_run_id = ?, regenerate_images = 0 WHERE id = ?");

            foreach ($toQueue as $qItem) {
                $prov = [
                    'width'  => $qItem['width'],
                    'height' => $qItem['height'],
                ];
                if ($modelOver !== '') {
                    $prov['model'] = $modelOver;
                }
                $cfgArr = [
                    'no_styles' => $noStyles,
                    'provider'  => $prov,
                ];
                /*
                if ($limit > 0) {
                    $cfgArr['limit'] = $limit;
                }
                 */

                $insQ->execute([
                    $mapRunId,
                    $qItem['sketch_id'],
                    $priority,
                    json_encode($cfgArr, JSON_UNESCAPED_SLASHES),
                ]);
                $updSk->execute([$mapRunId, $qItem['sketch_id']]);
            }

            $pdo->commit();

            echo json_encode([
                'success'    => true,
                'map_run_id' => $mapRunId,
                'queued'     => count($toQueue),
                'message'    => "Queued " . count($toQueue) . " panel(s) in Map Run #$mapRunId",
            ]);
            break;
        }

        case 'delete_config': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');
            $pdo->prepare("DELETE FROM narrative_sequence_panel_configs WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;
        }

        case 'sync_to_narseq': {
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Config not found');

            $seqId = _syncConfigToNarrativeSequence($pdo, $row, $spw);
            echo json_encode([
                'success'     => true,
                'sequence_id' => $seqId,
                'message'     => "Synced panels to Narrative Sequence #$seqId",
            ]);
            break;
        }

        case 'list_sequences': {
            $q = trim($_GET['q'] ?? '');
            $sql = "SELECT id, name, sequence_data FROM narrative_sequences";
            $params = [];
            if ($q !== '') {
                $sql .= " WHERE name LIKE ? OR id = ?";
                $params[] = "%$q%";
                $params[] = (int)$q;
            }
            $sql .= " ORDER BY id DESC LIMIT 60";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $d = json_decode($r['sequence_data'] ?? '[]', true);
                $r['item_count'] = is_array($d) ? count($d) : 0;
                unset($r['sequence_data']);
            }
            unset($r);
            echo json_encode(['success' => true, 'sequences' => $rows]);
            break;
        }

        case 'generate_from_sequence': {
            $seqId       = (int)($_POST['sequence_id'] ?? 0);
            $templateId  = (int)($_POST['template_id'] ?? 0);
            $preset      = trim($_POST['preset'] ?? 'auto_grid');
            $canvasW     = max(64, (int)($_POST['canvas_width'] ?? 1024));
            $canvasH     = max(64, (int)($_POST['canvas_height'] ?? 1536));
            $margin      = max(0, (int)($_POST['margin'] ?? 24));
            $gutter      = max(0, (int)($_POST['gutter'] ?? 16));
            $bgColor     = trim($_POST['bg_color'] ?? '#000000');
            $borderStyle = trim($_POST['border_style'] ?? 'borderless');
            $strokeColor = '#222222';
            $strokeWidth = 2.0;

            if (!$seqId) throw new Exception('sequence_id required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$seqId]);
            $seq = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$seq) throw new Exception('Sequence not found');

            $seqData = json_decode($seq['sequence_data'] ?? '[]', true);
            if (!is_array($seqData) || empty($seqData)) {
                throw new Exception('Sequence has no items');
            }

            $sketchStmt = $pdo->prepare("SELECT id, name FROM sketches WHERE id = ?");
            $panelsRaw  = [];
            foreach ($seqData as $item) {
                $sId = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
                $fId = is_array($item) && !empty($item['frame_id']) ? (int)$item['frame_id'] : null;
                if ($sId <= 0) continue;
                $sketchStmt->execute([$sId]);
                $sk = $sketchStmt->fetch(PDO::FETCH_ASSOC);
                if (!$sk) continue;
                $panelsRaw[] = [
                    'sketch_id'   => (int)$sk['id'],
                    'sketch_name' => $sk['name'],
                    'frame_id'    => $fId,
                ];
            }

            if (empty($panelsRaw)) {
                throw new Exception('No valid sketches found in sequence');
            }

            $items = [];
            if ($templateId > 0) {
                $tStmt = $pdo->prepare("SELECT * FROM bang_page_templates WHERE id = ?");
                $tStmt->execute([$templateId]);
                $tpl = $tStmt->fetch(PDO::FETCH_ASSOC);
                if (!$tpl) throw new Exception('Selected template not found');

                $tData       = json_decode($tpl['template_json'], true) ?: [];
                $tplItems    = $tData['items'] ?? [];
                $canvasW     = (int)$tpl['canvas_width'];
                $canvasH     = (int)$tpl['canvas_height'];
                $bgColor     = $tpl['bg_color'] ?: $bgColor;
                $borderStyle = $tpl['border_style'] ?: $borderStyle;
                $strokeColor = $tpl['stroke_color'] ?: $strokeColor;
                $strokeWidth = (float)($tpl['stroke_width'] ?? 2.0);

                $panelSlots = array_values(array_filter($tplItems, fn($it) => ($it['type'] ?? 'panel') === 'panel'));
                usort($panelSlots, fn($a, $b) => ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)));

                $pCursor = 0;
                foreach ($tplItems as $tIt) {
                    if (($tIt['type'] ?? 'panel') === 'spacer') {
                        $items[] = ['type' => 'spacer', 'h' => (int)($tIt['h'] ?? 16)];
                    }
                }
                foreach ($panelSlots as $slot) {
                    if (!isset($panelsRaw[$pCursor])) break;
                    $p = $panelsRaw[$pCursor++];
                    $entry = [
                        'type'        => 'panel',
                        'sketch_id'   => $p['sketch_id'],
                        'sketch_name' => $p['sketch_name'],
                        'order'       => (int)($slot['order'] ?? $pCursor),
                        'x'           => (int)$slot['x'],
                        'y'           => (int)$slot['y'],
                        'w'           => (int)$slot['w'],
                        'h'           => (int)$slot['h'],
                        'fit'         => $slot['fit'] ?? 'cover',
                        'align'       => $slot['align'] ?? 'center',
                    ];
                    foreach (['focus_x','focus_y','zoom','offset_x','offset_y','render_w','render_h','fill_color','border_style','stroke_color','stroke_width'] as $optK) {
                        if (isset($slot[$optK]) && $slot[$optK] !== null && $slot[$optK] !== '') {
                            $entry[$optK] = $slot[$optK];
                        }
                    }
                    if (!empty($p['frame_id'])) {
                        $entry['frame_id'] = $p['frame_id'];
                    }
                    $items[] = $entry;
                }
            } else {
                $rects = _buildPresetRects($preset, count($panelsRaw), $canvasW, $canvasH, $margin, $gutter);
                foreach ($panelsRaw as $idx => $p) {
                    $r = $rects[$idx] ?? $rects[count($rects) - 1];
                    $entry = [
                        'type'        => 'panel',
                        'sketch_id'   => $p['sketch_id'],
                        'sketch_name' => $p['sketch_name'],
                        'order'       => $idx + 1,
                        'x'           => $r['x'],
                        'y'           => $r['y'],
                        'w'           => $r['w'],
                        'h'           => $r['h'],
                        'fit'         => 'cover',
                        'align'       => 'center',
                    ];
                    if (!empty($p['frame_id'])) {
                        $entry['frame_id'] = $p['frame_id'];
                    }
                    $items[] = $entry;
                }
            }

            $pageId = preg_replace('/[^A-Za-z0-9_\-]/', '_', $seq['name']);
            if ($pageId === '') $pageId = 'SEQ_' . $seqId;

            $pagePayload = [
                'page_id'     => $pageId,
                'canvas'      => ['w' => $canvasW, 'h' => $canvasH, 'bg' => $bgColor],
                'export_size' => ['w' => $canvasW, 'h' => $canvasH],
                'items'       => $items,
            ];

            $configJsonStr = json_encode($pagePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $findStmt = $pdo->prepare("SELECT id FROM narrative_sequence_panel_configs WHERE narrative_sequence_id = ? AND page_id = ? LIMIT 1");
            $findStmt->execute([$seqId, $pageId]);
            $existingId = $findStmt->fetchColumn() ?: null;

            if ($existingId) {
                $pdo->prepare("
                    UPDATE narrative_sequence_panel_configs
                    SET canvas_width = ?, canvas_height = ?, export_width = ?, export_height = ?,
                        bg_color = ?, border_style = ?, stroke_color = ?, stroke_width = ?, config_json = ?
                    WHERE id = ?
                ")->execute([$canvasW, $canvasH, $canvasW, $canvasH, $bgColor, $borderStyle, $strokeColor, $strokeWidth, $configJsonStr, (int)$existingId]);
                $configId = (int)$existingId;
            } else {
                $pdo->prepare("
                    INSERT INTO narrative_sequence_panel_configs (
                        narrative_sequence_id, sequence_key, page_id, page_order,
                        schema_version, canvas_width, canvas_height, export_width, export_height,
                        bg_color, border_style, stroke_color, stroke_width, config_json
                    ) VALUES (?, ?, ?, 1, '0.1', ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([$seqId, $pageId, $pageId, $canvasW, $canvasH, $canvasW, $canvasH, $bgColor, $borderStyle, $strokeColor, $strokeWidth, $configJsonStr]);
                $configId = (int)$pdo->lastInsertId();
            }

            echo json_encode([
                'success'   => true,
                'config_id' => $configId,
                'message'   => "Generated page plan #$configId from sequence #$seqId",
            ]);
            break;
        }

        case 'render_page_config': {
            $id              = (int)($_POST['id'] ?? 0);
            $pyapiUrl        = rtrim($_POST['pyapi_url'] ?? 'http://127.0.0.1:8009', '/');
            $allowIncomplete = ($_POST['allow_incomplete'] ?? '1') === '1';

            if (!$id) throw new Exception('id required');

            $stmt = $pdo->prepare("SELECT * FROM narrative_sequence_panel_configs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new Exception('Page config not found');

            $batch    = _resolveBatchConfigs($pdo, [$row], $spw, false, true);
            $resolved = $batch[0];
            if (!empty($resolved['errors'])) {
                throw new Exception('Layout errors prevent rendering: ' . implode('; ', $resolved['errors']));
            }

            $canvasW     = (int)$row['canvas_width'];
            $canvasH     = (int)$row['canvas_height'];
            $exportW     = max(64, (int)($row['export_width'] ?: $canvasW));
            $exportH     = max(64, (int)($row['export_height'] ?: $canvasH));
            $bgColor     = $row['bg_color'] ?: '#000000';
            $borderStyle = $row['border_style'] ?: 'borderless';
            $strokeColor = $row['stroke_color'] ?: '#222222';
            $strokeWidth = (float)($row['stroke_width'] ?? 2.0);
            $pageId      = $row['page_id'];

            $scaleX = $exportW / max(1, $canvasW);
            $scaleY = $exportH / max(1, $canvasH);

            $publicPathAbs = rtrim($spw->getProjectPath() . '/public', '/');

            $panelItems = array_values(array_filter($resolved['items'], fn($it) => ($it['type'] ?? '') === 'panel'));
            usort($panelItems, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

            $elements    = [];
            $usedFrames  = [];
            $missingList = [];

            foreach ($panelItems as $zIdx => $it) {
                $px = round($it['x'] * $scaleX);
                $py = round($it['y'] * $scaleY);
                $pw = max(1, round($it['w'] * $scaleX));
                $ph = max(1, round($it['h'] * $scaleY));

                $frame = $it['resolved_frame'] ?? null;
                if (!$frame || empty($frame['abs_path']) || !file_exists($frame['abs_path'])) {
                    $missingList[] = $it['sketch_name'] ?: ('#' . ($it['sketch_id_input'] ?? '?'));
                    if (!$allowIncomplete) {
                        throw new Exception('Missing frame for panel: ' . end($missingList));
                    }
                    continue;
                }

                $imgW = !empty($frame['img_w']) ? (int)$frame['img_w'] : $pw;
                $imgH = !empty($frame['img_h']) ? (int)$frame['img_h'] : $ph;

                $fit    = $it['fit'] ?? 'cover';
                $zoom   = max(0.1, (float)($it['zoom'] ?? 1.0));
                $fx     = (float)($it['focus_x'] ?? 0.5);
                $fy     = (float)($it['focus_y'] ?? 0.5);
                $nudgeX = (float)($it['offset_x'] ?? 0) * $scaleX;
                $nudgeY = (float)($it['offset_y'] ?? 0) * $scaleY;

                $baseScale = ($fit === 'contain')
                    ? min($pw / max(1, $imgW), $ph / max(1, $imgH))
                    : max($pw / max(1, $imgW), $ph / max(1, $imgH));

                $finalScale = $baseScale * $zoom;
                $scaledW    = $imgW * $finalScale;
                $scaledH    = $imgH * $finalScale;

                $offsetX    = round(($pw - $scaledW) * $fx + $nudgeX);
                $offsetY    = round(($ph - $scaledH) * $fy + $nudgeY);

                $pBorder      = !empty($it['border_style']) ? $it['border_style'] : $borderStyle;
                $pStrokeColor = !empty($it['stroke_color']) ? $it['stroke_color'] : $strokeColor;
                $pStrokeWidth = isset($it['stroke_width']) ? (float)$it['stroke_width'] : $strokeWidth;
                $pFillColor   = !empty($it['fill_color']) ? $it['fill_color'] : 'transparent';

                $usedFrames[] = (int)$frame['id'];

                $elements[] = [
                    'uid'                    => 'pp_' . $id . '_' . ($zIdx + 1) . '_' . time(),
                    'type'                   => 'panel',
                    'elem_name'              => $it['sketch_name'] ?: ('Panel ' . ($it['order'] ?? $zIdx + 1)),
                    'x'                      => $px,
                    'y'                      => $py,
                    'rotation'               => 0,
                    'scaleX'                 => 1.0,
                    'scaleY'                 => 1.0,
                    'opacity'                => 1.0,
                    'z_index'                => $zIdx,
                    'isLocked'               => false,
                    'panel_type'             => 'rectangular',
                    'angle_left_deg'         => 0,
                    'angle_right_deg'        => 0,
                    'width'                  => $pw,
                    'height'                 => $ph,
                    'stroke_color'           => $pStrokeColor,
                    'stroke_width'           => $pStrokeWidth,
                    'fill_color'             => $pFillColor,
                    'border_style'           => $pBorder,
                    'innerImageFilename'     => $frame['filename'],
                    'innerImageFrameId'      => (int)$frame['id'],
                    'innerImageX'            => $offsetX,
                    'innerImageY'            => $offsetY,
                    'innerImageScale'        => $finalScale,
                    'innerImageIndependent'  => false,
                    'innerImageDragUnlocked' => false,
                ];
            }

            if (empty($elements)) {
                throw new Exception('No panels with valid rendered frames could be placed.');
            }

            $pdo->beginTransaction();

            $compName = mb_substr('Page: ' . $pageId, 0, 100);
            $compDesc = "Auto-rendered from Page Plan #$id ($pageId)";
            $pdo->prepare("INSERT INTO composites (name, description) VALUES (?, ?)")->execute([$compName, $compDesc]);
            $compositeId = (int)$pdo->lastInsertId();

            $cfStmt = $pdo->prepare("INSERT IGNORE INTO composite_frames (composite_id, frame_id) VALUES (?, ?)");
            foreach (array_unique($usedFrames) as $fid) {
                $cfStmt->execute([$compositeId, $fid]);
            }

            $pdo->prepare("
                INSERT INTO bang_canvases (composite_id, name, canvas_width, canvas_height, bg_color)
                VALUES (?, ?, ?, ?, ?)
            ")->execute([$compositeId, $compName, $exportW, $exportH, $bgColor]);
            $canvasId = (int)$pdo->lastInsertId();

            $sceneData = [
                'canvas_width'  => $exportW,
                'canvas_height' => $exportH,
                'bg_color'      => $bgColor,
                'elements'      => $elements,
            ];
            $sceneJson = json_encode($sceneData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $pdo->prepare("
                INSERT INTO bang_arrangements (canvas_id, composite_id, name, scene_json, is_active)
                VALUES (?, ?, 'Page Plan Render', ?, 1)
            ")->execute([$canvasId, $compositeId, $sceneJson]);
            $arrId = (int)$pdo->lastInsertId();

            _syncBangElementIndex($pdo, $arrId, $canvasId, $sceneData);

            $pdo->commit();

            $renderElements = $elements;
            foreach ($renderElements as &$el) {
                $fn = ltrim($el['innerImageFilename'], '/');
                $el['innerImageAbsPath'] = $publicPathAbs . '/' . $fn;
            }
            unset($el);

            $payload = [
                'canvas_width'  => $exportW,
                'canvas_height' => $exportH,
                'bg_color'      => $bgColor,
                'elements'      => $renderElements,
            ];

            $ch = curl_init("$pyapiUrl/bang/render");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);

            $response  = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) throw new Exception("PyAPI cURL error: $curlError");
            if ($httpCode !== 200) throw new Exception("PyAPI error HTTP $httpCode: $response");

            $pyRes = json_decode($response, true);
            if (!$pyRes || empty($pyRes['temp_path']) || !file_exists($pyRes['temp_path'])) {
                throw new Exception("Invalid PyAPI response: $response");
            }

            $fm           = FramesManager::getInstance();
            $framesDirAbs = rtrim($spw->getFramesDir(), '/');
            $framesDirRel = rtrim($spw->getFramesDirRel(), '/');
            if (!is_dir($framesDirAbs)) mkdir($framesDirAbs, 0777, true);

            $basename    = $fm->getNextFrameBasenameFromDB();
            $filename    = $basename . '.png';
            $finalPath   = $framesDirAbs . '/' . $filename;
            $filenameRel = $framesDirRel . '/' . $filename;

            if (!rename($pyRes['temp_path'], $finalPath)) {
                if (copy($pyRes['temp_path'], $finalPath)) {
                    unlink($pyRes['temp_path']);
                } else {
                    throw new Exception("Failed to move rendered file to $finalPath");
                }
            }

            $pdo->beginTransaction();

            $mapRunId = $fm->createMapRun('composites', "BANG! Page Plan: $pageId");
            if (!$mapRunId) throw new Exception('Failed to create map_run: ' . ($fm->getLastError() ?? 'unknown'));

            $styleId = 999;
            $stmtF = $pdo->prepare("
                INSERT INTO frames (map_run_id, name, filename, prompt, entity_type, entity_id, style, style_id, created_at)
                VALUES (?, ?, ?, ?, 'composites', ?, 'bang', ?, NOW())
            ");
            $stmtF->execute([$mapRunId, $basename, $filenameRel, "BANG! Page Plan $pageId — Composite #$compositeId", $compositeId, $styleId]);
            $newFrameId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT IGNORE INTO frames_2_composites (from_id, to_id) VALUES (?, ?)")
                ->execute([$newFrameId, $compositeId]);

            $pdo->prepare("
                INSERT INTO bang_exports (canvas_id, arrangement_id, frame_id, composite_id, export_width, export_height, status)
                VALUES (?, ?, ?, ?, ?, ?, 'done')
            ")->execute([$canvasId, $arrId, $newFrameId, $compositeId, $exportW, $exportH]);

            $pdo->prepare("
                UPDATE narrative_sequence_panel_configs
                SET last_composite_id = ?, last_canvas_id = ?, last_frame_id = ?, last_rendered_at = NOW()
                WHERE id = ?
            ")->execute([$compositeId, $canvasId, $newFrameId, $id]);

            $pdo->commit();

            echo json_encode([
                'success'        => true,
                'frame_id'       => $newFrameId,
                'filename'       => $filenameRel,
                'composite_id'   => $compositeId,
                'canvas_id'      => $canvasId,
                'arrangement_id' => $arrId,
                'missing_panels' => $missingList,
                'message'        => "Rendered $pageId → Frame #$newFrameId",
            ]);
            break;
        }

        default:
            throw new Exception("Unknown action: $action");
    }
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

// ── Table Setup & Template Helpers ───────────────────────────────────────────

function _ensurePanelConfigsTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $exists = $pdo->query("SHOW TABLES LIKE 'narrative_sequence_panel_configs'")->fetchColumn();
    if ($exists) return;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `narrative_sequence_panel_configs` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `narrative_sequence_id` int(11) DEFAULT NULL,
          `project_code` varchar(64) DEFAULT NULL,
          `sequence_key` varchar(128) DEFAULT NULL,
          `page_id` varchar(128) NOT NULL,
          `page_order` int(11) NOT NULL DEFAULT 0,
          `schema_version` varchar(16) NOT NULL DEFAULT '0.1',
          `canvas_width` int(11) NOT NULL DEFAULT 1024,
          `canvas_height` int(11) NOT NULL DEFAULT 1536,
          `export_width` int(11) NOT NULL DEFAULT 1024,
          `export_height` int(11) NOT NULL DEFAULT 1536,
          `bg_color` varchar(20) NOT NULL DEFAULT '#000000',
          `border_style` varchar(32) NOT NULL DEFAULT 'borderless',
          `stroke_color` varchar(20) NOT NULL DEFAULT '#222222',
          `stroke_width` float NOT NULL DEFAULT 2.0,
          `config_json` longtext NOT NULL CHECK (json_valid(`config_json`)),
          `source_json` longtext DEFAULT NULL,
          `last_composite_id` int(11) DEFAULT NULL,
          `last_canvas_id` int(11) DEFAULT NULL,
          `last_frame_id` int(11) DEFAULT NULL,
          `last_rendered_at` timestamp NULL DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`),
          KEY `idx_nspc_seq` (`narrative_sequence_id`),
          KEY `idx_nspc_page_id` (`page_id`),
          KEY `idx_nspc_project_seq` (`project_code`, `sequence_key`),
          CONSTRAINT `fk_nspc_narrative_sequence` FOREIGN KEY (`narrative_sequence_id`) REFERENCES `narrative_sequences` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function _ensureTemplatesTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $exists = $pdo->query("SHOW TABLES LIKE 'bang_page_templates'")->fetchColumn();
    if ($exists) return;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `bang_page_templates` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `template_key` varchar(128) NOT NULL,
          `name` varchar(255) NOT NULL,
          `pack_name` varchar(128) DEFAULT 'Default',
          `description` text DEFAULT NULL,
          `panel_count` int(11) NOT NULL DEFAULT 1,
          `canvas_width` int(11) NOT NULL DEFAULT 1024,
          `canvas_height` int(11) NOT NULL DEFAULT 1536,
          `bg_color` varchar(20) NOT NULL DEFAULT '#000000',
          `border_style` varchar(32) NOT NULL DEFAULT 'borderless',
          `stroke_color` varchar(20) NOT NULL DEFAULT '#222222',
          `stroke_width` float NOT NULL DEFAULT 2.0,
          `template_json` longtext NOT NULL CHECK (json_valid(`template_json`)),
          `is_system` tinyint(1) NOT NULL DEFAULT 0,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_bpt_key` (`template_key`),
          KEY `idx_bpt_pack` (`pack_name`),
          KEY `idx_bpt_panel_count` (`panel_count`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $builtIns = [
        ['splash', 'Splash (Full Bleed)', 'Full bleed single page 1024×1536', [['type'=>'panel','order'=>1,'x'=>0,'y'=>0,'w'=>1024,'h'=>1536,'fit'=>'cover','align'=>'center']]],
        ['1_big', '1 Big Framed', 'Single large framed panel with 24px margin', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>976,'h'=>1488,'fit'=>'cover','align'=>'center']]],
        ['2_stacked', '2 Stacked', 'Two wide stacked horizontal panels', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>976,'h'=>736,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>2,'x'=>24,'y'=>776,'w'=>976,'h'=>736,'fit'=>'cover','align'=>'center']]],
        ['3_big_top', '3 Big-Top', 'Wide establishing panel on top, 2 split panels below', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>976,'h'=>736,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>2,'x'=>24,'y'=>776,'w'=>480,'h'=>736,'fit'=>'cover','align'=>'top'],['type'=>'panel','order'=>3,'x'=>520,'y'=>776,'w'=>480,'h'=>736,'fit'=>'cover','align'=>'top']]],
        ['4_grid', '4 Grid (2×2)', 'Classic 2×2 symmetrical 4-panel grid', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>480,'h'=>736,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>2,'x'=>520,'y'=>24,'w'=>480,'h'=>736,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>3,'x'=>24,'y'=>776,'w'=>480,'h'=>736,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>4,'x'=>520,'y'=>776,'w'=>480,'h'=>736,'fit'=>'cover','align'=>'center']]],
        ['4_reaction_strips', '4 Reaction Strips', 'Four wide horizontal reaction strips (976×360)', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>976,'h'=>360,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>2,'x'=>24,'y'=>400,'w'=>976,'h'=>360,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>3,'x'=>24,'y'=>776,'w'=>976,'h'=>360,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>4,'x'=>24,'y'=>1152,'w'=>976,'h'=>360,'fit'=>'cover','align'=>'center']]],
        ['6_asymmetric', '6 Asymmetric', '1 wide top + 2 asymmetric mid + 3 bottom beat panels', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>976,'h'=>416,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>2,'x'=>24,'y'=>456,'w'=>640,'h'=>512,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>3,'x'=>680,'y'=>456,'w'=>320,'h'=>512,'fit'=>'cover','align'=>'top'],['type'=>'panel','order'=>4,'x'=>24,'y'=>984,'w'=>312,'h'=>528,'fit'=>'cover','align'=>'top'],['type'=>'panel','order'=>5,'x'=>352,'y'=>984,'w'=>320,'h'=>528,'fit'=>'cover','align'=>'top'],['type'=>'panel','order'=>6,'x'=>688,'y'=>984,'w'=>312,'h'=>528,'fit'=>'cover','align'=>'top']]],
        ['6_grid', '6 Grid (2×3)', 'Balanced 2 columns × 3 rows', [['type'=>'panel','order'=>1,'x'=>24,'y'=>24,'w'=>480,'h'=>480,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>2,'x'=>520,'y'=>24,'w'=>480,'h'=>480,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>3,'x'=>24,'y'=>520,'w'=>480,'h'=>480,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>4,'x'=>520,'y'=>520,'w'=>480,'h'=>480,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>5,'x'=>24,'y'=>1016,'w'=>480,'h'=>496,'fit'=>'cover','align'=>'center'],['type'=>'panel','order'=>6,'x'=>520,'y'=>1016,'w'=>480,'h'=>496,'fit'=>'cover','align'=>'center']]],
    ];

    $ins = $pdo->prepare("
        INSERT IGNORE INTO bang_page_templates (
            template_key, name, pack_name, description, panel_count,
            canvas_width, canvas_height, bg_color, border_style, stroke_color, stroke_width, template_json, is_system
        ) VALUES (?, ?, 'Built-in Presets', ?, ?, 1024, 1536, '#000000', 'borderless', '#222222', 2.0, ?, 1)
    ");

    foreach ($builtIns as [$key, $name, $desc, $items]) {
        $tplJson = json_encode([
            'template_key' => $key,
            'canvas'       => ['w' => 1024, 'h' => 1536, 'bg' => '#000000'],
            'border_style' => 'borderless',
            'stroke_color' => '#222222',
            'stroke_width' => 2.0,
            'items'        => $items,
        ], JSON_UNESCAPED_SLASHES);
        $ins->execute([$key, $name, $desc, count($items), $tplJson]);
    }
}

function _normalizeTemplateItems(array $rawItems): array
{
    $out   = [];
    $order = 1;
    foreach ($rawItems as $it) {
        if (!is_array($it)) continue;
        $type = $it['type'] ?? 'panel';
        if ($type === 'spacer') {
            $out[] = ['type' => 'spacer', 'h' => max(0, (int)($it['h'] ?? 16))];
            continue;
        }
        $slot = [
            'type'  => 'panel',
            'order' => (int)($it['order'] ?? $order),
            'x'     => (int)($it['x'] ?? 0),
            'y'     => (int)($it['y'] ?? 0),
            'w'     => (int)($it['w'] ?? 0),
            'h'     => (int)($it['h'] ?? 0),
            'fit'   => in_array(($it['fit'] ?? 'cover'), ['cover', 'contain'], true) ? $it['fit'] : 'cover',
            'align' => trim((string)($it['align'] ?? 'center')) ?: 'center',
        ];
        if (isset($it['zoom']) && is_numeric($it['zoom']) && (float)$it['zoom'] != 1.0) {
            $slot['zoom'] = (float)$it['zoom'];
        }
        if (isset($it['focus_x']) && is_numeric($it['focus_x'])) $slot['focus_x'] = (float)$it['focus_x'];
        if (isset($it['focus_y']) && is_numeric($it['focus_y'])) $slot['focus_y'] = (float)$it['focus_y'];
        if (!empty($it['offset_x'])) $slot['offset_x'] = (int)$it['offset_x'];
        if (!empty($it['offset_y'])) $slot['offset_y'] = (int)$it['offset_y'];
        if (!empty($it['render_w'])) $slot['render_w'] = (int)$it['render_w'];
        if (!empty($it['render_h'])) $slot['render_h'] = (int)$it['render_h'];
        if (!empty($it['fill_color']) && $it['fill_color'] !== 'transparent') $slot['fill_color'] = trim((string)$it['fill_color']);
        if (!empty($it['border_style'])) $slot['border_style'] = trim((string)$it['border_style']);
        if (!empty($it['stroke_color'])) $slot['stroke_color'] = trim((string)$it['stroke_color']);
        if (isset($it['stroke_width'])) $slot['stroke_width'] = (float)$it['stroke_width'];
        if (!empty($it['role'])) $slot['role'] = trim((string)$it['role']);

        $out[] = $slot;
        $order++;
    }
    return $out;
}

function _validateTemplateItems(array $items, int $canvasW, int $canvasH): array
{
    $errors   = [];
    $warnings = [];
    $rects    = [];

    foreach ($items as $idx => $it) {
        if (!is_array($it) || ($it['type'] ?? 'panel') !== 'panel') continue;
        $o = (int)($it['order'] ?? $idx + 1);
        $x = (int)($it['x'] ?? 0);
        $y = (int)($it['y'] ?? 0);
        $w = (int)($it['w'] ?? 0);
        $h = (int)($it['h'] ?? 0);

        if ($w <= 0 || $h <= 0) $errors[] = "Slot #$o invalid size ({$w}×{$h}).";
        if ($x < 0 || $y < 0 || ($x + $w) > $canvasW || ($y + $h) > $canvasH) {
            $errors[] = "Slot #$o exceeds canvas ({$x},{$y} {$w}×{$h} in {$canvasW}×{$canvasH}).";
        }
        if ($w > 0 && $h > 0 && max($w / $h, $h / $w) > 3.0) {
            $warnings[] = "Slot #$o aspect (" . round(max($w / $h, $h / $w), 2) . ":1) > 3:1.";
        }
        if (($x % 8) !== 0 || ($y % 8) !== 0 || ($w % 8) !== 0 || ($h % 8) !== 0) {
            $warnings[] = "Slot #$o not aligned to 8px grid.";
        }
        $rects[] = ['o' => $o, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    $rc = count($rects);
    for ($i = 0; $i < $rc; $i++) {
        for ($j = $i + 1; $j < $rc; $j++) {
            $a = $rects[$i];
            $b = $rects[$j];
            if ($a['x'] < ($b['x'] + $b['w']) && ($a['x'] + $a['w']) > $b['x'] &&
                $a['y'] < ($b['y'] + $b['h']) && ($a['y'] + $a['h']) > $b['y']) {
                $errors[] = "Overlap between Slot #{$a['o']} and Slot #{$b['o']}.";
            }
        }
    }

    return ['errors' => $errors, 'warnings' => $warnings];
}

// ── Fast Batched Resolution Helpers ──────────────────────────────────────────

function _resolveBatchConfigs(PDO $pdo, array $rows, SpwBase $spw, bool $includeAllFrames = true, bool $checkImageSizes = true): array
{
    if (empty($rows)) return [];

    $publicPathAbs = rtrim($spw->getProjectPath() . '/public', '/');

    $seqIds       = [];
    $sketchNames  = [];
    $sketchIdsIn  = [];
    $explicitFids = [];
    $decodedCfgs  = [];

    foreach ($rows as $idx => $row) {
        if (!empty($row['narrative_sequence_id'])) {
            $seqIds[(int)$row['narrative_sequence_id']] = true;
        }
        $cfg = json_decode($row['config_json'] ?? '{}', true) ?: [];
        $decodedCfgs[$idx] = $cfg;
        foreach (($cfg['items'] ?? []) as $item) {
            if (!is_array($item) || ($item['type'] ?? 'panel') !== 'panel') continue;
            $sn = trim((string)($item['sketch_name'] ?? ''));
            if ($sn !== '') $sketchNames[$sn] = true;
            $si = (int)($item['sketch_id'] ?? 0);
            if ($si > 0) $sketchIdsIn[$si] = true;
            if (!empty($item['frame_id'])) $explicitFids[(int)$item['frame_id']] = true;
        }
    }

    $seqQueuesById = [];
    if (!empty($seqIds)) {
        $ids = array_keys($seqIds);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $st  = $pdo->prepare("SELECT id, sequence_data FROM narrative_sequences WHERE id IN ($ph)");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $q = [];
            $sd = json_decode($sr['sequence_data'] ?? '[]', true);
            if (is_array($sd)) {
                foreach ($sd as $entry) {
                    if (is_array($entry) && !empty($entry['sketch_id']) && !empty($entry['frame_id'])) {
                        $sid = (int)$entry['sketch_id'];
                        $fid = (int)$entry['frame_id'];
                        $q[$sid][] = $fid;
                        $explicitFids[$fid] = true;
                    }
                }
            }
            $seqQueuesById[(int)$sr['id']] = $q;
        }
    }

    $sketchesByName = [];
    $sketchesById   = [];
    if (!empty($sketchNames)) {
        $names = array_keys($sketchNames);
        $ph    = implode(',', array_fill(0, count($names), '?'));
        $st    = $pdo->prepare("SELECT id, name FROM sketches WHERE name IN ($ph)");
        $st->execute($names);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sk) {
            $sk['id'] = (int)$sk['id'];
            $sketchesByName[$sk['name']] = $sk;
            $sketchesById[$sk['id']]     = $sk;
        }
    }
    $missingIds = array_diff(array_keys($sketchIdsIn), array_keys($sketchesById));
    if (!empty($missingIds)) {
        $ids = array_values($missingIds);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $st  = $pdo->prepare("SELECT id, name FROM sketches WHERE id IN ($ph)");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sk) {
            $sk['id'] = (int)$sk['id'];
            $sketchesById[$sk['id']] = $sk;
        }
    }

    $allResolvedSketchIds = array_keys($sketchesById);
    $framesBySketch = [];
    if (!empty($allResolvedSketchIds)) {
        $ph = implode(',', array_fill(0, count($allResolvedSketchIds), '?'));

        $stF2s = $pdo->prepare("
            SELECT fs.to_id AS sketch_id, f.id, f.filename, f.name
            FROM frames_2_sketches fs
            JOIN frames f ON f.id = fs.from_id
            WHERE fs.to_id IN ($ph)
            ORDER BY f.id DESC
        ");
        $stF2s->execute($allResolvedSketchIds);
        foreach ($stF2s->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $sid = (int)$fr['sketch_id'];
            $fid = (int)$fr['id'];
            $framesBySketch[$sid][$fid] = [
                'id'       => $fid,
                'filename' => $fr['filename'],
                'name'     => $fr['name'],
            ];
        }

        $stSf = $pdo->prepare("
            SELECT sf.sketch_id, f.id, f.filename, f.name
            FROM sketch_frames sf
            JOIN frames f ON f.id = sf.frame_id
            WHERE sf.sketch_id IN ($ph)
            ORDER BY f.id DESC
        ");
        $stSf->execute($allResolvedSketchIds);
        foreach ($stSf->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $sid = (int)$fr['sketch_id'];
            $fid = (int)$fr['id'];
            if (!isset($framesBySketch[$sid][$fid])) {
                $framesBySketch[$sid][$fid] = [
                    'id'       => $fid,
                    'filename' => $fr['filename'],
                    'name'     => $fr['name'],
                ];
            }
        }

        foreach ($framesBySketch as $sid => &$fMap) {
            krsort($fMap, SORT_NUMERIC);
            $fMap = array_values($fMap);
        }
        unset($fMap);
    }

    $framesById = [];
    if (!empty($explicitFids)) {
        $fids = array_keys($explicitFids);
        $ph   = implode(',', array_fill(0, count($fids), '?'));
        $st   = $pdo->prepare("SELECT id, filename, name FROM frames WHERE id IN ($ph)");
        $st->execute($fids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $framesById[(int)$fr['id']] = [
                'id'       => (int)$fr['id'],
                'filename' => $fr['filename'],
                'name'     => $fr['name'],
            ];
        }
    }

    $queueCountsBySketch = [];
    if (!empty($allResolvedSketchIds)) {
        $ph = implode(',', array_fill(0, count($allResolvedSketchIds), '?'));
        $stQ = $pdo->prepare("
            SELECT entity_id, status, COUNT(*) AS cnt
            FROM map_run_queue
            WHERE entity_type = 'sketches'
              AND asset_type = 'frames'
              AND entity_id IN ($ph)
              AND status IN ('pending', 'processing', 'failed')
            GROUP BY entity_id, status
        ");
        $stQ->execute($allResolvedSketchIds);
        foreach ($stQ->fetchAll(PDO::FETCH_ASSOC) as $qr) {
            $queueCountsBySketch[(int)$qr['entity_id']][$qr['status']] = (int)$qr['cnt'];
        }
    }

    $imgSizeCache = [];
    $output       = [];

    foreach ($rows as $rowIdx => $row) {
        $cfg     = $decodedCfgs[$rowIdx];
        $items   = is_array($cfg['items'] ?? null) ? $cfg['items'] : [];
        $canvasW = (int)($row['canvas_width'] ?: 1024);
        $canvasH = (int)($row['canvas_height'] ?: 1536);

        $seqQueues = !empty($row['narrative_sequence_id'])
            ? ($seqQueuesById[(int)$row['narrative_sequence_id']] ?? [])
            : [];

        $errors        = [];
        $warnings      = [];
        $resolvedItems = [];
        $panelRects    = [];

        $panelCount      = 0;
        $spacerCount     = 0;
        $readyFrames     = 0;
        $missingFrames   = 0;
        $missingSketches = 0;

        $qCounts = ['pending' => 0, 'processing' => 0, 'failed' => 0];
        $countedSketchesForQ = [];

        foreach ($items as $idx => $item) {
            if (!is_array($item)) continue;
            $type = $item['type'] ?? 'panel';

            if ($type === 'spacer') {
                $spacerCount++;
                $resolvedItems[] = [
                    'item_index' => $idx,
                    'type'       => 'spacer',
                    'h'          => (int)($item['h'] ?? 0),
                ];
                continue;
            }

            $panelCount++;
            $order      = (int)($item['order'] ?? $panelCount);
            $x          = (int)($item['x'] ?? 0);
            $y          = (int)($item['y'] ?? 0);
            $w          = (int)($item['w'] ?? 0);
            $h          = (int)($item['h'] ?? 0);
            $sketchName = trim((string)($item['sketch_name'] ?? ''));
            $sketchIdIn = (int)($item['sketch_id'] ?? 0);
            $pinnedFid  = !empty($item['frame_id']) ? (int)$item['frame_id'] : 0;

            $crop = _resolvePanelCropParams($item);

            $sketchRow = null;
            if ($sketchName !== '' && isset($sketchesByName[$sketchName])) {
                $sketchRow = $sketchesByName[$sketchName];
            } elseif ($sketchIdIn > 0 && isset($sketchesById[$sketchIdIn])) {
                $sketchRow = $sketchesById[$sketchIdIn];
            }

            $resolvedSketchId  = $sketchRow ? (int)$sketchRow['id'] : null;
            $displaySketchName = $sketchName !== '' ? $sketchName : ($sketchRow['name'] ?? '');
            $panelLabel        = "Panel #$order" . ($displaySketchName !== '' ? " ($displaySketchName)" : '');

            if ($resolvedSketchId && !isset($countedSketchesForQ[$resolvedSketchId])) {
                $countedSketchesForQ[$resolvedSketchId] = true;
                foreach (['pending', 'processing', 'failed'] as $stKey) {
                    $qCounts[$stKey] += $queueCountsBySketch[$resolvedSketchId][$stKey] ?? 0;
                }
            }

            if ($w <= 0 || $h <= 0) {
                $errors[] = "$panelLabel has invalid dimensions ({$w}×{$h}).";
            }
            if ($x < 0 || $y < 0 || ($x + $w) > $canvasW || ($y + $h) > $canvasH) {
                $errors[] = "$panelLabel exceeds canvas bounds ({$x},{$y} {$w}×{$h} in {$canvasW}×{$canvasH}).";
            }
            if ($w > 0 && $h > 0 && max($w / $h, $h / $w) > 3.0) {
                $warnings[] = "$panelLabel aspect ratio (" . round(max($w / $h, $h / $w), 2) . ":1) exceeds 3:1 sliver rule.";
            }
            if (($x % 8) !== 0 || ($y % 8) !== 0 || ($w % 8) !== 0 || ($h % 8) !== 0) {
                $warnings[] = "$panelLabel is not aligned to the 8px grid.";
            }

            $panelRects[] = ['label' => $panelLabel, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];

            $availFrames = $resolvedSketchId ? ($framesBySketch[$resolvedSketchId] ?? []) : [];

            $chosenFrame = null;
            if ($pinnedFid > 0 && isset($framesById[$pinnedFid])) {
                $chosenFrame = $framesById[$pinnedFid] + ['source' => 'pinned'];
            }
            if (!$chosenFrame && $resolvedSketchId && !empty($seqQueues[$resolvedSketchId])) {
                $seqFid = array_shift($seqQueues[$resolvedSketchId]);
                if (isset($framesById[$seqFid])) {
                    $chosenFrame = $framesById[$seqFid] + ['source' => 'sequence'];
                }
            }
            if (!$chosenFrame && !empty($availFrames)) {
                $chosenFrame = $availFrames[0] + ['source' => 'latest'];
            }

            if ($chosenFrame && $checkImageSizes) {
                $abs = $publicPathAbs . '/' . ltrim($chosenFrame['filename'], '/');
                $chosenFrame['abs_path'] = $abs;
                if (!isset($imgSizeCache[$abs])) {
                    $exists = file_exists($abs);
                    $sz = $exists ? @getimagesize($abs) : false;
                    $imgSizeCache[$abs] = [
                        'exists' => $exists,
                        'w'      => !empty($sz[0]) ? (int)$sz[0] : null,
                        'h'      => !empty($sz[1]) ? (int)$sz[1] : null,
                    ];
                }
                $meta = $imgSizeCache[$abs];
                $chosenFrame['exists'] = $meta['exists'];
                if ($meta['w'] && $meta['h']) {
                    $chosenFrame['img_w'] = $meta['w'];
                    $chosenFrame['img_h'] = $meta['h'];
                    if ($w > 0 && $h > 0) {
                        $panelAr = $w / $h;
                        $imgAr   = $meta['w'] / $meta['h'];
                        $diff    = abs($panelAr - $imgAr) / max($panelAr, $imgAr);
                        if ($diff > 0.08) {
                            $warnings[] = "$panelLabel frame #{$chosenFrame['id']} ({$meta['w']}×{$meta['h']}) differs from panel aspect ({$w}×{$h}) by " . round($diff * 100) . "% ({$crop['fit']} / {$crop['align']}).";
                        }
                    }
                }
            }

            if (!$resolvedSketchId) {
                $missingSketches++;
                $warnings[] = "$panelLabel: sketch not found in database.";
            } elseif (!$chosenFrame) {
                $missingFrames++;
                $warnings[] = "$panelLabel: sketch #$resolvedSketchId has no rendered frames yet.";
            } else {
                $readyFrames++;
            }

            $resolvedItems[] = array_merge([
                'item_index'         => $idx,
                'type'               => 'panel',
                'order'              => $order,
                'x'                  => $x,
                'y'                  => $y,
                'w'                  => $w,
                'h'                  => $h,
                'sketch_id_input'    => $sketchIdIn,
                'sketch_name'        => $displaySketchName,
                'pinned_frame_id'    => $pinnedFid ?: null,
                'resolved_sketch_id' => $resolvedSketchId,
                'resolved_frame'     => $chosenFrame,
                'available_frames'   => $includeAllFrames ? $availFrames : [],
            ], $crop);
        }

        $rc = count($panelRects);
        for ($i = 0; $i < $rc; $i++) {
            for ($j = $i + 1; $j < $rc; $j++) {
                $a = $panelRects[$i];
                $b = $panelRects[$j];
                if ($a['x'] < ($b['x'] + $b['w']) && ($a['x'] + $a['w']) > $b['x'] &&
                    $a['y'] < ($b['y'] + $b['h']) && ($a['y'] + $a['h']) > $b['y']) {
                    $errors[] = "Overlap between {$a['label']} and {$b['label']}.";
                }
            }
        }

        $output[$rowIdx] = [
            'items'        => $resolvedItems,
            'errors'       => $errors,
            'warnings'     => $warnings,
            'queue_status' => $qCounts,
            'summary'      => [
                'panel_count'      => $panelCount,
                'spacer_count'     => $spacerCount,
                'ready_frames'     => $readyFrames,
                'missing_frames'   => $missingFrames,
                'missing_sketches' => $missingSketches,
                'is_valid'         => empty($errors),
            ],
        ];
    }

    return $output;
}

function _resolvePanelCropParams(array $item): array
{
    $rawFit = strtolower(trim((string)($item['fit'] ?? 'cover')));
    $fit    = in_array($rawFit, ['cover', 'contain'], true) ? $rawFit : 'cover';
    $align  = strtolower(trim((string)($item['align'] ?? 'center')));
    if ($align === '') $align = 'center';

    $alignMap = [
        'top-left'      => [0.0, 0.0], 'left-top'      => [0.0, 0.0],
        'top'           => [0.5, 0.0], 'top-center'    => [0.5, 0.0],
        'top-right'     => [1.0, 0.0], 'right-top'     => [1.0, 0.0],
        'left'          => [0.0, 0.5], 'center-left'   => [0.0, 0.5],
        'center'        => [0.5, 0.5],
        'right'         => [1.0, 0.5], 'center-right'  => [1.0, 0.5],
        'bottom-left'   => [0.0, 1.0], 'left-bottom'   => [0.0, 1.0],
        'bottom'        => [0.5, 1.0], 'bottom-center' => [0.5, 1.0],
        'bottom-right'  => [1.0, 1.0], 'right-bottom'  => [1.0, 1.0],
    ];
    [$fx, $fy] = $alignMap[$align] ?? [0.5, 0.5];

    if (isset($item['focus_x']) && is_numeric($item['focus_x'])) {
        $fx = max(0.0, min(1.0, (float)$item['focus_x']));
    }
    if (isset($item['focus_y']) && is_numeric($item['focus_y'])) {
        $fy = max(0.0, min(1.0, (float)$item['focus_y']));
    }

    $zoom    = isset($item['zoom']) && is_numeric($item['zoom']) ? max(0.1, min(5.0, (float)$item['zoom'])) : 1.0;
    $offsetX = isset($item['offset_x']) ? (int)$item['offset_x'] : 0;
    $offsetY = isset($item['offset_y']) ? (int)$item['offset_y'] : 0;

    return [
        'fit'          => $fit,
        'align'        => $align,
        'focus_x'      => $fx,
        'focus_y'      => $fy,
        'zoom'         => $zoom,
        'offset_x'     => $offsetX,
        'offset_y'     => $offsetY,
        'render_w'     => !empty($item['render_w']) ? (int)$item['render_w'] : null,
        'render_h'     => !empty($item['render_h']) ? (int)$item['render_h'] : null,
        'fill_color'   => !empty($item['fill_color']) ? trim((string)$item['fill_color']) : 'transparent',
        'border_style' => !empty($item['border_style']) ? trim((string)$item['border_style']) : null,
        'stroke_color' => !empty($item['stroke_color']) ? trim((string)$item['stroke_color']) : null,
        'stroke_width' => isset($item['stroke_width']) ? (float)$item['stroke_width'] : null,
    ];
}

function _resolveSketchRow(PDO $pdo, string $sketchName, int $sketchId): ?array
{
    if ($sketchName !== '') {
        $st = $pdo->prepare("SELECT id, name FROM sketches WHERE name = ? LIMIT 1");
        $st->execute([$sketchName]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }
    if ($sketchId > 0) {
        $st = $pdo->prepare("SELECT id, name FROM sketches WHERE id = ? LIMIT 1");
        $st->execute([$sketchId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }
    return null;
}

function _getFramesForSketchIndexed(PDO $pdo, int $sketchId): array
{
    $stmt = $pdo->prepare("
        SELECT f.id, f.filename, f.name
        FROM frames_2_sketches fs
        JOIN frames f ON f.id = fs.from_id
        WHERE fs.to_id = ?
        UNION
        SELECT f.id, f.filename, f.name
        FROM sketch_frames sf
        JOIN frames f ON f.id = sf.frame_id
        WHERE sf.sketch_id = ?
        ORDER BY id DESC
    ");
    $stmt->execute([$sketchId, $sketchId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $seen = [];
    $out  = [];
    foreach ($rows as $r) {
        $fid = (int)$r['id'];
        if (isset($seen[$fid])) continue;
        $seen[$fid] = true;
        $out[] = ['id' => $fid, 'filename' => $r['filename'], 'name' => $r['name']];
    }
    return $out;
}

function _findOrCreatePageSequence(PDO $pdo, string $pageId, string $projectCode, string $sequenceKey, array $items): int
{
    $stmt = $pdo->prepare("SELECT id, sequence_data FROM narrative_sequences WHERE name = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$pageId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    $existingFrameQueues = [];
    if ($existing) {
        $oldData = json_decode($existing['sequence_data'] ?? '[]', true);
        if (is_array($oldData)) {
            foreach ($oldData as $entry) {
                if (is_array($entry) && !empty($entry['sketch_id']) && !empty($entry['frame_id'])) {
                    $existingFrameQueues[(int)$entry['sketch_id']][] = (int)$entry['frame_id'];
                }
            }
        }
    }

    $panels = array_values(array_filter($items, fn($it) => ($it['type'] ?? '') === 'panel'));
    usort($panels, fn($a, $b) => ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)));

    $seqEntries = [];
    foreach ($panels as $p) {
        $sk = _resolveSketchRow($pdo, trim((string)($p['sketch_name'] ?? '')), (int)($p['sketch_id'] ?? 0));
        if (!$sk) continue;
        $sid = (int)$sk['id'];
        $fid = !empty($p['frame_id']) ? (int)$p['frame_id'] : null;

        if (!$fid && !empty($existingFrameQueues[$sid])) {
            $fid = array_shift($existingFrameQueues[$sid]);
        }
        if (!$fid) {
            $avail = _getFramesForSketchIndexed($pdo, $sid);
            if (!empty($avail)) $fid = (int)$avail[0]['id'];
        }
        $seqEntries[] = ['sketch_id' => $sid, 'frame_id' => $fid];
    }

    $seqJson = json_encode($seqEntries);

    if ($existing) {
        $pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?")
            ->execute([$seqJson, (int)$existing['id']]);
        return (int)$existing['id'];
    }

    $desc = trim("Page Plan: $projectCode / $sequenceKey ($pageId)");
    $pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data) VALUES (?, ?, ?)")
        ->execute([mb_substr($pageId, 0, 255), $desc, $seqJson]);
    return (int)$pdo->lastInsertId();
}

function _syncConfigToNarrativeSequence(PDO $pdo, array $row, SpwBase $spw): int
{
    $batch    = _resolveBatchConfigs($pdo, [$row], $spw, false, false);
    $resolved = $batch[0];
    $panels   = array_values(array_filter($resolved['items'], fn($it) => ($it['type'] ?? '') === 'panel'));
    usort($panels, fn($a, $b) => ((int)($a['order'] ?? 0)) <=> ((int)($b['order'] ?? 0)));

    $seqEntries = [];
    foreach ($panels as $p) {
        if (empty($p['resolved_sketch_id'])) continue;
        $seqEntries[] = [
            'sketch_id' => (int)$p['resolved_sketch_id'],
            'frame_id'  => !empty($p['resolved_frame']['id']) ? (int)$p['resolved_frame']['id'] : null,
        ];
    }

    $seqJson = json_encode($seqEntries);
    $seqId   = !empty($row['narrative_sequence_id']) ? (int)$row['narrative_sequence_id'] : 0;

    if ($seqId > 0) {
        $chk = $pdo->prepare("SELECT id FROM narrative_sequences WHERE id = ?");
        $chk->execute([$seqId]);
        if ($chk->fetchColumn()) {
            $pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?")
                ->execute([$seqJson, $seqId]);
            return $seqId;
        }
    }

    $desc = trim("Page Plan: " . ($row['project_code'] ?? '') . " / " . ($row['sequence_key'] ?? '') . " (" . $row['page_id'] . ")");
    $pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data) VALUES (?, ?, ?)")
        ->execute([mb_substr($row['page_id'], 0, 255), $desc, $seqJson]);
    $newSeqId = (int)$pdo->lastInsertId();

    $pdo->prepare("UPDATE narrative_sequence_panel_configs SET narrative_sequence_id = ? WHERE id = ?")
        ->execute([$newSeqId, (int)$row['id']]);

    return $newSeqId;
}

function _buildPresetRects(string $preset, int $count, int $cw, int $ch, int $m, int $g): array
{
    $snap8  = fn($v) => max(8, (int)(round($v / 8) * 8));
    $innerW = $cw - 2 * $m;
    $innerH = $ch - 2 * $m;
    $rects  = [];

    if ($preset === 'splash') {
        for ($i = 0; $i < $count; $i++) {
            $rects[] = ['x' => 0, 'y' => 0, 'w' => $cw, 'h' => $ch];
        }
        return $rects;
    }

    if ($preset === '1_big') {
        for ($i = 0; $i < $count; $i++) {
            $rects[] = ['x' => $m, 'y' => $m, 'w' => $innerW, 'h' => $innerH];
        }
        return $rects;
    }

    if ($preset === '2_stacked') {
        $ph = $snap8(($innerH - $g) / 2);
        return [
            ['x' => $m, 'y' => $m, 'w' => $innerW, 'h' => $ph],
            ['x' => $m, 'y' => $m + $ph + $g, 'w' => $innerW, 'h' => $innerH - $ph - $g],
        ];
    }

    if ($preset === '3_big_top') {
        $topH  = $snap8(($innerH - $g) / 2);
        $botH  = $innerH - $topH - $g;
        $colW  = $snap8(($innerW - $g) / 2);
        $col2W = $innerW - $colW - $g;
        return [
            ['x' => $m, 'y' => $m, 'w' => $innerW, 'h' => $topH],
            ['x' => $m, 'y' => $m + $topH + $g, 'w' => $colW, 'h' => $botH],
            ['x' => $m + $colW + $g, 'y' => $m + $topH + $g, 'w' => $col2W, 'h' => $botH],
        ];
    }

    if ($preset === '4_reaction_strips') {
        $strips = max(1, min(4, $count));
        $sh     = $snap8(($innerH - ($strips - 1) * $g) / $strips);
        for ($i = 0; $i < $count; $i++) {
            $row = $i % $strips;
            $y   = $m + $row * ($sh + $g);
            $h   = ($row === $strips - 1) ? ($ch - $m - $y) : $sh;
            $rects[] = ['x' => $m, 'y' => $y, 'w' => $innerW, 'h' => max(64, $h)];
        }
        return $rects;
    }

    if ($preset === '6_asymmetric') {
        $r1h = $snap8($innerH * 0.28);
        $r2h = $snap8($innerH * 0.34);
        $r3h = $innerH - $r1h - $r2h - 2 * $g;
        $w2a = $snap8(($innerW - $g) * 0.66);
        $w2b = $innerW - $w2a - $g;
        $w3  = $snap8(($innerW - 2 * $g) / 3);
        $w3c = $innerW - 2 * $w3 - 2 * $g;
        $y2  = $m + $r1h + $g;
        $y3  = $y2 + $r2h + $g;
        return [
            ['x' => $m, 'y' => $m, 'w' => $innerW, 'h' => $r1h],
            ['x' => $m, 'y' => $y2, 'w' => $w2a, 'h' => $r2h],
            ['x' => $m + $w2a + $g, 'y' => $y2, 'w' => $w2b, 'h' => $r2h],
            ['x' => $m, 'y' => $y3, 'w' => $w3, 'h' => $r3h],
            ['x' => $m + $w3 + $g, 'y' => $y3, 'w' => $w3, 'h' => $r3h],
            ['x' => $m + 2 * ($w3 + $g), 'y' => $y3, 'w' => $w3c, 'h' => $r3h],
        ];
    }

    if ($preset === '4_grid') {
        $cols = 2;
        $rows = 2;
    } else {
        $cols = $count <= 2 ? 1 : ($count <= 6 ? 2 : 3);
        $rows = max(1, (int)ceil($count / $cols));
    }

    $cellW = $snap8(($innerW - ($cols - 1) * $g) / $cols);
    $cellH = $snap8(($innerH - ($rows - 1) * $g) / $rows);

    for ($i = 0; $i < $count; $i++) {
        $r = (int)floor($i / $cols);
        $c = $i % $cols;
        $x = $m + $c * ($cellW + $g);
        $y = $m + $r * ($cellH + $g);
        $w = ($c === $cols - 1) ? ($cw - $m - $x) : $cellW;
        $h = ($r === $rows - 1) ? ($ch - $m - $y) : $cellH;
        $rects[] = ['x' => $x, 'y' => $y, 'w' => max(64, $w), 'h' => max(64, $h)];
    }
    return $rects;
}

function _syncBangElementIndex(PDO $pdo, int $arrId, int $canvasId, array $scene): void
{
    try {
        $pdo->prepare("DELETE FROM bang_elements WHERE arrangement_id = ?")->execute([$arrId]);
        $elements = $scene['elements'] ?? [];
        if (empty($elements)) return;

        $stmt = $pdo->prepare("
            INSERT INTO bang_elements (arrangement_id, canvas_id, element_uid, element_type, frame_id, text_content, x, y, z_index)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($elements as $el) {
            $uid  = $el['uid'] ?? uniqid('el_', true);
            $type = $el['type'] ?? 'image';
            if (in_array($type, ['shout', 'thought', 'whisper'], true)) $type = 'balloon';
            if (in_array($type, ['panel', 'speed_lines', 'impact_frame'], true)) $type = 'shape';

            $frameId = !empty($el['frame_id']) ? (int)$el['frame_id'] : null;
            $text    = $el['text'] ?? null;
            $x       = (float)($el['x'] ?? 0);
            $y       = (float)($el['y'] ?? 0);
            $z       = (int)($el['z_index'] ?? 0);

            $stmt->execute([$arrId, $canvasId, $uid, $type, $frameId, $text, $x, $y, $z]);
        }
    } catch (\Throwable $e) {
        error_log("BANG! Page Plan element index sync failed: " . $e->getMessage());
    }
}
