<?php
// public/sceki3/api.php
// JSON API for Scene Kitchen v3 (PDO-only, isolated from legacy modules).
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../env_locals.php';
require_once __DIR__ . '/ScekiSchema.php';
require_once __DIR__ . '/ScekiEngine.php';

try {
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        http_response_code(401);
        exit(json_encode(['ok' => false, 'error' => 'Not authenticated']));
    }

    $raw   = file_get_contents('php://input');
    $input = json_decode($raw ?: '{}', true);
    if (!is_array($input)) $input = [];
    foreach ($_POST as $k => $v) {
        if (!isset($input[$k])) $input[$k] = $v;
    }
    foreach ($_GET as $k => $v) {
        if (!isset($input[$k])) $input[$k] = $v;
    }

    $action = trim((string)($input['action'] ?? ''));
    $pyapiUrl = (string)($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009');
    $engine = new ScekiEngine($pdo, (string)$framesDirRel, $pyapiUrl);

    switch ($action) {
        case 'catalog_meta':
            s3_ok($engine->getIngredientCatalogMeta());

        case 'fetch_kg_tree':
            $catId   = !empty($input['root_category_id']) ? (int)$input['root_category_id'] : null;
            $type    = trim((string)($input['node_type'] ?? ''));
            $q       = trim((string)($input['q'] ?? ''));
            $nodeIds = (isset($input['node_ids']) && is_array($input['node_ids'])) ? $input['node_ids'] : null;
            s3_ok($engine->fetchKgTree($catId, $type, $q, 250, $nodeIds));

        case 'fetch_mini_graph':
            $nodeId = (int)($input['node_id'] ?? 0);
            $hops   = (int)($input['hops'] ?? 1);
            if ($nodeId <= 0) s3_fail('Invalid node_id');
            s3_ok($engine->fetchSubgraph($nodeId, $hops));

        case 'fetch_pairwise_edges':
            $ids = is_array($input['node_ids'] ?? null) ? $input['node_ids'] : [];
            s3_ok(['edges' => $engine->fetchPairwiseEdges($ids)]);

        case 'fetch_ingredients':
            $source  = trim((string)($input['source'] ?? 'sketch_templates'));
            $filters = is_array($input['filters'] ?? null) ? $input['filters'] : [];
            $prefix  = trim((string)($input['project_prefix'] ?? ''));
            s3_ok(['items' => $engine->fetchIngredients($source, $filters, $prefix)]);

        case 'sync_vocab_continuity':
            $scopes = is_array($input['scopes'] ?? null) ? $input['scopes'] : ['anivoc', 'camera', 'templates', 'interactions'];
            s3_ok(['stats' => $engine->syncVocabToContinuity($scopes)]);

        case 'get_vocab_override':
            $src    = trim((string)($input['source'] ?? ''));
            $sid    = (int)($input['source_id'] ?? 0);
            $prefix = trim((string)($input['project_prefix'] ?? ''));
            s3_ok($engine->getVocabItemOverride($src, $sid, $prefix));

        case 'save_vocab_override':
            $src    = trim((string)($input['source'] ?? ''));
            $sid    = (int)($input['source_id'] ?? 0);
            $global = (string)($input['global_directive'] ?? '');
            $prefix = trim((string)($input['project_prefix'] ?? ''));
            $mode   = trim((string)($input['override_mode'] ?? 'none'));
            $ovText = (string)($input['prompt_override'] ?? '');
            s3_ok(['saved' => $engine->saveVocabOverride($src, $sid, $global, $prefix, $mode, $ovText)]);

        case 'export_almanac':
            $prefix = trim((string)($input['project_prefix'] ?? ''));
            $scopes = is_array($input['scopes'] ?? null) ? $input['scopes'] : ['anivoc', 'camera', 'templates', 'interactions'];
            s3_ok($engine->exportAlmanac($prefix, $scopes));

        case 'bind_node_tag':
            $nid    = (int)($input['kg_node_id'] ?? 0);
            $tag    = (string)($input['tag_name'] ?? '');
            $desc   = isset($input['description']) ? (string)$input['description'] : null;
            $fid    = !empty($input['frame_id']) ? (int)$input['frame_id'] : null;
            $oldTag = isset($input['old_tag_name']) ? (string)$input['old_tag_name'] : null;
            $rename = !empty($input['rename_entity']);
            s3_ok(['binding' => $engine->bindNodeToTag($nid, $tag, $desc, $fid, $oldTag, $rename)]);

        case 'get_kg_reservations':
            s3_ok(['reservations' => $engine->getKgReservationsSummary()]);

        case 'sync_prefix_to_kg':
            $prefix = (string)($input['prefix'] ?? '');
            $catId  = (int)($input['category_id'] ?? 0);
            $group  = !isset($input['group_by_type']) || !empty($input['group_by_type']);
            s3_ok(['stats' => $engine->syncTagsPrefixToKg($prefix, $catId, $group)]);

        case 'cook':
            s3_ok($engine->cookScene($input));

        case 'expand_preview':
            $rawText   = (string)($input['raw_text'] ?? '');
            $overrides = is_array($input['overrides'] ?? null) ? $input['overrides'] : [];
            s3_ok(['expanded' => $engine->expandContinuityTags($rawText, $overrides)]);

        case 'pin_node_frame':
            $nid = (int)($input['kg_node_id'] ?? 0);
            $fid = (int)($input['frame_id'] ?? 0);
            s3_ok(['pinned' => $engine->pinNodeFrame($nid, $fid)]);

        case 'save_recipe':
            $recId = !empty($input['id']) ? (int)$input['id'] : 0;
            $name  = trim((string)($input['name'] ?? 'Untitled Scene')) ?: 'Untitled Scene';
            $catId = !empty($input['project_category_id']) ? (int)$input['project_category_id'] : null;
            $rec   = $input['recipe'] ?? [];
            $notes = trim((string)($input['notes'] ?? ''));
            $json  = json_encode($rec, JSON_UNESCAPED_UNICODE);
            if ($recId > 0) {
                $stmt = $pdo->prepare("UPDATE sceki_recipes SET name = ?, project_category_id = ?, recipe_json = ?, notes = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$name, $catId, $json, $notes, $recId]);
                s3_ok(['id' => $recId, 'name' => $name, 'updated' => true]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO sceki_recipes (name, project_category_id, recipe_json, notes) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $catId, $json, $notes]);
                s3_ok(['id' => (int)$pdo->lastInsertId(), 'name' => $name, 'updated' => false]);
            }

        case 'list_recipes':
            $page  = max(1, (int)($input['page'] ?? 1));
            $limit = 12;
            $off   = ($page - 1) * $limit;
            $total = (int)$pdo->query("SELECT COUNT(*) FROM sceki_recipes")->fetchColumn();
            $stmt  = $pdo->prepare("SELECT id, name, project_category_id, created_at FROM sceki_recipes ORDER BY updated_at DESC LIMIT $limit OFFSET $off");
            $stmt->execute();
            s3_ok([
                'rows'  => $stmt->fetchAll(PDO::FETCH_ASSOC),
                'page'  => $page,
                'pages' => max(1, (int)ceil($total / $limit)),
            ]);

        case 'load_recipe':
            $id   = (int)($input['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM sceki_recipes WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row  = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) s3_fail('Recipe not found', 404);
            s3_ok([
                'name'   => $row['name'],
                'notes'  => $row['notes'] ?? '',
                'recipe' => json_decode($row['recipe_json'] ?? '{}', true) ?: [],
            ]);

        case 'delete_recipe':
            $id = (int)($input['id'] ?? 0);
            $pdo->prepare("DELETE FROM sceki_recipes WHERE id = ?")->execute([$id]);
            s3_ok();

        case 'recent_history':
            $stmt = $pdo->query("
                SELECT h.id, h.sketch_id, h.sketch_name, h.description_raw, h.description_expanded,
                       h.used_tags_json, h.kg_node_ids_json, h.linked_to_kg, h.created_at
                FROM sceki_cook_history h
                INNER JOIN sketches s ON s.id = h.sketch_id
                ORDER BY h.id DESC
                LIMIT 12
            ");
            s3_ok(['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

        case 'export_sketch_json':
            $sid    = (int)($input['sketch_id'] ?? 0);
            $prefix = trim((string)($input['project_prefix'] ?? ''));
            if ($sid <= 0) s3_fail('Invalid sketch_id');
            s3_ok(['payload' => $engine->exportSketchContinuityJson($sid, $prefix)]);

        case 'update_sketch_text':
            $sid      = (int)($input['sketch_id'] ?? 0);
            $rawText  = trim((string)($input['description_raw'] ?? ''));
            $expanded = $engine->expandContinuityTags($rawText);
            if ($sid <= 0 || $rawText === '') s3_fail('Missing sketch_id or description_raw');
            $pdo->prepare("UPDATE sketches SET description_raw = ?, description = ?, updated_at = NOW() WHERE id = ?")
                ->execute([$rawText, $expanded, $sid]);
            $pdo->prepare("UPDATE sceki_cook_history SET description_raw = ?, description_expanded = ? WHERE sketch_id = ?")
                ->execute([$rawText, $expanded, $sid]);
            s3_ok(['description_raw' => $rawText, 'description_expanded' => $expanded]);

        case 'random_recipe':
            $catId   = !empty($input['root_category_id']) ? (int)$input['root_category_id'] : null;
            $nodeIds = (isset($input['node_ids']) && is_array($input['node_ids'])) ? $input['node_ids'] : null;
            $tree    = $engine->fetchKgTree($catId, '', '', 250, $nodeIds);
            $chars = array_values(array_filter($tree['nodes'], fn($n) => $n['node_type'] === 'character'));
            $locs  = array_values(array_filter($tree['nodes'], fn($n) => $n['node_type'] === 'location'));
            $styles= array_values(array_filter($tree['nodes'], fn($n) => $n['node_type'] === 'style'));
            shuffle($chars);
            shuffle($locs);
            shuffle($styles);

            $pickedNodes = array_slice($chars, 0, min(2, count($chars)));
            if (!empty($locs)) $pickedNodes[] = $locs[0];

            $pickedIngs = [];
            $tRow = $pdo->query("SELECT id, name FROM sketch_templates WHERE active=1 AND is_ingredient=1 ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($tRow) $pickedIngs[] = ['type' => 'sketch_template', 'id' => (int)$tRow['id'], 'label' => $tRow['name'], 'icon' => '🎬'];

            $aCat = $pdo->query("SELECT table_name FROM anivoc_categories ORDER BY RAND() LIMIT 1")->fetchColumn();
            if ($aCat && preg_match('/^anivoc_[a-z0-9_]+$/', (string)$aCat)) {
                $aRow = $pdo->query("SELECT id, name FROM `$aCat` ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if ($aRow) $pickedIngs[] = ['type' => $aCat, 'id' => (int)$aRow['id'], 'label' => $aRow['name'], 'icon' => '📘'];
            }

            $styleTag  = !empty($styles[0]['tag_name']) ? $styles[0]['tag_name'] : '';
            $styleTags = $styleTag !== '' ? [$styleTag] : [];
            s3_ok([
                'kg_nodes'    => $pickedNodes,
                'ingredients' => $pickedIngs,
                'style_tag'   => $styleTag,
                'style_tags'  => $styleTags,
            ]);

        default:
            s3_fail("Unknown action: $action");
    }
} catch (\Throwable $e) {
    http_response_code(500);
    exit(json_encode([
        'ok'    => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE));
}

function s3_ok(array $data = []): never
{
    exit(json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE));
}

function s3_fail(string $msg, int $code = 400): never
{
    http_response_code($code);
    exit(json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE));
}