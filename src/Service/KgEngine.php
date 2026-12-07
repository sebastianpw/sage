<?php
// src/Service/KgEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// KNOWLEDGE GRAPH ENGINE
// Reusable service class encapsulating kg_nodes, kg_node_items, kg_categories,
// kg_filter_state, semantic Chroma queries, graph BFS/shortest-path traversal,
// continuity matrix inspection, mini-graph card serving, and KgNarrative
// bundle/sequence integration.
// Supports explicit ID reservations per project and auto-advances current_id pointers.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\KgNarrative\KgNarrative;

class KgEngine
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;

    public const ALLOWED_NODE_TYPES = [
        'note', 'relationship', 'character', 'location',
        'event', 'concept', 'arc', 'episode',
    ];

    public const ALLOWED_ITEM_TYPES = [
        'kg_node', 'character', 'anima', 'location', 'background',
        'artifact', 'vehicle', 'generative', 'sketch', 'frame',
        'md_doc', 'episode', 'board', 'other',
    ];

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
    }

    // ── Mini-Graph Card Delivery (for Chatty Iframe Modal) ───────────────────

    public function serveMiniGraph(
        ?int $nodeId = null,
        string $graph = 'kg',
        int $hops = 1,
        ?int $docId = null,
        ?string $nodeName = null,
        ?string $label = null
    ): array {
        $gType = strtolower(trim($graph));
        if (!in_array($gType, ['kg', 'ag'], true)) {
            $gType = 'kg';
        }
        $hops = max(1, min(4, $hops));

        $resolvedId = ($nodeId !== null && $nodeId > 0) ? $nodeId : 0;
        $resolvedName = '';
        $resolvedType = 'note';

        if ($gType === 'kg') {
            if ($resolvedId > 0) {
                $st = $this->pdo->prepare("SELECT id, name, node_type FROM kg_nodes WHERE id = ? AND status = 'active' LIMIT 1");
                $st->execute([$resolvedId]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    throw new Exception("Active KG node #{$resolvedId} not found.");
                }
                $resolvedName = (string)$row['name'];
                $resolvedType = (string)($row['node_type'] ?? 'note');
            } elseif ($nodeName !== null && trim($nodeName) !== '') {
                $q = trim($nodeName);
                $st = $this->pdo->prepare("SELECT id, name, node_type FROM kg_nodes WHERE LOWER(name) = LOWER(?) AND status = 'active' LIMIT 2");
                $st->execute([$q]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
                if (empty($rows)) {
                    $st = $this->pdo->prepare("SELECT id, name, node_type FROM kg_nodes WHERE name LIKE ? AND status = 'active' ORDER BY name ASC LIMIT 5");
                    $st->execute(['%' . $q . '%']);
                    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
                }
                if (empty($rows)) {
                    throw new Exception("No active KG node matching '{$q}' found.");
                }
                if (count($rows) > 1 && strcasecmp((string)$rows[0]['name'], $q) !== 0) {
                    $opts = implode(', ', array_map(fn($r) => "#{$r['id']} '{$r['name']}'", $rows));
                    throw new Exception("Multiple KG nodes match '{$q}': {$opts}. Specify node_id.");
                }
                $resolvedId = (int)$rows[0]['id'];
                $resolvedName = (string)$rows[0]['name'];
                $resolvedType = (string)($rows[0]['node_type'] ?? 'note');
            } else {
                throw new Exception("Provide either 'node_id' or 'node_name'.");
            }

            $url = '/mini_graph.php?' . http_build_query([
                'graph' => 'kg',
                'node_id' => $resolvedId,
                'hops' => $hops,
            ]);
        } else {
            if (!$docId || $docId <= 0) {
                throw new Exception("'doc_id' is required when graph='ag'.");
            }
            if ($resolvedId > 0) {
                $st = $this->pdo->prepare("SELECT id, name, node_type FROM ag_nodes WHERE id = ? AND doc_id = ? AND status = 'active' LIMIT 1");
                $st->execute([$resolvedId, $docId]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    throw new Exception("Active AG node #{$resolvedId} in doc #{$docId} not found.");
                }
                $resolvedName = (string)$row['name'];
                $resolvedType = (string)($row['node_type'] ?? 'note');
            } elseif ($nodeName !== null && trim($nodeName) !== '') {
                $q = trim($nodeName);
                $st = $this->pdo->prepare("SELECT id, name, node_type FROM ag_nodes WHERE doc_id = ? AND LOWER(name) = LOWER(?) AND status = 'active' LIMIT 1");
                $st->execute([$docId, $q]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    throw new Exception("No active AG node matching '{$q}' in doc #{$docId}.");
                }
                $resolvedId = (int)$row['id'];
                $resolvedName = (string)$row['name'];
                $resolvedType = (string)($row['node_type'] ?? 'note');
            } else {
                throw new Exception("Provide either 'node_id' or 'node_name'.");
            }

            $url = '/mini_graph.php?' . http_build_query([
                'graph' => 'ag',
                'doc_id' => $docId,
                'node_id' => $resolvedId,
                'hops' => $hops,
            ]);
        }

        $displayLabel = ($label !== null && trim($label) !== '') ? trim($label) : $resolvedName;

        return [
            'ok' => true,
            'message' => "Mini-graph card ready for '{$displayLabel}' ({$gType} #{$resolvedId}, {$hops} hop(s)).",
            'graph_item' => [
                'graph' => $gType,
                'node_id' => $resolvedId,
                'doc_id' => $gType === 'ag' ? $docId : null,
                'hops' => $hops,
                'node_type' => $resolvedType,
                'label' => $displayLabel,
                'url' => $url,
            ],
        ];
    }

    // ── Node Listing & Search (SQL + Semantic Chroma) ────────────────────────

    public function listNodes(
        ?string $query = null,
        bool $semantic = false,
        ?string $nodeType = null,
        ?int $categoryId = null,
        bool $includeSubcategories = true,
        string $status = 'active',
        bool $includeContentExcerpt = false,
        int $page = 1,
        int $perPage = 30
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $q = trim((string)($query ?? ''));

        $allowedCategoryIds = null;
        if ($categoryId !== null && $categoryId > 0) {
            $allowedCategoryIds = $includeSubcategories
                ? $this->getCategoryFamily($categoryId)
                : [$categoryId];
        }

        if ($semantic && $q !== '') {
            $sem = $this->runSemanticQuery($q, min(50, max($perPage, 25)));
            if ($sem['reachable']) {
                $hits = $sem['hits'];
                if (empty($hits)) {
                    return [
                        'ok' => true,
                        'mode' => 'semantic',
                        'query' => $q,
                        'total' => 0,
                        'nodes' => [],
                    ];
                }

                $hitIds = array_keys($hits);
                $ph = implode(',', array_fill(0, count($hitIds), '?'));
                $where = ["n.id IN ({$ph})"];
                $params = $hitIds;

                if ($status !== 'all') {
                    $where[] = "n.status = ?";
                    $params[] = ($status === 'archived') ? 'archived' : 'active';
                }
                if ($nodeType !== null && trim($nodeType) !== '') {
                    $where[] = "n.node_type = ?";
                    $params[] = trim($nodeType);
                }
                if ($categoryId === 0) {
                    $where[] = "n.category_id IS NULL";
                } elseif ($allowedCategoryIds !== null) {
                    $cPh = implode(',', array_fill(0, count($allowedCategoryIds), '?'));
                    $where[] = "n.category_id IN ({$cPh})";
                    $params = array_merge($params, $allowedCategoryIds);
                }

                $stmt = $this->pdo->prepare("
                    SELECT n.id, n.category_id, c.name AS category_name, n.name, n.node_type,
                           n.description, n.keywords, n.status,
                           CHAR_LENGTH(COALESCE(n.content, '')) AS content_chars,
                           n.updated_at
                    FROM kg_nodes n
                    LEFT JOIN kg_categories c ON c.id = n.category_id
                    WHERE " . implode(' AND ', $where)
                );
                $stmt->execute($params);
                $dbRows = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $dbRows[(int)$r['id']] = $r;
                }

                $results = [];
                foreach ($hits as $nid => $meta) {
                    if (!isset($dbRows[$nid])) continue;
                    $r = $dbRows[$nid];
                    $chars = (int)$r['content_chars'];
                    $results[] = [
                        'id' => $nid,
                        'name' => $r['name'],
                        'node_type' => $r['node_type'],
                        'category_id' => $r['category_id'] !== null ? (int)$r['category_id'] : null,
                        'category_name' => $r['category_name'],
                        'keywords' => $r['keywords'],
                        'description' => $r['description'],
                        'status' => $r['status'],
                        'score' => round($meta['score'], 4),
                        'content_chars' => $chars,
                        'content_status' => $this->classifyContentStatus($chars),
                        'excerpt' => $meta['excerpt'],
                        'source' => $meta['source'],
                    ];
                    if (count($results) >= $perPage) break;
                }

                return [
                    'ok' => true,
                    'mode' => 'semantic',
                    'query' => $q,
                    'total' => count($results),
                    'nodes' => $results,
                ];
            }
            $semanticFallbackWarning = 'PyAPI Chroma unavailable; fell back to SQL keyword search.';
        }

        $where = [];
        $params = [];

        if ($status !== 'all') {
            $where[] = "n.status = :status";
            $params[':status'] = ($status === 'archived') ? 'archived' : 'active';
        }
        if ($nodeType !== null && trim($nodeType) !== '') {
            $where[] = "n.node_type = :ntype";
            $params[':ntype'] = trim($nodeType);
        }
        if ($categoryId === 0) {
            $where[] = "n.category_id IS NULL";
        } elseif ($allowedCategoryIds !== null) {
            $inParts = [];
            foreach ($allowedCategoryIds as $i => $cid) {
                $k = ":cat_{$i}";
                $inParts[] = $k;
                $params[$k] = $cid;
            }
            $where[] = "n.category_id IN (" . implode(',', $inParts) . ")";
        }

        if ($q !== '') {
            if (ctype_digit($q)) {
                $where[] = "(n.id = :id_exact OR n.name LIKE :q OR n.keywords LIKE :q OR n.description LIKE :q OR n.content LIKE :q)";
                $params[':id_exact'] = (int)$q;
                $params[':q'] = "%{$q}%";
            } else {
                $where[] = "(n.name LIKE :q OR n.keywords LIKE :q OR n.description LIKE :q OR n.content LIKE :q)";
                $params[':q'] = "%{$q}%";
            }
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM kg_nodes n {$whereSql}");
        $cStmt->execute($params);
        $total = (int)$cStmt->fetchColumn();

        $contentCol = $includeContentExcerpt ? ", LEFT(COALESCE(n.content, ''), 280) AS content_excerpt" : "";
        $sql = "
            SELECT n.id, n.category_id, c.name AS category_name, n.name, n.node_type,
                   n.description, n.keywords, n.status, n.sort_order, n.updated_at,
                   CHAR_LENGTH(COALESCE(n.content, '')) AS content_chars,
                   (n.continuity_data IS NOT NULL AND n.continuity_data != '') AS has_continuity
                   {$contentCol}
            FROM kg_nodes n
            LEFT JOIN kg_categories c ON c.id = n.category_id
            {$whereSql}
            ORDER BY n.sort_order ASC, n.name ASC, n.id ASC
            LIMIT :lim OFFSET :off
        ";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['category_id'] = $r['category_id'] !== null ? (int)$r['category_id'] : null;
            $chars = (int)$r['content_chars'];
            $r['content_chars'] = $chars;
            $r['content_status'] = $this->classifyContentStatus($chars);
            $r['has_continuity'] = (bool)$r['has_continuity'];
        }
        unset($r);

        $out = [
            'ok' => true,
            'mode' => 'sql',
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
            'nodes' => $rows,
        ];
        if (!empty($semanticFallbackWarning)) {
            $out['semantic_fallback'] = true;
            $out['warning'] = $semanticFallbackWarning;
        }
        return $out;
    }

    // ── Single Node Inspection ───────────────────────────────────────────────

    public function getNode(
        int $nodeId,
        bool $includeContent = true,
        bool $includeVisuals = false,
        bool $includeEdgeCandidates = false
    ): array {
        $stmt = $this->pdo->prepare("
            SELECT n.*, c.name AS category_name
            FROM kg_nodes n
            LEFT JOIN kg_categories c ON c.id = n.category_id
            WHERE n.id = ?
        ");
        $stmt->execute([$nodeId]);
        $node = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$node) {
            throw new Exception("KG node #{$nodeId} not found.");
        }

        $continuity = !empty($node['continuity_data']) ? (json_decode($node['continuity_data'], true) ?: null) : null;
        $categoryPath = $node['category_id'] ? $this->getCategoryPath((int)$node['category_id']) : [];

        $outStmt = $this->pdo->prepare("
            SELECT id, node_id, item_type, item_id, item_label, relationship, note, sort_order
            FROM kg_node_items
            WHERE node_id = ?
            ORDER BY sort_order ASC, id ASC
        ");
        $outStmt->execute([$nodeId]);
        $outgoing = $outStmt->fetchAll(PDO::FETCH_ASSOC);

        $inStmt = $this->pdo->prepare("
            SELECT kni.id, kni.node_id AS source_node_id, kn.name AS source_node_name,
                   kn.node_type AS source_node_type, kni.relationship, kni.note, kni.sort_order
            FROM kg_node_items kni
            JOIN kg_nodes kn ON kn.id = kni.node_id
            WHERE kni.item_type = 'kg_node'
              AND kni.item_id = ?
              AND kni.node_id != ?
              AND kn.status = 'active'
            ORDER BY kn.name ASC, kni.id ASC
        ");
        $inStmt->execute([$nodeId, $nodeId]);
        $incoming = $inStmt->fetchAll(PDO::FETCH_ASSOC);

        $chars = mb_strlen((string)($node['content'] ?? ''));

        $nodePayload = [
            'id' => (int)$node['id'],
            'name' => $node['name'],
            'node_type' => $node['node_type'],
            'category_id' => $node['category_id'] !== null ? (int)$node['category_id'] : null,
            'category_name' => $node['category_name'],
            'category_path' => $categoryPath,
            'description' => $node['description'],
            'keywords' => $node['keywords'],
            'status' => $node['status'],
            'sort_order' => (int)$node['sort_order'],
            'content_chars' => $chars,
            'content_status' => $this->classifyContentStatus($chars),
            'continuity_data' => $continuity,
            'created_at' => $node['created_at'],
            'updated_at' => $node['updated_at'],
        ];
        if ($includeContent) {
            $nodePayload['content'] = $node['content'] ?? '';
        }

        $res = [
            'ok' => true,
            'node' => $nodePayload,
            'outgoing_edges' => $outgoing,
            'incoming_edges' => $incoming,
        ];

        if ($includeVisuals) {
            $res['visuals'] = $this->fetchNodeVisuals($nodeId, (string)$node['name']);
        }

        if ($includeEdgeCandidates) {
            $res['edge_candidates'] = $this->fetchEdgeCandidates($node, $outgoing, $incoming);
        }

        return $res;
    }

    // ── Node CRUD (with Explicit ID Support & Reservation Pointer Advance) ────

    public function manageNode(
        string $operation,
        ?int $nodeId = null,
        ?string $name = null,
        ?string $nodeType = null,
        ?int $categoryId = null,
        ?string $content = null,
        ?string $appendContent = null,
        ?string $description = null,
        ?string $keywords = null,
        array|string|null $continuityData = null,
        bool $mergeContinuity = true,
        ?int $sortOrder = null
    ): array {
        $op = strtolower(trim($operation));

        if (is_string($continuityData)) {
            $decoded = json_decode($continuityData, true);
            $continuityData = is_array($decoded) ? $decoded : null;
        }

        if ($op === 'create') {
            $nameClean = trim((string)($name ?? ''));
            if ($nameClean === '') {
                throw new Exception("'name' is required to create a KG node.");
            }
            $nType = ($nodeType !== null && trim($nodeType) !== '') ? trim($nodeType) : 'note';
            $catVal = ($categoryId !== null && $categoryId > 0) ? $categoryId : null;
            if ($catVal !== null) {
                $this->assertCategoryExists($catVal);
            }
            $contJson = ($continuityData !== null) ? json_encode($continuityData, JSON_UNESCAPED_UNICODE) : null;
            $body = (string)($content ?? '');
            if ($appendContent !== null && $appendContent !== '') {
                $body = trim($body) !== '' ? ($body . "\n\n" . $appendContent) : $appendContent;
            }

            $explicitId = ($nodeId !== null && $nodeId > 0) ? $nodeId : null;
            if ($explicitId !== null) {
                $check = $this->pdo->prepare("SELECT id FROM kg_nodes WHERE id = ?");
                $check->execute([$explicitId]);
                if ($check->fetchColumn()) {
                    throw new Exception("A node with ID #{$explicitId} already exists. Cannot create.");
                }
            }

            if ($explicitId !== null) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO kg_nodes
                    (id, category_id, name, node_type, content, continuity_data, description, keywords, status, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)
                ");
                $stmt->execute([
                    $explicitId,
                    $catVal,
                    $nameClean,
                    $nType,
                    $body,
                    $contJson,
                    $description,
                    $keywords,
                    $sortOrder ?? 0,
                ]);
                $newId = $explicitId;
                $this->advanceReservationPointer('kg_nodes', $newId);
            } else {
                $stmt = $this->pdo->prepare("
                    INSERT INTO kg_nodes
                    (category_id, name, node_type, content, continuity_data, description, keywords, status, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?)
                ");
                $stmt->execute([
                    $catVal,
                    $nameClean,
                    $nType,
                    $body,
                    $contJson,
                    $description,
                    $keywords,
                    $sortOrder ?? 0,
                ]);
                $newId = (int)$this->pdo->lastInsertId();
                $this->advanceReservationPointer('kg_nodes', $newId);
            }

            return [
                'ok' => true,
                'operation' => 'create',
                'node_id' => $newId,
                'name' => $nameClean,
                'node_type' => $nType,
                'category_id' => $catVal,
                'message' => "Created KG node #{$newId} '{$nameClean}' ({$nType}).",
            ];
        }

        if (!$nodeId) {
            throw new Exception("'node_id' is required for operation '{$op}'.");
        }

        $exStmt = $this->pdo->prepare("SELECT * FROM kg_nodes WHERE id = ?");
        $exStmt->execute([$nodeId]);
        $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            throw new Exception("KG node #{$nodeId} not found.");
        }

        if ($op === 'move') {
            $catVal = ($categoryId !== null && $categoryId > 0) ? $categoryId : null;
            if ($catVal !== null) {
                $this->assertCategoryExists($catVal);
            }
            $this->pdo->prepare("UPDATE kg_nodes SET category_id = ?, updated_at = NOW() WHERE id = ?")
                ->execute([$catVal, $nodeId]);
            return [
                'ok' => true,
                'operation' => 'move',
                'node_id' => $nodeId,
                'category_id' => $catVal,
                'message' => "Moved KG node #{$nodeId} to " . ($catVal ? "category #{$catVal}" : "root") . ".",
            ];
        }

        if ($op === 'archive') {
            $this->pdo->prepare("UPDATE kg_nodes SET status = 'archived', updated_at = NOW() WHERE id = ?")->execute([$nodeId]);
            return [
                'ok' => true,
                'operation' => 'archive',
                'node_id' => $nodeId,
                'message' => "Archived KG node #{$nodeId} '{$existing['name']}'.",
            ];
        }

        if ($op === 'restore') {
            $this->pdo->prepare("UPDATE kg_nodes SET status = 'active', updated_at = NOW() WHERE id = ?")->execute([$nodeId]);
            return [
                'ok' => true,
                'operation' => 'restore',
                'node_id' => $nodeId,
                'message' => "Restored KG node #{$nodeId} '{$existing['name']}' to active.",
            ];
        }

        if ($op === 'edit') {
            $sets = [];
            $vals = [];

            if ($name !== null) {
                $nClean = trim($name);
                if ($nClean !== '') {
                    $sets[] = "name = ?";
                    $vals[] = $nClean;
                }
            }
            if ($nodeType !== null && trim($nodeType) !== '') {
                $sets[] = "node_type = ?";
                $vals[] = trim($nodeType);
            }
            if ($categoryId !== null) {
                $catVal = ($categoryId > 0) ? $categoryId : null;
                if ($catVal !== null) {
                    $this->assertCategoryExists($catVal);
                }
                $sets[] = "category_id = ?";
                $vals[] = $catVal;
            }
            if ($description !== null) {
                $sets[] = "description = ?";
                $vals[] = $description;
            }
            if ($keywords !== null) {
                $sets[] = "keywords = ?";
                $vals[] = $keywords;
            }
            if ($sortOrder !== null) {
                $sets[] = "sort_order = ?";
                $vals[] = $sortOrder;
            }

            if ($content !== null || ($appendContent !== null && $appendContent !== '')) {
                $baseContent = ($content !== null) ? $content : (string)($existing['content'] ?? '');
                if ($appendContent !== null && $appendContent !== '') {
                    $baseContent = trim($baseContent) !== '' ? ($baseContent . "\n\n" . $appendContent) : $appendContent;
                }
                $sets[] = "content = ?";
                $vals[] = $baseContent;
            }

            if ($continuityData !== null) {
                if ($mergeContinuity && !empty($existing['continuity_data'])) {
                    $curCont = json_decode($existing['continuity_data'], true);
                    if (is_array($curCont)) {
                        $continuityData = array_merge($curCont, $continuityData);
                    }
                }
                $sets[] = "continuity_data = ?";
                $vals[] = json_encode($continuityData, JSON_UNESCAPED_UNICODE);
            }

            if (empty($sets)) {
                return ['ok' => true, 'operation' => 'edit', 'node_id' => $nodeId, 'message' => 'No fields provided to update.'];
            }

            $sets[] = "updated_at = NOW()";
            $vals[] = $nodeId;
            $this->pdo->prepare("UPDATE kg_nodes SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);

            return [
                'ok' => true,
                'operation' => 'edit',
                'node_id' => $nodeId,
                'message' => "Updated KG node #{$nodeId}.",
            ];
        }

        throw new Exception("Unknown node operation '{$operation}'. Permitted: create, edit, move, archive, restore.");
    }

    // ── Edges & Linked Entities (kg_node_items with Explicit ID Support) ─────

    public function manageEdges(
        string $operation,
        ?int $nodeId = null,
        ?int $edgeId = null,
        ?array $edgeIds = null,
        ?string $itemType = null,
        ?int $itemId = null,
        ?string $itemLabel = null,
        ?string $relationship = null,
        ?string $note = null,
        ?array $edges = null
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'list') {
            if (!$nodeId) {
                throw new Exception("'node_id' is required for operation 'list'.");
            }
            $outStmt = $this->pdo->prepare("
                SELECT id, node_id, item_type, item_id, item_label, relationship, note, sort_order
                FROM kg_node_items
                WHERE node_id = ?
                ORDER BY sort_order ASC, id ASC
            ");
            $outStmt->execute([$nodeId]);

            $inStmt = $this->pdo->prepare("
                SELECT kni.id, kni.node_id AS source_node_id, kn.name AS source_node_name,
                       kn.node_type AS source_node_type, kni.relationship, kni.note, kni.sort_order
                FROM kg_node_items kni
                JOIN kg_nodes kn ON kn.id = kni.node_id
                WHERE kni.item_type = 'kg_node' AND kni.item_id = ? AND kni.node_id != ?
                ORDER BY kn.name ASC, kni.id ASC
            ");
            $inStmt->execute([$nodeId, $nodeId]);

            return [
                'ok' => true,
                'node_id' => $nodeId,
                'outgoing' => $outStmt->fetchAll(PDO::FETCH_ASSOC),
                'incoming' => $inStmt->fetchAll(PDO::FETCH_ASSOC),
            ];
        }

        if ($op === 'add') {
            $batch = is_array($edges) && !empty($edges) ? $edges : [[
                'id' => $edgeId,
                'node_id' => $nodeId,
                'item_type' => $itemType ?: 'kg_node',
                'item_id' => $itemId,
                'item_label' => $itemLabel,
                'relationship' => $relationship,
                'note' => $note,
            ]];

            $created = [];
            $this->pdo->beginTransaction();
            try {
                $maxStmt = $this->pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM kg_node_items WHERE node_id = ?");
                $insWithIdStmt = $this->pdo->prepare("
                    INSERT INTO kg_node_items (id, node_id, item_type, item_id, item_label, relationship, note, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insAutoIdStmt = $this->pdo->prepare("
                    INSERT INTO kg_node_items (node_id, item_type, item_id, item_label, relationship, note, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                foreach ($batch as $item) {
                    if (!is_array($item)) continue;
                    $explicitEdgeId = !empty($item['edge_id']) ? (int)$item['edge_id'] : (!empty($item['id']) ? (int)$item['id'] : null);
                    $srcId = (int)($item['node_id'] ?? $nodeId ?? 0);
                    $iType = trim((string)($item['item_type'] ?? 'kg_node'));
                    $iId = isset($item['item_id']) && $item['item_id'] !== '' ? (int)$item['item_id'] : null;
                    $iLabel = trim((string)($item['item_label'] ?? ''));
                    $rel = trim((string)($item['relationship'] ?? ''));
                    $iNote = trim((string)($item['note'] ?? ''));

                    if ($srcId <= 0 || $iType === '') {
                        throw new Exception("Each edge requires 'node_id' and 'item_type'.");
                    }
                    $this->assertNodeExists($srcId);

                    if ($iType === 'kg_node' && $iId !== null) {
                        if ($iId === $srcId) {
                            throw new Exception("Cannot link KG node #{$srcId} to itself.");
                        }
                        $targetRow = $this->assertNodeExists($iId);
                        if ($iLabel === '') {
                            $iLabel = (string)$targetRow['name'];
                        }
                    }

                    $maxStmt->execute([$srcId]);
                    $nextOrder = (int)$maxStmt->fetchColumn();

                    if ($explicitEdgeId !== null && $explicitEdgeId > 0) {
                        $insWithIdStmt->execute([$explicitEdgeId, $srcId, $iType, $iId, $iLabel, $rel, $iNote, $nextOrder]);
                        $finalEdgeId = $explicitEdgeId;
                        $this->advanceReservationPointer('kg_node_items', $finalEdgeId);
                    } else {
                        $insAutoIdStmt->execute([$srcId, $iType, $iId, $iLabel, $rel, $iNote, $nextOrder]);
                        $finalEdgeId = (int)$this->pdo->lastInsertId();
                        $this->advanceReservationPointer('kg_node_items', $finalEdgeId);
                    }

                    $created[] = [
                        'edge_id' => $finalEdgeId,
                        'node_id' => $srcId,
                        'item_type' => $iType,
                        'item_id' => $iId,
                        'item_label' => $iLabel,
                        'relationship' => $rel,
                    ];
                }
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }

            return [
                'ok' => true,
                'operation' => 'add',
                'count' => count($created),
                'created' => $created,
                'message' => "Added " . count($created) . " link(s) to kg_node_items.",
            ];
        }

        if ($op === 'update') {
            if (!$edgeId) {
                throw new Exception("'edge_id' is required for operation 'update'.");
            }
            $exStmt = $this->pdo->prepare("SELECT * FROM kg_node_items WHERE id = ?");
            $exStmt->execute([$edgeId]);
            $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                throw new Exception("Edge #{$edgeId} not found.");
            }

            $newType = ($itemType !== null && trim($itemType) !== '') ? trim($itemType) : $existing['item_type'];
            $newItemId = ($itemId !== null) ? ($itemId > 0 ? $itemId : null) : ($existing['item_id'] !== null ? (int)$existing['item_id'] : null);
            $newLabel = ($itemLabel !== null) ? trim($itemLabel) : $existing['item_label'];
            $newRel = ($relationship !== null) ? trim($relationship) : $existing['relationship'];
            $newNote = ($note !== null) ? trim($note) : $existing['note'];

            if ($newType === 'kg_node' && $newItemId !== null && $newItemId === (int)$existing['node_id']) {
                throw new Exception("Cannot link KG node #{$newItemId} to itself.");
            }

            $this->pdo->prepare("
                UPDATE kg_node_items
                SET item_type = ?, item_id = ?, item_label = ?, relationship = ?, note = ?
                WHERE id = ?
            ")->execute([$newType, $newItemId, $newLabel, $newRel, $newNote, $edgeId]);

            return [
                'ok' => true,
                'operation' => 'update',
                'edge_id' => $edgeId,
                'message' => "Updated edge #{$edgeId}.",
            ];
        }

        if ($op === 'remove') {
            $idsToRemove = [];
            if ($edgeId !== null && $edgeId > 0) $idsToRemove[] = $edgeId;
            if (is_array($edgeIds)) {
                foreach ($edgeIds as $eid) {
                    if (is_numeric($eid) && (int)$eid > 0) $idsToRemove[] = (int)$eid;
                }
            }
            $idsToRemove = array_values(array_unique($idsToRemove));

            if (!empty($idsToRemove)) {
                $ph = implode(',', array_fill(0, count($idsToRemove), '?'));
                $del = $this->pdo->prepare("DELETE FROM kg_node_items WHERE id IN ({$ph})");
                $del->execute($idsToRemove);
                return [
                    'ok' => true,
                    'operation' => 'remove',
                    'deleted_count' => $del->rowCount(),
                    'message' => "Removed " . $del->rowCount() . " link(s).",
                ];
            }

            if ($nodeId && $itemId) {
                $iType = ($itemType !== null && trim($itemType) !== '') ? trim($itemType) : 'kg_node';
                $del = $this->pdo->prepare("DELETE FROM kg_node_items WHERE node_id = ? AND item_type = ? AND item_id = ?");
                $del->execute([$nodeId, $iType, $itemId]);
                return [
                    'ok' => true,
                    'operation' => 'remove',
                    'deleted_count' => $del->rowCount(),
                    'message' => "Removed " . $del->rowCount() . " matching link(s).",
                ];
            }

            throw new Exception("Provide 'edge_id', 'edge_ids', or ('node_id' + 'item_id') to remove links.");
        }

        throw new Exception("Unknown edge operation '{$operation}'. Permitted: list, add, update, remove.");
    }

    // ── Graph Traversal & Relationship Discovery ─────────────────────────────

    public function traverseGraph(
        string $operation = 'neighborhood',
        ?int $nodeId = null,
        ?array $nodeIds = null,
        ?int $targetNodeId = null,
        int $hops = 1,
        string $direction = 'both',
        ?string $relationshipFilter = null,
        ?string $nodeTypeFilter = null,
        bool $includeContent = false,
        bool $includeContinuity = false,
        int $limit = 60
    ): array {
        $op = strtolower(trim($operation));
        $limit = max(1, min(150, $limit));
        $dir = in_array(strtolower($direction), ['both', 'outgoing', 'incoming'], true) ? strtolower($direction) : 'both';
        $relFilter = ($relationshipFilter !== null && trim($relationshipFilter) !== '') ? strtolower(trim($relationshipFilter)) : null;

        if ($op === 'hubs') {
            $whereType = ($nodeTypeFilter !== null && trim($nodeTypeFilter) !== '') ? "AND n.node_type = ?" : "";
            $params = $whereType ? [trim($nodeTypeFilter)] : [];
            $stmt = $this->pdo->prepare("
                SELECT n.id, n.name, n.node_type, n.category_id,
                       (SELECT COUNT(*) FROM kg_node_items o WHERE o.node_id = n.id AND o.item_type = 'kg_node') AS out_degree,
                       (SELECT COUNT(*) FROM kg_node_items i WHERE i.item_type = 'kg_node' AND i.item_id = n.id AND i.node_id != n.id) AS in_degree
                FROM kg_nodes n
                WHERE n.status = 'active' {$whereType}
                ORDER BY (out_degree + in_degree) DESC, n.id ASC
                LIMIT {$limit}
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['id'] = (int)$r['id'];
                $r['out_degree'] = (int)$r['out_degree'];
                $r['in_degree'] = (int)$r['in_degree'];
                $r['total_degree'] = $r['out_degree'] + $r['in_degree'];
            }
            unset($r);
            return ['ok' => true, 'operation' => 'hubs', 'count' => count($rows), 'nodes' => $rows];
        }

        if ($op === 'orphans') {
            $whereType = ($nodeTypeFilter !== null && trim($nodeTypeFilter) !== '') ? "AND n.node_type = ?" : "";
            $params = $whereType ? [trim($nodeTypeFilter)] : [];
            $stmt = $this->pdo->prepare("
                SELECT n.id, n.name, n.node_type, n.category_id, n.description,
                       CHAR_LENGTH(COALESCE(n.content, '')) AS content_chars
                FROM kg_nodes n
                WHERE n.status = 'active' {$whereType}
                  AND NOT EXISTS (SELECT 1 FROM kg_node_items o WHERE o.node_id = n.id AND o.item_type = 'kg_node')
                  AND NOT EXISTS (SELECT 1 FROM kg_node_items i WHERE i.item_type = 'kg_node' AND i.item_id = n.id)
                ORDER BY n.name ASC
                LIMIT {$limit}
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return ['ok' => true, 'operation' => 'orphans', 'count' => count($rows), 'nodes' => $rows];
        }

        if ($op === 'find_path') {
            if (!$nodeId || !$targetNodeId) {
                throw new Exception("Both 'node_id' and 'target_node_id' are required for find_path.");
            }
            $this->assertNodeExists($nodeId);
            $this->assertNodeExists($targetNodeId);
            if ($nodeId === $targetNodeId) {
                return ['ok' => true, 'operation' => 'find_path', 'found' => true, 'length' => 0, 'steps' => []];
            }

            $maxDepth = 6;
            $visited = [$nodeId => true];
            $parent = [];
            $queue = [[$nodeId, 0]];
            $found = false;

            while (!empty($queue)) {
                [$curr, $depth] = array_shift($queue);
                if ($depth >= $maxDepth) continue;

                $neighbors = $this->fetchKgNeighbors($curr, $dir, $relFilter);
                foreach ($neighbors as $nb) {
                    $nid = $nb['neighbor_id'];
                    if (isset($visited[$nid])) continue;
                    $visited[$nid] = true;
                    $parent[$nid] = [
                        'prev_id' => $curr,
                        'relationship' => $nb['relationship'],
                        'edge_direction' => $nb['edge_direction'],
                        'edge_id' => $nb['edge_id'],
                    ];
                    if ($nid === $targetNodeId) {
                        $found = true;
                        break 2;
                    }
                    $queue[] = [$nid, $depth + 1];
                }
            }

            if (!$found) {
                return [
                    'ok' => true,
                    'operation' => 'find_path',
                    'found' => false,
                    'message' => "No path found between #{$nodeId} and #{$targetNodeId} within {$maxDepth} hops.",
                ];
            }

            $pathNodeIds = [$targetNodeId];
            $cur = $targetNodeId;
            while (isset($parent[$cur])) {
                $cur = $parent[$cur]['prev_id'];
                array_unshift($pathNodeIds, $cur);
            }

            $ph = implode(',', array_fill(0, count($pathNodeIds), '?'));
            $nStmt = $this->pdo->prepare("SELECT id, name, node_type FROM kg_nodes WHERE id IN ({$ph})");
            $nStmt->execute($pathNodeIds);
            $nodeMap = [];
            foreach ($nStmt->fetchAll(PDO::FETCH_ASSOC) as $nr) {
                $nodeMap[(int)$nr['id']] = $nr;
            }

            $steps = [];
            for ($i = 1; $i < count($pathNodeIds); $i++) {
                $toId = $pathNodeIds[$i];
                $meta = $parent[$toId];
                $fromId = $meta['prev_id'];
                $steps[] = [
                    'edge_id' => $meta['edge_id'],
                    'from_id' => $fromId,
                    'from_name' => $nodeMap[$fromId]['name'] ?? "#{$fromId}",
                    'from_type' => $nodeMap[$fromId]['node_type'] ?? '',
                    'direction' => $meta['edge_direction'],
                    'relationship' => $meta['relationship'],
                    'to_id' => $toId,
                    'to_name' => $nodeMap[$toId]['name'] ?? "#{$toId}",
                    'to_type' => $nodeMap[$toId]['node_type'] ?? '',
                ];
            }

            return [
                'ok' => true,
                'operation' => 'find_path',
                'found' => true,
                'length' => count($steps),
                'steps' => $steps,
            ];
        }

        // Default: 'neighborhood'
        $seeds = [];
        if ($nodeId !== null && $nodeId > 0) $seeds[] = $nodeId;
        if (is_array($nodeIds)) {
            foreach ($nodeIds as $sid) {
                if (is_numeric($sid) && (int)$sid > 0) $seeds[] = (int)$sid;
            }
        }
        $seeds = array_values(array_unique($seeds));
        if (empty($seeds)) {
            throw new Exception("Provide 'node_id' or 'node_ids' for neighborhood traversal.");
        }

        $hops = max(1, min(3, $hops));
        $visited = [];
        foreach ($seeds as $s) $visited[$s] = 0;
        $frontier = $seeds;

        for ($h = 1; $h <= $hops; $h++) {
            if (empty($frontier) || count($visited) >= $limit) break;
            $nextFrontier = [];
            foreach ($frontier as $curr) {
                $neighbors = $this->fetchKgNeighbors($curr, $dir, $relFilter);
                foreach ($neighbors as $nb) {
                    $nid = $nb['neighbor_id'];
                    if (!isset($visited[$nid])) {
                        $visited[$nid] = $h;
                        $nextFrontier[] = $nid;
                        if (count($visited) >= $limit) break 2;
                    }
                }
            }
            $frontier = $nextFrontier;
        }

        $allIds = array_keys($visited);
        $ph = implode(',', array_fill(0, count($allIds), '?'));
        $extraCols = ($includeContent ? ", n.content" : "") . ($includeContinuity ? ", n.continuity_data" : "");
        $nStmt = $this->pdo->prepare("
            SELECT n.id, n.category_id, n.name, n.node_type, n.description, n.keywords,
                   CHAR_LENGTH(COALESCE(n.content, '')) AS content_chars
                   {$extraCols}
            FROM kg_nodes n
            WHERE n.id IN ({$ph}) AND n.status = 'active'
        ");
        $nStmt->execute($allIds);
        $rawNodes = $nStmt->fetchAll(PDO::FETCH_ASSOC);

        $nodesOut = [];
        $keptIds = [];
        $seedSet = array_flip($seeds);
        foreach ($rawNodes as $rn) {
            $nid = (int)$rn['id'];
            if ($nodeTypeFilter !== null && trim($nodeTypeFilter) !== '' && !isset($seedSet[$nid])) {
                if (strcasecmp((string)$rn['node_type'], trim($nodeTypeFilter)) !== 0) {
                    continue;
                }
            }
            $keptIds[] = $nid;
            $item = [
                'id' => $nid,
                'hop_distance' => $visited[$nid] ?? 0,
                'name' => $rn['name'],
                'node_type' => $rn['node_type'],
                'category_id' => $rn['category_id'] !== null ? (int)$rn['category_id'] : null,
                'description' => $rn['description'],
                'keywords' => $rn['keywords'],
                'content_chars' => (int)$rn['content_chars'],
            ];
            if ($includeContent) {
                $c = (string)($rn['content'] ?? '');
                $item['content'] = mb_strlen($c) > 2500 ? (mb_substr($c, 0, 2500) . "\n...[truncated]") : $c;
            }
            if ($includeContinuity) {
                $item['continuity_data'] = !empty($rn['continuity_data']) ? (json_decode($rn['continuity_data'], true) ?: null) : null;
            }
            $nodesOut[] = $item;
        }

        $edgesOut = [];
        if (!empty($keptIds)) {
            $kPh = implode(',', array_fill(0, count($keptIds), '?'));
            $eStmt = $this->pdo->prepare("
                SELECT id, node_id AS source_id, item_id AS target_id, relationship, note
                FROM kg_node_items
                WHERE item_type = 'kg_node' AND node_id IN ({$kPh}) AND item_id IN ({$kPh})
                ORDER BY sort_order ASC, id ASC
            ");
            $eStmt->execute(array_merge($keptIds, $keptIds));
            $edgesOut = $eStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'ok' => true,
            'operation' => 'neighborhood',
            'seed_node_ids' => $seeds,
            'hops' => $hops,
            'node_count' => count($nodesOut),
            'edge_count' => count($edgesOut),
            'nodes' => $nodesOut,
            'edges' => $edgesOut,
        ];
    }

    // ── Categories Management (with Explicit ID Support) ─────────────────────

    public function manageCategories(
        string $operation = 'list',
        ?int $categoryId = null,
        ?string $name = null,
        ?int $parentId = null,
        ?string $description = null,
        ?int $sortOrder = null,
        bool $includeNodes = false
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'list') {
            $where = '';
            $params = [];
            if ($categoryId !== null && $categoryId > 0) {
                $family = $this->getCategoryFamily($categoryId);
                $ph = implode(',', array_fill(0, count($family), '?'));
                $where = "WHERE c.id IN ({$ph})";
                $params = $family;
            }

            $stmt = $this->pdo->prepare("
                SELECT c.id, c.parent_id, c.name, c.description, c.sort_order,
                       (SELECT COUNT(*) FROM kg_nodes n WHERE n.category_id = c.id AND n.status = 'active') AS active_node_count
                FROM kg_categories c
                {$where}
                ORDER BY c.sort_order ASC, c.name ASC
            ");
            $stmt->execute($params);
            $cats = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($cats as &$c) {
                $c['id'] = (int)$c['id'];
                $c['parent_id'] = $c['parent_id'] !== null ? (int)$c['parent_id'] : null;
                $c['active_node_count'] = (int)$c['active_node_count'];
                if ($includeNodes) {
                    $nStmt = $this->pdo->prepare("
                        SELECT id, name, node_type
                        FROM kg_nodes
                        WHERE category_id = ? AND status = 'active'
                        ORDER BY sort_order ASC, name ASC
                    ");
                    $nStmt->execute([$c['id']]);
                    $c['nodes'] = $nStmt->fetchAll(PDO::FETCH_ASSOC);
                }
            }
            unset($c);

            $uncatCount = (int)$this->pdo->query("SELECT COUNT(*) FROM kg_nodes WHERE category_id IS NULL AND status = 'active'")->fetchColumn();

            return [
                'ok' => true,
                'count' => count($cats),
                'uncategorized_node_count' => $uncatCount,
                'categories' => $cats,
            ];
        }

        if ($op === 'create') {
            $cName = trim((string)($name ?? ''));
            if ($cName === '') {
                throw new Exception("'name' is required to create a category.");
            }
            $pVal = ($parentId !== null && $parentId > 0) ? $parentId : null;
            if ($pVal !== null) {
                $this->assertCategoryExists($pVal);
            }

            $explicitId = ($categoryId !== null && $categoryId > 0) ? $categoryId : null;
            if ($explicitId !== null) {
                $check = $this->pdo->prepare("SELECT id FROM kg_categories WHERE id = ?");
                $check->execute([$explicitId]);
                if ($check->fetchColumn()) {
                    throw new Exception("A category with ID #{$explicitId} already exists. Cannot create.");
                }
                $stmt = $this->pdo->prepare("INSERT INTO kg_categories (id, parent_id, name, description, sort_order) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$explicitId, $pVal, $cName, $description, $sortOrder ?? 0]);
                $newId = $explicitId;
                $this->advanceReservationPointer('kg_categories', $newId);
            } else {
                $this->pdo->prepare("INSERT INTO kg_categories (parent_id, name, description, sort_order) VALUES (?, ?, ?, ?)")
                    ->execute([$pVal, $cName, $description, $sortOrder ?? 0]);
                $newId = (int)$this->pdo->lastInsertId();
                $this->advanceReservationPointer('kg_categories', $newId);
            }

            return [
                'ok' => true,
                'operation' => 'create',
                'category_id' => $newId,
                'name' => $cName,
                'message' => "Created KG category #{$newId} '{$cName}'.",
            ];
        }

        if (!$categoryId) {
            throw new Exception("'category_id' is required for operation '{$op}'.");
        }
        $this->assertCategoryExists($categoryId);

        if ($op === 'edit') {
            $sets = [];
            $vals = [];
            if ($name !== null && trim($name) !== '') {
                $sets[] = "name = ?";
                $vals[] = trim($name);
            }
            if ($parentId !== null) {
                if ($parentId === $categoryId) {
                    throw new Exception("Category cannot be its own parent.");
                }
                $pVal = ($parentId > 0) ? $parentId : null;
                if ($pVal !== null) {
                    $this->assertCategoryExists($pVal);
                }
                $sets[] = "parent_id = ?";
                $vals[] = $pVal;
            }
            if ($description !== null) {
                $sets[] = "description = ?";
                $vals[] = $description;
            }
            if ($sortOrder !== null) {
                $sets[] = "sort_order = ?";
                $vals[] = $sortOrder;
            }
            if (empty($sets)) {
                return ['ok' => true, 'operation' => 'edit', 'category_id' => $categoryId, 'message' => 'No fields provided to update.'];
            }
            $vals[] = $categoryId;
            $this->pdo->prepare("UPDATE kg_categories SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
            return [
                'ok' => true,
                'operation' => 'edit',
                'category_id' => $categoryId,
                'message' => "Updated KG category #{$categoryId}.",
            ];
        }

        if ($op === 'delete') {
            $this->pdo->prepare("UPDATE kg_nodes SET category_id = NULL WHERE category_id = ?")->execute([$categoryId]);
            $this->pdo->prepare("UPDATE kg_categories SET parent_id = NULL WHERE parent_id = ?")->execute([$categoryId]);
            $this->pdo->prepare("DELETE FROM kg_categories WHERE id = ?")->execute([$categoryId]);
            return [
                'ok' => true,
                'operation' => 'delete',
                'category_id' => $categoryId,
                'message' => "Deleted KG category #{$categoryId} (contained nodes/subcategories moved to root).",
            ];
        }

        throw new Exception("Unknown category operation '{$operation}'. Permitted: list, create, edit, delete.");
    }

    // ── Continuity & Timeline Matrix ─────────────────────────────────────────

    public function getContinuityMatrix(
        ?string $tagType = null,
        ?string $nodeType = null,
        ?array $nodeIds = null,
        ?string $pageFilter = null,
        bool $includeMilestones = true
    ): array {
        $where = ["status = 'active'", "continuity_data IS NOT NULL", "continuity_data != ''"];
        $params = [];

        if ($nodeType !== null && trim($nodeType) !== '') {
            $where[] = "node_type = ?";
            $params[] = trim($nodeType);
        }
        if (!empty($nodeIds)) {
            $clean = array_values(array_unique(array_filter(array_map('intval', $nodeIds), fn($v) => $v > 0)));
            if (!empty($clean)) {
                $ph = implode(',', array_fill(0, count($clean), '?'));
                $where[] = "id IN ({$ph})";
                $params = array_merge($params, $clean);
            }
        }

        $stmt = $this->pdo->prepare("
            SELECT id, name, node_type, continuity_data
            FROM kg_nodes
            WHERE " . implode(' AND ', $where) . "
            ORDER BY name ASC
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $entries = [];
        $pageSet = [];

        foreach ($rows as $r) {
            $cd = json_decode((string)$r['continuity_data'], true);
            if (!is_array($cd)) continue;

            $tType = strtoupper(trim((string)($cd['tag_type'] ?? 'EXTRA')));
            if ($tagType !== null && trim($tagType) !== '' && strcasecmp($tType, trim($tagType)) !== 0) {
                continue;
            }

            $milestones = is_array($cd['milestones'] ?? null) ? $cd['milestones'] : [];
            if ($pageFilter !== null && trim($pageFilter) !== '') {
                $pf = trim($pageFilter);
                $matched = array_values(array_filter($milestones, fn($m) => strcasecmp((string)($m['page'] ?? ''), $pf) === 0));
                if (empty($matched)) continue;
                $milestones = $matched;
            }

            foreach ($milestones as $m) {
                if (!empty($m['page'])) $pageSet[$m['page']] = true;
            }

            $entry = [
                'id' => (int)$r['id'],
                'name' => $r['name'],
                'node_type' => $r['node_type'],
                'tag_type' => $tType,
                'faction' => $cd['faction'] ?? '',
                'attitude' => $cd['attitude'] ?? '',
                'location' => $cd['location'] ?? '',
                'knows' => $cd['knows'] ?? '',
                'does_not_know' => $cd['does_not_know'] ?? '',
                'open_hooks' => $cd['open_hooks'] ?? '',
                'last_seen' => $cd['last_seen'] ?? '',
                'pref_window' => $cd['pref_window'] ?? '',
                'max_absence' => $cd['max_absence'] ?? '',
                'milestone_count' => count($milestones),
            ];
            if ($includeMilestones) {
                $entry['milestones'] = $milestones;
            }
            $entries[] = $entry;
        }

        $pages = array_keys($pageSet);
        usort($pages, function ($a, $b) {
            $na = (int)preg_replace('/\D/', '', (string)$a);
            $nb = (int)preg_replace('/\D/', '', (string)$b);
            return ($na !== $nb) ? ($na <=> $nb) : strcmp((string)$a, (string)$b);
        });

        return [
            'ok' => true,
            'count' => count($entries),
            'pages' => $pages,
            'entries' => $entries,
        ];
    }

    // ── KG Narrative Bundle & Filter State ───────────────────────────────────

    public function narrativeBundle(
        string $operation = 'build_bundle',
        ?int $focalNodeId = null,
        string $hopMode = '1hop',
        string $readingMode = 'atlas',
        ?array $manualNodeIds = null,
        bool $includeEdges = true,
        int $maxContentChars = 1200,
        ?string $sequenceName = null,
        ?string $sequenceDescription = null,
        ?array $items = null,
        ?string $filterMode = null,
        ?array $filterNodeIds = null
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'get_filter_state') {
            $row = $this->pdo->query("SELECT live_ids, staging_ids, updated_at FROM kg_filter_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return ['ok' => true, 'live_ids' => null, 'staging_ids' => null, 'updated_at' => null];
            }
            return [
                'ok' => true,
                'live_ids' => $row['live_ids'] ? json_decode($row['live_ids'], true) : null,
                'staging_ids' => $row['staging_ids'] ? json_decode($row['staging_ids'], true) : null,
                'updated_at' => $row['updated_at'],
            ];
        }

        if ($op === 'set_filter_state') {
            $mode = ($filterMode === 'staging') ? 'staging' : 'live';
            $col = ($mode === 'staging') ? 'staging_ids' : 'live_ids';
            $jsonVal = ($filterNodeIds !== null)
                ? json_encode(array_values(array_unique(array_map('intval', $filterNodeIds))))
                : null;

            $stmt = $this->pdo->prepare("
                INSERT INTO kg_filter_state (id, {$col}, updated_at)
                VALUES (1, ?, NOW())
                ON DUPLICATE KEY UPDATE {$col} = VALUES({$col}), updated_at = NOW()
            ");
            $stmt->execute([$jsonVal]);
            return [
                'ok' => true,
                'operation' => 'set_filter_state',
                'mode' => $mode,
                'count' => $filterNodeIds !== null ? count($filterNodeIds) : null,
                'message' => $filterNodeIds === null
                    ? "Cleared {$mode} graph filter (all nodes visible)."
                    : "Updated {$mode} graph filter (" . count($filterNodeIds) . " node IDs).",
            ];
        }

        require_once dirname(__DIR__) . '/KgNarrative/KgNarrative.php';
        $kgn = new KgNarrative($this->pdo);

        if ($op === 'save_sequence') {
            if (empty($items)) {
                throw new Exception("'items' array of {kg_node_id, sketch_id, frame_id, role, reason} is required.");
            }
            $validated = $kgn->validateImport(['items' => $items]);
            if (!$validated['ok']) {
                return [
                    'ok' => false,
                    'errors' => $validated['errors'],
                    'warnings' => $validated['warnings'],
                ];
            }
            $seqName = trim((string)($sequenceName ?? 'KG Narrative Sequence'));
            $seqId = $kgn->saveSequence($seqName, $sequenceDescription, $validated['items']);
            return [
                'ok' => true,
                'operation' => 'save_sequence',
                'sequence_id' => $seqId,
                'name' => $seqName,
                'item_count' => count($validated['items']),
                'warnings' => $validated['warnings'],
                'message' => "Saved KG narrative sequence #{$seqId} '{$seqName}' with " . count($validated['items']) . " item(s).",
            ];
        }

        if ($op === 'build_bundle') {
            $bundle = $kgn->generateExportData([
                'focal_kg_node_id' => $focalNodeId ?? 0,
                'hop_mode' => $hopMode,
                'reading_mode' => $readingMode,
                'manual_node_ids' => $manualNodeIds ?? [],
                'include_edges' => $includeEdges,
                'export_keys' => ['export_meta', 'selection', 'kg', 'sketches', 'frames', 'mappings', 'warnings'],
            ]);

            if (!empty($bundle['kg']['kg_nodes']) && $maxContentChars >= 0) {
                foreach ($bundle['kg']['kg_nodes'] as &$kn) {
                    $c = (string)($kn['content'] ?? '');
                    if ($maxContentChars === 0) {
                        unset($kn['content']);
                    } elseif (mb_strlen($c) > $maxContentChars) {
                        $kn['content'] = mb_substr($c, 0, $maxContentChars) . "\n...[truncated]";
                    }
                }
                unset($kn);
            }

            return ['ok' => true, 'operation' => 'build_bundle', 'bundle' => $bundle];
        }

        throw new Exception("Unknown narrativeBundle operation '{$operation}'. Permitted: build_bundle, save_sequence, get_filter_state, set_filter_state.");
    }

    // ── Live Project Reservation Helper ──────────────────────────────────────

    public function advanceReservationPointer(string $table, int $usedId): void
    {
        if ($usedId <= 0) return;
        try {
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'kg_id_reservations'")->fetchColumn();
            if (!$checkTable) return;

            $stmt = $this->pdo->prepare("
                UPDATE kg_id_reservations
                SET current_id = GREATEST(current_id, ? + 1)
                WHERE target_table = ?
                  AND ? BETWEEN start_id AND end_id
            ");
            $stmt->execute([$usedId, $table, $usedId]);
        } catch (\Throwable $e) {
            // Non-fatal: reservation pointer sync never blocks the primary write
        }
    }

    // ── Private Helpers ──────────────────────────────────────────────────────

    private function assertNodeExists(int $nodeId): array
    {
        $st = $this->pdo->prepare("SELECT id, name, node_type, status FROM kg_nodes WHERE id = ?");
        $st->execute([$nodeId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception("KG node #{$nodeId} does not exist.");
        }
        return $row;
    }

    private function assertCategoryExists(int $catId): void
    {
        $st = $this->pdo->prepare("SELECT id FROM kg_categories WHERE id = ?");
        $st->execute([$catId]);
        if (!$st->fetchColumn()) {
            throw new Exception("KG category #{$catId} does not exist.");
        }
    }

    private function classifyContentStatus(int $chars): string
    {
        return match (true) {
            $chars === 0 => 'empty',
            $chars < 200 => 'stub',
            $chars < 600 => 'partial',
            default => 'filled',
        };
    }

    private function getCategoryFamily(int $topCatId): array
    {
        $rows = $this->pdo->query("SELECT id, parent_id FROM kg_categories")->fetchAll(PDO::FETCH_ASSOC);
        $childrenMap = [];
        foreach ($rows as $c) {
            $childrenMap[(int)($c['parent_id'] ?? 0)][] = (int)$c['id'];
        }
        $family = [$topCatId];
        $queue = [$topCatId];
        while (!empty($queue)) {
            $curr = array_shift($queue);
            foreach ($childrenMap[$curr] ?? [] as $cid) {
                if (!in_array($cid, $family, true)) {
                    $family[] = $cid;
                    $queue[] = $cid;
                }
            }
        }
        return $family;
    }

    private function getCategoryPath(int $catId): array
    {
        $rows = $this->pdo->query("SELECT id, parent_id, name FROM kg_categories")->fetchAll(PDO::FETCH_ASSOC);
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int)$r['id']] = $r;
        }
        $path = [];
        $cur = $catId;
        $guard = 0;
        while ($cur && isset($byId[$cur]) && $guard++ < 15) {
            array_unshift($path, ['id' => (int)$byId[$cur]['id'], 'name' => $byId[$cur]['name']]);
            $cur = $byId[$cur]['parent_id'] ? (int)$byId[$cur]['parent_id'] : 0;
        }
        return $path;
    }

    private function fetchKgNeighbors(int $nodeId, string $dir, ?string $relFilter): array
    {
        $neighbors = [];

        if ($dir === 'both' || $dir === 'outgoing') {
            $stmt = $this->pdo->prepare("
                SELECT kni.id AS edge_id, kni.item_id AS neighbor_id, kni.relationship
                FROM kg_node_items kni
                JOIN kg_nodes kn ON kn.id = kni.item_id
                WHERE kni.node_id = ? AND kni.item_type = 'kg_node' AND kni.item_id IS NOT NULL
                  AND kn.status = 'active'
            ");
            $stmt->execute([$nodeId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rel = (string)($r['relationship'] ?? '');
                if ($relFilter !== null && !str_contains(strtolower($rel), $relFilter)) continue;
                $neighbors[] = [
                    'edge_id' => (int)$r['edge_id'],
                    'neighbor_id' => (int)$r['neighbor_id'],
                    'relationship' => $rel,
                    'edge_direction' => 'outgoing',
                ];
            }
        }

        if ($dir === 'both' || $dir === 'incoming') {
            $stmt = $this->pdo->prepare("
                SELECT kni.id AS edge_id, kni.node_id AS neighbor_id, kni.relationship
                FROM kg_node_items kni
                JOIN kg_nodes kn ON kn.id = kni.node_id
                WHERE kni.item_type = 'kg_node' AND kni.item_id = ?
                  AND kn.status = 'active'
            ");
            $stmt->execute([$nodeId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rel = (string)($r['relationship'] ?? '');
                if ($relFilter !== null && !str_contains(strtolower($rel), $relFilter)) continue;
                $neighbors[] = [
                    'edge_id' => (int)$r['edge_id'],
                    'neighbor_id' => (int)$r['neighbor_id'],
                    'relationship' => $rel,
                    'edge_direction' => 'incoming',
                ];
            }
        }

        return $neighbors;
    }

    private function fetchNodeVisuals(int $nodeId, string $nodeName): array
    {
        $manualStmt = $this->pdo->prepare("
            SELECT s.id AS sketch_id, s.name, s.description
            FROM kg_node_items kni
            JOIN sketches s ON s.id = kni.item_id
            WHERE kni.node_id = ? AND kni.item_type = 'sketch'
            ORDER BY kni.sort_order ASC, kni.id ASC
        ");
        $manualStmt->execute([$nodeId]);
        $manualSketches = $manualStmt->fetchAll(PDO::FETCH_ASSOC);

        $loreStmt = $this->pdo->prepare("
            SELECT slh.sketch_id, s.name, s.description, sa.overall_quality
            FROM sketch_lore_history slh
            JOIN sketches s ON s.id = slh.sketch_id
            LEFT JOIN sketch_analysis sa ON sa.sketch_id = s.id
            WHERE LOWER(slh.entity_name) = LOWER(?)
            ORDER BY slh.id DESC
            LIMIT 3
        ");
        $loreStmt->execute([$nodeName]);
        $loreSketches = $loreStmt->fetchAll(PDO::FETCH_ASSOC);

        $sketchIds = [];
        foreach (array_merge($manualSketches, $loreSketches) as $sk) {
            $sketchIds[] = (int)$sk['sketch_id'];
        }
        $sketchIds = array_values(array_unique($sketchIds));

        $framesBySketch = [];
        if (!empty($sketchIds)) {
            $ph = implode(',', array_fill(0, count($sketchIds), '?'));
            $fStmt = $this->pdo->prepare("
                SELECT f.id, f.filename, f.model, f.map_run_id,
                       COALESCE(f2s.to_id, f.entity_id) AS sketch_id
                FROM frames f
                LEFT JOIN frames_2_sketches f2s ON f2s.from_id = f.id
                WHERE (f.entity_type = 'sketches' AND f.entity_id IN ({$ph}))
                   OR f2s.to_id IN ({$ph})
                ORDER BY f.id DESC
                LIMIT 30
            ");
            $fStmt->execute(array_merge($sketchIds, $sketchIds));
            foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                $framesBySketch[(int)$fr['sketch_id']][] = [
                    'frame_id' => (int)$fr['id'],
                    'filename' => $fr['filename'],
                    'model' => $fr['model'],
                    'map_run_id' => $fr['map_run_id'] !== null ? (int)$fr['map_run_id'] : null,
                ];
            }
        }

        return [
            'manual_sketches' => $manualSketches,
            'lore_sketches' => $loreSketches,
            'frames_by_sketch' => $framesBySketch,
        ];
    }

    private function fetchEdgeCandidates(array $node, array $outgoing, array $incoming): array
    {
        $focalText = trim(
            ($node['name'] ?? '') . "\n\n" .
            ($node['description'] ?? '') . "\n\n" .
            ($node['keywords'] ?? '') . "\n\n" .
            mb_substr((string)($node['content'] ?? ''), 0, 3000)
        );
        if ($focalText === '') return ['reachable' => true, 'candidates' => []];

        $sem = $this->runSemanticQuery($focalText, 14);
        if (!$sem['reachable']) {
            return ['reachable' => false, 'candidates' => [], 'warning' => 'PyAPI Chroma unavailable.'];
        }

        $alreadyLinked = [(int)$node['id'] => true];
        foreach ($outgoing as $o) {
            if (($o['item_type'] ?? '') === 'kg_node' && !empty($o['item_id'])) {
                $alreadyLinked[(int)$o['item_id']] = true;
            }
        }
        foreach ($incoming as $i) {
            if (!empty($i['source_node_id'])) {
                $alreadyLinked[(int)$i['source_node_id']] = true;
            }
        }

        $candIds = array_values(array_diff(array_keys($sem['hits']), array_keys($alreadyLinked)));
        if (empty($candIds)) return ['reachable' => true, 'candidates' => []];

        $ph = implode(',', array_fill(0, count($candIds), '?'));
        $stmt = $this->pdo->prepare("SELECT id, name, node_type, keywords FROM kg_nodes WHERE id IN ({$ph}) AND status = 'active'");
        $stmt->execute($candIds);
        $dbMap = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $dbMap[(int)$r['id']] = $r;
        }

        $candidates = [];
        foreach ($candIds as $cid) {
            if (!isset($dbMap[$cid])) continue;
            $candidates[] = [
                'node_id' => $cid,
                'name' => $dbMap[$cid]['name'],
                'node_type' => $dbMap[$cid]['node_type'],
                'score' => round($sem['hits'][$cid]['score'], 4),
                'excerpt' => $sem['hits'][$cid]['excerpt'],
            ];
        }

        return ['reachable' => true, 'candidates' => $candidates];
    }

    private function runSemanticQuery(string $queryText, int $nResults): array
    {
        $pyapiUrl = $this->getPyApiUrl();
        $collections = [
            ['name' => 'sage_kg_nodes_content', 'weight' => 1.0, 'n' => $nResults],
            ['name' => 'sage_kg_nodes_meta', 'weight' => 0.6, 'n' => (int)ceil($nResults * 0.6)],
        ];

        $scoreMap = [];
        $anySuccess = false;

        foreach ($collections as $coll) {
            $payload = json_encode([
                'text' => $queryText,
                'collection' => $coll['name'],
                'n_results' => $coll['n'],
                'modality' => 'text',
            ]);
            $ch = curl_init($pyapiUrl . '/chroma/query_json');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 12,
            ]);
            $resp = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($resp === false || $httpCode !== 200) continue;
            $data = json_decode($resp, true);
            if (empty($data['result'])) continue;
            $anySuccess = true;

            $result = $data['result'];
            $ids = $result['ids'][0] ?? [];
            $distances = $result['distances'][0] ?? [];
            $metas = $result['metadatas'][0] ?? [];
            $docs = $result['documents'][0] ?? [];

            foreach ($ids as $i => $chromaId) {
                $nid = (int)($metas[$i]['node_id'] ?? 0);
                if (!$nid) continue;
                $distance = (float)($distances[$i] ?? 1.0);
                $similarity = max(0.0, 1.0 - ($distance / 2.0));
                $weighted = $similarity * $coll['weight'];

                $excerpt = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($docs[$i] ?? ''))));
                if (mb_strlen($excerpt) > 180) {
                    $excerpt = mb_substr($excerpt, 0, 179) . '…';
                }

                if (!isset($scoreMap[$nid]) || $weighted > $scoreMap[$nid]['score']) {
                    $scoreMap[$nid] = [
                        'score' => $weighted,
                        'excerpt' => $excerpt,
                        'source' => $coll['name'],
                    ];
                }
            }
        }

        uasort($scoreMap, fn($a, $b) => $b['score'] <=> $a['score']);
        return ['reachable' => $anySuccess, 'hits' => $scoreMap];
    }

    private function getPyApiUrl(): string
    {
        return rtrim((string)($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009'), '/');
    }
}
