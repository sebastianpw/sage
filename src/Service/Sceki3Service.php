<?php
// src/Service/Sceki3Service.php
// Agent-accessible facade for Scene Kitchen v3 (used by Sceki3ToolProvider in Chatty & KG Agent).
namespace App\Service;

use PDO;
use Exception;

class Sceki3Service
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private \ScekiEngine $engine;

    public function __construct()
    {
        global $spw;
        if (!isset($spw) || !$spw instanceof \App\Core\SpwBase) {
            $spw = \App\Core\SpwBase::getInstance();
        }
        $this->spw         = $spw;
        $this->pdo         = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');

        require_once $this->projectRoot . '/public/sceki3/ScekiSchema.php';
        require_once $this->projectRoot . '/public/sceki3/ScekiEngine.php';

        $framesDirRel = (string)$spw->getFramesDirRel();
        $pyapiUrl     = (string)(getenv('WORDNET_PYAPI_URL') ?: ($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009'));
        $this->engine = new \ScekiEngine($this->pdo, $framesDirRel, $pyapiUrl);
    }

    public function projectProfile(
        ?string $projectName = null,
        ?string $prefix = null,
        ?int $categoryId = null
    ): array {
        return ['ok' => true] + $this->engine->getProjectProfile($projectName, $prefix, $categoryId);
    }

    public function browse(
        string $mode = 'kg_endurants',
        ?string $query = null,
        ?string $nodeType = null,
        ?array $nodeIds = null,
        ?int $categoryId = null,
        string $vocabSource = 'sketch_templates',
        string $projectPrefix = '',
        bool $includeFullDescription = false,
        int $limit = 25,
        int $offset = 0
    ): array {
        $mode   = strtolower(trim($mode));
        $limit  = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $q      = trim((string)($query ?? ''));

        switch ($mode) {
            case 'kg_endurants':
                $res = $this->engine->fetchKgTree(
                    $categoryId,
                    trim((string)($nodeType ?? '')),
                    $q,
                    $limit,
                    $nodeIds,
                    $offset
                );
                $maxDesc = $includeFullDescription ? 4000 : 320;
                $nodes = array_map(function ($n) use ($maxDesc) {
                    $desc = (string)$n['description'];
                    if (mb_strlen($desc) > $maxDesc) {
                        $desc = mb_substr($desc, 0, $maxDesc - 3) . '...';
                    }
                    return [
                        'id'            => $n['id'],
                        'name'          => $n['name'],
                        'node_type'     => $n['node_type'],
                        'category_id'   => $n['category_id'],
                        'category_name' => $n['category_name'] ?? null,
                        'tag_name'      => $n['tag_name'],
                        'frame_id'      => $n['frame_id'],
                        'frame_count'   => count($n['frames'] ?? []),
                        'description'   => $desc,
                    ];
                }, $res['nodes'] ?? []);
                return [
                    'ok'       => true,
                    'mode'     => 'kg_endurants',
                    'total'    => $res['total'] ?? count($nodes),
                    'offset'   => $offset,
                    'limit'    => $limit,
                    'has_more' => !empty($res['has_more']),
                    'count'    => count($nodes),
                    'nodes'    => $nodes,
                ];

            case 'vocab_catalog':
                return ['ok' => true, 'mode' => 'vocab_catalog'] + $this->engine->getVocabCatalog();

            case 'vocab_search':
                $src = ($vocabSource !== '' && $vocabSource !== 'sketch_templates') ? $vocabSource : null;
                return ['ok' => true, 'mode' => 'vocab_search'] + $this->engine->searchVocab($q, $projectPrefix, $src, $limit, $offset);

            case 'vocab':
                if ($vocabSource === 'categories') {
                    return ['ok' => true, 'mode' => 'vocab_catalog'] + $this->engine->getVocabCatalog();
                }
                $items = $this->engine->fetchIngredients($vocabSource, [], $projectPrefix);
                if ($q !== '') {
                    $ql = strtolower($q);
                    $items = array_values(array_filter($items, fn($it) => str_contains(strtolower((string)($it['kw'] ?? $it['label'])), $ql)));
                }
                $total = count($items);
                $slice = array_slice($items, $offset, $limit);
                return [
                    'ok'           => true,
                    'mode'         => 'vocab',
                    'vocab_source' => $vocabSource,
                    'total'        => $total,
                    'offset'       => $offset,
                    'limit'        => $limit,
                    'has_more'     => ($offset + count($slice)) < $total,
                    'count'        => count($slice),
                    'items'        => array_map(fn($it) => [
                        'type'         => $it['type'],
                        'id'           => $it['id'],
                        'label'        => $it['label'],
                        'tag_name'     => $it['tag_name'] ?? null,
                        'has_override' => !empty($it['has_override']),
                        'meta'         => $it['meta'] ?? '',
                    ], $slice),
                ];

            case 'generators':
                $total = (int)$this->pdo->query("SELECT COUNT(*) FROM generator_config WHERE active = 1")->fetchColumn();
                $stmt  = $this->pdo->prepare("SELECT id, config_id, title, model FROM generator_config WHERE active = 1 ORDER BY list_order ASC, id ASC LIMIT ? OFFSET ?");
                $stmt->bindValue(1, $limit, PDO::PARAM_INT);
                $stmt->bindValue(2, $offset, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                return [
                    'ok'         => true,
                    'mode'       => 'generators',
                    'total'      => $total,
                    'offset'     => $offset,
                    'limit'      => $limit,
                    'has_more'   => ($offset + count($rows)) < $total,
                    'generators' => $rows,
                ];

            case 'recipes':
                $total = (int)$this->pdo->query("SELECT COUNT(*) FROM sceki_recipes")->fetchColumn();
                $stmt  = $this->pdo->prepare("SELECT id, name, notes, updated_at FROM sceki_recipes ORDER BY updated_at DESC LIMIT ? OFFSET ?");
                $stmt->bindValue(1, $limit, PDO::PARAM_INT);
                $stmt->bindValue(2, $offset, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                return [
                    'ok'       => true,
                    'mode'     => 'recipes',
                    'total'    => $total,
                    'offset'   => $offset,
                    'limit'    => $limit,
                    'has_more' => ($offset + count($rows)) < $total,
                    'recipes'  => $rows,
                ];

            case 'batches':
                return ['ok' => true, 'mode' => 'batches'] + $this->engine->listBatches($limit, $offset);

            case 'history':
                $whereH  = [];
                $paramsH = [];
                if ($q !== '') {
                    $whereH[]  = "(h.sketch_name LIKE ? OR h.used_tags_json LIKE ? OR h.description_raw LIKE ? OR h.batch_key LIKE ?)";
                    $likeH     = '%' . $q . '%';
                    $paramsH[] = $likeH;
                    $paramsH[] = $likeH;
                    $paramsH[] = $likeH;
                    $paramsH[] = $likeH;
                }
                $whereHSql = $whereH ? ('WHERE ' . implode(' AND ', $whereH)) : '';

                $cntStmt = $this->pdo->prepare("
                    SELECT COUNT(*)
                    FROM sceki_cook_history h
                    INNER JOIN sketches s ON s.id = h.sketch_id
                    {$whereHSql}
                ");
                $cntStmt->execute($paramsH);
                $total = (int)$cntStmt->fetchColumn();

                $stmt = $this->pdo->prepare("
                    SELECT h.sketch_id, h.sketch_name, h.batch_key, h.source_mode, h.used_tags_json, h.kg_node_ids_json, h.linked_to_kg, h.created_at,
                           CHAR_LENGTH(h.description_raw) AS raw_chars,
                           CHAR_LENGTH(h.description_expanded) AS expanded_chars,
                           LEFT(h.description_raw, 180) AS snippet,
                           (SELECT COUNT(*) FROM sketch_frames sf WHERE sf.sketch_id = h.sketch_id) AS frames_count
                    FROM sceki_cook_history h
                    INNER JOIN sketches s ON s.id = h.sketch_id
                    {$whereHSql}
                    ORDER BY h.id DESC
                    LIMIT ? OFFSET ?
                ");
                $pIdx = 1;
                foreach ($paramsH as $pv) {
                    $stmt->bindValue($pIdx++, $pv, PDO::PARAM_STR);
                }
                $stmt->bindValue($pIdx++, $limit, PDO::PARAM_INT);
                $stmt->bindValue($pIdx, $offset, PDO::PARAM_INT);
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                return [
                    'ok'       => true,
                    'mode'     => 'history',
                    'total'    => $total,
                    'offset'   => $offset,
                    'limit'    => $limit,
                    'has_more' => ($offset + count($rows)) < $total,
                    'rows'     => $rows,
                ];

            case 'reservations':
                $res = $this->engine->getKgReservationsSummary();
                $total = count($res);
                $slice = array_slice($res, $offset, $limit);
                return [
                    'ok'           => true,
                    'mode'         => 'reservations',
                    'total'        => $total,
                    'offset'       => $offset,
                    'limit'        => $limit,
                    'has_more'     => ($offset + count($slice)) < $total,
                    'reservations' => $slice,
                ];

            default:
                throw new Exception("Unknown browse mode '{$mode}'. Use: kg_endurants, vocab_catalog, vocab, vocab_search, generators, recipes, history, batches, reservations.");
        }
    }

    public function validateScene(
        ?array $kgNodeIds = null,
        ?array $endurantOverrides = null,
        ?array $vocabItems = null,
        ?array $styleTags = null,
        string $panelCount = '',
        string $notes = '',
        ?int $descGenId = null,
        string $autoTagPrefix = 'KG',
        bool $autoBindTags = true
    ): array {
        $prepared = $this->prepareCookInput($kgNodeIds, $endurantOverrides, $vocabItems);
        return $this->engine->validateScene([
            'kg_endurants'    => $prepared['kg_endurants'],
            'ingredients'     => $prepared['resolved_vocab'],
            'style_tags'      => $styleTags ?? [],
            'panel_count'     => $panelCount,
            'notes'           => $notes,
            'desc_gen_id'     => $descGenId ?? 0,
            'auto_tag_prefix' => strtoupper(trim($autoTagPrefix)) ?: 'KG',
            'auto_bind_tags'  => $autoBindTags,
        ]);
    }

    public function cookScene(
        ?array $kgNodeIds = null,
        ?array $endurantOverrides = null,
        ?array $vocabItems = null,
        ?array $styleTags = null,
        string $panelCount = '',
        string $sketchName = '',
        string $notes = '',
        ?int $descGenId = null,
        ?int $nameGenId = null,
        string $autoTagPrefix = 'KG',
        bool $autoBindTags = true,
        bool $linkToKg = false,
        bool $inheritFrames = true,
        bool $allowMissingStyles = false
    ): array {
        if (!$descGenId || $descGenId <= 0) {
            $descGenId = $this->engine->resolveDefaultSceneGeneratorId();
        }
        if ($descGenId <= 0) {
            throw new Exception('No active generator_config found.');
        }

        $prepared = $this->prepareCookInput($kgNodeIds, $endurantOverrides, $vocabItems);
        $edges    = count($kgNodeIds ?? []) >= 2 ? $this->engine->fetchPairwiseEdges($kgNodeIds) : [];

        $result = $this->engine->cookScene([
            'kg_endurants'         => $prepared['kg_endurants'],
            'ingredients'          => $prepared['resolved_vocab'],
            'edges'                => $edges,
            'style_tags'           => $styleTags ?? [],
            'panel_count'          => $panelCount,
            'sketch_name'          => $sketchName,
            'notes'                => $notes,
            'desc_gen_id'          => $descGenId,
            'name_gen_id'          => $nameGenId ?? 0,
            'auto_tag_prefix'      => strtoupper(trim($autoTagPrefix)) ?: 'KG',
            'auto_bind_tags'       => $autoBindTags,
            'link_to_kg'           => $linkToKg,
            'inherit_frames'       => $inheritFrames,
            'allow_missing_styles' => $allowMissingStyles,
        ]);

        return array_merge(['ok' => true, 'desc_gen_id' => $descGenId], $result);
    }

    public function inspectSketch(int $sketchId): array
    {
        return ['ok' => true] + $this->engine->inspectSketch($sketchId);
    }

    public function sketchOps(
        string $operation,
        int $sketchId = 0,
        string $batchKey = '',
        ?string $text = null,
        ?string $descriptionRaw = null,
        ?array $overrides = null,
        string $projectPrefix = '',
        bool $reInheritFrames = true,
        bool $linkMissingKgNodes = false,
        bool $force = false
    ): array {
        $op = strtolower(trim($operation));
        switch ($op) {
            case 'preview_expand':
                $raw = (string)($text ?? $descriptionRaw ?? '');
                if (trim($raw) === '') throw new Exception("'text' is required for preview_expand.");
                return ['ok' => true, 'operation' => 'preview_expand'] + $this->engine->previewExpand($raw, $projectPrefix, $overrides ?? []);

            case 'repair':
                if ($sketchId <= 0) throw new Exception("'sketch_id' is required for repair.");
                return ['ok' => true, 'operation' => 'repair'] + $this->engine->repairSketch(
                    $sketchId,
                    $descriptionRaw,
                    $overrides ?? [],
                    $projectPrefix,
                    $reInheritFrames,
                    $linkMissingKgNodes
                );

            case 'discard':
                if ($sketchId <= 0) throw new Exception("'sketch_id' is required for discard.");
                return ['ok' => true, 'operation' => 'discard'] + $this->engine->discardSketch($sketchId, $force);

            case 'discard_batch':
                if (trim($batchKey) === '') throw new Exception("'batch_key' is required for discard_batch.");
                return ['ok' => true, 'operation' => 'discard_batch'] + $this->engine->discardBatch($batchKey, $force, true);

            default:
                throw new Exception("Unknown sketchOps operation '{$op}'. Use: preview_expand, repair, discard, discard_batch.");
        }
    }

    public function audit(
        string $mode = 'full',
        string $prefix = '',
        ?string $projectName = null,
        ?int $categoryId = null,
        int $limit = 40
    ): array {
        return ['ok' => true] + $this->engine->auditStudio($mode, $prefix, $projectName, $categoryId, $limit);
    }

    public function manageBindings(
        string $operation,
        int $kgNodeId = 0,
        string $tagName = '',
        ?string $description = null,
        ?int $frameId = null,
        ?string $oldTagName = null,
        bool $renameEntity = false,
        string $prefix = '',
        ?string $projectName = null,
        int $projectCategoryId = 0,
        int $categoryId = 0,
        bool $groupByType = true,
        bool $dryRun = false,
        int $sketchId = 0,
        ?array $kgNodeIds = null,
        string $relationship = 'appears_in'
    ): array {
        $op = strtolower(trim($operation));
        switch ($op) {
            case 'bind_tag':
                return ['ok' => true, 'binding' => $this->engine->bindNodeToTag($kgNodeId, $tagName, $description, $frameId, $oldTagName, $renameEntity)];

            case 'pin_frame':
                return ['ok' => true, 'pinned' => $this->engine->pinNodeFrame($kgNodeId, (int)$frameId)];

            case 'sync_prefix_to_kg':
                return ['ok' => true, 'stats' => $this->engine->syncTagsPrefixToKg($prefix, $projectCategoryId, $groupByType)];

            case 'get_sketch_links':
                return ['ok' => true] + $this->engine->getSketchLinks($sketchId);

            case 'link_sketch':
                $ids = $kgNodeIds ?? ($kgNodeId > 0 ? [$kgNodeId] : []);
                return ['ok' => true] + $this->engine->linkSketchToNodes($sketchId, $ids, $relationship);

            case 'unlink_sketch':
                $ids = $kgNodeIds ?? ($kgNodeId > 0 ? [$kgNodeId] : null);
                return ['ok' => true] + $this->engine->unlinkSketchFromNodes($sketchId, $ids);

            case 'auto_bind_matches':
                $catScope = $categoryId > 0 ? $categoryId : ($projectCategoryId > 0 ? $projectCategoryId : null);
                return ['ok' => true] + $this->engine->autoBindMatches($prefix, $projectName, $catScope, $kgNodeIds, $dryRun);

            default:
                throw new Exception("Unknown manageBindings operation '{$op}'. Use: bind_tag, pin_frame, sync_prefix_to_kg, auto_bind_matches, get_sketch_links, link_sketch, unlink_sketch.");
        }
    }

    public function manageVocab(
        string $operation,
        string $source = '',
        int $sourceId = 0,
        string $globalDirective = '',
        string $projectPrefix = '',
        string $overrideMode = 'replace',
        string $promptOverride = '',
        ?array $scopes = null
    ): array {
        $op = strtolower(trim($operation));
        $scopeList = !empty($scopes) ? $scopes : ['anivoc', 'camera', 'templates', 'interactions'];

        switch ($op) {
            case 'sync_vocab':
                return ['ok' => true, 'stats' => $this->engine->syncVocabToContinuity($scopeList)];

            case 'get_override':
                return ['ok' => true] + $this->engine->getVocabItemOverride($source, $sourceId, $projectPrefix);

            case 'save_override':
                return ['ok' => true, 'saved' => $this->engine->saveVocabOverride($source, $sourceId, $globalDirective, $projectPrefix, $overrideMode, $promptOverride)];

            case 'export_almanac':
                return ['ok' => true] + $this->engine->exportAlmanac($projectPrefix, $scopeList);

            default:
                throw new Exception("Unknown manageVocab operation '{$op}'. Use: sync_vocab, get_override, save_override, export_almanac.");
        }
    }

    public function manageRecipes(
        string $operation = 'list',
        int $recipeId = 0,
        int $sketchId = 0,
        string $name = '',
        ?array $recipe = null,
        string $notes = '',
        string $autoTagPrefix = ''
    ): array {
        $op = strtolower(trim($operation));

        switch ($op) {
            case 'list':
                $rows = $this->pdo->query("SELECT id, name, project_category_id, notes, created_at, updated_at FROM sceki_recipes ORDER BY updated_at DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
                return ['ok' => true, 'count' => count($rows), 'recipes' => $rows];

            case 'load':
                $stmt = $this->pdo->prepare("SELECT * FROM sceki_recipes WHERE id = ? LIMIT 1");
                $stmt->execute([$recipeId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) throw new Exception("Sceki3 recipe #{$recipeId} not found.");
                return [
                    'ok'     => true,
                    'id'     => (int)$row['id'],
                    'name'   => $row['name'],
                    'notes'  => $row['notes'] ?? '',
                    'recipe' => json_decode($row['recipe_json'] ?? '{}', true) ?: [],
                ];

            case 'save':
                $title = trim($name) ?: 'Untitled Scene';
                $json  = json_encode($recipe ?? [], JSON_UNESCAPED_UNICODE);
                if ($recipeId > 0) {
                    $this->pdo->prepare("UPDATE sceki_recipes SET name = ?, recipe_json = ?, notes = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$title, $json, $notes, $recipeId]);
                    return ['ok' => true, 'id' => $recipeId, 'name' => $title, 'updated' => true];
                }
                $this->pdo->prepare("INSERT INTO sceki_recipes (name, recipe_json, notes) VALUES (?, ?, ?)")
                    ->execute([$title, $json, $notes]);
                return ['ok' => true, 'id' => (int)$this->pdo->lastInsertId(), 'name' => $title, 'updated' => false];

            case 'save_from_sketch':
                if ($sketchId <= 0) throw new Exception("'sketch_id' is required for save_from_sketch.");
                return ['ok' => true] + $this->engine->saveRecipeFromSketch($sketchId, $name, $notes, $autoTagPrefix);

            case 'delete':
                $this->pdo->prepare("DELETE FROM sceki_recipes WHERE id = ?")->execute([$recipeId]);
                return ['ok' => true, 'deleted_id' => $recipeId];

            default:
                throw new Exception("Unknown manageRecipes operation '{$op}'. Use: list, load, save, save_from_sketch, delete.");
        }
    }

    public function exportSketch(int $sketchId, string $projectPrefix = ''): array
    {
        return ['ok' => true, 'payload' => $this->engine->exportSketchContinuityJson($sketchId, $projectPrefix)];
    }

    public function runAutopilot(
        int $amount = 2,
        ?string $projectName = null,
        ?string $prefix = null,
        ?int $categoryId = null,
        ?int $recipeId = null,
        ?array $styleTags = null,
        string $panelCount = '',
        string $notes = '',
        ?int $descGenId = null,
        ?int $nameGenId = null,
        bool $respectGraphFilter = false,
        bool $linkToKg = false,
        bool $inheritFrames = true,
        bool $autoBindTags = true,
        int $maxChars = 2,
        int $maxHops = 1,
        int $maxRefs = 3,
        int $pKgWalk = 60,
        int $pTemplate = 80,
        int $pInteraction = 55,
        int $pAnivoc = 75,
        int $pCamera = 65,
        int $pStyle = 90,
        int $pLocation = 65,
        int $pCharacter = 50,
        int $cooldownSeconds = 1
    ): array {
        // Hard cap synchronous agent batches to prevent HTTP/worker timeouts
        $cappedAmount = max(1, min(10, $amount));
        $cappedCooldown = max(0, min(3, $cooldownSeconds));

        return $this->engine->runAutopilotBatch([
            'amount'               => $cappedAmount,
            'project_name'         => $projectName,
            'prefix'               => $prefix,
            'category_id'          => $categoryId,
            'recipe_id'            => $recipeId,
            'style_tags'           => $styleTags,
            'panel_count'          => $panelCount,
            'notes'                => $notes,
            'desc_gen_id'          => $descGenId ?? 0,
            'name_gen_id'          => $nameGenId ?? 0,
            'respect_graph_filter' => $respectGraphFilter,
            'link_to_kg'           => $linkToKg,
            'inherit_frames'       => $inheritFrames,
            'auto_bind_tags'       => $autoBindTags,
            'max_chars'            => $maxChars,
            'max_hops'             => $maxHops,
            'max_refs'             => $maxRefs,
            'cooldown_seconds'     => $cappedCooldown,
            'source_mode'          => 'autopilot_agent',
            'probs'                => [
                'kg_walk'     => $pKgWalk,
                'template'    => $pTemplate,
                'interaction' => $pInteraction,
                'anivoc'      => $pAnivoc,
                'camera'      => $pCamera,
                'style'       => $pStyle,
                'location'    => $pLocation,
                'character'   => $pCharacter,
            ],
        ]);
    }

    private function prepareCookInput(?array $kgNodeIds, ?array $endurantOverrides, ?array $vocabItems): array
    {
        $kgEndurants = [];
        $ovMap = is_array($endurantOverrides) ? $endurantOverrides : [];
        foreach (($kgNodeIds ?? []) as $nid) {
            $idInt = (int)$nid;
            if ($idInt <= 0) continue;
            $ov = $ovMap[(string)$idInt] ?? $ovMap[$idInt] ?? [];
            $kgEndurants[] = [
                'id'            => $idInt,
                'override'      => is_array($ov) ? (string)($ov['override'] ?? '') : (string)$ov,
                'hard_override' => is_array($ov) && !empty($ov['hard_override']),
            ];
        }

        $resolvedVocab = [];
        $tagLookupStmt = $this->pdo->prepare("SELECT source_table, source_id, label FROM sceki_ingredients WHERE continuity_tag = ? LIMIT 1");
        foreach (($vocabItems ?? []) as $vi) {
            if (is_string($vi)) {
                $tag = strtoupper(trim($vi, " \t\n\r{}"));
                if ($tag === '') continue;
                $tagLookupStmt->execute([$tag]);
                $row = $tagLookupStmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $resolvedVocab[] = ['type' => $row['source_table'], 'id' => (int)$row['source_id'], 'label' => $row['label']];
                }
            } elseif (is_array($vi)) {
                if (!empty($vi['continuity_tag']) && (empty($vi['type']) || empty($vi['id']))) {
                    $tag = strtoupper(trim((string)$vi['continuity_tag'], " \t\n\r{}"));
                    $tagLookupStmt->execute([$tag]);
                    $row = $tagLookupStmt->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $resolvedVocab[] = ['type' => $row['source_table'], 'id' => (int)$row['source_id'], 'label' => $row['label']];
                    }
                } elseif (!empty($vi['type']) && !empty($vi['id'])) {
                    $resolvedVocab[] = [
                        'type'  => (string)$vi['type'],
                        'id'    => (int)$vi['id'],
                        'label' => (string)($vi['label'] ?? $vi['type']),
                    ];
                }
            }
        }

        return ['kg_endurants' => $kgEndurants, 'resolved_vocab' => $resolvedVocab];
    }
}