<?php
// public/sceki3/ScekiEngine.php
// Core PDO-only engine for Scene Kitchen v3 (KG + Continuity + AniVoc/MVC Almanac + Overrides).
declare(strict_types=1);

class ScekiEngine
{
    private PDO $pdo;
    private string $framesDirRel;
    private string $pyapiUrl;

    private const STATIC_ENTITY_ICONS = [
        'sketch_templates'        => '🎬',
        'interactions'            => '🤝',
        'style_profiles'          => '🎨',
        'camera_angles'           => '📷',
        'camera_perspectives'     => '🔭',
        'anivoc_action_effects'   => '⚡',
        'anivoc_backgrounds'      => '🏙️',
        'anivoc_character_states' => '🌀',
        'anivoc_chibi_modes'      => '🍡',
        'anivoc_color_coding'     => '🎨',
        'anivoc_duo_compositions' => '👥',
        'anivoc_expressions'      => '😊',
        'anivoc_hand_gestures'    => '✋',
        'anivoc_lighting'         => '💡',
        'anivoc_motion_impact'    => '💥',
        'anivoc_panel_frame'      => '🖼️',
        'anivoc_scale_perspective'=> '📐',
        'anivoc_scene_functions'  => '🎭',
        'anivoc_shot_pacing'      => '⏱️',
        'anivoc_symbolic_objects' => '🗿',
        'anivoc_text_graphics'    => '🗯️',
        'anivoc_transitions'      => '🎞️',
    ];

    private const VOCAB_TAG_PREFIXES = [
        'anivoc_action_effects'    => 'ANV_ACT_',
        'anivoc_backgrounds'       => 'ANV_BG_',
        'anivoc_character_states'  => 'ANV_CHR_',
        'anivoc_chibi_modes'       => 'ANV_CHB_',
        'anivoc_color_coding'      => 'ANV_COL_',
        'anivoc_duo_compositions'  => 'ANV_DUO_',
        'anivoc_expressions'       => 'ANV_EXP_',
        'anivoc_hand_gestures'     => 'ANV_HND_',
        'anivoc_lighting'          => 'ANV_LIT_',
        'anivoc_motion_impact'     => 'ANV_MOT_',
        'anivoc_panel_frame'       => 'ANV_PNL_',
        'anivoc_scale_perspective' => 'ANV_SCL_',
        'anivoc_scene_functions'   => 'ANV_SCN_',
        'anivoc_shot_pacing'       => 'ANV_PAC_',
        'anivoc_symbolic_objects'  => 'ANV_SYM_',
        'anivoc_text_graphics'     => 'ANV_TXT_',
        'anivoc_transitions'       => 'ANV_TRN_',
        'sketch_templates'         => 'MVC_TPL_',
        'interactions'             => 'MVC_INT_',
        'camera_angles'            => 'MVC_CAM_',
        'camera_perspectives'      => 'MVC_PRS_',
        'style_profiles'           => 'MVC_STY_',
    ];

    public function __construct(PDO $pdo, string $framesDirRel = 'frames', string $pyapiUrl = 'http://127.0.0.1:8009')
    {
        $this->pdo          = $pdo;
        $this->framesDirRel = trim($framesDirRel, '/');
        $this->pyapiUrl     = rtrim($pyapiUrl, '/');
        ScekiSchema::ensure($this->pdo);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 1. KG TREE + ENDURANTS + CONTINUITY TAG AUTO-DISCOVERY
    // ═══════════════════════════════════════════════════════════════════════

    public function fetchKgTree(?int $rootCategoryId = null, string $nodeTypeFilter = '', string $search = '', int $limit = 250, ?array $nodeIds = null, int $offset = 0, ?array $idRange = null): array
    {
        $cats = $this->pdo->query("
            SELECT id, parent_id, name, sort_order
            FROM kg_categories
            ORDER BY sort_order ASC, name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $catNameById = [];
        foreach ($cats as $c) {
            $catNameById[(int)$c['id']] = (string)$c['name'];
        }

        $allowedCatIds = null;
        if ($rootCategoryId !== null && $rootCategoryId > 0) {
            $childrenByParent = [];
            foreach ($cats as $c) {
                $p = $c['parent_id'] ? (int)$c['parent_id'] : 0;
                $childrenByParent[$p][] = (int)$c['id'];
            }
            $allowedCatIds = [$rootCategoryId => true];
            $queue = [$rootCategoryId];
            while ($queue) {
                $cur = array_shift($queue);
                foreach ($childrenByParent[$cur] ?? [] as $kid) {
                    if (!isset($allowedCatIds[$kid])) {
                        $allowedCatIds[$kid] = true;
                        $queue[] = $kid;
                    }
                }
            }
        }

        $cleanFilterIds = null;
        if ($nodeIds !== null) {
            $cleanFilterIds = array_values(array_unique(array_filter(array_map('intval', $nodeIds), fn($v) => $v > 0)));
            if (empty($cleanFilterIds)) {
                return ['categories' => [], 'nodes' => [], 'capped' => false];
            }
        }

        $where  = ["kn.status = 'active'"];
        $params = [];

        if ($cleanFilterIds !== null) {
            $where[] = "kn.id IN (" . implode(',', $cleanFilterIds) . ")";
        }
        if ($idRange !== null && isset($idRange['start'], $idRange['end'])) {
            $where[] = "kn.id BETWEEN :range_start AND :range_end";
            $params[':range_start'] = (int)$idRange['start'];
            $params[':range_end']   = (int)$idRange['end'];
        }
        if ($nodeTypeFilter !== '') {
            $where[] = "kn.node_type = :nt";
            $params[':nt'] = $nodeTypeFilter;
        }
        if ($allowedCatIds !== null) {
            $catList = implode(',', array_map('intval', array_keys($allowedCatIds)));
            $where[] = "kn.category_id IN ($catList)";
        }
        $search = trim($search);
        if ($search !== '') {
            $where[] = "(kn.name LIKE :q OR kn.keywords LIKE :q OR kn.description LIKE :q OR m.tag_name LIKE :q OR ce.description LIKE :q OR ce.canonical_name LIKE :q)";
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);
        $offset = max(0, $offset);
        $effectiveLimit = ($cleanFilterIds !== null && $limit >= 250)
            ? max($limit, min(count($cleanFilterIds), 1000))
            : ((($allowedCatIds !== null || $idRange !== null) && $limit >= 250) ? max($limit, 1000) : max(1, min($limit, 500)));

        $cntSql = "
            SELECT COUNT(*)
            FROM kg_nodes kn
            LEFT JOIN sceki_kg_tag_map m ON m.kg_node_id = kn.id
            LEFT JOIN continuity_entities ce ON ce.id = m.continuity_entity_id AND ce.active = 1
            WHERE $whereSql
        ";
        $cntStmt = $this->pdo->prepare($cntSql);
        $cntStmt->execute($params);
        $totalCount = (int)$cntStmt->fetchColumn();

        $sql = "
            SELECT kn.id, kn.category_id, kn.name, kn.node_type, kn.description, kn.keywords,
                   m.tag_name AS mapped_tag, m.entity_role AS mapped_role,
                   ce.id AS ce_id, ce.tag_name AS ce_tag, ce.canonical_name AS ce_canon,
                   ce.description AS ce_desc, ce.img2img_frame_id AS ce_frame_id,
                   COALESCE(m.frame_id, ce.img2img_frame_id) AS direct_frame_id
            FROM kg_nodes kn
            LEFT JOIN sceki_kg_tag_map m ON m.kg_node_id = kn.id
            LEFT JOIN continuity_entities ce ON ce.id = m.continuity_entity_id AND ce.active = 1
            WHERE $whereSql
            ORDER BY (m.id IS NOT NULL) DESC, kn.sort_order ASC, kn.id DESC
            LIMIT $effectiveLimit OFFSET $offset
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $nodes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($allowedCatIds !== null) {
            $cats = array_values(array_filter($cats, fn($c) => isset($allowedCatIds[(int)$c['id']])));
        }

        $ceIndex = $this->loadLightweightContinuityIndex();
        foreach ($nodes as &$n) {
            if (empty($n['ce_tag']) && empty($n['mapped_tag'])) {
                $match = $this->matchNodeToContinuityIndex($n, $ceIndex);
                if ($match) {
                    $n['ce_id']       = (int)$match['id'];
                    $n['ce_tag']      = $match['tag_name'];
                    $n['ce_canon']    = $match['canonical_name'];
                    $n['ce_frame_id'] = $match['img2img_frame_id'] ? (int)$match['img2img_frame_id'] : null;
                    if (empty($n['direct_frame_id']) && !empty($n['ce_frame_id'])) {
                        $n['direct_frame_id'] = $n['ce_frame_id'];
                    }
                }
            }
        }
        unset($n);

        $nodeIds  = array_map(fn($n) => (int)$n['id'], $nodes);
        $thumbMap = $this->resolveNodeThumbnails($nodeIds, $nodes);

        $catOut = [];
        foreach ($cats as $c) {
            $pid = $c['parent_id'] ? (int)$c['parent_id'] : null;
            if ($rootCategoryId && (int)$c['id'] === $rootCategoryId) {
                $pid = null;
            }
            $catOut[] = [
                'id'        => (int)$c['id'],
                'parent_id' => $pid,
                'name'      => $c['name'],
            ];
        }

        $nodeOut = [];
        foreach ($nodes as $n) {
            $nid = (int)$n['id'];
            $cid = $n['category_id'] ? (int)$n['category_id'] : null;
            $tag = $n['ce_tag'] ?: ($n['mapped_tag'] ?: null);
            $nodeOut[] = [
                'id'            => $nid,
                'category_id'   => $cid,
                'category_name' => ($cid && isset($catNameById[$cid])) ? $catNameById[$cid] : null,
                'name'          => $n['name'],
                'node_type'     => $n['node_type'] ?: 'note',
                'description'   => trim(strip_tags((string)($n['description'] ?? ''))),
                'keywords'      => (string)($n['keywords'] ?? ''),
                'tag_name'      => $tag,
                'canon_name'    => $n['ce_canon'] ?? null,
                'tag_desc'      => $n['ce_desc'] ?? null,
                'frame_id'      => $thumbMap[$nid]['frame_id'] ?? ($n['direct_frame_id'] ? (int)$n['direct_frame_id'] : null),
                'thumb_url'     => $thumbMap[$nid]['url'] ?? null,
                'frames'        => $thumbMap[$nid]['frames'] ?? [],
            ];
        }

        return [
            'categories' => $catOut,
            'nodes'      => $nodeOut,
            'total'      => $totalCount,
            'offset'     => $offset,
            'limit'      => $effectiveLimit,
            'has_more'   => ($offset + count($nodeOut)) < $totalCount,
            'capped'     => ($offset + count($nodeOut)) < $totalCount,
        ];
    }

    private function loadLightweightContinuityIndex(): array
    {
        $rows = $this->pdo->query("
            SELECT id, tag_name, canonical_name, entity_type, img2img_frame_id
            FROM continuity_entities
            WHERE active = 1
        ")->fetchAll(PDO::FETCH_ASSOC);

        $byTag   = [];
        $byCanon = [];
        foreach ($rows as $r) {
            $tu = strtoupper(trim((string)$r['tag_name']));
            $byTag[$tu] = $r;
            $cn = strtolower(trim((string)($r['canonical_name'] ?? '')));
            if ($cn !== '') {
                $byCanon[$cn] = $r;
            }
        }
        return ['by_tag' => $byTag, 'by_canon' => $byCanon];
    }

    private function matchNodeToContinuityIndex(array $nodeRow, array $ceIndex): ?array
    {
        $rawName   = trim((string)($nodeRow['name'] ?? ''));
        $upperName = strtoupper($rawName);
        $slugName  = strtoupper((string)preg_replace('/[^A-Za-z0-9]+/', '_', $rawName));
        $slugName  = trim($slugName, '_');

        if (isset($ceIndex['by_tag'][$upperName])) {
            return $ceIndex['by_tag'][$upperName];
        }
        if ($slugName !== '' && isset($ceIndex['by_tag'][$slugName])) {
            return $ceIndex['by_tag'][$slugName];
        }

        $haystack = (string)($nodeRow['keywords'] ?? '') . ' ' . (string)($nodeRow['description'] ?? '');
        if (preg_match_all('/\{([A-Z0-9_]{3,50})\}/', strtoupper($haystack), $m)) {
            foreach ($m[1] as $cand) {
                if (isset($ceIndex['by_tag'][$cand])) {
                    return $ceIndex['by_tag'][$cand];
                }
            }
        }

        $lowerName = strtolower($rawName);
        if ($lowerName !== '' && isset($ceIndex['by_canon'][$lowerName])) {
            return $ceIndex['by_canon'][$lowerName];
        }

        return null;
    }

    public function resolveBestFrameIdForNode(int $kgNodeId): ?int
    {
        if ($kgNodeId <= 0) return null;

        $mStmt = $this->pdo->prepare("
            SELECT COALESCE(m.frame_id, ce.img2img_frame_id) AS fid
            FROM sceki_kg_tag_map m
            LEFT JOIN continuity_entities ce ON ce.id = m.continuity_entity_id
            WHERE m.kg_node_id = ?
            LIMIT 1
        ");
        $mStmt->execute([$kgNodeId]);
        $fid = (int)($mStmt->fetchColumn() ?: 0);
        if ($fid > 0) return $fid;

        $resolved = $this->resolveNodeThumbnails([$kgNodeId], [['id' => $kgNodeId, 'direct_frame_id' => null]]);
        return !empty($resolved[$kgNodeId]['frame_id']) ? (int)$resolved[$kgNodeId]['frame_id'] : null;
    }

    public function pinNodeFrame(int $kgNodeId, int $frameId): array
    {
        if ($kgNodeId <= 0 || $frameId <= 0) {
            throw new InvalidArgumentException('Valid kg_node_id and frame_id are required.');
        }

        // Update sceki_kg_tag_map if mapped
        $mStmt = $this->pdo->prepare("SELECT id, tag_name, continuity_entity_id FROM sceki_kg_tag_map WHERE kg_node_id = ? LIMIT 1");
        $mStmt->execute([$kgNodeId]);
        $mapRow = $mStmt->fetch(PDO::FETCH_ASSOC);

        $tagName = $mapRow['tag_name'] ?? null;
        $ceId    = !empty($mapRow['continuity_entity_id']) ? (int)$mapRow['continuity_entity_id'] : null;

        if ($mapRow) {
            $this->pdo->prepare("UPDATE sceki_kg_tag_map SET frame_id = ? WHERE id = ?")
                ->execute([$frameId, (int)$mapRow['id']]);
        } else {
            // Check if node matches an existing continuity_entity; if so, bind & pin
            $nStmt = $this->pdo->prepare("SELECT * FROM kg_nodes WHERE id = ? LIMIT 1");
            $nStmt->execute([$kgNodeId]);
            $nodeRow = $nStmt->fetch(PDO::FETCH_ASSOC);
            if ($nodeRow) {
                $ceIndex = $this->loadLightweightContinuityIndex();
                $matched = $this->matchNodeToContinuityIndex($nodeRow, $ceIndex);
                if ($matched) {
                    $tagName = strtoupper($matched['tag_name']);
                    $ceId    = (int)$matched['id'];
                    $this->bindNodeToTag($kgNodeId, $tagName, null, $frameId);
                } else {
                    // Create a placeholder sceki_kg_tag_map or store frame? Wait: tag_name is NOT NULL UNIQUE.
                    // Update continuity_entities only when bound; otherwise return pinned frame_id cleanly.
                }
            }
        }

        if ($ceId) {
            $this->pdo->prepare("UPDATE continuity_entities SET img2img_frame_id = ? WHERE id = ?")
                ->execute([$frameId, $ceId]);
        } elseif ($tagName) {
            $this->pdo->prepare("UPDATE continuity_entities SET img2img_frame_id = ? WHERE tag_name = ?")
                ->execute([$frameId, $tagName]);
        }

        return [
            'kg_node_id' => $kgNodeId,
            'frame_id'   => $frameId,
            'tag_name'   => $tagName,
        ];
    }

    private function resolveNodeThumbnails(array $nodeIds, array $nodeRows): array
    {
        if (empty($nodeIds)) return [];

        $pinnedByNode     = [];
        $candidatesByNode = [];

        foreach ($nodeRows as $r) {
            $nid = (int)$r['id'];
            if (!empty($r['direct_frame_id'])) {
                $fid = (int)$r['direct_frame_id'];
                $pinnedByNode[$nid] = $fid;
                $candidatesByNode[$nid][$fid] = true;
            }
        }

        $ph = implode(',', array_fill(0, count($nodeIds), '?'));

        // 1) Direct frame links in kg_node_items
        $fDirectStmt = $this->pdo->prepare("
            SELECT node_id, item_id
            FROM kg_node_items
            WHERE node_id IN ($ph) AND item_type = 'frame' AND item_id IS NOT NULL
            ORDER BY sort_order ASC, id DESC
        ");
        $fDirectStmt->execute($nodeIds);
        foreach ($fDirectStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $nid = (int)$r['node_id'];
            $fid = (int)$r['item_id'];
            if ($fid > 0) $candidatesByNode[$nid][$fid] = true;
        }

        // 2) Mapped sketches in kg_node_items -> frames_2_sketches / sketches.img2img_frame_id (ALL nodes!)
        $skStmt = $this->pdo->prepare("
            SELECT kni.node_id, kni.item_id AS sketch_id, s.img2img_frame_id
            FROM kg_node_items kni
            JOIN sketches s ON s.id = kni.item_id
            WHERE kni.node_id IN ($ph)
              AND kni.item_type = 'sketch'
            ORDER BY kni.sort_order ASC, kni.id DESC
        ");
        $skStmt->execute($nodeIds);
        $nodeToSketches = [];
        $allSketchIds   = [];
        foreach ($skStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nid = (int)$row['node_id'];
            $sid = (int)$row['sketch_id'];
            $nodeToSketches[$nid][] = [
                'sketch_id'        => $sid,
                'img2img_frame_id' => !empty($row['img2img_frame_id']) ? (int)$row['img2img_frame_id'] : null,
            ];
            $allSketchIds[$sid] = true;
        }

        $sketchFramesMap = [];
        if (!empty($allSketchIds)) {
            $sIds = array_keys($allSketchIds);
            $phS  = implode(',', array_fill(0, count($sIds), '?'));
            $f2s  = $this->pdo->prepare("
                SELECT to_id AS sketch_id, from_id AS frame_id
                FROM frames_2_sketches
                WHERE to_id IN ($phS)
                ORDER BY from_id DESC
            ");
            $f2s->execute($sIds);
            foreach ($f2s->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $sid = (int)$r['sketch_id'];
                if (!isset($sketchFramesMap[$sid]) || count($sketchFramesMap[$sid]) < 12) {
                    $sketchFramesMap[$sid][] = (int)$r['frame_id'];
                }
            }
        }

        foreach ($nodeToSketches as $nid => $skList) {
            foreach ($skList as $sk) {
                foreach ($sketchFramesMap[$sk['sketch_id']] ?? [] as $fid) {
                    if ($fid > 0) $candidatesByNode[$nid][$fid] = true;
                }
                if (!empty($sk['img2img_frame_id'])) {
                    $candidatesByNode[$nid][(int)$sk['img2img_frame_id']] = true;
                }
            }
        }

        // Collect all unique frame IDs (capped at 15 per node)
        $allFrameIds = [];
        foreach ($candidatesByNode as $nid => $fidSet) {
            $fids = array_slice(array_keys($fidSet), 0, 15);
            $candidatesByNode[$nid] = $fids;
            foreach ($fids as $fid) {
                $allFrameIds[$fid] = true;
            }
        }

        $fileMap = [];
        if (!empty($allFrameIds)) {
            static $hasFilepathCol = null;
            if ($hasFilepathCol === null) {
                $fCols = $this->pdo->query("SHOW COLUMNS FROM frames")->fetchAll(PDO::FETCH_COLUMN);
                $hasFilepathCol = in_array('filepath', $fCols, true);
            }

            $selectCols = $hasFilepathCol ? "id, filename, filepath" : "id, filename";
            $idList = array_keys($allFrameIds);
            $ph2    = implode(',', array_fill(0, count($idList), '?'));
            $fStmt  = $this->pdo->prepare("SELECT $selectCols FROM frames WHERE id IN ($ph2)");
            $fStmt->execute($idList);

            global $spw;
            $publicDir = isset($spw) ? rtrim($spw->getPublicPath(), '/') : '';
            $relDir    = trim(preg_replace('#^.*/public/#', '', $this->framesDirRel), '/');

            foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $rawPath = ($hasFilepathCol && !empty($f['filepath']))
                    ? trim((string)$f['filepath'])
                    : trim((string)($f['filename'] ?? ''));
                if ($rawPath === '') continue;

                if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
                    $url = $rawPath;
                } else {
                    $clean = ltrim($rawPath, '/');
                    if ($publicDir !== '' && is_file($publicDir . '/' . $clean)) {
                        $url = '/' . $clean;
                    } elseif ($publicDir !== '' && $relDir !== '' && is_file($publicDir . '/' . $relDir . '/' . $clean)) {
                        $url = '/' . $relDir . '/' . $clean;
                    } elseif ($relDir !== '' && (str_starts_with($clean, $relDir . '/') || str_contains($clean, '/'))) {
                        $url = '/' . $clean;
                    } else {
                        $url = '/' . ($relDir !== '' ? $relDir . '/' : '') . $clean;
                    }
                }

                $fileMap[(int)$f['id']] = $url;
            }
        }

        $out = [];
        foreach ($nodeIds as $nid) {
            $fids   = $candidatesByNode[$nid] ?? [];
            $frames = [];
            foreach ($fids as $fid) {
                if (isset($fileMap[$fid])) {
                    $frames[] = ['id' => $fid, 'url' => $fileMap[$fid]];
                }
            }
            $activeFid = $pinnedByNode[$nid] ?? ($frames[0]['id'] ?? null);
            $activeUrl = ($activeFid && isset($fileMap[$activeFid])) ? $fileMap[$activeFid] : ($frames[0]['url'] ?? null);

            if ($activeFid || !empty($frames)) {
                $out[$nid] = [
                    'frame_id' => $activeFid,
                    'url'      => $activeUrl,
                    'frames'   => $frames,
                ];
            }
        }
        return $out;
    }

    public function fetchSubgraph(int $seedNodeId, int $hops = 1): array
    {
        $hops = max(1, min(4, $hops));
        $visited = [$seedNodeId => true];
        $frontier = [$seedNodeId];

        for ($h = 0; $h < $hops; $h++) {
            if (empty($frontier)) break;
            $ph = implode(',', array_fill(0, count($frontier), '?'));

            $s1 = $this->pdo->prepare("SELECT DISTINCT item_id FROM kg_node_items WHERE node_id IN ($ph) AND item_type='kg_node' AND item_id IS NOT NULL");
            $s1->execute($frontier);
            $out = $s1->fetchAll(PDO::FETCH_COLUMN);

            $s2 = $this->pdo->prepare("SELECT DISTINCT node_id FROM kg_node_items WHERE item_type='kg_node' AND item_id IN ($ph)");
            $s2->execute($frontier);
            $in = $s2->fetchAll(PDO::FETCH_COLUMN);

            $next = [];
            foreach (array_merge($out, $in) as $nid) {
                $nid = (int)$nid;
                if ($nid > 0 && !isset($visited[$nid])) {
                    $visited[$nid] = true;
                    $next[] = $nid;
                }
            }
            $frontier = $next;
        }

        $ids = array_keys($visited);
        if (empty($ids)) return ['nodes' => [], 'edges' => [], 'precomputed' => false];

        $ph = implode(',', array_fill(0, count($ids), '?'));
        $nStmt = $this->pdo->prepare("
            SELECT kn.id, kn.name, kn.node_type, m.tag_name
            FROM kg_nodes kn
            LEFT JOIN sceki_kg_tag_map m ON m.kg_node_id = kn.id
            WHERE kn.id IN ($ph) AND kn.status = 'active'
        ");
        $nStmt->execute($ids);
        $nodes = array_map(fn($r) => [
            'id'        => (int)$r['id'],
            'name'      => $r['name'],
            'node_type' => $r['node_type'] ?: 'note',
            'tag_name'  => $r['tag_name'] ?: null,
        ], $nStmt->fetchAll(PDO::FETCH_ASSOC));

        $eStmt = $this->pdo->prepare("
            SELECT id, node_id AS source, item_id AS target, relationship, item_label
            FROM kg_node_items
            WHERE node_id IN ($ph)
              AND item_type = 'kg_node'
              AND item_id IN ($ph)
        ");
        $eStmt->execute(array_merge($ids, $ids));
        $edges = array_map(fn($e) => [
            'id'           => (int)$e['id'],
            'source'       => (int)$e['source'],
            'target'       => (int)$e['target'],
            'relationship' => $e['relationship'] ?? '',
            'item_label'   => $e['item_label'] ?? '',
        ], $eStmt->fetchAll(PDO::FETCH_ASSOC));

        $precomputed = false;
        if (!empty($nodes)) {
            $ch = curl_init($this->pyapiUrl . '/graph/layout');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode([
                    'nodes'      => $nodes,
                    'edges'      => $edges,
                    'iterations' => 150,
                ], JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT        => 5,
            ]);
            $resp     = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 200 && $resp) {
                $layoutData = json_decode($resp, true);
                if (!empty($layoutData['positions']) && is_array($layoutData['positions'])) {
                    $pos = $layoutData['positions'];
                    foreach ($nodes as &$n) {
                        $p = $pos[$n['id']] ?? $pos[(string)$n['id']] ?? null;
                        if (is_array($p) && isset($p['x'], $p['y'])) {
                            $n['x'] = (float)$p['x'];
                            $n['y'] = (float)$p['y'];
                            $precomputed = true;
                        }
                    }
                    unset($n);
                }
            }
        }

        return ['nodes' => $nodes, 'edges' => $edges, 'precomputed' => $precomputed];
    }

    public function fetchPairwiseEdges(array $nodeIds): array
    {
        $nodeIds = array_values(array_unique(array_filter(array_map('intval', $nodeIds))));
        if (count($nodeIds) < 2) return [];

        $ph = implode(',', array_fill(0, count($nodeIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT kni.id, kni.node_id AS source_id, kni.item_id AS target_id,
                   kni.relationship, kni.note,
                   src.name AS source_name, tgt.name AS target_name,
                   ms.tag_name AS source_tag, mt.tag_name AS target_tag
            FROM kg_node_items kni
            JOIN kg_nodes src ON src.id = kni.node_id
            JOIN kg_nodes tgt ON tgt.id = kni.item_id
            LEFT JOIN sceki_kg_tag_map ms ON ms.kg_node_id = src.id
            LEFT JOIN sceki_kg_tag_map mt ON mt.kg_node_id = tgt.id
            WHERE kni.node_id IN ($ph)
              AND kni.item_type = 'kg_node'
              AND kni.item_id IN ($ph)
            ORDER BY kni.id ASC
            LIMIT 40
        ");
        $stmt->execute(array_merge($nodeIds, $nodeIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 2. KG <-> CONTINUITY BRIDGE
    // ═══════════════════════════════════════════════════════════════════════

    public function bindNodeToTag(
        int $kgNodeId,
        string $tagName,
        ?string $descriptionOverride = null,
        ?int $frameId = null,
        ?string $oldTagName = null,
        bool $renameExistingEntity = false
    ): array {
        $tagName    = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($tagName)));
        $oldTagName = $oldTagName ? strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($oldTagName))) : null;
        if ($kgNodeId <= 0 || $tagName === '') {
            throw new InvalidArgumentException('Valid kg_node_id and tag_name are required.');
        }

        $nStmt = $this->pdo->prepare("SELECT * FROM kg_nodes WHERE id = ? AND status = 'active' LIMIT 1");
        $nStmt->execute([$kgNodeId]);
        $kgNode = $nStmt->fetch(PDO::FETCH_ASSOC);
        if (!$kgNode) throw new RuntimeException("KG node #$kgNodeId not found.");

        if ($frameId === null || $frameId <= 0) {
            $frameId = $this->resolveBestFrameIdForNode($kgNodeId);
        }

        $role = $this->mapNodeTypeToEntityType((string)($kgNode['node_type'] ?? 'character'));
        if (str_contains($tagName, '_STYLE_')) {
            $role = 'style';
        }

        if ($renameExistingEntity && $oldTagName && $oldTagName !== $tagName) {
            $dupChk = $this->pdo->prepare("SELECT id FROM continuity_entities WHERE tag_name = ? LIMIT 1");
            $dupChk->execute([$tagName]);
            if (!$dupChk->fetchColumn()) {
                $this->pdo->prepare("UPDATE continuity_entities SET tag_name = ? WHERE tag_name = ?")
                    ->execute([$tagName, $oldTagName]);
            }
        }

        $cStmt = $this->pdo->prepare("SELECT * FROM continuity_entities WHERE tag_name = ? LIMIT 1");
        $cStmt->execute([$tagName]);
        $ce = $cStmt->fetch(PDO::FETCH_ASSOC);

        if ($ce) {
            $ceId       = (int)$ce['id'];
            $newDesc    = ($descriptionOverride !== null && trim($descriptionOverride) !== '') ? trim($descriptionOverride) : $ce['description'];
            $newFrameId = $frameId ?: ($ce['img2img_frame_id'] ? (int)$ce['img2img_frame_id'] : null);
            $this->pdo->prepare("UPDATE continuity_entities SET description = ?, img2img_frame_id = ? WHERE id = ?")
                ->execute([$newDesc, $newFrameId, $ceId]);
        } else {
            $desc = ($descriptionOverride !== null && trim($descriptionOverride) !== '')
                ? trim($descriptionOverride)
                : trim(strip_tags((string)($kgNode['description'] ?: $kgNode['content'] ?: $kgNode['name'])));
            if ($desc === '') $desc = $kgNode['name'];

            $cleanCanon = $this->deriveDisplayName((string)$kgNode['name'], null);
            $ins = $this->pdo->prepare("
                INSERT INTO continuity_entities (tag_name, canonical_name, entity_type, description, active, img2img_frame_id)
                VALUES (?, ?, ?, ?, 1, ?)
            ");
            $ins->execute([$tagName, mb_substr($cleanCanon, 0, 100), $role, $desc, $frameId]);
            $ceId = (int)$this->pdo->lastInsertId();
        }

        $this->pdo->prepare("DELETE FROM sceki_kg_tag_map WHERE kg_node_id = ? AND tag_name != ?")
            ->execute([$kgNodeId, $tagName]);

        $mStmt = $this->pdo->prepare("
            INSERT INTO sceki_kg_tag_map (tag_name, kg_node_id, continuity_entity_id, entity_role, frame_id)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                kg_node_id = VALUES(kg_node_id),
                continuity_entity_id = VALUES(continuity_entity_id),
                entity_role = VALUES(entity_role),
                frame_id = COALESCE(VALUES(frame_id), frame_id)
        ");
        $mStmt->execute([$tagName, $kgNodeId, $ceId, $role, $frameId]);

        return [
            'tag_name'             => $tagName,
            'kg_node_id'           => $kgNodeId,
            'continuity_entity_id' => $ceId,
            'entity_role'          => $role,
            'frame_id'             => $frameId,
        ];
    }

    private function hasReservationsTable(): bool
    {
        static $exists = null;
        if ($exists === null) {
            $stmt = $this->pdo->query("SHOW TABLES LIKE 'kg_id_reservations'");
            $exists = (bool)$stmt->fetchColumn();
        }
        return $exists;
    }

    public function getKgReservationsSummary(): array
    {
        if (!$this->hasReservationsTable()) {
            return [];
        }
        return $this->pdo->query("
            SELECT project_name, target_table, start_id, end_id, current_id
            FROM kg_id_reservations
            ORDER BY project_name ASC, FIELD(target_table,'kg_categories','kg_nodes','kg_node_items')
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    private function detectProjectReservation(string $targetTable, int $id): ?array
    {
        if ($id <= 0 || !$this->hasReservationsTable()) return null;
        $stmt = $this->pdo->prepare("
            SELECT id, project_name, target_table, start_id, end_id, current_id
            FROM kg_id_reservations
            WHERE target_table = ? AND ? BETWEEN start_id AND end_id
            LIMIT 1
        ");
        $stmt->execute([$targetTable, $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function getProjectReservationRange(string $projectName, string $targetTable): ?array
    {
        if ($projectName === '' || !$this->hasReservationsTable()) return null;
        $stmt = $this->pdo->prepare("
            SELECT id, project_name, target_table, start_id, end_id, current_id
            FROM kg_id_reservations
            WHERE project_name = ? AND target_table = ?
            LIMIT 1
        ");
        $stmt->execute([$projectName, $targetTable]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function allocateReservedId(string $targetTable, string $projectName): int
    {
        $stmt = $this->pdo->prepare("
            SELECT id, start_id, end_id, current_id
            FROM kg_id_reservations
            WHERE project_name = ? AND target_table = ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([$projectName, $targetTable]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$res) {
            throw new RuntimeException("No kg_id_reservations row for '{$projectName}' ({$targetTable}).");
        }

        $startId   = (int)$res['start_id'];
        $endId     = (int)$res['end_id'];
        $candidate = max($startId, (int)$res['current_id']);

        $chk = $this->pdo->prepare("SELECT 1 FROM `{$targetTable}` WHERE id = ? LIMIT 1");
        $chk->execute([$candidate]);
        if ($chk->fetchColumn()) {
            $maxStmt = $this->pdo->prepare("SELECT COALESCE(MAX(id), ?) FROM `{$targetTable}` WHERE id BETWEEN ? AND ?");
            $maxStmt->execute([$startId - 1, $startId, $endId]);
            $candidate = max($candidate, (int)$maxStmt->fetchColumn() + 1);
        }

        if ($candidate > $endId) {
            throw new RuntimeException("ID reservation exhausted for '{$projectName}' on {$targetTable} ({$startId}..{$endId}).");
        }

        $upd = $this->pdo->prepare("UPDATE kg_id_reservations SET current_id = ? WHERE id = ?");
        $upd->execute([$candidate + 1, (int)$res['id']]);

        return $candidate;
    }

    public function syncTagsPrefixToKg(string $prefix, int $projectCategoryId, bool $groupByEntityType = true): array
    {
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($prefix)));
        if ($prefix === '' || $projectCategoryId <= 0) {
            throw new InvalidArgumentException('Prefix and target KG Category are required.');
        }

        // Resolve project reservation from the chosen target category ID
        $catRes      = $this->detectProjectReservation('kg_categories', $projectCategoryId);
        $projectName = $catRes['project_name'] ?? null;
        $nodeRange   = $projectName ? $this->getProjectReservationRange($projectName, 'kg_nodes') : null;

        if ($this->hasReservationsTable() && (!$projectName || !$nodeRange)) {
            throw new RuntimeException("Category #{$projectCategoryId} is not inside a valid kg_id_reservations project range. Pick a project category or curate in KG Manager.");
        }

        $like = $prefix . '\_%';
        $stmt = $this->pdo->prepare("
            SELECT * FROM continuity_entities
            WHERE active = 1 AND tag_name LIKE ?
              AND tag_name NOT LIKE 'ANV\_%' AND tag_name NOT LIKE 'MVC\_%'
            ORDER BY entity_type ASC, tag_name ASC
        ");
        $stmt->execute([$like]);
        $entities = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($entities)) {
            return ['synced' => 0, 'created_nodes' => 0, 'linked_existing' => 0, 'project' => $projectName];
        }

        $this->pdo->beginTransaction();
        try {
            $subCatCache = [];
            if ($groupByEntityType) {
                $cStmt = $this->pdo->prepare("SELECT id, name FROM kg_categories WHERE parent_id = ?");
                $cStmt->execute([$projectCategoryId]);
                foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                    $subCatCache[strtolower($c['name'])] = (int)$c['id'];
                }
            }

            $createdNodes   = 0;
            $linkedExisting = 0;

            foreach ($entities as $ce) {
                $tagUpper = strtoupper($ce['tag_name']);
                $role     = $ce['entity_type'] ?: 'character';
                $cname    = trim((string)($ce['canonical_name'] ?? ''));
                if ($cname === '') {
                    $cname = ucwords(strtolower(str_replace('_', ' ', preg_replace('/^' . preg_quote($prefix, '/') . '_/', '', $tagUpper))));
                }

                $mCheck = $this->pdo->prepare("SELECT kg_node_id FROM sceki_kg_tag_map WHERE tag_name = ? LIMIT 1");
                $mCheck->execute([$tagUpper]);
                $existingNodeId = $mCheck->fetchColumn();

                if ($existingNodeId) {
                    $this->pdo->prepare("
                        UPDATE sceki_kg_tag_map
                        SET continuity_entity_id = ?, entity_role = ?, frame_id = COALESCE(?, frame_id)
                        WHERE tag_name = ?
                    ")->execute([(int)$ce['id'], $role, $ce['img2img_frame_id'] ?: null, $tagUpper]);
                    $linkedExisting++;
                    continue;
                }

                // 1) Search across the ENTIRE project's kg_nodes ID range first so KG Manager nodes are linked, not duplicated!
                $kgNodeId = null;
                if ($nodeRange) {
                    $findInProj = $this->pdo->prepare("
                        SELECT id FROM kg_nodes
                        WHERE id BETWEEN ? AND ? AND status = 'active'
                          AND (name = ? OR name = ? OR keywords LIKE ?)
                        LIMIT 1
                    ");
                    $findInProj->execute([
                        (int)$nodeRange['start_id'],
                        (int)$nodeRange['end_id'],
                        $cname,
                        $tagUpper,
                        '%' . $tagUpper . '%',
                    ]);
                    $kgNodeId = $findInProj->fetchColumn() ?: null;
                }

                // 2) Only create category/node if not already present in the project's range
                if (!$kgNodeId) {
                    $targetCatId = $projectCategoryId;
                    if ($groupByEntityType) {
                        $bucketName = ucfirst($role) . 's';
                        if ($role === 'style') $bucketName = 'Styles';
                        $key = strtolower($bucketName);
                        if (!isset($subCatCache[$key])) {
                            if ($projectName) {
                                $newCatId = $this->allocateReservedId('kg_categories', $projectName);
                                $insCat = $this->pdo->prepare("INSERT INTO kg_categories (id, parent_id, name) VALUES (?, ?, ?)");
                                $insCat->execute([$newCatId, $projectCategoryId, $bucketName]);
                                $subCatCache[$key] = $newCatId;
                            } else {
                                $insCat = $this->pdo->prepare("INSERT INTO kg_categories (parent_id, name) VALUES (?, ?)");
                                $insCat->execute([$projectCategoryId, $bucketName]);
                                $subCatCache[$key] = (int)$this->pdo->lastInsertId();
                            }
                        }
                        $targetCatId = $subCatCache[$key];
                    }

                    $nodeType = $this->mapEntityTypeToNodeType($role);
                    if ($projectName) {
                        $newNodeId = $this->allocateReservedId('kg_nodes', $projectName);
                        $insNode = $this->pdo->prepare("
                            INSERT INTO kg_nodes (id, category_id, name, node_type, description, content, keywords, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'active')
                        ");
                        $insNode->execute([
                            $newNodeId,
                            $targetCatId,
                            $cname,
                            $nodeType,
                            $ce['description'],
                            "**Continuity Tag:** `{" . $tagUpper . "}`\n\n" . $ce['description'],
                            $tagUpper . ', ' . $role,
                        ]);
                        $kgNodeId = $newNodeId;
                    } else {
                        $insNode = $this->pdo->prepare("
                            INSERT INTO kg_nodes (category_id, name, node_type, description, content, keywords, status)
                            VALUES (?, ?, ?, ?, ?, ?, 'active')
                        ");
                        $insNode->execute([
                            $targetCatId,
                            $cname,
                            $nodeType,
                            $ce['description'],
                            "**Continuity Tag:** `{" . $tagUpper . "}`\n\n" . $ce['description'],
                            $tagUpper . ', ' . $role,
                        ]);
                        $kgNodeId = (int)$this->pdo->lastInsertId();
                    }
                    $createdNodes++;
                } else {
                    $kgNodeId = (int)$kgNodeId;
                    $linkedExisting++;
                }

                $this->pdo->prepare("
                    INSERT INTO sceki_kg_tag_map (tag_name, kg_node_id, continuity_entity_id, entity_role, frame_id)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        kg_node_id = VALUES(kg_node_id),
                        continuity_entity_id = VALUES(continuity_entity_id),
                        frame_id = COALESCE(VALUES(frame_id), frame_id)
                ")->execute([$tagUpper, $kgNodeId, (int)$ce['id'], $role, $ce['img2img_frame_id'] ?: null]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        return [
            'synced'          => count($entities),
            'created_nodes'   => $createdNodes,
            'linked_existing' => $linkedExisting,
            'project'         => $projectName,
        ];
    }

    private function mapEntityTypeToNodeType(string $entityType): string
    {
        return match (strtolower($entityType)) {
            'character' => 'character',
            'location'  => 'location',
            'style'     => 'style',
            'artifact'  => 'artifact',
            'vehicle'   => 'vehicle',
            default     => 'concept',
        };
    }

    private function mapNodeTypeToEntityType(string $nodeType): string
    {
        return match (strtolower($nodeType)) {
            'character' => 'character',
            'location'  => 'location',
            'style'     => 'style',
            'artifact'  => 'artifact',
            'vehicle'   => 'vehicle',
            default     => 'character',
        };
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 3. UNIFIED ANIVOC / MVC VOCABULARY + SYNC + PROJECT OVERRIDES + ALMANAC
    // ═══════════════════════════════════════════════════════════════════════

    public function normalizeSourceTable(string $typeOrTable): string
    {
        return match ($typeOrTable) {
            'sketch_template' => 'sketch_templates',
            'interaction'     => 'interactions',
            'style_profile'   => 'style_profiles',
            default           => $typeOrTable,
        };
    }

    private function getVocabTagPrefix(string $sourceTable): string
    {
        if (isset(self::VOCAB_TAG_PREFIXES[$sourceTable])) {
            return self::VOCAB_TAG_PREFIXES[$sourceTable];
        }
        if (str_starts_with($sourceTable, 'anivoc_')) {
            $short = strtoupper((string)preg_replace('/[^a-z0-9]/i', '', substr($sourceTable, 7)));
            return 'ANV_' . substr($short, 0, 4) . '_';
        }
        return 'MVC_GEN_';
    }

    private function getVocabEntityType(string $sourceTable): string
    {
        return str_starts_with($sourceTable, 'anivoc_') ? 'anivoc' : 'direction';
    }

    private function buildVocabTagName(string $sourceTable, string $label, int $id, array $usedTagsInRun = []): string
    {
        $prefix = $this->getVocabTagPrefix($sourceTable);
        $slug   = strtoupper((string)preg_replace('/[^A-Za-z0-9]+/', '_', trim($label)));
        $slug   = trim($slug, '_');
        if ($slug === '') $slug = 'ITEM_' . $id;

        $maxSlug = 50 - strlen($prefix);
        $tag = $prefix . substr($slug, 0, max(4, $maxSlug));

        if (isset($usedTagsInRun[$tag])) {
            $suffix = '_' . $id;
            $tag = $prefix . substr($slug, 0, max(2, $maxSlug - strlen($suffix))) . $suffix;
        }
        return substr($tag, 0, 50);
    }

    private function extractCleanDirective(string $sourceTable, array $row): string
    {
        $raw = '';
        if ($sourceTable === 'sketch_templates') {
            $raw = trim((string)($row['example_prompt'] ?? ''));
            if ($raw === '' && !empty($row['core_idea'])) $raw = trim((string)$row['core_idea']);
        } elseif ($sourceTable === 'interactions') {
            $raw = trim((string)($row['example_prompt'] ?? ''));
            if ($raw === '' && !empty($row['description'])) $raw = trim((string)$row['description']);
        } elseif ($sourceTable === 'style_profiles') {
            $rawStr = (string)($row['convert_result'] ?? '');
            $json   = @json_decode($rawStr, true);
            $raw    = ($json && !empty($json['textualStylePrompt'])) ? trim((string)$json['textualStylePrompt']) : trim($rawStr);
        } else {
            $raw = trim(strip_tags((string)($row['description'] ?? '')));
        }

        $clean = trim((string)preg_replace('/\s+/u', ' ', strip_tags($raw)));
        $clean = $this->stripLegacyTemplateSlots($clean);
        return $clean !== '' ? $clean : trim((string)($row['name'] ?? 'Visual directive'));
    }

    private function stripLegacyTemplateSlots(string $text): string
    {
        if (!str_contains($text, '{{')) {
            return $text;
        }
        $out = (string)preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) {
            $raw = strtoupper($m[1]);
            if ($raw === 'OBJECT_NATURE') {
                return 'natural object';
            }
            if (preg_match('/^(.+?)_(1|A)$/', $raw, $pm)) {
                $base = strtolower(str_replace('_', ' ', $pm[1]));
                $base = (string)preg_replace('/\bchar$/', 'character', $base);
                return 'first ' . $base;
            }
            if (preg_match('/^(.+?)_(2|B)$/', $raw, $pm)) {
                $base = strtolower(str_replace('_', ' ', $pm[1]));
                $base = (string)preg_replace('/\bchar$/', 'character', $base);
                return 'second ' . $base;
            }
            if (preg_match('/^(.+?)_(3|C)$/', $raw, $pm)) {
                $base = strtolower(str_replace('_', ' ', $pm[1]));
                $base = (string)preg_replace('/\bchar$/', 'character', $base);
                return 'third ' . $base;
            }
            $base = strtolower(str_replace('_', ' ', $raw));
            $base = (string)preg_replace('/\bchar$/', 'character', $base);
            return $base;
        }, $text);
        return trim((string)preg_replace('/\s+/u', ' ', $out));
    }

    private function listSyncableVocabTables(array $scopes = ['anivoc', 'camera', 'templates', 'interactions', 'style_profiles']): array
    {
        $tables = [];
        if (in_array('anivoc', $scopes, true)) {
            $anivoc = $this->pdo->query("SELECT table_name FROM anivoc_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($anivoc as $t) {
                if (preg_match('/^anivoc_[a-z0-9_]+$/', (string)$t)) $tables[] = $t;
            }
        }
        if (in_array('camera', $scopes, true)) {
            $tables[] = 'camera_angles';
            $tables[] = 'camera_perspectives';
        }
        if (in_array('templates', $scopes, true))      $tables[] = 'sketch_templates';
        if (in_array('interactions', $scopes, true))   $tables[] = 'interactions';
        if (in_array('style_profiles', $scopes, true)) $tables[] = 'style_profiles';
        return array_values(array_unique($tables));
    }

    private function fetchSourceRowsForVocabTable(string $table): array
    {
        if ($table === 'sketch_templates') {
            return $this->pdo->query("SELECT id, name, core_idea, example_prompt FROM sketch_templates WHERE active=1 AND entity_type='sketches' AND is_ingredient=1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($table === 'interactions') {
            return $this->pdo->query("SELECT id, name, description, example_prompt FROM interactions WHERE active=1 AND is_ingredient=1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($table === 'style_profiles') {
            return $this->pdo->query("SELECT id, name, convert_result FROM style_profiles WHERE convert_result IS NOT NULL AND convert_result != '' AND is_ingredient=1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($table === 'camera_angles') {
            return $this->pdo->query("SELECT id, name, description FROM camera_angles WHERE is_ingredient=1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($table === 'camera_perspectives') {
            return $this->pdo->query("SELECT id, name, description FROM camera_perspectives ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        if (preg_match('/^anivoc_[a-z0-9_]+$/', $table)) {
            $cols = $this->pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
            $where = [];
            if (in_array('is_ingredient', $cols, true)) $where[] = "is_ingredient = 1";
            if (in_array('is_active', $cols, true))     $where[] = "is_active = 1";
            $clause = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
            return $this->pdo->query("SELECT id, name, description FROM `$table` $clause ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        return [];
    }

    public function syncSingleVocabItem(string $typeOrTable, int $sourceId): ?array
    {
        $table = $this->normalizeSourceTable($typeOrTable);
        $rows  = [];

        if ($table === 'sketch_templates') {
            $s = $this->pdo->prepare("SELECT id, name, core_idea, example_prompt FROM sketch_templates WHERE id = ? LIMIT 1");
            $s->execute([$sourceId]);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($table === 'interactions') {
            $s = $this->pdo->prepare("SELECT id, name, description, example_prompt FROM interactions WHERE id = ? LIMIT 1");
            $s->execute([$sourceId]);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($table === 'style_profiles') {
            $s = $this->pdo->prepare("SELECT id, name, convert_result FROM style_profiles WHERE id = ? LIMIT 1");
            $s->execute([$sourceId]);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        } elseif (in_array($table, ['camera_angles', 'camera_perspectives'], true) || preg_match('/^anivoc_[a-z0-9_]+$/', $table)) {
            $s = $this->pdo->prepare("SELECT id, name, description FROM `$table` WHERE id = ? LIMIT 1");
            $s->execute([$sourceId]);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        }

        if (empty($rows)) return null;
        $row = $rows[0];

        $existingStmt = $this->pdo->prepare("SELECT id, continuity_tag, prompt_directive FROM sceki_ingredients WHERE source_table = ? AND source_id = ? LIMIT 1");
        $existingStmt->execute([$table, $sourceId]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

        $tag = ($existing && !empty($existing['continuity_tag']))
            ? strtoupper($existing['continuity_tag'])
            : $this->buildVocabTagName($table, (string)$row['name'], $sourceId);

        // Collision check in continuity_entities if brand new
        if (!$existing || empty($existing['continuity_tag'])) {
            $ceChk = $this->pdo->prepare("SELECT id FROM continuity_entities WHERE tag_name = ? LIMIT 1");
            $ceChk->execute([$tag]);
            if ($ceChk->fetchColumn()) {
                $prefix = $this->getVocabTagPrefix($table);
                $suffix = '_' . $sourceId;
                $tag = substr($tag, 0, 50 - strlen($suffix)) . $suffix;
            }
        }

        $directive = ($existing && trim((string)$existing['prompt_directive']) !== '' && !str_contains((string)$existing['prompt_directive'], '{{'))
            ? trim((string)$existing['prompt_directive'])
            : $this->extractCleanDirective($table, $row);

        $icon       = self::STATIC_ENTITY_ICONS[$table] ?? '📘';
        $entityType = $this->getVocabEntityType($table);
        $canonName  = mb_substr((string)$row['name'], 0, 100);

        if ($existing) {
            $this->pdo->prepare("UPDATE sceki_ingredients SET label = ?, prompt_directive = ?, continuity_tag = ?, icon = ?, active = 1 WHERE id = ?")
                ->execute([mb_substr((string)$row['name'], 0, 150), $directive, $tag, $icon, (int)$existing['id']]);
        } else {
            $this->pdo->prepare("
                INSERT INTO sceki_ingredients (source_table, source_id, category_slug, label, prompt_directive, continuity_tag, icon, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ")->execute([$table, $sourceId, $table, mb_substr((string)$row['name'], 0, 150), $directive, $tag, $icon]);
        }

        $this->pdo->prepare("
            INSERT INTO continuity_entities (tag_name, canonical_name, entity_type, description, active)
            VALUES (?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                canonical_name = VALUES(canonical_name),
                entity_type    = VALUES(entity_type),
                description    = VALUES(description),
                active         = 1
        ")->execute([$tag, $canonName, $entityType, $directive]);

        return [
            'source_table'     => $table,
            'source_id'        => $sourceId,
            'label'            => $row['name'],
            'continuity_tag'   => $tag,
            'prompt_directive' => $directive,
            'entity_type'      => $entityType,
        ];
    }

    public function syncVocabToContinuity(array $scopes = ['anivoc', 'camera', 'templates', 'interactions']): array
    {
        $tables = $this->listSyncableVocabTables($scopes);

        // Preload existing sceki_ingredients & continuity_entities tags for collision safety
        $existingByKey = [];
        $usedTags      = [];
        foreach ($this->pdo->query("SELECT id, source_table, source_id, continuity_tag, prompt_directive FROM sceki_ingredients")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $existingByKey[$r['source_table'] . ':' . $r['source_id']] = $r;
            if (!empty($r['continuity_tag'])) {
                $usedTags[strtoupper($r['continuity_tag'])] = true;
            }
        }

        $syncedCount  = 0;
        $createdCount = 0;
        $updatedCount = 0;

        $this->pdo->beginTransaction();
        try {
            $insIng = $this->pdo->prepare("
                INSERT INTO sceki_ingredients (source_table, source_id, category_slug, label, prompt_directive, continuity_tag, icon, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $updIng = $this->pdo->prepare("
                UPDATE sceki_ingredients SET label = ?, prompt_directive = ?, continuity_tag = ?, icon = ?, active = 1 WHERE id = ?
            ");
            $upsCe = $this->pdo->prepare("
                INSERT INTO continuity_entities (tag_name, canonical_name, entity_type, description, active)
                VALUES (?, ?, ?, ?, 1)
                ON DUPLICATE KEY UPDATE
                    canonical_name = VALUES(canonical_name),
                    entity_type    = VALUES(entity_type),
                    description    = VALUES(description),
                    active         = 1
            ");

            foreach ($tables as $table) {
                $rows       = $this->fetchSourceRowsForVocabTable($table);
                $icon       = self::STATIC_ENTITY_ICONS[$table] ?? '📘';
                $entityType = $this->getVocabEntityType($table);

                foreach ($rows as $row) {
                    $sid = (int)$row['id'];
                    $key = $table . ':' . $sid;
                    $ex  = $existingByKey[$key] ?? null;

                    if ($ex && !empty($ex['continuity_tag'])) {
                        $tag = strtoupper($ex['continuity_tag']);
                    } else {
                        $tag = $this->buildVocabTagName($table, (string)$row['name'], $sid, $usedTags);
                    }
                    $usedTags[$tag] = true;

                    $directive = ($ex && trim((string)$ex['prompt_directive']) !== '' && !str_contains((string)$ex['prompt_directive'], '{{'))
                        ? trim((string)$ex['prompt_directive'])
                        : $this->extractCleanDirective($table, $row);

                    if ($ex) {
                        $updIng->execute([mb_substr((string)$row['name'], 0, 150), $directive, $tag, $icon, (int)$ex['id']]);
                        $updatedCount++;
                    } else {
                        $insIng->execute([$table, $sid, $table, mb_substr((string)$row['name'], 0, 150), $directive, $tag, $icon]);
                        $createdCount++;
                    }

                    $upsCe->execute([$tag, mb_substr((string)$row['name'], 0, 100), $entityType, $directive]);
                    $syncedCount++;
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        return [
            'tables'  => count($tables),
            'synced'  => $syncedCount,
            'created' => $createdCount,
            'updated' => $updatedCount,
        ];
    }

    public function getVocabItemOverride(string $typeOrTable, int $sourceId, string $projectPrefix = ''): array
    {
        $table = $this->normalizeSourceTable($typeOrTable);
        $synced = $this->syncSingleVocabItem($table, $sourceId);
        if (!$synced) {
            throw new RuntimeException("Vocab item {$table} #{$sourceId} not found.");
        }

        $tag = $synced['continuity_tag'];
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));

        $override = null;
        if ($prefix !== '') {
            $oStmt = $this->pdo->prepare("
                SELECT override_mode, prompt_override, active
                FROM sceki_vocab_overrides
                WHERE project_prefix = ? AND continuity_tag = ?
                LIMIT 1
            ");
            $oStmt->execute([$prefix, $tag]);
            $override = $oStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        return [
            'item'           => $synced,
            'project_prefix' => $prefix,
            'override'       => $override,
        ];
    }

    public function saveVocabOverride(
        string $typeOrTable,
        int $sourceId,
        string $globalDirective,
        string $projectPrefix = '',
        string $overrideMode = 'none',
        string $promptOverride = ''
    ): array {
        $table  = $this->normalizeSourceTable($typeOrTable);
        $synced = $this->syncSingleVocabItem($table, $sourceId);
        if (!$synced) {
            throw new RuntimeException("Vocab item {$table} #{$sourceId} not found.");
        }

        $tag = $synced['continuity_tag'];
        $globalDirective = trim($globalDirective);
        if ($globalDirective !== '') {
            $this->pdo->prepare("UPDATE sceki_ingredients SET prompt_directive = ? WHERE source_table = ? AND source_id = ?")
                ->execute([$globalDirective, $table, $sourceId]);
            $this->pdo->prepare("UPDATE continuity_entities SET description = ? WHERE tag_name = ?")
                ->execute([$globalDirective, $tag]);
        }

        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        if ($prefix !== '') {
            if ($overrideMode === 'none' || trim($promptOverride) === '') {
                $this->pdo->prepare("DELETE FROM sceki_vocab_overrides WHERE project_prefix = ? AND continuity_tag = ?")
                    ->execute([$prefix, $tag]);
            } else {
                $mode = $overrideMode === 'append' ? 'append' : 'replace';
                $this->pdo->prepare("
                    INSERT INTO sceki_vocab_overrides (project_prefix, continuity_tag, override_mode, prompt_override, active)
                    VALUES (?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE
                        override_mode   = VALUES(override_mode),
                        prompt_override = VALUES(prompt_override),
                        active          = 1
                ")->execute([$prefix, $tag, $mode, trim($promptOverride)]);
            }
        }

        return [
            'continuity_tag' => $tag,
            'global'         => $globalDirective ?: $synced['prompt_directive'],
            'project_prefix' => $prefix,
            'override_mode'  => $overrideMode,
        ];
    }

    private function loadProjectVocabOverrides(string $projectPrefix): array
    {
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        if ($prefix === '') return [];

        $stmt = $this->pdo->prepare("
            SELECT continuity_tag, override_mode, prompt_override
            FROM sceki_vocab_overrides
            WHERE project_prefix = ? AND active = 1
        ");
        $stmt->execute([$prefix]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[strtoupper($r['continuity_tag'])] = [
                'mode' => $r['override_mode'],
                'text' => $r['prompt_override'],
            ];
        }
        return $out;
    }

    public function exportAlmanac(string $projectPrefix = '', array $scopes = ['anivoc', 'camera', 'templates', 'interactions']): array
    {
        $prefix    = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        $overrides = $prefix !== '' ? $this->loadProjectVocabOverrides($prefix) : [];
        $tables    = $this->listSyncableVocabTables($scopes);

        // Fetch synced rows grouped by source_table
        $ph = implode(',', array_fill(0, count($tables), '?'));
        $rows = [];
        if (!empty($tables)) {
            $stmt = $this->pdo->prepare("
                SELECT source_table, source_id, label, prompt_directive, continuity_tag, icon
                FROM sceki_ingredients
                WHERE active = 1 AND continuity_tag IS NOT NULL AND source_table IN ($ph)
                ORDER BY source_table ASC, label ASC
            ");
            $stmt->execute($tables);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $grouped      = [];
        $seedEntities = [];
        foreach ($rows as $r) {
            $tbl = $r['source_table'];
            $tag = strtoupper($r['continuity_tag']);
            $dir = trim((string)$r['prompt_directive']);
            $ov  = $overrides[$tag] ?? null;

            $effective = $dir;
            $badge     = '';
            if ($ov) {
                $effective = $ov['mode'] === 'append' ? ($dir . ', ' . $ov['text']) : $ov['text'];
                $badge     = " *({$prefix} {$ov['mode']} override)*";
            }

            $grouped[$tbl][] = [
                'tag'       => $tag,
                'label'     => $r['label'],
                'directive' => $effective,
                'badge'     => $badge,
            ];

            $seedEntities[$tag] = [
                'canonical_name' => $r['label'],
                'entity_type'    => $this->getVocabEntityType($tbl),
                'description'    => $effective,
            ];
        }

        $scopeLabel = $prefix !== '' ? "Territory: {$prefix}" : 'Global Defaults';
        $mdLines = [
            "# CINEMATIC & ANIVOC CONTINUITY ALMANAC ({$scopeLabel})",
            "",
            "Use `{TAG}` tokens directly inside visual/staging clauses so CRUZZ validates and expands them on ingestion.",
            "Example: `Rebz ({SC0_REBZ}) spins toward the bulkhead, {ANV_LIT_REMBRANDT_45}, {ANV_MOT_ACCEL_BURST}.`",
            "",
            "**Total Synced Tags:** " . count($seedEntities),
            "",
        ];

        foreach ($grouped as $tbl => $entries) {
            $title = ucwords(str_replace('_', ' ', $tbl));
            $tagPf = $this->getVocabTagPrefix($tbl);
            $mdLines[] = "## {$title} (`{$tagPf}*`)";
            foreach ($entries as $e) {
                $short = mb_strlen($e['directive']) > 180 ? mb_substr($e['directive'], 0, 177) . '...' : $e['directive'];
                $mdLines[] = "- `{{$e['tag']}}` — **{$e['label']}**{$e['badge']}: {$short}";
            }
            $mdLines[] = "";
        }

        $jsonSeed = [
            'export_meta' => [
                'generated_at'    => date('c'),
                'source'          => 'Scene Kitchen v3 Almanac',
                'territory'       => $prefix ?: 'GLOBAL',
                'used_tags_count' => count($seedEntities),
            ],
            'continuity_tags_new' => $seedEntities,
        ];

        return [
            'total_tags' => count($seedEntities),
            'markdown'   => implode("\n", $mdLines),
            'json_seed'  => $jsonSeed,
        ];
    }

    public function getIngredientCatalogMeta(): array
    {
        $anivoc = $this->pdo->query("SELECT id, name, table_name, description FROM anivoc_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $sketchCats = $this->pdo->query("SELECT id, name FROM sketch_categories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $intGroups = $this->pdo->query("SELECT DISTINCT interaction_group FROM interactions WHERE active=1 ORDER BY interaction_group ASC")->fetchAll(PDO::FETCH_COLUMN);
        $prefixes = $this->pdo->query("
            SELECT DISTINCT SUBSTRING_INDEX(tag_name, '_', 1) AS prefix
            FROM continuity_entities
            WHERE active=1 AND tag_name LIKE '%\\_%'
              AND tag_name NOT LIKE 'ANV\\_%'
              AND tag_name NOT LIKE 'MVC\\_%'
            ORDER BY prefix ASC
        ")->fetchAll(PDO::FETCH_COLUMN);

        return [
            'anivoc_categories'  => $anivoc,
            'sketch_categories'  => $sketchCats,
            'interaction_groups' => $intGroups,
            'tag_prefixes'       => $prefixes,
        ];
    }

    public function fetchIngredients(string $source, array $filters = [], string $projectPrefix = ''): array
    {
        $items = [];
        $table = $this->normalizeSourceTable($source);

        // Preload sceki_ingredients tags & project overrides for this source table
        $ingMap = [];
        if ($source !== 'style_tags') {
            $iStmt = $this->pdo->prepare("SELECT source_id, continuity_tag, prompt_directive FROM sceki_ingredients WHERE source_table = ? AND active = 1");
            $iStmt->execute([$table]);
            foreach ($iStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ingMap[(int)$r['source_id']] = [
                    'tag'       => $r['continuity_tag'] ? strtoupper($r['continuity_tag']) : null,
                    'directive' => $r['prompt_directive'] ?? '',
                ];
            }
        }
        $overrides = $projectPrefix !== '' ? $this->loadProjectVocabOverrides($projectPrefix) : [];

        if ($source === 'sketch_templates') {
            $sql = "SELECT id, name, core_idea, shot_type, camera_angle, perspective, example_prompt FROM sketch_templates WHERE active=1 AND entity_type='sketches' AND is_ingredient=1";
            $params = [];
            if (!empty($filters['category_id'])) {
                $sql .= " AND category_id = ?";
                $params[] = (int)$filters['category_id'];
            }
            $sql .= " ORDER BY name ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id  = (int)$r['id'];
                $tag = $ingMap[$id]['tag'] ?? null;
                $items[] = [
                    'type'         => 'sketch_template',
                    'source_table' => 'sketch_templates',
                    'id'           => $id,
                    'label'        => $r['name'],
                    'icon'         => '🎬',
                    'tag_name'     => $tag,
                    'has_override' => $tag ? isset($overrides[$tag]) : false,
                    'meta'         => trim(($r['shot_type'] ?? '') . ' • ' . ($r['camera_angle'] ?? '')),
                    'kw'           => $r['name'] . ' ' . ($tag ?? '') . ' ' . ($r['core_idea'] ?? '') . ' ' . ($r['example_prompt'] ?? ''),
                ];
            }
            return $items;
        }

        if ($source === 'interactions') {
            $sql = "SELECT id, name, description, example_prompt, interaction_group FROM interactions WHERE active=1 AND is_ingredient=1";
            $params = [];
            if (!empty($filters['group'])) {
                $sql .= " AND interaction_group = ?";
                $params[] = $filters['group'];
            }
            $sql .= " ORDER BY interaction_group ASC, name ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id  = (int)$r['id'];
                $tag = $ingMap[$id]['tag'] ?? null;
                $items[] = [
                    'type'         => 'interaction',
                    'source_table' => 'interactions',
                    'id'           => $id,
                    'label'        => $r['name'],
                    'icon'         => '🤝',
                    'tag_name'     => $tag,
                    'has_override' => $tag ? isset($overrides[$tag]) : false,
                    'meta'         => $r['interaction_group'] ?? '',
                    'kw'           => $r['name'] . ' ' . ($tag ?? '') . ' ' . ($r['description'] ?? ''),
                ];
            }
            return $items;
        }

        if ($source === 'style_profiles') {
            $stmt = $this->pdo->query("SELECT id, name, convert_result FROM style_profiles WHERE convert_result IS NOT NULL AND convert_result != '' AND is_ingredient=1 ORDER BY name ASC");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id  = (int)$r['id'];
                $tag = $ingMap[$id]['tag'] ?? null;
                $items[] = [
                    'type'         => 'style_profile',
                    'source_table' => 'style_profiles',
                    'id'           => $id,
                    'label'        => $r['name'],
                    'icon'         => '🎨',
                    'tag_name'     => $tag,
                    'has_override' => $tag ? isset($overrides[$tag]) : false,
                    'meta'         => 'Style Profile',
                    'kw'           => $r['name'] . ' ' . ($tag ?? ''),
                ];
            }
            return $items;
        }

        if ($source === 'style_tags') {
            $sql = "
                SELECT ce.id, ce.tag_name, ce.canonical_name, ce.description, m.kg_node_id
                FROM continuity_entities ce
                LEFT JOIN sceki_kg_tag_map m ON m.continuity_entity_id = ce.id
                WHERE ce.active = 1
                  AND (ce.entity_type = 'style' OR ce.tag_name LIKE '%\\_STYLE\\_%')
            ";
            $params = [];
            $effPrefix = trim((string)(!empty($filters['prefix']) ? $filters['prefix'] : $projectPrefix));
            if ($effPrefix !== '' && strtoupper($effPrefix) !== 'KG') {
                $sql .= " AND ce.tag_name LIKE ?";
                $params[] = strtoupper($effPrefix) . '\_%';
            }
            $sql .= " ORDER BY ce.tag_name ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'type'       => 'style_tag',
                    'id'         => (int)$r['id'],
                    'label'      => '{' . $r['tag_name'] . '}',
                    'tag_name'   => strtoupper($r['tag_name']),
                    'kg_node_id' => $r['kg_node_id'] ? (int)$r['kg_node_id'] : null,
                    'icon'       => '🖌️',
                    'meta'       => $r['canonical_name'] ?: 'Continuity Style',
                    'kw'         => $r['tag_name'] . ' ' . ($r['canonical_name'] ?? '') . ' ' . ($r['description'] ?? ''),
                ];
            }
            return $items;
        }

        if ($source === 'camera_angles') {
            foreach ($this->pdo->query("SELECT id, name, description FROM camera_angles WHERE is_ingredient = 1 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id  = (int)$r['id'];
                $tag = $ingMap[$id]['tag'] ?? null;
                $items[] = [
                    'type' => 'camera_angles', 'source_table' => 'camera_angles', 'id' => $id, 'label' => $r['name'],
                    'icon' => '📷', 'tag_name' => $tag, 'has_override' => $tag ? isset($overrides[$tag]) : false,
                    'meta' => trim(strip_tags((string)($r['description'] ?? ''))),
                    'kw'   => $r['name'] . ' ' . ($tag ?? '') . ' ' . ($r['description'] ?? ''),
                ];
            }
            return $items;
        }

        if ($source === 'camera_perspectives') {
            foreach ($this->pdo->query("SELECT id, name, description FROM camera_perspectives ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id  = (int)$r['id'];
                $tag = $ingMap[$id]['tag'] ?? null;
                $items[] = [
                    'type' => 'camera_perspectives', 'source_table' => 'camera_perspectives', 'id' => $id, 'label' => $r['name'],
                    'icon' => '🔭', 'tag_name' => $tag, 'has_override' => $tag ? isset($overrides[$tag]) : false,
                    'meta' => trim(strip_tags((string)($r['description'] ?? ''))),
                    'kw'   => $r['name'] . ' ' . ($tag ?? '') . ' ' . ($r['description'] ?? ''),
                ];
            }
            return $items;
        }

        if (preg_match('/^anivoc_[a-z0-9_]+$/', $source)) {
            $chk = $this->pdo->prepare("SELECT COUNT(*) FROM anivoc_categories WHERE table_name = ?");
            $chk->execute([$source]);
            if ((int)$chk->fetchColumn() === 0) {
                throw new InvalidArgumentException("Unknown AniVoc table: $source");
            }

            $cols = $this->pdo->query("SHOW COLUMNS FROM `$source`")->fetchAll(PDO::FETCH_COLUMN);
            $where = [];
            if (in_array('is_ingredient', $cols, true)) $where[] = "is_ingredient = 1";
            if (in_array('is_active', $cols, true))     $where[] = "is_active = 1";
            $clause = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

            $stmt = $this->pdo->query("SELECT id, name, description FROM `$source` $clause ORDER BY name ASC LIMIT 250");
            $icon = self::STATIC_ENTITY_ICONS[$source] ?? '📘';
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id  = (int)$r['id'];
                $tag = $ingMap[$id]['tag'] ?? null;
                $items[] = [
                    'type'         => $source,
                    'source_table' => $source,
                    'id'           => $id,
                    'label'        => $r['name'],
                    'icon'         => $icon,
                    'tag_name'     => $tag,
                    'has_override' => $tag ? isset($overrides[$tag]) : false,
                    'meta'         => mb_substr(trim(strip_tags((string)($r['description'] ?? ''))), 0, 80),
                    'kw'           => $r['name'] . ' ' . ($tag ?? '') . ' ' . ($r['description'] ?? ''),
                ];
            }
            return $items;
        }

        throw new InvalidArgumentException("Unsupported ingredient source: $source");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 4. CONTINUITY-NATIVE SCENE COOKING (KG + ANV_* + MVC_* + OVERRIDES)
    // ═══════════════════════════════════════════════════════════════════════

    public function cookScene(array $payload): array
    {
        $kgEndurants       = is_array($payload['kg_endurants'] ?? null) ? $payload['kg_endurants'] : [];
        $vocabIngredients  = is_array($payload['ingredients']  ?? null) ? $payload['ingredients']  : [];
        $activeEdges       = is_array($payload['edges']        ?? null) ? $payload['edges']        : [];

        $rawStyles = [];
        if (!empty($payload['style_tags']) && is_array($payload['style_tags'])) {
            $rawStyles = $payload['style_tags'];
        } elseif (!empty($payload['style_tag'])) {
            $rawStyles = preg_split('/[\s,]+/', (string)$payload['style_tag'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $styleTags = [];
        foreach ($rawStyles as $st) {
            $cleanSt = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim((string)$st)));
            if ($cleanSt !== '') $styleTags[] = $cleanSt;
        }
        $styleTags = array_values(array_unique($styleTags));

        $customName      = trim((string)($payload['sketch_name'] ?? ''));
        $panelCount      = trim((string)($payload['panel_count'] ?? ''));
        $customNotes     = trim((string)($payload['notes'] ?? ''));
        $descGenId       = (int)($payload['desc_gen_id'] ?? 0);
        $nameGenId       = (int)($payload['name_gen_id'] ?? 0);
        $autoBindTags    = filter_var($payload['auto_bind_tags'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $linkToKg        = filter_var($payload['link_to_kg'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $inheritFrames   = !isset($payload['inherit_frames']) || filter_var($payload['inherit_frames'], FILTER_VALIDATE_BOOLEAN);
        $enforceStyleEnd = !isset($payload['enforce_style_end']) || filter_var($payload['enforce_style_end'], FILTER_VALIDATE_BOOLEAN);

        if (empty($kgEndurants) && empty($vocabIngredients) && $customNotes === '') {
            throw new InvalidArgumentException('The pot is empty. Add KG Endurants, Directing Ingredients, or Notes.');
        }
        if ($descGenId <= 0) {
            throw new InvalidArgumentException('Select a Scene Generator in Settings.');
        }

        $overridesMap         = [];
        $hydratedEndurants    = [];
        $participatingNodeIds = [];
        $nodeRefFrames        = [];
        $usedTags             = [];
        $baseEntities         = $this->loadActiveContinuityMap();
        $ceIndex              = $this->loadLightweightContinuityIndex();

        // Active territory prefix (e.g. SC0)
        $explicitPrefix = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', trim((string)($payload['auto_tag_prefix'] ?? ''))));
        $inferredFromStyle = '';
        foreach ($styleTags as $st) {
            if (preg_match('/^([A-Z0-9]{2,6})_/', $st, $pm)) {
                $inferredFromStyle = $pm[1];
                break;
            }
        }
        if ($explicitPrefix !== '' && $explicitPrefix !== 'KG') {
            $activePrefix = $explicitPrefix;
        } elseif ($inferredFromStyle !== '') {
            $activePrefix = $inferredFromStyle;
        } else {
            $activePrefix = $explicitPrefix !== '' ? $explicitPrefix : 'KG';
        }

        $projectVocabOverrides = $this->loadProjectVocabOverrides($activePrefix);

        // Fail fast if explicit style tags do not exist in continuity_entities (prevents silent raw {STYLE_*} leakage)
        if (!empty($styleTags) && empty($payload['allow_missing_styles'])) {
            $missingStyles = [];
            foreach ($styleTags as $st) {
                if (!isset($baseEntities[$st])) {
                    $missingStyles[] = $st;
                }
            }
            if (!empty($missingStyles)) {
                throw new RuntimeException(
                    "Style tag(s) not registered/active in continuity_entities: "
                    . implode(', ', $missingStyles)
                    . ". Register them first (or run sceki3_validate_scene / sceki3_project_profile), or pass allow_missing_styles=true."
                );
            }
        }

        // 1. Hydrate KG Endurants
        foreach ($kgEndurants as $end) {
            $nid = (int)($end['id'] ?? 0);
            if ($nid <= 0) continue;
            $participatingNodeIds[] = $nid;

            $nStmt = $this->pdo->prepare("
                SELECT kn.*, m.tag_name AS mapped_tag, m.frame_id AS mapped_frame_id
                FROM kg_nodes kn
                LEFT JOIN sceki_kg_tag_map m ON m.kg_node_id = kn.id
                WHERE kn.id = ? AND kn.status = 'active' LIMIT 1
            ");
            $nStmt->execute([$nid]);
            $node = $nStmt->fetch(PDO::FETCH_ASSOC);
            if (!$node) continue;

            $bestFrameId = !empty($node['mapped_frame_id']) ? (int)$node['mapped_frame_id'] : null;
            if (!$bestFrameId) {
                $bestFrameId = $this->resolveBestFrameIdForNode($nid);
            }

            $tag   = strtoupper(trim((string)($end['tag_name'] ?? $node['mapped_tag'] ?? '')));
            $canon = null;

            if ($tag === '') {
                $matched = $this->matchNodeToContinuityIndex($node, $ceIndex);
                if ($matched) {
                    $tag      = strtoupper($matched['tag_name']);
                    $canon    = $matched['canonical_name'] ?: null;
                    $ceFid    = !empty($matched['img2img_frame_id']) ? (int)$matched['img2img_frame_id'] : null;
                    $finalFid = $ceFid ?: $bestFrameId;
                    $this->bindNodeToTag($nid, $tag, null, $finalFid);
                    $bestFrameId = $finalFid;
                }
            } else {
                $ceRow = $ceIndex['by_tag'][$tag] ?? null;
                $canon = $ceRow['canonical_name'] ?? null;
                $ceFid = ($ceRow && !empty($ceRow['img2img_frame_id'])) ? (int)$ceRow['img2img_frame_id'] : null;
                if ($ceFid) {
                    $bestFrameId = $ceFid;
                } elseif ($bestFrameId) {
                    $this->bindNodeToTag($nid, $tag, null, $bestFrameId);
                }
            }

            if ($tag === '' && $autoBindTags) {
                $rawUpper = strtoupper((string)preg_replace('/[^A-Za-z0-9_]+/', '_', trim($node['name'])));
                $rawUpper = trim($rawUpper, '_');
                $alreadyPrefixed = str_starts_with($rawUpper, $activePrefix . '_')
                    || (bool)preg_match('/^[A-Z]*[0-9]+[A-Z0-9]*_[A-Z0-9_]+$/', $rawUpper);
                $tag = $alreadyPrefixed ? substr($rawUpper, 0, 48) : substr($activePrefix . '_' . $rawUpper, 0, 48);

                $bound        = $this->bindNodeToTag($nid, $tag, null, $bestFrameId);
                $tag          = $bound['tag_name'];
                $bestFrameId  = $bound['frame_id'] ?: $bestFrameId;
                $baseEntities = $this->loadActiveContinuityMap();
                $ceIndex      = $this->loadLightweightContinuityIndex();
                $canon        = $ceIndex['by_tag'][$tag]['canonical_name'] ?? null;
            }

            if ($bestFrameId && $bestFrameId > 0) {
                $nodeRefFrames[] = $bestFrameId;
            }

            $displayName  = $this->deriveDisplayName((string)$node['name'], $canon);
            $overrideText = trim((string)($end['override'] ?? ''));
            $hardOverride = filter_var($end['hard_override'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($tag !== '') {
                $usedTags[] = $tag;
                if ($overrideText !== '') {
                    $overridesMap[$tag] = ($hardOverride || empty($baseEntities[$tag]))
                        ? $overrideText
                        : ($baseEntities[$tag] . ', ' . $overrideText);
                }
            }

            if ($tag !== '') {
                $line = "• [{$node['node_type']}] {$displayName} — MANDATORY TOKEN: `{$displayName} ({{$tag}})`"
                      . " (Keep persistent physical appearance inside `{{$tag}}`; do NOT write out base outfit/face/architecture traits in prose.)";
                if ($overrideText !== '') {
                    $line .= "\n  Temporary Scene Condition/Override: {$overrideText}";
                }
                if ($node['node_type'] === 'location') {
                    $line .= "\n  Location Staging Rule: Establish fresh camera angle, foreground/background depth, lighting, and character interaction around `{$displayName} ({{$tag}})`.";
                }
            } else {
                $summary = trim(strip_tags((string)($node['description'] ?: '')));
                if (mb_strlen($summary) > 180) $summary = mb_substr($summary, 0, 177) . '...';
                $line = "• [{$node['node_type']}] {$displayName}" . ($summary ? " — {$summary}" : '');
                if ($overrideText !== '') $line .= "\n  Scene Override: {$overrideText}";
            }

            $hydratedEndurants[] = [
                'node_id'      => $nid,
                'name'         => $node['name'],
                'display_name' => $displayName,
                'node_type'    => $node['node_type'],
                'tag_name'     => $tag ?: null,
                'frame_id'     => $bestFrameId,
                'prompt'       => $line,
            ];
        }

        // 2. Hydrate Directing / AniVoc Ingredients (as ANV_* / MVC_* Continuity Tags!)
        $hydratedVocab = [];
        foreach ($vocabIngredients as $ing) {
            $t     = (string)($ing['type'] ?? '');
            $id    = (int)($ing['id'] ?? 0);
            if ($t === '' || $id <= 0) continue;
            $table = $this->normalizeSourceTable($t);

            $ingStmt = $this->pdo->prepare("SELECT continuity_tag, prompt_directive, label FROM sceki_ingredients WHERE source_table = ? AND source_id = ? LIMIT 1");
            $ingStmt->execute([$table, $id]);
            $ingRow = $ingStmt->fetch(PDO::FETCH_ASSOC);

            $vTag      = ($ingRow && !empty($ingRow['continuity_tag'])) ? strtoupper($ingRow['continuity_tag']) : null;
            $directive = ($ingRow && !empty($ingRow['prompt_directive'])) ? trim((string)$ingRow['prompt_directive']) : '';
            $label     = (string)($ing['label'] ?? ($ingRow['label'] ?? $t));

            if (!$vTag && $autoBindTags) {
                $synced = $this->syncSingleVocabItem($table, $id);
                if ($synced) {
                    $vTag      = $synced['continuity_tag'];
                    $directive = $synced['prompt_directive'];
                    $label     = $synced['label'];
                    $baseEntities[$vTag] = $directive;
                }
            }

            if ($vTag) {
                $usedTags[] = $vTag;
                if (str_contains($directive, '{{') || str_contains((string)($baseEntities[$vTag] ?? ''), '{{')) {
                    $cleanedDir = $this->stripLegacyTemplateSlots($directive !== '' ? $directive : (string)($baseEntities[$vTag] ?? ''));
                    $directive  = $cleanedDir;
                    $baseEntities[$vTag] = $cleanedDir;
                    $this->pdo->prepare("UPDATE sceki_ingredients SET prompt_directive = ? WHERE source_table = ? AND source_id = ?")
                        ->execute([$cleanedDir, $table, $id]);
                    $this->pdo->prepare("UPDATE continuity_entities SET description = ? WHERE tag_name = ?")
                        ->execute([$cleanedDir, $vTag]);
                }
                $ov = $projectVocabOverrides[$vTag] ?? null;
                $effectiveDir = $directive !== '' ? $directive : ($baseEntities[$vTag] ?? '');
                if ($ov) {
                    $effectiveDir = ($ov['mode'] === 'append' && $effectiveDir !== '')
                        ? ($effectiveDir . ', ' . $ov['text'])
                        : $ov['text'];
                    $overridesMap[$vTag] = $effectiveDir;
                }
                $shortMeaning = mb_strlen($effectiveDir) > 120 ? mb_substr($effectiveDir, 0, 117) . '...' : $effectiveDir;
                $seg = "• [{$label}] — MANDATORY DIRECTIVE TOKEN: `{{$vTag}}` (Intent: {$shortMeaning}. Place `{{$vTag}}` cleanly as a comma-separated staging/visual clause; do NOT expand its prose definition yourself.)";
            } else {
                $seg = $this->hydrateVocabIngredient($t, $id);
            }

            if ($seg !== '') {
                $hydratedVocab[] = [
                    'type'           => $t,
                    'source_table'   => $table,
                    'id'             => $id,
                    'label'          => $label,
                    'continuity_tag' => $vTag,
                    'segment'        => $seg,
                ];
            }
        }

        // 3. Build AI Director Prompt
        $sections = [];

        if (!empty($hydratedEndurants)) {
            $sections[] = "### CONTINUITY ENDURANTS (SAGE NOTATION: Display Name ({TAG}))\n"
                . "CRITICAL REQUIREMENT: Every entity below with a {TAG} MUST appear on first mention as `Display Name ({TAG})`. Never drop the curly-brace `{TAG}` token.\n\n"
                . implode("\n\n", array_column($hydratedEndurants, 'prompt'));
        }

        if (!empty($activeEdges)) {
            $edgeLines = [];
            foreach ($activeEdges as $e) {
                $sLbl = !empty($e['source_tag']) ? '{' . $e['source_tag'] . '}' : ($e['source_name'] ?? '');
                $tLbl = !empty($e['target_tag']) ? '{' . $e['target_tag'] . '}' : ($e['target_name'] ?? '');
                $rel  = $e['relationship'] ?: 'relates to';
                $edgeLines[] = "→ {$sLbl} —[{$rel}]→ {$tLbl}" . (!empty($e['note']) ? " ({$e['note']})" : '');
            }
            if ($edgeLines) {
                $sections[] = "### KNOWLEDGE GRAPH RELATIONSHIPS\n" . implode("\n", $edgeLines);
            }
        }

        if (!empty($hydratedVocab)) {
            $sections[] = "### CINEMATOGRAPHY, COMPOSITION & ANIVOC DIRECTIVE TAGS (`{ANV_*}` / `{MVC_*}`)\n"
                . "CRITICAL DIRECTIVE RULE: Use the exact literal `{ANV_...}` and `{MVC_...}` tokens as clean comma-separated visual clauses inside your scene description instead of rewriting their definitions in prose.\n\n"
                . implode("\n\n", array_column($hydratedVocab, 'segment'));
        }

        if ($panelCount !== '') {
            $sections[] = "### PANEL / FORMAT DIRECTIVE\nFormat as a {$panelCount}.";
        }

        if (!empty($styleTags)) {
            foreach ($styleTags as $st) {
                $usedTags[] = $st;
            }
            $joinedTokens = implode(' ', array_map(fn($st) => '{' . $st . '}', $styleTags));
            $sections[] = "### TRAILING STYLE TAGS\nConclude the scene prompt with these exact literal space-separated tokens: `{$joinedTokens}`.";
        }

        if ($customNotes !== '') {
            $sections[] = "### CHEF'S NOTES & DIALOGUE BEATS\n" . $customNotes;
        }

        $finalPrompt = implode("\n\n---\n\n", $sections);

        global $spw;
        $genStmt = $this->pdo->prepare("SELECT * FROM generator_config WHERE id = ? AND active = 1 LIMIT 1");
        $genStmt->execute([$descGenId]);
        $genRow = $genStmt->fetch(PDO::FETCH_ASSOC);
        if (!$genRow) throw new RuntimeException("Generator #$descGenId not found or inactive.");

        $systemRole   = $genRow['system_role'] ?? '';
        $instructions = json_decode($genRow['instructions'] ?? '[]', true) ?: [];
        $aiParams     = json_decode($genRow['parameters']   ?? '{}', true) ?: [];
        $oracleConfig = json_decode($genRow['oracle_config']?? 'null', true);

        $oracleHint = '';
        if ($oracleConfig && !empty($oracleConfig['dictionary_ids'])) {
            try {
                $bloom = new \App\Oracle\Bloom();
                $hint  = $bloom->generateHint(
                    $oracleConfig['dictionary_ids'],
                    $oracleConfig['num_words']  ?? 200,
                    $oracleConfig['error_rate'] ?? 0.01
                );
                if (!empty($hint['meta']['sampled_lemmas'])) {
                    $oracleHint = "\nINSPIRATIONAL HINT: Draw inspiration from: [" . implode(', ', $hint['meta']['sampled_lemmas']) . "]";
                }
            } catch (\Throwable $e) {}
        }

        $sysMsg = trim(implode("\n\n", array_filter([$systemRole, implode("\n", $instructions), $oracleHint])));
        $messages = [
            ['role' => 'system', 'content' => $sysMsg],
            ['role' => 'user',   'content' => json_encode(['entity_name' => $finalPrompt], JSON_UNESCAPED_UNICODE)],
        ];

        $aiProvider     = $spw->getAIProvider();
        $rawResponse    = $aiProvider->sendMessage($genRow['model'], $messages, $aiParams);
        $descriptionRaw = $this->parseAiDescription($rawResponse);

        $descriptionRaw = $this->enforceContinuityTokens($descriptionRaw, $hydratedEndurants, $hydratedVocab, $styleTags, $enforceStyleEnd);
        $descriptionExpanded = $this->expandContinuityTags($descriptionRaw, $overridesMap);

        $sketchName = $customName;
        if ($sketchName === '') {
            $sketchName = 'Sceki ' . date('Y-m-d H:i:s');
            if ($nameGenId > 0 && $nameGenId !== $descGenId) {
                $nGenStmt = $this->pdo->prepare("SELECT * FROM generator_config WHERE id = ? AND active=1 LIMIT 1");
                $nGenStmt->execute([$nameGenId]);
                $nRow = $nGenStmt->fetch(PDO::FETCH_ASSOC);
                if ($nRow) {
                    $nSys = trim(($nRow['system_role'] ?? '') . "\n" . implode("\n", json_decode($nRow['instructions'] ?? '[]', true) ?: []));
                    $nRaw = $aiProvider->sendMessage(
                        $nRow['model'],
                        [
                            ['role' => 'system', 'content' => $nSys],
                            ['role' => 'user',   'content' => json_encode(['entity_name' => $descriptionExpanded, 'entity_type' => 'sketch'], JSON_UNESCAPED_UNICODE)],
                        ],
                        json_decode($nRow['parameters'] ?? '{}', true) ?: []
                    );
                    $nData = @json_decode($nRaw, true);
                    $parsedName = $nData['name'] ?? $nData['text'] ?? null;
                    if (is_string($parsedName) && trim($parsedName) !== '') {
                        $sketchName = trim($parsedName, "\"' \t\n\r");
                    }
                }
            }
        }
        $sketchName = mb_substr($sketchName, 0, 90);

        $usedTags = array_values(array_unique($usedTags));
        $batchKey   = !empty($payload['batch_key']) ? substr(trim((string)$payload['batch_key']), 0, 64) : null;
        $sourceMode = !empty($payload['source_mode']) ? substr(trim((string)$payload['source_mode']), 0, 32) : 'studio';

        $sketchId = $this->persistCookedSketch(
            sketchName:          $sketchName,
            descriptionRaw:      $descriptionRaw,
            descriptionExpanded: $descriptionExpanded,
            hydratedEndurants:   $hydratedEndurants,
            hydratedVocab:       $hydratedVocab,
            participatingNodes:  $participatingNodeIds,
            nodeRefFrames:       $nodeRefFrames,
            usedTags:            $usedTags,
            styleTags:           $styleTags,
            descGenId:           $descGenId,
            nameGenId:           $nameGenId,
            inheritFrames:       $inheritFrames,
            linkToKg:            $linkToKg,
            batchKey:            $batchKey,
            sourceMode:          $sourceMode
        );

        $sfStmt = $this->pdo->prepare("SELECT frame_id FROM sketch_frames WHERE sketch_id = ? ORDER BY frame_id ASC");
        $sfStmt->execute([$sketchId]);
        $inheritedFrameIds = array_map('intval', $sfStmt->fetchAll(PDO::FETCH_COLUMN));

        $kStmt = $this->pdo->prepare("SELECT node_id FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ? ORDER BY id ASC");
        $kStmt->execute([$sketchId]);
        $linkedKgNodeIds = array_map('intval', $kStmt->fetchAll(PDO::FETCH_COLUMN));

        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $descriptionExpanded, $unresM);
        $unresolvedTags = array_values(array_unique(array_map('strtoupper', $unresM[1] ?? [])));

        $warnings = [];
        if (!empty($unresolvedTags)) {
            $warnings[] = 'Unexpanded placeholder(s) remain in description_expanded: ' . implode(', ', $unresolvedTags);
        }
        if ($inheritFrames && empty($inheritedFrameIds)) {
            $warnings[] = 'No reference frames were inherited into sketch_frames.';
        }

        return [
            'sketch_id'            => $sketchId,
            'sketch_name'          => $sketchName,
            'active_prefix'        => $activePrefix,
            'description_raw'      => $descriptionRaw,
            'description_expanded' => $descriptionExpanded,
            'raw_chars'            => mb_strlen($descriptionRaw),
            'expanded_chars'       => mb_strlen($descriptionExpanded),
            'used_tags'            => $usedTags,
            'unresolved_tags'      => $unresolvedTags,
            'kg_node_ids'          => $participatingNodeIds,
            'linked_kg_node_ids'   => $linkedKgNodeIds,
            'inherited_frame_ids'  => $inheritedFrameIds,
            'resolved_endurants'   => array_map(fn($e) => [
                'node_id'      => $e['node_id'],
                'name'         => $e['name'],
                'display_name' => $e['display_name'],
                'node_type'    => $e['node_type'],
                'tag_name'     => $e['tag_name'],
                'frame_id'     => $e['frame_id'],
            ], $hydratedEndurants),
            'resolved_vocab'       => array_map(fn($v) => [
                'type'           => $v['type'],
                'id'             => $v['id'],
                'label'          => $v['label'],
                'continuity_tag' => $v['continuity_tag'],
            ], $hydratedVocab),
            'style_tags'           => $styleTags,
            'warnings'             => $warnings,
        ];
    }

    private function deriveDisplayName(string $nodeName, ?string $canonicalName): string
    {
        $cn = trim((string)($canonicalName ?? ''));
        if ($cn !== '' && !preg_match('/^[A-Z]*[0-9]+[A-Z0-9]*_/', $cn)) {
            return $cn;
        }
        $raw = trim($nodeName);
        if (preg_match('/^[A-Za-z]*[0-9]+[A-Za-z0-9]*_(.+)$/', $raw, $m)) {
            return ucwords(str_replace('_', ' ', $m[1]));
        }
        return $raw;
    }

    private function enforceContinuityTokens(
        string $text,
        array $hydratedEndurants,
        array $hydratedVocab,
        array $styleTags,
        bool $enforceStyleEnd
    ): string {
        // 1. Strip trailing style tags temporarily so injected vocab clauses sit cleanly BEFORE trailing styles
        $trailingStyleChunk = '';
        $styleTailList = [];
        if ($enforceStyleEnd && !empty($styleTags)) {
            foreach ($styleTags as $st) {
                $pat = '/\s*\{' . preg_quote($st, '/') . '\}/i';
                if (preg_match($pat, $text)) {
                    $text = (string)preg_replace($pat, '', $text);
                }
                $styleTailList[] = '{' . $st . '}';
            }
            $trailingStyleChunk = ' ' . implode(' ', $styleTailList);
        }

        $text = rtrim($text);

        // 2. Enforce KG Endurant Name ({TAG})
        foreach ($hydratedEndurants as $end) {
            $tag = $end['tag_name'] ?? '';
            if ($tag === '') continue;

            $tokenPattern = '/\{' . preg_quote($tag, '/') . '\}/i';
            if (preg_match($tokenPattern, $text)) {
                $text = (string)preg_replace($tokenPattern, '{' . $tag . '}', $text);
                continue;
            }

            $candidates = array_values(array_unique(array_filter([
                $end['name'] ?? '',
                $end['display_name'] ?? '',
            ])));
            $display = $end['display_name'] ?: $end['name'];
            $injected = false;

            foreach ($candidates as $cand) {
                if ($cand === '') continue;
                $pat = '/\b' . preg_quote($cand, '/') . '\b(?!\s*\(\{)/iu';
                if (preg_match($pat, $text)) {
                    $text = (string)preg_replace($pat, $display . ' ({' . $tag . '})', $text, 1);
                    $injected = true;
                    break;
                }
            }

            if (!$injected) {
                $anchor = $display . ' ({' . $tag . '})';
                $text = rtrim($text) . ' [' . $anchor . ']';
            }
        }

        // 3. Enforce ANV_* / MVC_* tokens if omitted by LLM
        $missingVocabTokens = [];
        foreach ($hydratedVocab as $v) {
            $vTag = $v['continuity_tag'] ?? '';
            if ($vTag === '') continue;

            $pat = '/\{' . preg_quote($vTag, '/') . '\}/i';
            if (preg_match($pat, $text)) {
                $text = (string)preg_replace($pat, '{' . $vTag . '}', $text);
            } else {
                $missingVocabTokens[] = '{' . $vTag . '}';
            }
        }
        if (!empty($missingVocabTokens)) {
            $text = rtrim($text, " \t\n\r.") . ', ' . implode(', ', $missingVocabTokens) . '.';
        }

        return rtrim($text) . $trailingStyleChunk;
    }

    private function persistCookedSketch(
        string $sketchName,
        string $descriptionRaw,
        string $descriptionExpanded,
        array $hydratedEndurants,
        array $hydratedVocab,
        array $participatingNodes,
        array $nodeRefFrames,
        array $usedTags,
        array $styleTags,
        int $descGenId,
        int $nameGenId,
        bool $inheritFrames,
        bool $linkToKg,
        ?string $batchKey = null,
        string $sourceMode = 'studio'
    ): int {
        $this->pdo->beginTransaction();
        try {
            $primaryFrameId = null;
            preg_match_all('/\{([A-Za-z0-9_]+)\}/', $descriptionRaw, $m);
            $tagsInText = array_values(array_unique(array_map('strtoupper', $m[1] ?? [])));
            $allTags    = array_values(array_unique(array_merge($usedTags, $tagsInText)));

            $refFrames = array_values(array_unique(array_filter(array_map('intval', $nodeRefFrames))));
            if (!empty($allTags)) {
                $ph = implode(',', array_fill(0, count($allTags), '?'));
                $fStmt = $this->pdo->prepare("
                    SELECT img2img_frame_id
                    FROM continuity_entities
                    WHERE tag_name IN ($ph) AND img2img_frame_id IS NOT NULL AND img2img_frame_id > 0
                ");
                $fStmt->execute($allTags);
                foreach ($fStmt->fetchAll(PDO::FETCH_COLUMN) as $fid) {
                    $refFrames[] = (int)$fid;
                }
            }
            $refFrames = array_values(array_unique(array_filter($refFrames)));

            if ($inheritFrames && count($refFrames) === 1) {
                $primaryFrameId = $refFrames[0];
            }

            $ins = $this->pdo->prepare("
                INSERT INTO sketches (name, description, description_raw, `order`, img2img, img2img_frame_id, created_at, updated_at)
                VALUES (?, ?, ?, 0, ?, ?, NOW(), NOW())
            ");
            try {
                $ins->execute([
                    $sketchName,
                    $descriptionExpanded,
                    $descriptionRaw,
                    $primaryFrameId ? 1 : 0,
                    $primaryFrameId,
                ]);
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000') {
                    $sketchName = mb_substr($sketchName, 0, 82) . ' #' . substr((string)time(), -5);
                    $ins->execute([
                        $sketchName,
                        $descriptionExpanded,
                        $descriptionRaw,
                        $primaryFrameId ? 1 : 0,
                        $primaryFrameId,
                    ]);
                } else {
                    throw $e;
                }
            }
            $sketchId = (int)$this->pdo->lastInsertId();

            if ($inheritFrames && !empty($refFrames)) {
                $sfStmt = $this->pdo->prepare("INSERT IGNORE INTO sketch_frames (sketch_id, frame_id) VALUES (?, ?)");
                foreach ($refFrames as $fid) {
                    $sfStmt->execute([$sketchId, $fid]);
                }
            }

            $order = 0;
            $iStmt = $this->pdo->prepare("
                INSERT INTO sketch_ingredients (sketch_id, ingredient_type, source_id, prompt_fragment, snapshot_data, sort_order)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $iStmt->execute([$sketchId, 'generator_config_desc', $descGenId, 'Scene generator', null, $order++]);
            if ($nameGenId > 0) {
                $iStmt->execute([$sketchId, 'generator_config_name', $nameGenId, 'Name generator', null, $order++]);
            }
            foreach ($hydratedEndurants as $end) {
                $iStmt->execute([
                    $sketchId,
                    'kg_node',
                    $end['node_id'],
                    $end['tag_name'] ? '{' . $end['tag_name'] . '}' : $end['name'],
                    json_encode($end, JSON_UNESCAPED_UNICODE),
                    $order++,
                ]);
            }
            foreach ($hydratedVocab as $v) {
                $frag = !empty($v['continuity_tag']) ? '{' . $v['continuity_tag'] . '}' : $v['label'];
                $iStmt->execute([
                    $sketchId,
                    $v['type'],
                    $v['id'],
                    $frag,
                    json_encode($v, JSON_UNESCAPED_UNICODE),
                    $order++,
                ]);
            }
            foreach ($styleTags as $st) {
                $iStmt->execute([$sketchId, 'continuity_style_tag', null, '{' . $st . '}', null, $order++]);
            }

            $linkedFlag = 0;
            if ($linkToKg && !empty($participatingNodes)) {
                $kStmtExplicit = $this->pdo->prepare("
                    INSERT INTO kg_node_items (id, node_id, item_type, item_id, item_label, relationship, note, sort_order)
                    VALUES (?, ?, 'sketch', ?, ?, 'appears_in', 'Cooked via Scene Kitchen v3', 0)
                ");
                $kStmtAuto = $this->pdo->prepare("
                    INSERT INTO kg_node_items (node_id, item_type, item_id, item_label, relationship, note, sort_order)
                    VALUES (?, 'sketch', ?, ?, 'appears_in', 'Cooked via Scene Kitchen v3', 0)
                ");
                foreach (array_unique($participatingNodes) as $nid) {
                    $nidInt  = (int)$nid;
                    $nodeRes = $this->detectProjectReservation('kg_nodes', $nidInt);
                    if ($nodeRes) {
                        $edgeId = $this->allocateReservedId('kg_node_items', (string)$nodeRes['project_name']);
                        $kStmtExplicit->execute([$edgeId, $nidInt, $sketchId, $sketchName]);
                    } else {
                        $kStmtAuto->execute([$nidInt, $sketchId, $sketchName]);
                    }
                }
                $linkedFlag = 1;
            }

            $continuityJson = json_encode([
                'sketches' => [[
                    'id'               => $sketchId,
                    'name'             => $sketchName,
                    'description'      => $descriptionRaw,
                    'img2img_frame_id' => $primaryFrameId,
                    'sketch_frames'    => $inheritFrames ? $refFrames : [],
                ]],
            ], JSON_UNESCAPED_UNICODE);

            $hStmt = $this->pdo->prepare("
                INSERT INTO sceki_cook_history
                (sketch_id, sketch_name, description_raw, description_expanded, continuity_payload_json, kg_node_ids_json, used_tags_json, linked_to_kg, batch_key, source_mode, desc_gen_id, name_gen_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $hStmt->execute([
                $sketchId,
                $sketchName,
                $descriptionRaw,
                $descriptionExpanded,
                $continuityJson,
                json_encode(array_values(array_unique($participatingNodes))),
                json_encode($allTags),
                $linkedFlag,
                $batchKey,
                $sourceMode,
                $descGenId,
                $nameGenId ?: null,
            ]);

            $this->pdo->commit();
            return $sketchId;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function expandContinuityTags(string $rawText, array $overrides = []): string
    {
        $ch = curl_init($this->pyapiUrl . '/continuity/process');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'payload'   => $rawText,
                'overrides' => empty($overrides) ? null : $overrides,
            ], JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && $resp) {
            $json = json_decode($resp, true);
            if (!empty($json['ok']) && isset($json['data']) && is_string($json['data'])) {
                return $json['data'];
            }
        }

        $map = $this->loadActiveContinuityMap();
        foreach ($overrides as $k => $v) {
            $map[strtoupper((string)$k)] = (string)$v;
        }
        return preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', function ($m) use ($map) {
            $k = strtoupper($m[1]);
            return $map[$k] ?? $m[0];
        }, $rawText);
    }

    private function loadActiveContinuityMap(): array
    {
        $rows = $this->pdo->query("SELECT tag_name, description FROM continuity_entities WHERE active = 1")->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $map[strtoupper($r['tag_name'])] = $r['description'];
        }
        return $map;
    }

    private function hydrateVocabIngredient(string $type, int $id): string
    {
        switch ($type) {
            case 'sketch_template':
                $s = $this->pdo->prepare("SELECT name, example_prompt, core_idea FROM sketch_templates WHERE id = ?");
                $s->execute([$id]);
                $r = $s->fetch(PDO::FETCH_ASSOC);
                if (!$r) return '';
                $seg = "Template [{$r['name']}]: " . ($r['example_prompt'] ?? '');
                if (!empty($r['core_idea'])) $seg .= " (Core Concept: {$r['core_idea']})";
                return $seg;

            case 'interaction':
                $s = $this->pdo->prepare("SELECT name, example_prompt, description FROM interactions WHERE id = ?");
                $s->execute([$id]);
                $r = $s->fetch(PDO::FETCH_ASSOC);
                if (!$r) return '';
                return "Interaction [{$r['name']}]: " . ($r['example_prompt'] ?? '') . ' (' . ($r['description'] ?? '') . ')';

            case 'style_profile':
                $s = $this->pdo->prepare("SELECT name, convert_result FROM style_profiles WHERE id = ?");
                $s->execute([$id]);
                $r = $s->fetch(PDO::FETCH_ASSOC);
                if (!$r) return '';
                $raw  = $r['convert_result'] ?? '';
                $json = @json_decode($raw, true);
                $text = ($json && !empty($json['textualStylePrompt'])) ? $json['textualStylePrompt'] : $raw;
                return "Visual Style [{$r['name']}]: {$text}";

            case 'camera_angles':
            case 'camera_perspectives':
                $s = $this->pdo->prepare("SELECT name, description FROM `$type` WHERE id = ?");
                $s->execute([$id]);
                $r = $s->fetch(PDO::FETCH_ASSOC);
                if (!$r) return '';
                $kind = $type === 'camera_angles' ? 'Camera Angle' : 'Camera Perspective';
                return "{$kind}: {$r['name']}" . (!empty($r['description']) ? ' — ' . trim(strip_tags($r['description'])) : '');

            default:
                if (!preg_match('/^anivoc_[a-z0-9_]+$/', $type)) return '';
                $s = $this->pdo->prepare("SELECT name, description FROM `$type` WHERE id = ?");
                $s->execute([$id]);
                $r = $s->fetch(PDO::FETCH_ASSOC);
                if (!$r) return '';
                $cat = ucwords(str_replace(['anivoc_', '_'], ['', ' '], $type));
                $desc = trim(strip_tags((string)($r['description'] ?? '')));
                return "{$cat}: {$r['name']}" . ($desc ? " — {$desc}" : '');
        }
    }

    private function parseAiDescription(string $raw): string
    {
        $text    = trim($raw);
        $decoded = @json_decode($text, true);
        if (!$decoded) {
            $cleaned = preg_replace('/^```(?:json)?\s*\n?(.*?)\n?```$/s', '$1', $text);
            $decoded = @json_decode(trim((string)$cleaned), true);
        }
        if (!$decoded && preg_match('/(\{.*\})/s', $text, $m)) {
            $decoded = @json_decode($m[1], true);
        }
        if (is_array($decoded)) {
            foreach (['description', 'scene_prompt', 'prompt', 'text', 'content', 'result'] as $k) {
                if (!empty($decoded[$k]) && is_string($decoded[$k])) return trim($decoded[$k]);
            }
            $first = reset($decoded);
            if (is_string($first) && strlen($first) > 25) return trim($first);
        }
        $fallback = preg_replace('/^\{.*\}$/s', '', $text);
        return trim((string)$fallback) ?: $text;
    }

    public function exportSketchContinuityJson(int $sketchId, string $projectPrefix = ''): array
    {
        $stmt = $this->pdo->prepare("SELECT id, name, description, description_raw, img2img, img2img_frame_id FROM sketches WHERE id = ? LIMIT 1");
        $stmt->execute([$sketchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException("Sketch #$sketchId not found.");

        $rawDesc = !empty($row['description_raw']) ? $row['description_raw'] : ($row['description'] ?? '');
        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $rawDesc, $m);
        $tags = array_values(array_unique(array_map('strtoupper', $m[1] ?? [])));

        // Infer project prefix from tags if not explicitly provided
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        if ($prefix === '' || $prefix === 'KG') {
            foreach ($tags as $t) {
                if (!str_starts_with($t, 'ANV_') && !str_starts_with($t, 'MVC_') && preg_match('/^([A-Z]*[0-9]+[A-Z0-9]*)_/', $t, $pm)) {
                    $prefix = $pm[1];
                    break;
                }
            }
        }
        $projectOverrides = ($prefix !== '' && $prefix !== 'KG') ? $this->loadProjectVocabOverrides($prefix) : [];

        $usedEntities   = [];
        $sketchOverrides = [];
        $hasReplace      = false;

        if (!empty($tags)) {
            $ph = implode(',', array_fill(0, count($tags), '?'));
            $eStmt = $this->pdo->prepare("
                SELECT ce.id, ce.tag_name, ce.canonical_name, ce.entity_type, ce.description,
                       COALESCE(ce.img2img_frame_id, m.frame_id) AS resolved_frame_id,
                       m.kg_node_id
                FROM continuity_entities ce
                LEFT JOIN sceki_kg_tag_map m ON m.continuity_entity_id = ce.id
                WHERE ce.tag_name IN ($ph)
            ");
            $eStmt->execute($tags);
            foreach ($eStmt->fetchAll(PDO::FETCH_ASSOC) as $e) {
                $tUpper = strtoupper($e['tag_name']);
                $fid    = !empty($e['resolved_frame_id']) ? (int)$e['resolved_frame_id'] : null;
                if (!$fid && !empty($e['kg_node_id'])) {
                    $fid = $this->resolveBestFrameIdForNode((int)$e['kg_node_id']);
                }
                $entry = [
                    'canonical_name' => $e['canonical_name'],
                    'entity_type'    => $e['entity_type'],
                    'description'    => $e['description'],
                ];
                if ($fid) {
                    $entry['img2img_frame_id'] = $fid;
                }
                $usedEntities[$tUpper] = $entry;

                if (isset($projectOverrides[$tUpper])) {
                    $ov = $projectOverrides[$tUpper];
                    if ($ov['mode'] === 'replace') $hasReplace = true;
                    $sketchOverrides[$tUpper] = $ov;
                }
            }
        }

        $sfStmt = $this->pdo->prepare("SELECT frame_id FROM sketch_frames WHERE sketch_id = ? ORDER BY frame_id ASC");
        $sfStmt->execute([$sketchId]);
        $sketchFrameIds = array_map('intval', $sfStmt->fetchAll(PDO::FETCH_COLUMN));

        $sketchItem = [
            'id'               => (int)$row['id'],
            'name'             => $row['name'],
            'description'      => $rawDesc,
            'img2img'          => (int)$row['img2img'],
            'img2img_frame_id' => $row['img2img_frame_id'] ? (int)$row['img2img_frame_id'] : null,
            'sketch_frames'    => $sketchFrameIds,
        ];

        // Emit CRUZZ-compatible overrides block if project overrides exist for triggered ANV_*/MVC_* tags
        if (!empty($sketchOverrides)) {
            $outOv = [];
            foreach ($sketchOverrides as $tag => $ov) {
                if ($hasReplace) {
                    $base = $usedEntities[$tag]['description'] ?? '';
                    $outOv[$tag] = ($ov['mode'] === 'append' && $base !== '') ? ($base . ', ' . $ov['text']) : $ov['text'];
                } else {
                    $outOv[$tag] = $ov['text'];
                }
            }
            $sketchItem['overrides'] = $outOv;
            if ($hasReplace) {
                $sketchItem['hard_override'] = 1;
            }
        }

        return [
            'export_meta' => [
                'generated_at'    => date('c'),
                'source'          => 'Scene Kitchen v3',
                'territory'       => $prefix ?: 'GLOBAL',
                'used_tags_count' => count($usedEntities),
            ],
            'continuity_tags_new' => $usedEntities,
            'used_entities'       => $usedEntities,
            'sketches'            => [$sketchItem],
        ];
    }

    // ═══════════════════════════════════════════════════════════════════════
    // 5. GAP-CLOSURE TOOLS: PROFILE, VALIDATION, INSPECTION, REPAIR, DISCARD,
    //    AUDIT, VOCAB DISCOVERY, SAVE-FROM-SKETCH & AUTOPILOT BATCH ENGINE
    // ═══════════════════════════════════════════════════════════════════════

    public function getVocabCatalog(): array
    {
        $sources = [
            ['source' => 'sketch_templates',    'group' => 'Directing', 'tag_prefix' => 'MVC_TPL_'],
            ['source' => 'interactions',        'group' => 'Directing', 'tag_prefix' => 'MVC_INT_'],
            ['source' => 'camera_angles',       'group' => 'Directing', 'tag_prefix' => 'MVC_CAM_'],
            ['source' => 'camera_perspectives', 'group' => 'Directing', 'tag_prefix' => 'MVC_PRS_'],
            ['source' => 'style_tags',          'group' => 'Continuity', 'tag_prefix' => '*_STYLE_*'],
            ['source' => 'style_profiles',      'group' => 'Legacy',    'tag_prefix' => 'MVC_STY_'],
        ];

        $anivoc = $this->pdo->query("SELECT name, table_name, description FROM anivoc_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($anivoc as $ac) {
            $tbl = (string)$ac['table_name'];
            $sources[] = [
                'source'        => $tbl,
                'group'         => 'AniVoc',
                'label'         => $ac['name'],
                'description'   => $ac['description'],
                'tag_prefix'    => $this->getVocabTagPrefix($tbl),
            ];
        }

        $syncedCounts = [];
        foreach ($this->pdo->query("SELECT source_table, COUNT(*) AS cnt FROM sceki_ingredients WHERE active = 1 AND continuity_tag IS NOT NULL GROUP BY source_table")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $syncedCounts[$r['source_table']] = (int)$r['cnt'];
        }

        foreach ($sources as &$src) {
            $tbl = $src['source'];
            $cnt = 0;
            try {
                if ($tbl === 'style_tags') {
                    $cnt = (int)$this->pdo->query("SELECT COUNT(*) FROM continuity_entities WHERE active=1 AND (entity_type='style' OR tag_name LIKE '%\\_STYLE\\_%')")->fetchColumn();
                    $src['synced_tags'] = $cnt;
                } else {
                    $cnt = count($this->fetchSourceRowsForVocabTable($tbl));
                    $src['synced_tags'] = $syncedCounts[$tbl] ?? 0;
                }
            } catch (\Throwable $e) {
                $src['synced_tags'] = 0;
            }
            $src['item_count'] = $cnt;
        }
        unset($src);

        return ['sources' => $sources, 'total_sources' => count($sources)];
    }

    public function searchVocab(string $query = '', string $projectPrefix = '', ?string $source = null, int $limit = 30, int $offset = 0): array
    {
        $limit  = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $q      = trim($query);
        $ql     = strtolower($q);
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        $overrides = ($prefix !== '' && $prefix !== 'KG') ? $this->loadProjectVocabOverrides($prefix) : [];

        $matches = [];
        $seenKeys = [];

        // 1. Search synced sceki_ingredients first
        $where = ["active = 1"];
        $params = [];
        if ($source !== null && $source !== '' && $source !== 'style_tags') {
            $where[] = "source_table = ?";
            $params[] = $this->normalizeSourceTable($source);
        }
        if ($q !== '') {
            $where[] = "(label LIKE ? OR continuity_tag LIKE ? OR prompt_directive LIKE ? OR source_table LIKE ?)";
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($source !== 'style_tags') {
            $stmt = $this->pdo->prepare("
                SELECT source_table, source_id, label, prompt_directive, continuity_tag, icon
                FROM sceki_ingredients
                WHERE " . implode(' AND ', $where) . "
                ORDER BY source_table ASC, label ASC
            ");
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $tag = $r['continuity_tag'] ? strtoupper((string)$r['continuity_tag']) : null;
                $ov  = ($tag && isset($overrides[$tag])) ? $overrides[$tag] : null;
                $key = $r['source_table'] . ':' . $r['source_id'];
                $seenKeys[$key] = true;
                $desc = trim((string)$r['prompt_directive']);
                if ($ov) {
                    $desc = $ov['mode'] === 'append' ? ($desc . ', ' . $ov['text']) : $ov['text'];
                }
                $matches[] = [
                    'source_table'   => $r['source_table'],
                    'id'             => (int)$r['source_id'],
                    'label'          => $r['label'],
                    'continuity_tag' => $tag,
                    'has_override'   => (bool)$ov,
                    'override_mode'  => $ov['mode'] ?? null,
                    'description'    => mb_strlen($desc) > 220 ? (mb_substr($desc, 0, 217) . '...') : $desc,
                ];
            }
        }

        // 2. Include Continuity style tags (or unsynced sources if filtering specific source)
        if ($source === null || $source === '' || $source === 'style_tags') {
            $sSql = "SELECT id, tag_name, canonical_name, description FROM continuity_entities WHERE active = 1 AND (entity_type = 'style' OR tag_name LIKE '%\\_STYLE\\_%')";
            $sParams = [];
            if ($prefix !== '' && $prefix !== 'KG') {
                $sSql .= " AND tag_name LIKE ?";
                $sParams[] = $prefix . '\_%';
            }
            if ($q !== '') {
                $sSql .= " AND (tag_name LIKE ? OR canonical_name LIKE ? OR description LIKE ?)";
                $like = '%' . $q . '%';
                array_push($sParams, $like, $like, $like);
            }
            $sSql .= " ORDER BY tag_name ASC";
            $sStmt = $this->pdo->prepare($sSql);
            $sStmt->execute($sParams);
            foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $desc = trim((string)$r['description']);
                $matches[] = [
                    'source_table'   => 'style_tags',
                    'id'             => (int)$r['id'],
                    'label'          => $r['canonical_name'] ?: $r['tag_name'],
                    'continuity_tag' => strtoupper((string)$r['tag_name']),
                    'has_override'   => false,
                    'override_mode'  => null,
                    'description'    => mb_strlen($desc) > 220 ? (mb_substr($desc, 0, 217) . '...') : $desc,
                ];
            }
        }

        // 3. Fallback scan of unsynced rows in source tables when query is provided
        if ($q !== '' && $source !== 'style_tags') {
            $tables = ($source !== null && $source !== '')
                ? [$this->normalizeSourceTable($source)]
                : $this->listSyncableVocabTables(['anivoc', 'camera', 'templates', 'interactions']);
            foreach ($tables as $tbl) {
                foreach ($this->fetchSourceRowsForVocabTable($tbl) as $row) {
                    $key = $tbl . ':' . $row['id'];
                    if (isset($seenKeys[$key])) continue;
                    $dir = $this->extractCleanDirective($tbl, $row);
                    $hay = strtolower(($row['name'] ?? '') . ' ' . $dir . ' ' . $tbl);
                    if (!str_contains($hay, $ql)) continue;
                    $matches[] = [
                        'source_table'   => $tbl,
                        'id'             => (int)$row['id'],
                        'label'          => $row['name'],
                        'continuity_tag' => null,
                        'has_override'   => false,
                        'override_mode'  => null,
                        'description'    => mb_strlen($dir) > 220 ? (mb_substr($dir, 0, 217) . '...') : $dir,
                    ];
                }
            }
        }

        $total = count($matches);
        $slice = array_slice($matches, $offset, $limit);
        return [
            'total'    => $total,
            'offset'   => $offset,
            'limit'    => $limit,
            'has_more' => ($offset + count($slice)) < $total,
            'items'    => $slice,
        ];
    }

    public function getProjectProfile(?string $projectName = null, ?string $prefix = null, ?int $categoryId = null): array
    {
        $allRes = $this->getKgReservationsSummary();
        $grouped = [];
        foreach ($allRes as $r) {
            $pn = (string)$r['project_name'];
            $grouped[$pn][$r['target_table']] = [
                'start_id'   => (int)$r['start_id'],
                'end_id'     => (int)$r['end_id'],
                'current_id' => (int)$r['current_id'],
                'remaining'  => max(0, (int)$r['end_id'] - (int)$r['current_id'] + 1),
            ];
        }

        $pNameClean = trim((string)($projectName ?? ''));
        $pfxClean   = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim((string)($prefix ?? ''))));
        if ($pfxClean === 'KG') $pfxClean = '';

        if ($pNameClean === '' && $pfxClean === '' && (!$categoryId || $categoryId <= 0)) {
            $projects = [];
            foreach ($grouped as $pn => $tables) {
                $catCnt = 0;
                $nodeCnt = 0;
                $pfxMap = [];
                if (!empty($tables['kg_categories'])) {
                    $st = $this->pdo->prepare("SELECT COUNT(*) FROM kg_categories WHERE id BETWEEN ? AND ?");
                    $st->execute([$tables['kg_categories']['start_id'], $tables['kg_categories']['end_id']]);
                    $catCnt = (int)$st->fetchColumn();
                }
                if (!empty($tables['kg_nodes'])) {
                    $st = $this->pdo->prepare("SELECT COUNT(*) FROM kg_nodes WHERE status='active' AND id BETWEEN ? AND ?");
                    $st->execute([$tables['kg_nodes']['start_id'], $tables['kg_nodes']['end_id']]);
                    $nodeCnt = (int)$st->fetchColumn();

                    $pst = $this->pdo->prepare("
                        SELECT DISTINCT SUBSTRING_INDEX(m.tag_name, '_', 1) AS pfx
                        FROM sceki_kg_tag_map m
                        WHERE m.kg_node_id BETWEEN ? AND ? AND m.tag_name LIKE '%\\_%'
                    ");
                    $pst->execute([$tables['kg_nodes']['start_id'], $tables['kg_nodes']['end_id']]);
                    $pfxMap = $pst->fetchAll(PDO::FETCH_COLUMN);
                }
                $projects[] = [
                    'project_name'      => $pn,
                    'inferred_prefixes' => $pfxMap,
                    'categories_count'  => $catCnt,
                    'active_nodes_count'=> $nodeCnt,
                    'reservations'      => $tables,
                ];
            }
            return ['mode' => 'projects_index', 'projects' => $projects];
        }

        // Resolve single project
        $matchedProject = null;
        if ($pNameClean !== '') {
            foreach (array_keys($grouped) as $pn) {
                if (strcasecmp($pn, $pNameClean) === 0 || str_contains(strtolower($pn), strtolower($pNameClean))) {
                    $matchedProject = $pn;
                    break;
                }
            }
        }
        if (!$matchedProject && $categoryId && $categoryId > 0) {
            $cr = $this->detectProjectReservation('kg_categories', $categoryId);
            if ($cr) $matchedProject = (string)$cr['project_name'];
        }
        if (!$matchedProject && $pfxClean !== '') {
            $st = $this->pdo->prepare("SELECT kg_node_id FROM sceki_kg_tag_map WHERE tag_name LIKE ? LIMIT 1");
            $st->execute([$pfxClean . '\_%']);
            $sampleNid = (int)($st->fetchColumn() ?: 0);
            if ($sampleNid > 0) {
                $nr = $this->detectProjectReservation('kg_nodes', $sampleNid);
                if ($nr) $matchedProject = (string)$nr['project_name'];
            }
            if (!$matchedProject) {
                // Fuzzy match project name initials or substring
                foreach (array_keys($grouped) as $pn) {
                    if (str_contains(strtoupper(str_replace(' ', '', $pn)), preg_replace('/[0-9]+$/', '', $pfxClean))) {
                        $matchedProject = $pn;
                        break;
                    }
                }
            }
        }

        $resTables  = $matchedProject ? ($grouped[$matchedProject] ?? []) : [];
        $nodeRange  = $resTables['kg_nodes'] ?? null;
        $catRange   = $resTables['kg_categories'] ?? null;

        $categories = [];
        if ($catRange) {
            $st = $this->pdo->prepare("
                SELECT c.id, c.parent_id, c.name,
                       (SELECT COUNT(*) FROM kg_nodes n WHERE n.category_id = c.id AND n.status = 'active') AS node_count
                FROM kg_categories c
                WHERE c.id BETWEEN ? AND ?
                ORDER BY c.sort_order ASC, c.id ASC
            ");
            $st->execute([$catRange['start_id'], $catRange['end_id']]);
            $categories = $st->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($categoryId && $categoryId > 0) {
            $tree = $this->fetchKgTree($categoryId, '', '', 200);
            $categories = $tree['categories'];
        }

        $tree = $this->fetchKgTree(
            $nodeRange ? null : $categoryId,
            '',
            '',
            500,
            null,
            0,
            $nodeRange ? ['start' => $nodeRange['start_id'], 'end' => $nodeRange['end_id']] : null
        );
        $nodes = $tree['nodes'] ?? [];

        $inferredPrefixes = [];
        foreach ($nodes as $n) {
            if (!empty($n['tag_name']) && str_contains($n['tag_name'], '_')) {
                $pf = explode('_', $n['tag_name'])[0];
                $inferredPrefixes[$pf] = ($inferredPrefixes[$pf] ?? 0) + 1;
            }
        }
        arsort($inferredPrefixes);
        if ($pfxClean === '' && !empty($inferredPrefixes)) {
            $pfxClean = (string)array_key_first($inferredPrefixes);
        }

        $styleTags = [];
        if ($pfxClean !== '') {
            $st = $this->pdo->prepare("
                SELECT tag_name, canonical_name, LEFT(description, 220) AS description_preview
                FROM continuity_entities
                WHERE active = 1 AND tag_name LIKE ? AND (entity_type = 'style' OR tag_name LIKE '%\\_STYLE\\_%')
                ORDER BY tag_name ASC
            ");
            $st->execute([$pfxClean . '\_%']);
            $styleTags = $st->fetchAll(PDO::FETCH_ASSOC);
        }

        $byType = [];
        $castAndLocations = [];
        foreach ($nodes as $n) {
            $nt = $n['node_type'] ?: 'note';
            $byType[$nt] = ($byType[$nt] ?? 0) + 1;
            if (in_array($nt, ['character', 'location', 'style', 'artifact', 'vehicle'], true)) {
                $castAndLocations[] = [
                    'id'            => $n['id'],
                    'name'          => $n['name'],
                    'node_type'     => $nt,
                    'category_name' => $n['category_name'],
                    'tag_name'      => $n['tag_name'],
                    'frame_id'      => $n['frame_id'],
                    'description'   => mb_strlen($n['description']) > 140 ? (mb_substr($n['description'], 0, 137) . '...') : $n['description'],
                ];
            }
        }

        $audit = $this->auditStudio('full', $pfxClean, $matchedProject, $categoryId, 25);

        return [
            'mode'                => 'project_profile',
            'project_name'        => $matchedProject,
            'primary_prefix'      => $pfxClean ?: null,
            'inferred_prefixes'   => array_keys($inferredPrefixes),
            'reservations'        => $resTables,
            'style_tags'          => $styleTags,
            'categories'          => $categories,
            'node_counts_by_type' => $byType,
            'cast_and_locations'  => array_slice($castAndLocations, 0, 80),
            'health'              => $audit['summary'] ?? [],
        ];
    }

    public function validateScene(array $payload): array
    {
        $kgEndurants      = is_array($payload['kg_endurants'] ?? null) ? $payload['kg_endurants'] : [];
        $vocabIngredients = is_array($payload['ingredients']  ?? null) ? $payload['ingredients']  : [];
        $notes            = trim((string)($payload['notes'] ?? ''));
        $autoBindTags     = !isset($payload['auto_bind_tags']) || filter_var($payload['auto_bind_tags'], FILTER_VALIDATE_BOOLEAN);

        $rawStyles = [];
        if (!empty($payload['style_tags']) && is_array($payload['style_tags'])) {
            $rawStyles = $payload['style_tags'];
        } elseif (!empty($payload['style_tag'])) {
            $rawStyles = preg_split('/[\s,]+/', (string)$payload['style_tag'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $styleTags = [];
        foreach ($rawStyles as $st) {
            $cleanSt = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim((string)$st)));
            if ($cleanSt !== '') $styleTags[] = $cleanSt;
        }
        $styleTags = array_values(array_unique($styleTags));

        $explicitPrefix = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', trim((string)($payload['auto_tag_prefix'] ?? ''))));
        $inferredFromStyle = '';
        foreach ($styleTags as $st) {
            if (preg_match('/^([A-Z0-9]{2,6})_/', $st, $pm)) {
                $inferredFromStyle = $pm[1];
                break;
            }
        }
        $activePrefix = ($explicitPrefix !== '' && $explicitPrefix !== 'KG')
            ? $explicitPrefix
            : ($inferredFromStyle !== '' ? $inferredFromStyle : ($explicitPrefix !== '' ? $explicitPrefix : 'KG'));

        $baseEntities          = $this->loadActiveContinuityMap();
        $ceIndex               = $this->loadLightweightContinuityIndex();
        $projectVocabOverrides = $this->loadProjectVocabOverrides($activePrefix);

        $errors           = [];
        $warnings         = [];
        $resolvedEndurants= [];
        $resolvedVocab    = [];
        $resolvedStyles   = [];
        $missingFrames    = [];
        $reservations     = [];

        if (empty($kgEndurants) && empty($vocabIngredients) && $notes === '') {
            $errors[] = 'Scene has no KG endurants, no vocabulary ingredients, and no notes.';
        }

        // 1. Check generator_config if provided
        $descGenId = (int)($payload['desc_gen_id'] ?? 0);
        if ($descGenId > 0) {
            $gStmt = $this->pdo->prepare("SELECT id, title, active FROM generator_config WHERE id = ? LIMIT 1");
            $gStmt->execute([$descGenId]);
            $gRow = $gStmt->fetch(PDO::FETCH_ASSOC);
            if (!$gRow || !$gRow['active']) {
                $errors[] = "Generator #{$descGenId} not found or inactive.";
            }
        }

        // 2. Check KG Endurants
        foreach ($kgEndurants as $end) {
            $nid = (int)($end['id'] ?? 0);
            if ($nid <= 0) continue;

            $nStmt = $this->pdo->prepare("
                SELECT kn.*, m.tag_name AS mapped_tag, m.frame_id AS mapped_frame_id
                FROM kg_nodes kn
                LEFT JOIN sceki_kg_tag_map m ON m.kg_node_id = kn.id
                WHERE kn.id = ? LIMIT 1
            ");
            $nStmt->execute([$nid]);
            $node = $nStmt->fetch(PDO::FETCH_ASSOC);
            if (!$node || ($node['status'] ?? '') !== 'active') {
                $errors[] = "KG node #{$nid} does not exist or is archived.";
                continue;
            }

            $res = $this->detectProjectReservation('kg_nodes', $nid);
            if ($res) $reservations[$res['project_name']] = $res;

            $mappedTag   = strtoupper(trim((string)($node['mapped_tag'] ?? '')));
            $matchedTag  = null;
            $tagStatus   = 'bound';
            $frameId     = !empty($node['mapped_frame_id']) ? (int)$node['mapped_frame_id'] : $this->resolveBestFrameIdForNode($nid);

            if ($mappedTag === '') {
                $match = $this->matchNodeToContinuityIndex($node, $ceIndex);
                if ($match) {
                    $matchedTag = strtoupper($match['tag_name']);
                    $tagStatus  = 'matched_unbound';
                    if (!$frameId && !empty($match['img2img_frame_id'])) {
                        $frameId = (int)$match['img2img_frame_id'];
                    }
                    $warnings[] = "KG node #{$nid} ({$node['name']}) has an unbound matching tag {{$matchedTag}} — cook will auto-bind it.";
                } elseif ($autoBindTags) {
                    $tagStatus = 'will_auto_mint';
                    $warnings[] = "KG node #{$nid} ({$node['name']}) has no tag; auto_bind_tags=true will mint a new tag using thin KG summary (" . mb_strlen(trim((string)($node['description'] ?? ''))) . " chars).";
                } else {
                    $tagStatus = 'untagged';
                    $warnings[] = "KG node #{$nid} ({$node['name']}) has no Continuity tag and auto_bind_tags=false.";
                }
            } else {
                if (!isset($baseEntities[$mappedTag])) {
                    $errors[] = "KG node #{$nid} is mapped to {{$mappedTag}}, which is missing or inactive in continuity_entities.";
                }
                if (!empty($ceIndex['by_tag'][$mappedTag]['img2img_frame_id'])) {
                    $frameId = (int)$ceIndex['by_tag'][$mappedTag]['img2img_frame_id'];
                }
            }

            if (!$frameId && in_array($node['node_type'], ['character', 'location', 'artifact', 'vehicle'], true)) {
                $missingFrames[] = $nid;
            }

            $resolvedEndurants[] = [
                'node_id'        => $nid,
                'name'           => $node['name'],
                'node_type'      => $node['node_type'],
                'tag_name'       => $mappedTag ?: $matchedTag,
                'tag_status'     => $tagStatus,
                'tag_chars'      => mb_strlen((string)($baseEntities[$mappedTag ?: ($matchedTag ?? '')] ?? '')),
                'kg_desc_chars'  => mb_strlen(trim(strip_tags((string)($node['description'] ?? '')))),
                'frame_id'       => $frameId,
                'project'        => $res['project_name'] ?? null,
            ];
        }

        if (!empty($missingFrames)) {
            $warnings[] = 'No pinned/inherited reference frame_id on KG node(s): ' . implode(', ', $missingFrames);
        }

        // 3. Check Style Tags
        $hasBase = false;
        $hasDist = false;
        foreach ($styleTags as $st) {
            if (str_contains($st, 'STYLE_BASE')) $hasBase = true;
            if (str_contains($st, 'DISTORTION')) $hasDist = true;
            $exists = isset($baseEntities[$st]);
            if (!$exists) {
                $errors[] = "Style tag {{$st}} does not exist (or is inactive) in continuity_entities.";
            }
            $resolvedStyles[] = [
                'tag_name' => $st,
                'exists'   => $exists,
                'chars'    => $exists ? mb_strlen($baseEntities[$st]) : 0,
            ];
        }
        if ($hasBase && $hasDist) {
            $warnings[] = 'Both STYLE_BASE and STYLE_DISTORTION are present; DISTORTION should normally replace STYLE_BASE.';
        }

        // 4. Check Vocab Ingredients
        foreach ($vocabIngredients as $ing) {
            $t     = (string)($ing['type'] ?? '');
            $id    = (int)($ing['id'] ?? 0);
            $table = $this->normalizeSourceTable($t);
            $sStmt = $this->pdo->prepare("SELECT continuity_tag, label, prompt_directive FROM sceki_ingredients WHERE source_table = ? AND source_id = ? LIMIT 1");
            $sStmt->execute([$table, $id]);
            $row = $sStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $vTag = $row['continuity_tag'] ? strtoupper((string)$row['continuity_tag']) : null;
                $resolvedVocab[] = [
                    'source_table'   => $table,
                    'id'             => $id,
                    'label'          => $row['label'],
                    'continuity_tag' => $vTag,
                    'has_override'   => $vTag ? isset($projectVocabOverrides[$vTag]) : false,
                ];
            } else {
                $seg = $this->hydrateVocabIngredient($t, $id);
                if ($seg === '') {
                    $errors[] = "Vocabulary item {$t} #{$id} could not be resolved.";
                } else {
                    $resolvedVocab[] = [
                        'source_table'   => $table,
                        'id'             => $id,
                        'label'          => $ing['label'] ?? $t,
                        'continuity_tag' => null,
                        'has_override'   => false,
                    ];
                }
            }
        }

        // 5. Check {TAG} tokens inside chef notes
        $unresolvedInNotes = [];
        if ($notes !== '' && preg_match_all('/\{([A-Za-z0-9_]+)\}/', $notes, $nm)) {
            foreach (array_unique(array_map('strtoupper', $nm[1])) as $tagInNote) {
                if (!isset($baseEntities[$tagInNote])) {
                    $unresolvedInNotes[] = $tagInNote;
                    $errors[] = "Tag {{$tagInNote}} referenced in notes does not exist in continuity_entities.";
                }
            }
        }

        return [
            'ok'                  => true,
            'valid'               => empty($errors),
            'active_prefix'       => $activePrefix,
            'errors'              => $errors,
            'warnings'            => $warnings,
            'resolved_endurants'  => $resolvedEndurants,
            'resolved_vocab'      => $resolvedVocab,
            'resolved_styles'     => $resolvedStyles,
            'unresolved_in_notes' => $unresolvedInNotes,
            'missing_frames'      => $missingFrames,
            'reservations'        => array_values($reservations),
        ];
    }

    public function inspectSketch(int $sketchId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sketches WHERE id = ? LIMIT 1");
        $stmt->execute([$sketchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException("Sketch #{$sketchId} not found.");
        }

        $rawDesc      = (string)($row['description_raw'] ?? '');
        $expandedDesc = (string)($row['description'] ?? '');
        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $expandedDesc, $unresM);
        $leftoverPlaceholders = array_values(array_unique(array_map('strtoupper', $unresM[1] ?? [])));

        $sfStmt = $this->pdo->prepare("
            SELECT sf.frame_id, f.filename, f.name
            FROM sketch_frames sf
            LEFT JOIN frames f ON f.id = sf.frame_id
            WHERE sf.sketch_id = ?
            ORDER BY sf.frame_id ASC
        ");
        $sfStmt->execute([$sketchId]);
        $sketchFrames = $sfStmt->fetchAll(PDO::FETCH_ASSOC);

        $rfStmt = $this->pdo->prepare("
            SELECT DISTINCT f.id AS frame_id, f.filename, f.model, f.map_run_id
            FROM frames f
            LEFT JOIN frames_2_sketches f2s ON f2s.from_id = f.id
            WHERE (f.entity_type = 'sketches' AND f.entity_id = ?) OR f2s.to_id = ?
            ORDER BY f.id DESC
            LIMIT 20
        ");
        $rfStmt->execute([$sketchId, $sketchId]);
        $renderedFrames = $rfStmt->fetchAll(PDO::FETCH_ASSOC);

        $kgLinks = $this->getSketchLinks($sketchId)['links'];

        $ingStmt = $this->pdo->prepare("
            SELECT ingredient_type, source_id, prompt_fragment, sort_order
            FROM sketch_ingredients
            WHERE sketch_id = ?
            ORDER BY sort_order ASC, id ASC
        ");
        $ingStmt->execute([$sketchId]);
        $ingredients = $ingStmt->fetchAll(PDO::FETCH_ASSOC);

        $hStmt = $this->pdo->prepare("
            SELECT id, used_tags_json, kg_node_ids_json, linked_to_kg, desc_gen_id, name_gen_id, created_at
            FROM sceki_cook_history
            WHERE sketch_id = ?
            ORDER BY id DESC LIMIT 1
        ");
        $hStmt->execute([$sketchId]);
        $hist = $hStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        return [
            'sketch_id'              => (int)$row['id'],
            'name'                   => $row['name'],
            'created_at'             => $row['created_at'],
            'updated_at'             => $row['updated_at'],
            'raw_chars'              => mb_strlen($rawDesc),
            'expanded_chars'         => mb_strlen($expandedDesc),
            'description_raw'        => $rawDesc,
            'description_expanded'   => $expandedDesc,
            'leftover_placeholders'  => $leftoverPlaceholders,
            'img2img'                => (int)$row['img2img'],
            'img2img_frame_id'       => $row['img2img_frame_id'] ? (int)$row['img2img_frame_id'] : null,
            'sketch_frames'          => $sketchFrames,
            'rendered_frames_count'  => count($renderedFrames),
            'rendered_frames'        => $renderedFrames,
            'kg_links_count'         => count($kgLinks),
            'kg_links'               => $kgLinks,
            'ingredients'            => $ingredients,
            'history'                => $hist,
        ];
    }

    public function previewExpand(string $rawText, string $projectPrefix = '', array $overrides = []): array
    {
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        $mergedOverrides = [];
        if ($prefix !== '' && $prefix !== 'KG') {
            $baseMap = $this->loadActiveContinuityMap();
            foreach ($this->loadProjectVocabOverrides($prefix) as $tag => $ov) {
                $base = $baseMap[$tag] ?? '';
                $mergedOverrides[$tag] = ($ov['mode'] === 'append' && $base !== '')
                    ? ($base . ', ' . $ov['text'])
                    : $ov['text'];
            }
        }
        foreach ($overrides as $k => $v) {
            $mergedOverrides[strtoupper((string)$k)] = (string)$v;
        }

        $expanded = $this->expandContinuityTags($rawText, $mergedOverrides);

        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $rawText, $mUsed);
        $usedTags = array_values(array_unique(array_map('strtoupper', $mUsed[1] ?? [])));

        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $expanded, $mUnres);
        $unresolvedTags = array_values(array_unique(array_map('strtoupper', $mUnres[1] ?? [])));

        return [
            'raw_chars'            => mb_strlen($rawText),
            'expanded_chars'       => mb_strlen($expanded),
            'used_tags'            => $usedTags,
            'unresolved_tags'      => $unresolvedTags,
            'applied_overrides'    => array_keys($mergedOverrides),
            'description_expanded' => $expanded,
        ];
    }

    public function repairSketch(
        int $sketchId,
        ?string $descriptionRaw = null,
        array $overrides = [],
        string $projectPrefix = '',
        bool $reInheritFrames = true,
        bool $linkMissingKgNodes = false
    ): array {
        $stmt = $this->pdo->prepare("SELECT * FROM sketches WHERE id = ? LIMIT 1");
        $stmt->execute([$sketchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException("Sketch #{$sketchId} not found.");
        }

        $rawText = ($descriptionRaw !== null && trim($descriptionRaw) !== '')
            ? trim($descriptionRaw)
            : trim((string)($row['description_raw'] ?: $row['description'] ?: ''));

        if ($rawText === '') {
            throw new RuntimeException("Sketch #{$sketchId} has no description_raw or description to repair.");
        }

        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($projectPrefix)));
        if ($prefix === '' || $prefix === 'KG') {
            if (preg_match('/\{([A-Z]*[0-9]+[A-Z0-9]*)_/', $rawText, $pm)) {
                $prefix = $pm[1];
            }
        }

        $preview  = $this->previewExpand($rawText, $prefix, $overrides);
        $expanded = $preview['description_expanded'];

        $this->pdo->prepare("UPDATE sketches SET description_raw = ?, description = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$rawText, $expanded, $sketchId]);

        $this->pdo->prepare("
            UPDATE sceki_cook_history
            SET description_raw = ?, description_expanded = ?, used_tags_json = ?
            WHERE sketch_id = ?
        ")->execute([$rawText, $expanded, json_encode($preview['used_tags']), $sketchId]);

        $addedFrames = [];
        if ($reInheritFrames && !empty($preview['used_tags'])) {
            $ph = implode(',', array_fill(0, count($preview['used_tags']), '?'));
            $fStmt = $this->pdo->prepare("
                SELECT DISTINCT COALESCE(ce.img2img_frame_id, m.frame_id) AS fid
                FROM continuity_entities ce
                LEFT JOIN sceki_kg_tag_map m ON m.continuity_entity_id = ce.id
                WHERE ce.tag_name IN ($ph)
                  AND COALESCE(ce.img2img_frame_id, m.frame_id) IS NOT NULL
                  AND COALESCE(ce.img2img_frame_id, m.frame_id) > 0
            ");
            $fStmt->execute($preview['used_tags']);
            $sfIns = $this->pdo->prepare("INSERT IGNORE INTO sketch_frames (sketch_id, frame_id) VALUES (?, ?)");
            foreach ($fStmt->fetchAll(PDO::FETCH_COLUMN) as $fid) {
                $fidInt = (int)$fid;
                if ($fidInt > 0) {
                    $sfIns->execute([$sketchId, $fidInt]);
                    $addedFrames[] = $fidInt;
                }
            }
            if (count($addedFrames) === 1 && empty($row['img2img_frame_id'])) {
                $this->pdo->prepare("UPDATE sketches SET img2img = 1, img2img_frame_id = ? WHERE id = ?")
                    ->execute([$addedFrames[0], $sketchId]);
            }
        }

        $addedKgLinks = [];
        if ($linkMissingKgNodes && !empty($preview['used_tags'])) {
            $ph = implode(',', array_fill(0, count($preview['used_tags']), '?'));
            $mStmt = $this->pdo->prepare("SELECT DISTINCT kg_node_id FROM sceki_kg_tag_map WHERE tag_name IN ($ph)");
            $mStmt->execute($preview['used_tags']);
            $mappedNodeIds = array_map('intval', $mStmt->fetchAll(PDO::FETCH_COLUMN));
            if (!empty($mappedNodeIds)) {
                $linkedRes = $this->linkSketchToNodes($sketchId, $mappedNodeIds, 'appears_in', 'Repaired via Scene Kitchen v3');
                $addedKgLinks = $linkedRes['added_node_ids'];
            }
        }

        return [
            'sketch_id'             => $sketchId,
            'raw_chars'             => $preview['raw_chars'],
            'expanded_chars'        => $preview['expanded_chars'],
            'leftover_placeholders' => $preview['unresolved_tags'],
            're_inherited_frames'   => $addedFrames,
            'added_kg_links'        => $addedKgLinks,
            'description_expanded'  => $expanded,
        ];
    }

    public function discardSketch(int $sketchId, bool $force = false): array
    {
        if ($sketchId <= 0) {
            throw new InvalidArgumentException('Valid sketch_id is required.');
        }

        $stmt = $this->pdo->prepare("SELECT id, name FROM sketches WHERE id = ? LIMIT 1");
        $stmt->execute([$sketchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            // Check if orphaned provenance rows remain from an earlier delete
            $orpChk = $this->pdo->prepare("
                SELECT (SELECT COUNT(*) FROM sceki_cook_history WHERE sketch_id = ?)
                     + (SELECT COUNT(*) FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ?)
                     + (SELECT COUNT(*) FROM sketch_frames WHERE sketch_id = ?)
                     + (SELECT COUNT(*) FROM sketch_ingredients WHERE sketch_id = ?)
            ");
            $orpChk->execute([$sketchId, $sketchId, $sketchId, $sketchId]);
            if ((int)$orpChk->fetchColumn() === 0) {
                throw new RuntimeException("Sketch #{$sketchId} not found.");
            }
            $row = ['id' => $sketchId, 'name' => "(orphaned #{$sketchId})"];
        }

        $rfStmt = $this->pdo->prepare("
            SELECT COUNT(DISTINCT f.id)
            FROM frames f
            LEFT JOIN frames_2_sketches f2s ON f2s.from_id = f.id
            WHERE (f.entity_type = 'sketches' AND f.entity_id = ?) OR f2s.to_id = ?
        ");
        $rfStmt->execute([$sketchId, $sketchId]);
        $renderedFramesCount = (int)$rfStmt->fetchColumn();
        if ($renderedFramesCount > 0 && !$force) {
            throw new RuntimeException(
                "Sketch #{$sketchId} ('{$row['name']}') has {$renderedFramesCount} rendered frame(s) in `frames`. Pass force=true if you really want to discard it."
            );
        }

        $deleted = [
            'sketch_id'          => $sketchId,
            'sketch_name'        => $row['name'],
            'kg_node_items'      => 0,
            'sketch_frames'      => 0,
            'sketch_ingredients' => 0,
            'frames_2_sketches'  => 0,
            'sceki_cook_history' => 0,
            'meta_sketches'      => 0,
            'sketches'           => 0,
        ];

        $this->pdo->beginTransaction();
        try {
            $d1 = $this->pdo->prepare("DELETE FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ?");
            $d1->execute([$sketchId]);
            $deleted['kg_node_items'] = $d1->rowCount();

            $d2 = $this->pdo->prepare("DELETE FROM sketch_frames WHERE sketch_id = ?");
            $d2->execute([$sketchId]);
            $deleted['sketch_frames'] = $d2->rowCount();

            $d3 = $this->pdo->prepare("DELETE FROM sketch_ingredients WHERE sketch_id = ?");
            $d3->execute([$sketchId]);
            $deleted['sketch_ingredients'] = $d3->rowCount();

            $d4 = $this->pdo->prepare("DELETE FROM frames_2_sketches WHERE to_id = ?");
            $d4->execute([$sketchId]);
            $deleted['frames_2_sketches'] = $d4->rowCount();

            $d5 = $this->pdo->prepare("DELETE FROM sceki_cook_history WHERE sketch_id = ?");
            $d5->execute([$sketchId]);
            $deleted['sceki_cook_history'] = $d5->rowCount();

            try {
                $d6 = $this->pdo->prepare("DELETE FROM meta_sketches WHERE sketch_id = ?");
                $d6->execute([$sketchId]);
                $deleted['meta_sketches'] = $d6->rowCount();
            } catch (\Throwable $e) {}

            $d7 = $this->pdo->prepare("DELETE FROM sketches WHERE id = ?");
            $d7->execute([$sketchId]);
            $deleted['sketches'] = $d7->rowCount();

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        return $deleted;
    }

    public function getSketchLinks(int $sketchId): array
    {
        if ($sketchId <= 0) {
            throw new InvalidArgumentException('Valid sketch_id is required.');
        }
        $stmt = $this->pdo->prepare("
            SELECT kni.id AS edge_id, kni.node_id, kn.name AS node_name, kn.node_type,
                   kni.item_type, kni.item_id, kni.item_label, kni.relationship, kni.note,
                   m.tag_name
            FROM kg_node_items kni
            LEFT JOIN kg_nodes kn ON kn.id = kni.node_id
            LEFT JOIN sceki_kg_tag_map m ON m.kg_node_id = kni.node_id
            WHERE kni.item_type = 'sketch' AND kni.item_id = ?
            ORDER BY kni.id ASC
        ");
        $stmt->execute([$sketchId]);
        $links = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'sketch_id' => $sketchId,
            'count'     => count($links),
            'links'     => $links,
        ];
    }

    public function linkSketchToNodes(int $sketchId, array $nodeIds, string $relationship = 'appears_in', string $note = 'Linked via Scene Kitchen v3'): array
    {
        $st = $this->pdo->prepare("SELECT id, name FROM sketches WHERE id = ? LIMIT 1");
        $st->execute([$sketchId]);
        $sketch = $st->fetch(PDO::FETCH_ASSOC);
        if (!$sketch) throw new RuntimeException("Sketch #{$sketchId} not found.");

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $nodeIds), fn($v) => $v > 0)));
        if (empty($cleanIds)) return ['sketch_id' => $sketchId, 'added_node_ids' => [], 'skipped_existing' => []];

        $existingStmt = $this->pdo->prepare("SELECT node_id FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ?");
        $existingStmt->execute([$sketchId]);
        $already = array_flip(array_map('intval', $existingStmt->fetchAll(PDO::FETCH_COLUMN)));

        $added   = [];
        $skipped = [];

        $this->pdo->beginTransaction();
        try {
            $kExplicit = $this->pdo->prepare("INSERT INTO kg_node_items (id, node_id, item_type, item_id, item_label, relationship, note, sort_order) VALUES (?, ?, 'sketch', ?, ?, ?, ?, 0)");
            $kAuto     = $this->pdo->prepare("INSERT INTO kg_node_items (node_id, item_type, item_id, item_label, relationship, note, sort_order) VALUES (?, 'sketch', ?, ?, ?, ?, 0)");

            foreach ($cleanIds as $nid) {
                if (isset($already[$nid])) {
                    $skipped[] = $nid;
                    continue;
                }
                $nodeRes = $this->detectProjectReservation('kg_nodes', $nid);
                if ($nodeRes) {
                    $edgeId = $this->allocateReservedId('kg_node_items', (string)$nodeRes['project_name']);
                    $kExplicit->execute([$edgeId, $nid, $sketchId, $sketch['name'], $relationship, $note]);
                } else {
                    $kAuto->execute([$nid, $sketchId, $sketch['name'], $relationship, $note]);
                }
                $added[] = $nid;
            }

            if (!empty($added)) {
                $this->pdo->prepare("UPDATE sceki_cook_history SET linked_to_kg = 1 WHERE sketch_id = ?")
                    ->execute([$sketchId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        return [
            'sketch_id'        => $sketchId,
            'added_node_ids'   => $added,
            'skipped_existing' => $skipped,
        ];
    }

    public function unlinkSketchFromNodes(int $sketchId, ?array $nodeIds = null): array
    {
        if ($sketchId <= 0) throw new InvalidArgumentException('Valid sketch_id is required.');

        if (!empty($nodeIds)) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $nodeIds), fn($v) => $v > 0)));
            $ph = implode(',', array_fill(0, count($cleanIds), '?'));
            $stmt = $this->pdo->prepare("DELETE FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ? AND node_id IN ($ph)");
            $stmt->execute(array_merge([$sketchId], $cleanIds));
        } else {
            $stmt = $this->pdo->prepare("DELETE FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ?");
            $stmt->execute([$sketchId]);
        }

        $rem = (int)$this->pdo->prepare("SELECT COUNT(*) FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ?")
            ->execute([$sketchId]) ? 0 : 0;
        $chk = $this->pdo->prepare("SELECT COUNT(*) FROM kg_node_items WHERE item_type = 'sketch' AND item_id = ?");
        $chk->execute([$sketchId]);
        $remaining = (int)$chk->fetchColumn();

        if ($remaining === 0) {
            $this->pdo->prepare("UPDATE sceki_cook_history SET linked_to_kg = 0 WHERE sketch_id = ?")
                ->execute([$sketchId]);
        }

        return [
            'sketch_id'       => $sketchId,
            'deleted_links'   => $stmt->rowCount(),
            'remaining_links' => $remaining,
        ];
    }

    private function resolveProjectRangeByPrefix(string $prefix): ?array
    {
        $pfx = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($prefix)));
        if ($pfx === '' || $pfx === 'KG' || !$this->hasReservationsTable()) {
            return null;
        }

        // 1. Check bound nodes in sceki_kg_tag_map
        $st = $this->pdo->prepare("SELECT kg_node_id FROM sceki_kg_tag_map WHERE tag_name LIKE ? ORDER BY id DESC LIMIT 20");
        $st->execute([$pfx . '\_%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $nid) {
            $res = $this->detectProjectReservation('kg_nodes', (int)$nid);
            if ($res) return $res;
        }

        // 2. Check active kg_nodes whose name or keywords carry the prefix
        $st2 = $this->pdo->prepare("
            SELECT id FROM kg_nodes
            WHERE status = 'active' AND (name LIKE ? OR keywords LIKE ?)
            ORDER BY id DESC LIMIT 20
        ");
        $st2->execute([$pfx . '\_%', '%' . $pfx . '\_%']);
        foreach ($st2->fetchAll(PDO::FETCH_COLUMN) as $nid) {
            $res = $this->detectProjectReservation('kg_nodes', (int)$nid);
            if ($res) return $res;
        }

        // 3. Check kg_categories whose name contains prefix
        $st3 = $this->pdo->prepare("SELECT id FROM kg_categories WHERE name LIKE ? LIMIT 10");
        $st3->execute(['%' . $pfx . '%']);
        foreach ($st3->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $cr = $this->detectProjectReservation('kg_categories', (int)$cid);
            if ($cr) {
                return $this->getProjectReservationRange((string)$cr['project_name'], 'kg_nodes');
            }
        }

        return null;
    }

    public function auditStudio(string $mode = 'full', string $prefix = '', ?string $projectName = null, ?int $categoryId = null, int $limit = 40): array
    {
        $mode   = strtolower(trim($mode));
        $limit  = max(1, min(150, $limit));
        $pfx    = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($prefix)));
        if ($pfx === 'KG') $pfx = '';

        $nodeRange = null;
        $resolvedProjectName = ($projectName !== null && trim($projectName) !== '') ? trim($projectName) : null;

        if ($resolvedProjectName !== null) {
            $nodeRange = $this->getProjectReservationRange($resolvedProjectName, 'kg_nodes');
        } elseif ($categoryId !== null && $categoryId > 0) {
            $cr = $this->detectProjectReservation('kg_categories', $categoryId);
            if ($cr) {
                $resolvedProjectName = (string)$cr['project_name'];
                $nodeRange = $this->getProjectReservationRange($resolvedProjectName, 'kg_nodes');
            }
        } elseif ($pfx !== '') {
            $nodeRange = $this->resolveProjectRangeByPrefix($pfx);
            if ($nodeRange) {
                $resolvedProjectName = (string)$nodeRange['project_name'];
            }
        }

        $out = [
            'mode'         => $mode,
            'prefix'       => $pfx ?: null,
            'project_name' => $resolvedProjectName,
            'scope_range'  => $nodeRange ? ['start_id' => (int)$nodeRange['start_id'], 'end_id' => (int)$nodeRange['end_id']] : null,
            'summary'      => [],
        ];

        // Avoid falling back to the global DB when a specific prefix could not be mapped to a reservation or category
        $scopeMissing = ($pfx !== '' && $nodeRange === null && (!$categoryId || $categoryId <= 0));
        if ($scopeMissing) {
            $out['warning'] = "Could not resolve a kg_id_reservations block for prefix '{$pfx}'. Pass project_name or category_id explicitly.";
        }

        $scopedNodes = [];
        if (!$scopeMissing && ($mode === 'full' || $mode === 'bindings' || $mode === 'frame_coverage')) {
            $tree = $this->fetchKgTree(
                $nodeRange ? null : $categoryId,
                '',
                '',
                1000,
                null,
                0,
                $nodeRange ? ['start' => (int)$nodeRange['start_id'], 'end' => (int)$nodeRange['end_id']] : null
            );
            $scopedNodes = $tree['nodes'] ?? [];
        }

        if ($mode === 'full' || $mode === 'bindings') {
            $uSql = "
                SELECT ce.id, ce.tag_name, ce.canonical_name, ce.entity_type, ce.img2img_frame_id,
                       CHAR_LENGTH(ce.description) AS desc_chars
                FROM continuity_entities ce
                LEFT JOIN sceki_kg_tag_map m ON m.continuity_entity_id = ce.id OR m.tag_name = ce.tag_name
                WHERE ce.active = 1
                  AND ce.tag_name NOT LIKE 'ANV\\_%'
                  AND ce.tag_name NOT LIKE 'MVC\\_%'
                  AND m.id IS NULL
            ";
            $uParams = [];
            if ($pfx !== '') {
                $uSql .= " AND ce.tag_name LIKE ?";
                $uParams[] = $pfx . '\_%';
            }
            $uSql .= " ORDER BY ce.tag_name ASC LIMIT $limit";
            $uStmt = $this->pdo->prepare($uSql);
            $uStmt->execute($uParams);
            $unboundTags = $uStmt->fetchAll(PDO::FETCH_ASSOC);

            $boundIdsMap = [];
            if (!empty($scopedNodes)) {
                $sIds = array_map(fn($n) => (int)$n['id'], $scopedNodes);
                $ph   = implode(',', array_fill(0, count($sIds), '?'));
                $bSt  = $this->pdo->prepare("SELECT kg_node_id FROM sceki_kg_tag_map WHERE kg_node_id IN ($ph)");
                $bSt->execute($sIds);
                $boundIdsMap = array_flip(array_map('intval', $bSt->fetchAll(PDO::FETCH_COLUMN)));
            }

            $untaggedNodes = [];
            foreach ($scopedNodes as $n) {
                if (isset($boundIdsMap[(int)$n['id']])) continue;
                $untaggedNodes[] = [
                    'id'            => $n['id'],
                    'name'          => $n['name'],
                    'node_type'     => $n['node_type'],
                    'category_name' => $n['category_name'],
                    'suggested_tag' => $n['tag_name'],
                ];
                if (count($untaggedNodes) >= $limit) break;
            }

            $out['unbound_tags']   = $unboundTags;
            $out['untagged_nodes'] = $untaggedNodes;
            $out['summary']['unbound_tags_count']   = count($unboundTags);
            $out['summary']['untagged_nodes_count'] = count($untaggedNodes);
        }

        if ($mode === 'full' || $mode === 'unlinked_sketches') {
            $unlinkedStmt = $this->pdo->query("
                SELECT h.sketch_id, h.sketch_name, h.kg_node_ids_json, h.used_tags_json, h.linked_to_kg, h.created_at,
                       (SELECT COUNT(*) FROM kg_node_items kni WHERE kni.item_type = 'sketch' AND kni.item_id = h.sketch_id) AS actual_kg_links
                FROM sceki_cook_history h
                INNER JOIN sketches s ON s.id = h.sketch_id
                HAVING actual_kg_links = 0 OR h.linked_to_kg = 0
                ORDER BY h.sketch_id DESC
                LIMIT $limit
            ");
            $unlinkedSketches = $unlinkedStmt->fetchAll(PDO::FETCH_ASSOC);
            $out['unlinked_sketches'] = $unlinkedSketches;
            $out['unlinked_note']     = 'Informational: experimental/autopilot cooks are kept out of kg_node_items unless intentionally promoted via link_sketch.';
            $out['summary']['unlinked_sketches_count'] = count($unlinkedSketches);
        }

        if ($mode === 'full' || $mode === 'frame_coverage') {
            $eligibleTypes = ['character', 'location', 'artifact', 'vehicle'];
            $totalEligible = 0;
            $withFrame     = 0;
            $missingNodes  = [];
            $byType        = [];

            foreach ($scopedNodes as $n) {
                $nt = $n['node_type'] ?? 'note';
                if (!in_array($nt, $eligibleTypes, true)) continue;
                if (!isset($byType[$nt])) $byType[$nt] = ['total' => 0, 'with_frame' => 0, 'missing_frame' => 0];

                $totalEligible++;
                $byType[$nt]['total']++;
                if (!empty($n['frame_id'])) {
                    $withFrame++;
                    $byType[$nt]['with_frame']++;
                } else {
                    $byType[$nt]['missing_frame']++;
                    if (count($missingNodes) < $limit) {
                        $missingNodes[] = [
                            'id'        => $n['id'],
                            'name'      => $n['name'],
                            'node_type' => $nt,
                            'tag_name'  => $n['tag_name'],
                        ];
                    }
                }
            }

            $out['frame_coverage'] = [
                'total_eligible_nodes' => $totalEligible,
                'with_frame'           => $withFrame,
                'missing_frame'        => $totalEligible - $withFrame,
                'coverage_pct'         => $totalEligible > 0 ? round(($withFrame / $totalEligible) * 100, 1) : 100.0,
                'by_type'              => $byType,
                'missing_nodes'        => $missingNodes,
            ];
            $out['summary']['missing_frames_count'] = $totalEligible - $withFrame;
        }

        return $out;
    }

    public function autoBindMatches(
        string $prefix = '',
        ?string $projectName = null,
        ?int $categoryId = null,
        ?array $kgNodeIds = null,
        bool $dryRun = false
    ): array {
        $pfx = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim($prefix)));
        if ($pfx === 'KG') $pfx = '';

        $nodeRange = null;
        if ($projectName !== null && trim($projectName) !== '') {
            $nodeRange = $this->getProjectReservationRange(trim($projectName), 'kg_nodes');
        } elseif ($categoryId !== null && $categoryId > 0) {
            $cr = $this->detectProjectReservation('kg_categories', $categoryId);
            if ($cr) $nodeRange = $this->getProjectReservationRange((string)$cr['project_name'], 'kg_nodes');
        } elseif ($pfx !== '') {
            $nodeRange = $this->resolveProjectRangeByPrefix($pfx);
        }

        if ($pfx !== '' && $nodeRange === null && (!$categoryId || $categoryId <= 0) && empty($kgNodeIds)) {
            throw new RuntimeException("Could not resolve a kg_id_reservations block for prefix '{$pfx}'. Pass project_name or category_id.");
        }

        $tree = $this->fetchKgTree(
            $nodeRange ? null : $categoryId,
            '',
            '',
            1000,
            $kgNodeIds,
            0,
            $nodeRange ? ['start' => (int)$nodeRange['start_id'], 'end' => (int)$nodeRange['end_id']] : null
        );
        $nodes = $tree['nodes'] ?? [];
        if (empty($nodes)) {
            return ['dry_run' => $dryRun, 'bound_count' => 0, 'bound' => [], 'skipped' => []];
        }

        $nIds = array_map(fn($n) => (int)$n['id'], $nodes);
        $ph   = implode(',', array_fill(0, count($nIds), '?'));
        $alreadyNodeStmt = $this->pdo->prepare("SELECT kg_node_id FROM sceki_kg_tag_map WHERE kg_node_id IN ($ph)");
        $alreadyNodeStmt->execute($nIds);
        $alreadyBoundNodes = array_flip(array_map('intval', $alreadyNodeStmt->fetchAll(PDO::FETCH_COLUMN)));

        $alreadyBoundTags = array_flip(array_map(
            'strtoupper',
            $this->pdo->query("SELECT tag_name FROM sceki_kg_tag_map")->fetchAll(PDO::FETCH_COLUMN)
        ));

        $bound   = [];
        $skipped = [];

        foreach ($nodes as $n) {
            $nid = (int)$n['id'];
            if (isset($alreadyBoundNodes[$nid])) continue;
            $candTag = strtoupper(trim((string)($n['tag_name'] ?? '')));
            if ($candTag === '') continue;
            if ($pfx !== '' && !str_starts_with($candTag, $pfx . '_')) {
                $skipped[] = ['kg_node_id' => $nid, 'name' => $n['name'], 'tag_name' => $candTag, 'reason' => "Does not match prefix {$pfx}_"];
                continue;
            }
            if (isset($alreadyBoundTags[$candTag])) {
                $skipped[] = ['kg_node_id' => $nid, 'name' => $n['name'], 'tag_name' => $candTag, 'reason' => 'Tag already bound to another KG node'];
                continue;
            }

            if ($dryRun) {
                $bound[] = ['kg_node_id' => $nid, 'name' => $n['name'], 'tag_name' => $candTag, 'frame_id' => $n['frame_id'], 'dry_run' => true];
            } else {
                $res = $this->bindNodeToTag($nid, $candTag, null, $n['frame_id'] ? (int)$n['frame_id'] : null);
                $bound[] = ['kg_node_id' => $nid, 'name' => $n['name'], 'tag_name' => $res['tag_name'], 'frame_id' => $res['frame_id']];
            }
            $alreadyBoundTags[$candTag] = true;
        }

        return [
            'dry_run'     => $dryRun,
            'bound_count' => count($bound),
            'bound'       => $bound,
            'skipped'     => $skipped,
        ];
    }
    public function saveRecipeFromSketch(int $sketchId, string $name = '', string $notes = '', string $autoTagPrefix = ''): array
    {
        $st = $this->pdo->prepare("SELECT id, name, description_raw FROM sketches WHERE id = ? LIMIT 1");
        $st->execute([$sketchId]);
        $sk = $st->fetch(PDO::FETCH_ASSOC);
        if (!$sk) throw new RuntimeException("Sketch #{$sketchId} not found.");

        $iStmt = $this->pdo->prepare("SELECT ingredient_type, source_id, prompt_fragment, snapshot_data FROM sketch_ingredients WHERE sketch_id = ? ORDER BY sort_order ASC, id ASC");
        $iStmt->execute([$sketchId]);
        $rows = $iStmt->fetchAll(PDO::FETCH_ASSOC);

        $kgEndurants = [];
        $ingredients = [];
        $styleTags   = [];
        $inferredPfx = $autoTagPrefix;

        foreach ($rows as $r) {
            $type = (string)$r['ingredient_type'];
            $snap = !empty($r['snapshot_data']) ? (json_decode($r['snapshot_data'], true) ?: []) : [];
            if (in_array($type, ['generator_config_desc', 'generator_config_name'], true)) {
                continue;
            }
            if ($type === 'kg_node') {
                $nid = (int)($snap['node_id'] ?? $r['source_id'] ?? 0);
                if ($nid <= 0) continue;
                $kgEndurants[] = [
                    'id'            => $nid,
                    'name'          => $snap['name'] ?? trim((string)$r['prompt_fragment'], '{}'),
                    'node_type'     => $snap['node_type'] ?? 'character',
                    'tag_name'      => $snap['tag_name'] ?? null,
                    'frame_id'      => $snap['frame_id'] ?? null,
                    'override'      => '',
                    'hard_override' => false,
                ];
                if ($inferredPfx === '' && !empty($snap['tag_name']) && preg_match('/^([A-Z0-9]+)_/', (string)$snap['tag_name'], $pm)) {
                    $inferredPfx = $pm[1];
                }
            } elseif ($type === 'continuity_style_tag') {
                $t = strtoupper(trim((string)$r['prompt_fragment'], " \t\n\r{}"));
                if ($t !== '') {
                    $styleTags[] = $t;
                    if ($inferredPfx === '' && preg_match('/^([A-Z0-9]+)_/', $t, $pm)) {
                        $inferredPfx = $pm[1];
                    }
                }
            } else {
                $sid = (int)($r['source_id'] ?? 0);
                if ($sid > 0) {
                    $ingredients[] = [
                        'type'           => $type,
                        'id'             => $sid,
                        'label'          => $snap['label'] ?? $r['prompt_fragment'],
                        'continuity_tag' => $snap['continuity_tag'] ?? null,
                    ];
                }
            }
        }

        // Detect panel format if present at top of description_raw
        $panelCount = '';
        if (preg_match('/\b(\d+-panel[^.,;\n]*|Hand-inked comic cover art)\b/i', (string)$sk['description_raw'], $pm)) {
            $panelCount = $pm[1];
        }

        $recipeObj = [
            'kg_endurants'    => $kgEndurants,
            'ingredients'     => $ingredients,
            'style_tags'      => array_values(array_unique($styleTags)),
            'panel_count'     => $panelCount,
            'sketch_name'     => $sk['name'],
            'auto_tag_prefix' => $inferredPfx !== '' ? strtoupper($inferredPfx) : 'KG',
        ];

        $recipeName = trim($name) !== '' ? trim($name) : ('From #' . $sketchId . ': ' . $sk['name']);
        $recipeName = mb_substr($recipeName, 0, 145);

        $ins = $this->pdo->prepare("INSERT INTO sceki_recipes (name, recipe_json, notes) VALUES (?, ?, ?)");
        $ins->execute([$recipeName, json_encode($recipeObj, JSON_UNESCAPED_UNICODE), $notes]);
        $recipeId = (int)$this->pdo->lastInsertId();

        return [
            'recipe_id'   => $recipeId,
            'recipe_name' => $recipeName,
            'sketch_id'   => $sketchId,
            'recipe'      => $recipeObj,
        ];
    }

    public function resolveDefaultSceneGeneratorId(): int
    {
        $id = (int)($this->pdo->query("
            SELECT id FROM generator_config
            WHERE active = 1 AND config_id = 'sceki3_nubloom_continuity_scene_gen'
            LIMIT 1
        ")->fetchColumn() ?: 0);
        if ($id <= 0) {
            $id = (int)($this->pdo->query("SELECT id FROM generator_config WHERE active = 1 ORDER BY list_order ASC, id ASC LIMIT 1")->fetchColumn() ?: 0);
        }
        return $id;
    }

    public function loadLiveGraphFilterIds(): ?array
    {
        try {
            $row = $this->pdo->query("SELECT live_ids FROM kg_filter_state WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['live_ids'] === null || $row['live_ids'] === '') return null;
            $dec = json_decode((string)$row['live_ids'], true);
            return is_array($dec) ? array_values(array_map('intval', $dec)) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Continuity-native Scene Kitchen v3 Autopilot batch runner.
     * Shared by public/sceki3/cli_autopilot.php and Sceki3Service::runAutopilot().
     */
    public function runAutopilotBatch(array $options = [], ?callable $onProgress = null): array
    {
        $emit = function (string $ev, array $data = []) use ($onProgress): void {
            if ($onProgress) $onProgress($ev, $data);
        };

        $descGenId = (int)($options['desc_gen_id'] ?? 0);
        if ($descGenId <= 0) $descGenId = $this->resolveDefaultSceneGeneratorId();
        if ($descGenId <= 0) throw new RuntimeException('No active generator_config found.');

        $nameGenId       = (int)($options['name_gen_id'] ?? 0);
        $amount          = max(0, (int)($options['amount'] ?? 1)); // 0 = infinite (CLI only)
        $projectName     = trim((string)($options['project_name'] ?? ''));
        $prefix          = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim((string)($options['prefix'] ?? ''))));
        if ($prefix === 'KG') $prefix = '';
        $categoryId      = !empty($options['category_id']) ? (int)$options['category_id'] : null;
        $recipeId        = !empty($options['recipe_id']) ? (int)$options['recipe_id'] : null;
        $respectGf       = !empty($options['respect_graph_filter']);
        $linkToKg        = !empty($options['link_to_kg']);
        $inheritFrames   = !isset($options['inherit_frames']) || (bool)$options['inherit_frames'];
        $autoBindTags    = !isset($options['auto_bind_tags']) || (bool)$options['auto_bind_tags'];
        $maxChars        = max(1, min(6, (int)($options['max_chars'] ?? 2)));
        $maxHops         = max(1, min(3, (int)($options['max_hops'] ?? 1)));
        $maxRefs         = max(1, min(8, (int)($options['max_refs'] ?? 3)));
        $cooldownSeconds = max(0, min(60, (int)($options['cooldown_seconds'] ?? 2)));
        $maxRetries      = max(1, min(5, (int)($options['max_retries'] ?? 3)));
        $panelCountOpt   = trim((string)($options['panel_count'] ?? ''));
        $notesOpt        = trim((string)($options['notes'] ?? ''));

        $defaultProbs = [
            'kg_walk'     => 60,
            'character'   => 50,
            'location'    => 65,
            'template'    => 80,
            'interaction' => 55,
            'anivoc'      => 75,
            'camera'      => 65,
            'style'       => 90,
        ];
        $probs = array_merge($defaultProbs, is_array($options['probs'] ?? null) ? $options['probs'] : []);

        // 1. Optional Recipe Anchor
        $baseRecipe = null;
        $baseNotes  = '';
        if ($recipeId) {
            $rStmt = $this->pdo->prepare("SELECT * FROM sceki_recipes WHERE id = ? LIMIT 1");
            $rStmt->execute([$recipeId]);
            $rRow = $rStmt->fetch(PDO::FETCH_ASSOC);
            if (!$rRow) throw new RuntimeException("Sceki3 recipe #{$recipeId} not found.");
            $baseRecipe = json_decode((string)$rRow['recipe_json'], true) ?: [];
            $baseNotes  = trim((string)($rRow['notes'] ?? ''));
            if ($prefix === '' && !empty($baseRecipe['auto_tag_prefix']) && strtoupper($baseRecipe['auto_tag_prefix']) !== 'KG') {
                $prefix = strtoupper((string)$baseRecipe['auto_tag_prefix']);
            }
        }

        // 2. Resolve Project Scope
        $idRange = null;
        if ($projectName !== '' || $prefix !== '' || $categoryId) {
            $prof = $this->getProjectProfile($projectName !== '' ? $projectName : null, $prefix !== '' ? $prefix : null, $categoryId);
            if (!empty($prof['reservations']['kg_nodes'])) {
                $idRange = [
                    'start' => (int)$prof['reservations']['kg_nodes']['start_id'],
                    'end'   => (int)$prof['reservations']['kg_nodes']['end_id'],
                ];
            }
            if ($prefix === '' && !empty($prof['primary_prefix'])) {
                $prefix = (string)$prof['primary_prefix'];
            }
        }

        // 3. Graph Filter Whitelist
        $gfIds = null;
        if ($respectGf) {
            $gfIds = $this->loadLiveGraphFilterIds();
            if (is_array($gfIds) && empty($gfIds)) {
                $emit('warn', ['message' => 'Graph filter selected 0 nodes — KG node selection skipped.']);
            }
        }

        // 4. Preload candidate KG nodes in scope
        $tree = $this->fetchKgTree($idRange ? null : $categoryId, '', '', 500, $gfIds, 0, $idRange);
        $poolNodes = $tree['nodes'] ?? [];
        $poolById  = [];
        $poolChars = [];
        $poolLocs  = [];
        $poolOther = [];
        foreach ($poolNodes as $pn) {
            $poolById[(int)$pn['id']] = $pn;
            if ($pn['node_type'] === 'character') $poolChars[] = $pn;
            elseif ($pn['node_type'] === 'location') $poolLocs[] = $pn;
            elseif ($pn['node_type'] !== 'style') $poolOther[] = $pn;
        }

        // 5. Resolve available non-distortion style tags
        $explicitStyles = [];
        if (!empty($options['style_tags']) && is_array($options['style_tags'])) {
            foreach ($options['style_tags'] as $st) {
                $cleanSt = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim((string)$st)));
                if ($cleanSt !== '') $explicitStyles[] = $cleanSt;
            }
        } elseif (!empty($baseRecipe['style_tags']) && is_array($baseRecipe['style_tags'])) {
            $explicitStyles = array_values(array_filter(array_map('strtoupper', $baseRecipe['style_tags'])));
        }

        $candidateStyleTags = [];
        if (empty($explicitStyles)) {
            $stSql = "SELECT tag_name FROM continuity_entities WHERE active = 1 AND (entity_type = 'style' OR tag_name LIKE '%\\_STYLE\\_%') AND tag_name NOT LIKE '%DISTORTION%'";
            $stParams = [];
            if ($prefix !== '') {
                $stSql .= " AND tag_name LIKE ?";
                $stParams[] = $prefix . '\_%';
            }
            $stStmt = $this->pdo->prepare($stSql);
            $stStmt->execute($stParams);
            $candidateStyleTags = $stStmt->fetchAll(PDO::FETCH_COLUMN);
        } else {
            // Validate explicit styles upfront before running a batch
            $activeMap = $this->loadActiveContinuityMap();
            foreach ($explicitStyles as $es) {
                if (!isset($activeMap[$es])) {
                    throw new RuntimeException("Style tag {{$es}} does not exist or is inactive in continuity_entities.");
                }
            }
        }

        $panelOptions = [
            '1-panel single splash illustration',
            '4-panel dynamic comic page',
            '5-panel comic page',
            '6-panel comic page',
            '6-panel comic page',
            '6-panel comic page',
            '7-panel comic page',
            '7-panel comic page',
            '7-panel comic page',
            '8-panel comic page',
            '8-panel comic page',
            '8-panel comic page',
            '9-panel dynamic comic grid',
            '10-panel action-crammed comic page',
        ];
        $anivocTables = $this->pdo->query("SELECT table_name FROM anivoc_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);

        $batchKey   = !empty($options['batch_key']) ? trim((string)$options['batch_key']) : ('ap_' . date('Ymd_His') . '_' . bin2hex(random_bytes(2)));
        $sourceMode = !empty($options['source_mode']) ? trim((string)$options['source_mode']) : 'autopilot';

        $emit('start', [
            'batch_key'   => $batchKey,
            'source_mode' => $sourceMode,
            'desc_gen_id' => $descGenId,
            'amount'      => $amount,
            'prefix'      => $prefix ?: 'KG',
            'pool_nodes'  => count($poolNodes),
            'recipe_id'   => $recipeId,
        ]);

        $cooked  = [];
        $errors  = [];
        $counter = 0;

        while ($amount === 0 || $counter < $amount) {
            $counter++;
            $emit('iteration_start', ['index' => $counter, 'amount' => $amount]);

            $pickedEndurants = [];
            $pickedIds       = [];
            $pickedIngs      = [];
            $pickedStyles    = $explicitStyles;
            $pickedEdges     = [];

            // Anchor recipe cast/ingredients if supplied
            if ($baseRecipe) {
                foreach ($baseRecipe['kg_endurants'] ?? [] as $re) {
                    $eid = (int)($re['id'] ?? 0);
                    if ($eid > 0 && !isset($pickedIds[$eid])) {
                        $pickedEndurants[] = $re;
                        $pickedIds[$eid]   = true;
                    }
                }
                foreach ($baseRecipe['ingredients'] ?? [] as $ri) {
                    if (!empty($ri['type']) && !empty($ri['id'])) {
                        $pickedIngs[] = $ri;
                    }
                }
            }

            // KG Node Selection (when not fully locked by recipe)
            if (empty($pickedEndurants) && !empty($poolNodes)) {
                if (rand(1, 100) <= (int)$probs['kg_walk']) {
                    $seedPool = !empty($poolChars) ? $poolChars : $poolNodes;
                    $seed     = $seedPool[array_rand($seedPool)];
                    $sub      = $this->fetchSubgraph((int)$seed['id'], $maxHops);
                    $walkIds  = [];
                    foreach ($sub['nodes'] ?? [] as $sn) {
                        $sid = (int)$sn['id'];
                        if (!isset($poolById[$sid])) continue;
                        if ($poolById[$sid]['node_type'] === 'style') continue;
                        $walkIds[] = $sid;
                        if (count($walkIds) >= $maxRefs) break;
                    }
                    if (empty($walkIds)) $walkIds[] = (int)$seed['id'];
                    foreach ($walkIds as $wid) {
                        $n = $poolById[$wid];
                        $pickedEndurants[] = ['id' => $wid, 'name' => $n['name'], 'node_type' => $n['node_type'], 'tag_name' => $n['tag_name']];
                        $pickedIds[$wid]   = true;
                    }
                } else {
                    if (!empty($poolChars) && rand(1, 100) <= (int)$probs['character']) {
                        $shuffledChars = $poolChars;
                        shuffle($shuffledChars);
                        $take = rand(1, min($maxChars, count($shuffledChars)));
                        foreach (array_slice($shuffledChars, 0, $take) as $cn) {
                            $cid = (int)$cn['id'];
                            if (!isset($pickedIds[$cid])) {
                                $pickedEndurants[] = ['id' => $cid, 'name' => $cn['name'], 'node_type' => $cn['node_type'], 'tag_name' => $cn['tag_name']];
                                $pickedIds[$cid]   = true;
                            }
                        }
                    }
                    if (!empty($poolLocs) && rand(1, 100) <= (int)$probs['location']) {
                        $ln  = $poolLocs[array_rand($poolLocs)];
                        $lid = (int)$ln['id'];
                        if (!isset($pickedIds[$lid])) {
                            $pickedEndurants[] = ['id' => $lid, 'name' => $ln['name'], 'node_type' => $ln['node_type'], 'tag_name' => $ln['tag_name']];
                            $pickedIds[$lid]   = true;
                        }
                    }
                }
            }

            if (count($pickedIds) >= 2) {
                $pickedEdges = $this->fetchPairwiseEdges(array_keys($pickedIds));
            }

            // Directing & AniVoc spices (skip duplicate types if already present)
            $existingTypes = array_flip(array_map(fn($x) => (string)$x['type'], $pickedIngs));

            if (!isset($existingTypes['sketch_template']) && rand(1, 100) <= (int)$probs['template']) {
                $tRow = $this->pdo->query("SELECT id, name FROM sketch_templates WHERE active=1 AND entity_type='sketches' AND is_ingredient=1 ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if ($tRow) $pickedIngs[] = ['type' => 'sketch_template', 'id' => (int)$tRow['id'], 'label' => $tRow['name']];
            }
            if (!isset($existingTypes['interaction']) && rand(1, 100) <= (int)$probs['interaction']) {
                $iRow = $this->pdo->query("SELECT id, name FROM interactions WHERE active=1 AND is_ingredient=1 ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if ($iRow) $pickedIngs[] = ['type' => 'interaction', 'id' => (int)$iRow['id'], 'label' => $iRow['name']];
            }
            if (rand(1, 100) <= (int)$probs['anivoc'] && !empty($anivocTables)) {
                $tbl = $anivocTables[array_rand($anivocTables)];
                if (preg_match('/^anivoc_[a-z0-9_]+$/', (string)$tbl)) {
                    $aRow = $this->pdo->query("SELECT id, name FROM `{$tbl}` WHERE is_ingredient=1 ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                    if ($aRow) $pickedIngs[] = ['type' => $tbl, 'id' => (int)$aRow['id'], 'label' => $aRow['name']];
                }
            }
            if (rand(1, 100) <= (int)$probs['camera']) {
                $camTbl = (rand(0, 1) === 0) ? 'camera_angles' : 'camera_perspectives';
                $whereC = ($camTbl === 'camera_angles') ? 'WHERE is_ingredient=1' : '';
                $cRow = $this->pdo->query("SELECT id, name FROM `{$camTbl}` {$whereC} ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if ($cRow) $pickedIngs[] = ['type' => $camTbl, 'id' => (int)$cRow['id'], 'label' => $cRow['name']];
            }

            if (empty($pickedStyles) && !empty($candidateStyleTags) && rand(1, 100) <= (int)$probs['style']) {
                $pickedStyles = [strtoupper((string)$candidateStyleTags[array_rand($candidateStyleTags)])];
            }

            $panelFmt = $panelCountOpt !== ''
                ? $panelCountOpt
                : (!empty($baseRecipe['panel_count']) ? (string)$baseRecipe['panel_count'] : $panelOptions[array_rand($panelOptions)]);

            $notesCombined = trim(implode("\n", array_filter([$baseNotes, $notesOpt])));

            // Cook with retries
            $res = null;
            $lastErr = null;
            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $res = $this->cookScene([
                        'kg_endurants'    => $pickedEndurants,
                        'ingredients'     => $pickedIngs,
                        'edges'           => $pickedEdges,
                        'style_tags'      => $pickedStyles,
                        'panel_count'     => $panelFmt,
                        'notes'           => $notesCombined,
                        'desc_gen_id'     => $descGenId,
                        'name_gen_id'     => $nameGenId,
                        'auto_tag_prefix' => $prefix !== '' ? $prefix : 'KG',
                        'auto_bind_tags'  => $autoBindTags,
                        'link_to_kg'      => $linkToKg,
                        'inherit_frames'  => $inheritFrames,
                        'batch_key'       => $batchKey,
                        'source_mode'     => $sourceMode,
                    ]);
                    break;
                } catch (\Throwable $e) {
                    $lastErr = $e->getMessage();
                    $emit('retry', ['index' => $counter, 'attempt' => $attempt, 'max' => $maxRetries, 'error' => $lastErr]);
                    if ($attempt < $maxRetries) sleep(2);
                }
            }

            if ($res) {
                $itemSummary = [
                    'sketch_id'           => $res['sketch_id'],
                    'sketch_name'         => $res['sketch_name'],
                    'raw_chars'           => $res['raw_chars'],
                    'expanded_chars'      => $res['expanded_chars'],
                    'used_tags'           => $res['used_tags'],
                    'unresolved_tags'     => $res['unresolved_tags'],
                    'inherited_frame_ids' => $res['inherited_frame_ids'],
                    'linked_kg_node_ids'  => $res['linked_kg_node_ids'],
                    'warnings'            => $res['warnings'],
                ];
                $cooked[] = $itemSummary;
                $emit('cooked', $itemSummary);
            } else {
                $errEntry = ['index' => $counter, 'error' => $lastErr ?: 'Unknown error'];
                $errors[] = $errEntry;
                $emit('error', $errEntry);
            }

            if (($amount === 0 || $counter < $amount) && $cooldownSeconds > 0) {
                $emit('cooldown', ['seconds' => $cooldownSeconds]);
                sleep($cooldownSeconds);
            }
        }

        return [
            'ok'           => empty($errors) || !empty($cooked),
            'batch_key'    => $batchKey,
            'source_mode'  => $sourceMode,
            'cooked_count' => count($cooked),
            'error_count'  => count($errors),
            'prefix'       => $prefix ?: 'KG',
            'cooked'       => $cooked,
            'errors'       => $errors,
        ];
    }

    public function listBatches(int $limit = 20, int $offset = 0): array
    {
        $limit  = max(1, min(100, $limit));
        $offset = max(0, $offset);

        $total = (int)$this->pdo->query("
            SELECT COUNT(DISTINCT h.batch_key)
            FROM sceki_cook_history h
            INNER JOIN sketches s ON s.id = h.sketch_id
            WHERE h.batch_key IS NOT NULL AND h.batch_key != ''
        ")->fetchColumn();

        $stmt = $this->pdo->prepare("
            SELECT h.batch_key,
                   MIN(h.source_mode) AS source_mode,
                   COUNT(*) AS sketch_count,
                   SUM(CASE WHEN EXISTS (SELECT 1 FROM kg_node_items kni WHERE kni.item_type='sketch' AND kni.item_id=h.sketch_id) THEN 1 ELSE 0 END) AS linked_count,
                   MIN(h.created_at) AS started_at,
                   MAX(h.created_at) AS finished_at,
                   GROUP_CONCAT(h.sketch_id ORDER BY h.sketch_id ASC) AS sketch_ids_csv
            FROM sceki_cook_history h
            INNER JOIN sketches s ON s.id = h.sketch_id
            WHERE h.batch_key IS NOT NULL AND h.batch_key != ''
            GROUP BY h.batch_key
            ORDER BY MAX(h.id) DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['sketch_count'] = (int)$r['sketch_count'];
            $r['linked_count'] = (int)$r['linked_count'];
            $r['sketch_ids']   = $r['sketch_ids_csv'] ? array_map('intval', explode(',', $r['sketch_ids_csv'])) : [];
            unset($r['sketch_ids_csv']);
        }
        unset($r);

        return [
            'total'    => $total,
            'offset'   => $offset,
            'limit'    => $limit,
            'has_more' => ($offset + count($rows)) < $total,
            'batches'  => $rows,
        ];
    }

    public function discardBatch(string $batchKey, bool $force = false, bool $keepLinked = true): array
    {
        $bk = trim($batchKey);
        if ($bk === '') throw new InvalidArgumentException("'batch_key' is required.");

        $stmt = $this->pdo->prepare("SELECT DISTINCT sketch_id FROM sceki_cook_history WHERE batch_key = ? ORDER BY sketch_id ASC");
        $stmt->execute([$bk]);
        $sketchIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (empty($sketchIds)) {
            throw new RuntimeException("No sketches found for batch_key '{$bk}'.");
        }

        $discarded = [];
        $spared    = [];
        foreach ($sketchIds as $sid) {
            if ($keepLinked && !$force) {
                $links = $this->getSketchLinks($sid);
                if (($links['count'] ?? 0) > 0) {
                    $spared[] = ['sketch_id' => $sid, 'reason' => 'Promoted/linked to KG'];
                    continue;
                }
            }
            try {
                $this->discardSketch($sid, $force);
                $discarded[] = $sid;
            } catch (\Throwable $e) {
                $spared[] = ['sketch_id' => $sid, 'reason' => $e->getMessage()];
            }
        }

        return [
            'batch_key'       => $bk,
            'discarded_count' => count($discarded),
            'discarded_ids'   => $discarded,
            'spared_count'    => count($spared),
            'spared'          => $spared,
        ];
    }
}
