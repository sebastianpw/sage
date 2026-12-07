<?php
// src/Service/NarseqEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// NARSEQ — Narrative Sequence Structural Engine
// Reusable service class encapsulating sequence lifecycle (create, edit, copy,
// split, delete), category management, item insertion, map-run bulk import,
// frame pinning, reordering, mass removal, and cross-sequence copy/move.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class NarseqEngine
{
    private PDO $pdo;
    private $spw;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->ensureCategoryTable();
    }

    public function ensureCategoryTable(): void
    {
        try {
            $this->pdo->query("SELECT 1 FROM narrative_sequence_categories LIMIT 1");
        } catch (\Throwable $e) {
            try {
                $this->pdo->exec("CREATE TABLE IF NOT EXISTS narrative_sequence_categories (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(255) NOT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (\Throwable $ex) {}
        }
    }

    private function hasCategoryColumn(): bool
    {
        try {
            $this->pdo->query("SELECT category_id FROM narrative_sequences LIMIT 1");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function normalizeFrameUrl(string $filename): string
    {
        if ($filename === '') return '';
        if (strpos($filename, 'http') !== 0 && strpos($filename, 'view_frame.php') === false) {
            $parts = array_map('rawurlencode', explode('/', ltrim($filename, '/')));
            return '/' . implode('/', $parts);
        }
        return $filename;
    }

    private function normalizeItems(array $rawItems): array
    {
        $out = [];
        foreach ($rawItems as $it) {
            if (is_numeric($it) && (int)$it > 0) {
                $out[] = ['sketch_id' => (int)$it, 'frame_id' => 0];
            } elseif (is_array($it)) {
                $sid = (int)($it['sketch_id'] ?? $it['sketchId'] ?? 0);
                $fid = (int)($it['frame_id'] ?? $it['frameId'] ?? 0);
                if ($sid > 0) {
                    $out[] = ['sketch_id' => $sid, 'frame_id' => $fid];
                }
            }
        }
        return $out;
    }

    /**
     * Resolve any item with frame_id <= 0 to the latest concrete frame_id for its sketch_id.
     */
    private function resolvePinnedFrames(array $normItems): array
    {
        $needResolve = [];
        foreach ($normItems as $it) {
            if ((int)$it['frame_id'] <= 0 && (int)$it['sketch_id'] > 0) {
                $needResolve[(int)$it['sketch_id']] = true;
            }
        }

        $latestMap = [];
        if (!empty($needResolve)) {
            $sketchIds = array_keys($needResolve);
            $in = implode(',', array_fill(0, count($sketchIds), '?'));
            $stmt = $this->pdo->prepare("
                SELECT sketch_id, MAX(frame_id) AS latest_frame_id
                FROM (
                    SELECT entity_id AS sketch_id, id AS frame_id
                    FROM frames
                    WHERE entity_type = 'sketches' AND entity_id IN ($in)
                    UNION ALL
                    SELECT to_id AS sketch_id, from_id AS frame_id
                    FROM frames_2_sketches
                    WHERE to_id IN ($in)
                ) AS t
                GROUP BY sketch_id
            ");
            $stmt->execute(array_merge($sketchIds, $sketchIds));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $latestMap[(int)$row['sketch_id']] = (int)$row['latest_frame_id'];
            }
        }

        foreach ($normItems as &$it) {
            if ((int)$it['frame_id'] <= 0) {
                $sid = (int)$it['sketch_id'];
                if (!empty($latestMap[$sid])) {
                    $it['frame_id'] = $latestMap[$sid];
                }
            }
        }
        unset($it);

        return $normItems;
    }

    // ── Sequence Categories ──────────────────────────────────────────────────

    public function getCategories(): array
    {
        try {
            $stmt = $this->pdo->query("SELECT id, name FROM narrative_sequence_categories ORDER BY name ASC");
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function listCategories(int $page = 1, int $perPage = 8, string $search = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $search = trim($search);

        $where = ["1=1"];
        $params = [];
        if ($search !== '') {
            $where[] = "c.name LIKE ?";
            $params[] = "%$search%";
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM narrative_sequence_categories c WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $hasCatCol = $this->hasCategoryColumn();
        $countSub = $hasCatCol
            ? "(SELECT COUNT(*) FROM narrative_sequences ns WHERE ns.category_id = c.id)"
            : "0";

        $sql = "SELECT c.id, c.name, $countSub AS seq_count
                FROM narrative_sequence_categories c
                WHERE $whereSql
                ORDER BY c.name ASC
                LIMIT $perPage OFFSET $offset";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'success' => true,
            'data' => $rows,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }

    public function createCategory(string $name): array
    {
        $name = trim($name);
        if ($name === '') {
            throw new Exception('Category name is required.');
        }
        $stmt = $this->pdo->prepare("INSERT INTO narrative_sequence_categories (name) VALUES (?)");
        $stmt->execute([$name]);
        return ['success' => true, 'id' => (int)$this->pdo->lastInsertId(), 'name' => $name];
    }

    public function updateCategory(int $id, string $name): array
    {
        $name = trim($name);
        if (!$id || $name === '') {
            throw new Exception('Category ID and name are required.');
        }
        $stmt = $this->pdo->prepare("UPDATE narrative_sequence_categories SET name = ? WHERE id = ?");
        $stmt->execute([$name, $id]);
        return ['success' => true, 'id' => $id, 'name' => $name];
    }

    public function deleteCategory(int $id): array
    {
        if (!$id) {
            throw new Exception('Category ID is required.');
        }
        $this->pdo->beginTransaction();
        try {
            if ($this->hasCategoryColumn()) {
                $upd = $this->pdo->prepare("UPDATE narrative_sequences SET category_id = NULL WHERE category_id = ?");
                $upd->execute([$id]);
            }
            $stmt = $this->pdo->prepare("DELETE FROM narrative_sequence_categories WHERE id = ?");
            $stmt->execute([$id]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return ['success' => true];
    }

    // ── Sequence Discovery & Inspection ──────────────────────────────────────

    public function searchSequences(string $q = '', int $limit = 20): array
    {
        $q = trim($q);
        $limit = max(1, min(100, $limit));
        $sql = "SELECT id, name FROM narrative_sequences";
        $params = [];
        if ($q !== '') {
            $sql .= " WHERE name LIKE ? OR id = ?";
            $params[] = "%$q%";
            $params[] = (int)$q;
        }
        $sql .= " ORDER BY id DESC LIMIT $limit";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $res[] = [
                'id' => (int)$row['id'],
                'label' => $row['name'] ?: 'Untitled Sequence',
            ];
        }
        return $res;
    }

    public function listSequences(
        string $search = '',
        ?int $categoryId = null,
        int $page = 1,
        int $perPage = 30,
        bool $includeCategories = false
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $search = trim($search);
        $categoryId = (int)($categoryId ?? 0);

        $where = ["1=1"];
        $params = [];

        if ($search !== '') {
            $where[] = "(name LIKE ? OR id = ?)";
            $params[] = "%$search%";
            $params[] = (int)$search;
        }

        $hasCat = $this->hasCategoryColumn();
        if ($hasCat && $categoryId > 0) {
            $where[] = "category_id = ?";
            $params[] = $categoryId;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM narrative_sequences WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $catCol = $hasCat ? ", category_id" : "";
        $stmt = $this->pdo->prepare("SELECT id, name, created_at, sequence_data $catCol FROM narrative_sequences WHERE $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $data = [];
        foreach ($rows as $row) {
            $sData = json_decode($row['sequence_data'] ?? '[]', true) ?: [];
            $data[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'] ?: 'Untitled Sequence',
                'created_at' => date('Y-m-d', strtotime((string)$row['created_at'])),
                'skt_count' => count($sData),
                'category_id' => $hasCat ? (int)($row['category_id'] ?? 0) : 0,
            ];
        }

        $out = [
            'success' => true,
            'data' => $data,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
        if ($includeCategories) {
            $out['categories'] = $this->getCategories();
        }
        return $out;
    }

    public function getSequenceDetails(
        int $sequenceId,
        bool $includeDescriptions = false,
        bool $includeAvailableFrames = false,
        int $offset = 0,
        int $limit = 100
    ): array {
        if (!$sequenceId) {
            throw new Exception('sequence_id is required.');
        }

        $stmt = $this->pdo->prepare("SELECT * FROM narrative_sequences WHERE id = ?");
        $stmt->execute([$sequenceId]);
        $seq = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$seq) {
            throw new Exception("Sequence #{$sequenceId} not found.");
        }

        $rawItems = json_decode($seq['sequence_data'] ?? '[]', true) ?: [];
        $totalItems = count($rawItems);
        $offset = max(0, $offset);
        $limit = max(1, min(200, $limit));
        $slice = array_slice($rawItems, $offset, $limit, true);

        $sketchIds = [];
        foreach ($slice as $item) {
            $sid = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
            if ($sid > 0) $sketchIds[] = $sid;
        }
        $sketchIds = array_values(array_unique($sketchIds));

        $sketchesData = [];
        $framesBySketch = [];
        if (!empty($sketchIds)) {
            $in = implode(',', array_fill(0, count($sketchIds), '?'));
            $cols = $includeDescriptions ? "id, name, description" : "id, name";
            $sStmt = $this->pdo->prepare("SELECT $cols FROM sketches WHERE id IN ($in)");
            $sStmt->execute($sketchIds);
            foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $sketchesData[(int)$s['id']] = $s;
            }

            if ($includeAvailableFrames) {
                $fStmt = $this->pdo->prepare("
                    SELECT id, entity_id AS sketch_id FROM frames WHERE entity_type = 'sketches' AND entity_id IN ($in)
                    UNION
                    SELECT f.id, f2s.to_id AS sketch_id FROM frames f JOIN frames_2_sketches f2s ON f2s.from_id = f.id WHERE f2s.to_id IN ($in)
                    ORDER BY id DESC
                ");
                $fStmt->execute(array_merge($sketchIds, $sketchIds));
                foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                    $framesBySketch[(int)$fr['sketch_id']][] = (int)$fr['id'];
                }
            }
        }

        $items = [];
        foreach ($slice as $idx => $item) {
            $sid = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
            $fid = is_array($item) ? (int)($item['frame_id'] ?? 0) : 0;
            $sk = $sketchesData[$sid] ?? null;

            $row = [
                'index' => (int)$idx,
                'order' => (int)$idx + 1,
                'sketch_id' => $sid,
                'frame_id' => $fid,
                'sketch_name' => $sk['name'] ?? '',
            ];
            if ($includeDescriptions) {
                $row['sketch_description'] = $sk['description'] ?? '';
            }
            if ($includeAvailableFrames) {
                $row['available_frame_ids'] = $framesBySketch[$sid] ?? [];
            }
            $items[] = $row;
        }

        return [
            'ok' => true,
            'sequence' => [
                'id' => (int)$seq['id'],
                'name' => $seq['name'],
                'description' => $seq['description'],
                'category_id' => $seq['category_id'] !== null ? (int)$seq['category_id'] : null,
                'total_items' => $totalItems,
                'created_at' => $seq['created_at'],
                'updated_at' => $seq['updated_at'],
            ],
            'offset' => $offset,
            'limit' => $limit,
            'returned_items' => count($items),
            'items' => $items,
        ];
    }

    // ── Sequence Lifecycle CRUD ──────────────────────────────────────────────

    public function createSequence(
        string $name,
        int $categoryId = 0,
        int $cinemagicId = 0,
        string $newCinemagicName = '',
        string $chapterLabel = '',
        ?string $description = null,
        ?array $initialItems = null
    ): array {
        $name = trim($name);
        if ($name === '') {
            throw new Exception('Name is required.');
        }

        $hasCat = $this->hasCategoryColumn();
        $catVal = $categoryId > 0 ? $categoryId : null;
        $normItems = is_array($initialItems) ? $this->resolvePinnedFrames($this->normalizeItems($initialItems)) : [];
        $seqJson = json_encode($normItems, JSON_UNESCAPED_UNICODE);

        $unresolvedSketches = [];
        foreach ($normItems as $ni) {
            if ((int)$ni['frame_id'] <= 0) {
                $unresolvedSketches[] = (int)$ni['sketch_id'];
            }
        }

        $this->pdo->beginTransaction();
        try {
            if ($hasCat && $catVal) {
                $ins = $this->pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data, category_id) VALUES (?, ?, ?, ?)");
                $ins->execute([$name, $description, $seqJson, $catVal]);
            } else {
                $ins = $this->pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data) VALUES (?, ?, ?)");
                $ins->execute([$name, $description, $seqJson]);
            }
            $newId = (int)$this->pdo->lastInsertId();

            if (trim($newCinemagicName) !== '') {
                $insCm = $this->pdo->prepare("INSERT INTO cinemagics (name) VALUES (?)");
                $insCm->execute([trim($newCinemagicName)]);
                $cinemagicId = (int)$this->pdo->lastInsertId();
            }

            if ($cinemagicId > 0) {
                $maxSortStmt = $this->pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) FROM cinemagics_2_sequences WHERE cinemagic_id = ?");
                $maxSortStmt->execute([$cinemagicId]);
                $nextSort = (int)$maxSortStmt->fetchColumn() + 1;

                $insC2s = $this->pdo->prepare("INSERT INTO cinemagics_2_sequences (cinemagic_id, sequence_id, sort_order, chapter_label) VALUES (?, ?, ?, ?)");
                $insC2s->execute([$cinemagicId, $newId, $nextSort, trim($chapterLabel) ?: null]);
            }

            $this->pdo->commit();
            $resp = [
                'success' => true,
                'new_sequence_id' => $newId,
                'item_count' => count($normItems),
                'items' => $normItems,
            ];
            if (!empty($unresolvedSketches)) {
                $resp['unresolved_sketch_ids'] = array_values(array_unique($unresolvedSketches));
            }
            return $resp;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function editSequence(int $id, string $name, ?int $categoryId = 0, ?string $description = null): array
    {
        $name = trim($name);
        if (!$id || $name === '') {
            throw new Exception('Sequence ID and Name are required.');
        }

        $chk = $this->pdo->prepare("SELECT id FROM narrative_sequences WHERE id = ?");
        $chk->execute([$id]);
        if (!$chk->fetchColumn()) {
            throw new Exception("Sequence #{$id} not found.");
        }

        $hasCat = $this->hasCategoryColumn();
        $fields = ["name = ?"];
        $params = [$name];

        if ($description !== null) {
            $fields[] = "description = ?";
            $params[] = $description;
        }
        if ($hasCat && $categoryId !== null) {
            $fields[] = "category_id = ?";
            $params[] = $categoryId > 0 ? $categoryId : null;
        }
        $params[] = $id;

        $sql = "UPDATE narrative_sequences SET " . implode(', ', $fields) . " WHERE id = ?";
        $upd = $this->pdo->prepare($sql);
        $upd->execute($params);

        return ['success' => true, 'sequence_id' => $id];
    }

    public function deleteSequence(int $id): array
    {
        if (!$id) {
            throw new Exception('Invalid sequence ID.');
        }
        $stmt = $this->pdo->prepare("DELETE FROM narrative_sequences WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            throw new Exception("Sequence #{$id} not found.");
        }
        return ['success' => true, 'deleted_sequence_id' => $id];
    }

    public function copySequence(int $sequenceId, string $newName): array
    {
        $newName = trim($newName);
        if (!$sequenceId || $newName === '') {
            throw new Exception('Sequence ID and new name are required.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$sequenceId]);
            $seq = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$seq) {
                throw new Exception('Original sequence not found.');
            }

            if ($this->hasCategoryColumn()) {
                $ins = $this->pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data, linked_doc_id, category_id) VALUES (?, ?, ?, ?, ?)");
                $ins->execute([$newName, $seq['description'], $seq['sequence_data'], $seq['linked_doc_id'], $seq['category_id']]);
            } else {
                $ins = $this->pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data, linked_doc_id) VALUES (?, ?, ?, ?)");
                $ins->execute([$newName, $seq['description'], $seq['sequence_data'], $seq['linked_doc_id']]);
            }
            $newId = (int)$this->pdo->lastInsertId();

            $ovStmt = $this->pdo->prepare("SELECT language_code, name_overlay, description_overlay FROM sequence_overlay_texts WHERE sequence_id = ?");
            $ovStmt->execute([$sequenceId]);
            $overlays = $ovStmt->fetchAll(PDO::FETCH_ASSOC);

            if ($overlays) {
                $insOv = $this->pdo->prepare("INSERT INTO sequence_overlay_texts (sequence_id, language_code, name_overlay, description_overlay) VALUES (?, ?, ?, ?)");
                foreach ($overlays as $ov) {
                    $insOv->execute([$newId, $ov['language_code'], $ov['name_overlay'], $ov['description_overlay']]);
                }
            }

            $this->pdo->commit();
            return ['success' => true, 'new_sequence_id' => $newId];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function splitSequence(int $sequenceId, int $splitIndex, string $newName): array
    {
        $newName = trim($newName);
        if (!$sequenceId || $newName === '' || $splitIndex <= 0) {
            throw new Exception('Invalid parameters for split.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$sequenceId]);
            $seq = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$seq) {
                throw new Exception('Original sequence not found.');
            }

            $data = json_decode($seq['sequence_data'] ?? '[]', true) ?: [];
            if ($splitIndex >= count($data)) {
                throw new Exception('Split index is out of bounds.');
            }

            $part1 = array_slice($data, 0, $splitIndex);
            $part2 = array_slice($data, $splitIndex);

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($part1, JSON_UNESCAPED_UNICODE), $sequenceId]);

            if ($this->hasCategoryColumn()) {
                $ins = $this->pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data, linked_doc_id, category_id) VALUES (?, ?, ?, ?, ?)");
                $ins->execute([$newName, $seq['description'], json_encode($part2, JSON_UNESCAPED_UNICODE), $seq['linked_doc_id'], $seq['category_id']]);
            } else {
                $ins = $this->pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data, linked_doc_id) VALUES (?, ?, ?, ?)");
                $ins->execute([$newName, $seq['description'], json_encode($part2, JSON_UNESCAPED_UNICODE), $seq['linked_doc_id']]);
            }
            $newId = (int)$this->pdo->lastInsertId();

            $ovStmt = $this->pdo->prepare("SELECT language_code, name_overlay, description_overlay FROM sequence_overlay_texts WHERE sequence_id = ?");
            $ovStmt->execute([$sequenceId]);
            $overlays = $ovStmt->fetchAll(PDO::FETCH_ASSOC);

            if ($overlays) {
                $insOv = $this->pdo->prepare("INSERT INTO sequence_overlay_texts (sequence_id, language_code, name_overlay, description_overlay) VALUES (?, ?, ?, ?)");
                foreach ($overlays as $ov) {
                    $insOv->execute([$newId, $ov['language_code'], $ov['name_overlay'], $ov['description_overlay']]);
                }
            }

            $this->pdo->commit();
            return [
                'success' => true,
                'new_sequence_id' => $newId,
                'original_id' => $sequenceId,
                'part1_count' => count($part1),
                'part2_count' => count($part2),
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    // ── Sequence Item Operations ─────────────────────────────────────────────

    public function reorderSequence(int $sequenceId, array|string $order): array
    {
        if (!$sequenceId || $order === '' || $order === []) {
            throw new Exception('Invalid parameters for reorder.');
        }

        if (is_string($order)) {
            $rawParts = array_filter(array_map('trim', explode(',', $order)), fn($v) => $v !== '');
        } else {
            $rawParts = $order;
        }

        $indices = [];
        foreach ($rawParts as $val) {
            if (!is_numeric($val)) {
                throw new Exception('Order must contain only valid integer indices.');
            }
            $indices[] = (int)$val;
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];
            $expectedCount = count($data);

            if (count($indices) !== $expectedCount) {
                throw new Exception("Order mismatch: expected {$expectedCount} indices, got " . count($indices) . ".");
            }
            if (count(array_unique($indices)) !== $expectedCount) {
                throw new Exception('Order contains duplicate indices; reorder requires a unique permutation of 0..' . ($expectedCount - 1) . '.');
            }

            $newData = [];
            foreach ($indices as $oldIdx) {
                if ($oldIdx < 0 || $oldIdx >= $expectedCount || !array_key_exists($oldIdx, $data)) {
                    throw new Exception("Order index {$oldIdx} is out of bounds (valid: 0.." . ($expectedCount - 1) . ").");
                }
                $newData[] = $data[$oldIdx];
            }

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($newData, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            return ['success' => true, 'total_items' => count($newData)];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateItemFrame(int $sequenceId, int $itemIndex, int $frameId): array
    {
        if (!$sequenceId || $itemIndex < 0 || !$frameId) {
            throw new Exception('Invalid parameters for frame update.');
        }

        return $this->updateItemFramesBatch($sequenceId, [['index' => $itemIndex, 'frame_id' => $frameId]]);
    }

    public function updateItemFramesBatch(int $sequenceId, array $updates): array
    {
        if (!$sequenceId || empty($updates)) {
            throw new Exception('sequence_id and frame updates are required.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];
            $updatedCount = 0;

            foreach ($updates as $u) {
                if (!is_array($u)) continue;
                $idx = isset($u['index']) ? (int)$u['index'] : (isset($u['item_index']) ? (int)$u['item_index'] : -1);
                $fid = (int)($u['frame_id'] ?? 0);
                if ($idx < 0 || !isset($data[$idx]) || $fid <= 0) {
                    throw new Exception("Invalid item index ({$idx}) or frame_id ({$fid}).");
                }
                if (!is_array($data[$idx])) {
                    $data[$idx] = ['sketch_id' => (int)$data[$idx]];
                }
                $data[$idx]['frame_id'] = $fid;
                $updatedCount++;
            }

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            return ['success' => true, 'updated_count' => $updatedCount];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function insertMapRunItems(int $sequenceId, int $mapRunId, int $insertIndex = -1): array
    {
        if (!$sequenceId || !$mapRunId) {
            throw new Exception('Sequence ID and Map Run ID are required.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];

            $stmtF = $this->pdo->prepare("
                SELECT id AS frame_id, entity_id AS sketch_id
                FROM frames
                WHERE map_run_id = ? AND entity_type = 'sketches' AND entity_id IS NOT NULL AND entity_id > 0
                ORDER BY id ASC
            ");
            $stmtF->execute([$mapRunId]);
            $frames = $stmtF->fetchAll(PDO::FETCH_ASSOC);

            if (empty($frames)) {
                throw new Exception('No sketch frames found for this Map Run.');
            }

            $newItems = [];
            foreach ($frames as $fr) {
                $newItems[] = [
                    'sketch_id' => (int)$fr['sketch_id'],
                    'frame_id' => (int)$fr['frame_id'],
                ];
            }

            if ($insertIndex >= 0 && $insertIndex <= count($data)) {
                array_splice($data, $insertIndex, 0, $newItems);
            } else {
                array_push($data, ...$newItems);
            }

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            return ['success' => true, 'count' => count($newItems), 'total_items' => count($data)];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function insertSequenceItem(int $sequenceId, int $sketchId, int $frameId = 0, int $insertIndex = -1): array
    {
        if (!$sequenceId || !$sketchId) {
            throw new Exception('Invalid parameters for insert.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];

            $sStmt = $this->pdo->prepare("SELECT name, description FROM sketches WHERE id = ?");
            $sStmt->execute([$sketchId]);
            $sketch = $sStmt->fetch(PDO::FETCH_ASSOC);

            $stmtAllF = $this->pdo->prepare("
                SELECT id, filename, entity_id AS sketch_id FROM frames WHERE entity_type='sketches' AND entity_id = ?
                UNION
                SELECT f.id, f.filename, f2s.to_id AS sketch_id FROM frames f JOIN frames_2_sketches f2s ON f2s.from_id = f.id WHERE f2s.to_id = ?
                ORDER BY id DESC
            ");
            $stmtAllF->execute([$sketchId, $sketchId]);

            $frames = [];
            $finalFrameId = $frameId;
            $finalFrameFile = '';
            foreach ($stmtAllF->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                $frames[] = [
                    'id' => (int)$fr['id'],
                    'filename' => $this->normalizeFrameUrl((string)$fr['filename']),
                ];
            }

            if ($finalFrameId > 0) {
                foreach ($frames as $f) {
                    if ($f['id'] === $finalFrameId) {
                        $finalFrameFile = $f['filename'];
                        break;
                    }
                }
            }
            if ($finalFrameId <= 0 && count($frames) > 0) {
                $finalFrameId = $frames[0]['id'];
                $finalFrameFile = $frames[0]['filename'];
            }

            // Persist the resolved concrete frame_id (never silently overwrite with 0 when a frame exists)
            $newItem = ['sketch_id' => $sketchId, 'frame_id' => $finalFrameId];

            if ($insertIndex >= 0 && $insertIndex <= count($data)) {
                array_splice($data, $insertIndex, 0, [$newItem]);
            } else {
                $data[] = $newItem;
                $insertIndex = count($data) - 1;
            }

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            return [
                'success' => true,
                'insert_index' => $insertIndex,
                'sketch' => [
                    'id' => $sketchId,
                    'name' => $sketch['name'] ?? 'Unknown Sketch',
                    'description' => $sketch['description'] ?? '',
                ],
                'frame' => [
                    'id' => $finalFrameId,
                    'filename' => $finalFrameFile,
                ],
                'all_frames' => $frames,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function insertItemsBatch(int $sequenceId, array $items, int $insertIndex = -1): array
    {
        if (!$sequenceId) {
            throw new Exception('sequence_id is required.');
        }
        $normItems = $this->resolvePinnedFrames($this->normalizeItems($items));
        if (empty($normItems)) {
            throw new Exception('No valid items provided.');
        }

        $unresolvedSketches = [];
        foreach ($normItems as $ni) {
            if ((int)$ni['frame_id'] <= 0) {
                $unresolvedSketches[] = (int)$ni['sketch_id'];
            }
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];
            if ($insertIndex >= 0 && $insertIndex <= count($data)) {
                array_splice($data, $insertIndex, 0, $normItems);
            } else {
                $insertIndex = count($data);
                array_push($data, ...$normItems);
            }

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            $resp = [
                'success' => true,
                'inserted_count' => count($normItems),
                'insert_index' => $insertIndex,
                'total_items' => count($data),
                'inserted_items' => $normItems,
            ];
            if (!empty($unresolvedSketches)) {
                $resp['unresolved_sketch_ids'] = array_values(array_unique($unresolvedSketches));
            }
            return $resp;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function removeSequenceItem(int $sequenceId, int $itemIndex): array
    {
        if (!$sequenceId || $itemIndex < 0) {
            throw new Exception('Invalid parameters for removal.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];
            if (!isset($data[$itemIndex])) {
                throw new Exception('Item index out of bounds.');
            }

            array_splice($data, $itemIndex, 1);
            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            return ['success' => true, 'total_items' => count($data)];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function massRemoveSequenceItems(int $sequenceId, array $indices): array
    {
        if (!$sequenceId || empty($indices)) {
            throw new Exception('Invalid parameters for mass removal.');
        }

        $cleanIndices = array_values(array_unique(array_map('intval', $indices)));
        rsort($cleanIndices);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sequenceId]);
            $json = $stmt->fetchColumn();
            if ($json === false) {
                throw new Exception('Sequence not found.');
            }

            $data = json_decode((string)($json ?: '[]'), true) ?: [];
            $removed = 0;
            foreach ($cleanIndices as $idx) {
                if (isset($data[$idx])) {
                    array_splice($data, $idx, 1);
                    $removed++;
                }
            }

            $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
            $upd->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $sequenceId]);

            $this->pdo->commit();
            return ['success' => true, 'removed_count' => $removed, 'total_items' => count($data)];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function massCopySequenceItems(int $sourceId, int $targetId, array $indices, int $offset = 0, bool $isMove = false): array
    {
        if (!$sourceId || !$targetId || empty($indices)) {
            throw new Exception('Invalid parameters for mass copy/move.');
        }

        $cleanIndices = array_values(array_map('intval', $indices));
        $offset = max(0, $offset);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
            $stmt->execute([$sourceId]);
            $srcJson = $stmt->fetchColumn();
            if ($srcJson === false) {
                throw new Exception('Source sequence not found.');
            }
            $srcData = json_decode((string)($srcJson ?: '[]'), true) ?: [];

            $copiedItems = [];
            foreach ($cleanIndices as $idx) {
                if (isset($srcData[$idx])) {
                    $copiedItems[] = $srcData[$idx];
                }
            }
            if (empty($copiedItems)) {
                throw new Exception('No valid source indices matched.');
            }

            $uniqueDesc = array_values(array_unique($cleanIndices));
            rsort($uniqueDesc);

            if ($sourceId === $targetId) {
                if ($isMove) {
                    foreach ($uniqueDesc as $idx) {
                        if (isset($srcData[$idx])) {
                            array_splice($srcData, $idx, 1);
                        }
                    }
                }
                $safeOffset = min($offset, count($srcData));
                array_splice($srcData, $safeOffset, 0, $copiedItems);

                $upd = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
                $upd->execute([json_encode($srcData, JSON_UNESCAPED_UNICODE), $sourceId]);
            } else {
                $stmtTarget = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ? FOR UPDATE");
                $stmtTarget->execute([$targetId]);
                $tgtJson = $stmtTarget->fetchColumn();
                if ($tgtJson === false) {
                    throw new Exception('Target sequence not found.');
                }
                $tgtData = json_decode((string)($tgtJson ?: '[]'), true) ?: [];

                $safeOffset = min($offset, count($tgtData));
                array_splice($tgtData, $safeOffset, 0, $copiedItems);

                $updTgt = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
                $updTgt->execute([json_encode($tgtData, JSON_UNESCAPED_UNICODE), $targetId]);

                if ($isMove) {
                    foreach ($uniqueDesc as $idx) {
                        if (isset($srcData[$idx])) {
                            array_splice($srcData, $idx, 1);
                        }
                    }
                    $updSrc = $this->pdo->prepare("UPDATE narrative_sequences SET sequence_data = ? WHERE id = ?");
                    $updSrc->execute([json_encode($srcData, JSON_UNESCAPED_UNICODE), $sourceId]);
                }
            }

            $this->pdo->commit();
            return [
                'success' => true,
                'copied_count' => count($copiedItems),
                'moved' => $isMove,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function exportSequence(int $sequenceId): array
    {
        if (!$sequenceId) {
            throw new Exception('Sequence ID required.');
        }

        $stmt = $this->pdo->prepare("SELECT * FROM narrative_sequences WHERE id = ?");
        $stmt->execute([$sequenceId]);
        $seq = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$seq) {
            throw new Exception('Sequence not found.');
        }

        $ovStmt = $this->pdo->prepare("SELECT language_code, name_overlay, description_overlay FROM sequence_overlay_texts WHERE sequence_id = ?");
        $ovStmt->execute([$sequenceId]);
        $overlays = $ovStmt->fetchAll(PDO::FETCH_ASSOC);

        $itemIds = json_decode($seq['sequence_data'] ?? '[]', true) ?: [];
        $sketchIds = [];
        foreach ($itemIds as $item) {
            $sid = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
            if ($sid > 0) $sketchIds[] = $sid;
        }
        $sketchIds = array_values(array_unique($sketchIds));

        $sketchesData = [];
        if (!empty($sketchIds)) {
            $in = implode(',', array_fill(0, count($sketchIds), '?'));
            $sStmt = $this->pdo->prepare("SELECT id, name, description FROM sketches WHERE id IN ($in)");
            $sStmt->execute($sketchIds);
            foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $sketchesData[(int)$s['id']] = $s;
            }
        }

        $items = [];
        foreach ($itemIds as $idx => $item) {
            $sid = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
            $fid = is_array($item) ? (int)($item['frame_id'] ?? 0) : null;
            $sketch = $sketchesData[$sid] ?? null;

            $items[] = [
                'order' => $idx + 1,
                'sketch_id' => $sid,
                'frame_id' => $fid,
                'sketch_name' => $sketch['name'] ?? '',
                'sketch_description' => $sketch['description'] ?? '',
            ];
        }

        return [
            'sequence_id' => $seq['id'],
            'name' => $seq['name'],
            'description' => $seq['description'],
            'created_at' => $seq['created_at'],
            'updated_at' => $seq['updated_at'],
            'overlays' => $overlays,
            'items' => $items,
        ];
    }

    // ── Unified Agent Dispatchers ────────────────────────────────────────────

    public function manageSequence(
        string $operation,
        ?int $sequenceId = null,
        ?string $name = null,
        ?string $description = null,
        ?int $categoryId = null,
        ?int $splitIndex = null,
        ?string $newName = null,
        ?array $items = null
    ): array {
        $op = strtolower(trim($operation));
        switch ($op) {
            case 'create':
                return $this->createSequence(
                    (string)$name,
                    (int)($categoryId ?? 0),
                    0,
                    '',
                    '',
                    $description,
                    $items
                );

            case 'edit':
                return $this->editSequence(
                    (int)$sequenceId,
                    (string)$name,
                    $categoryId,
                    $description
                );

            case 'copy':
                $targetName = trim((string)($newName ?: $name));
                return $this->copySequence((int)$sequenceId, $targetName);

            case 'split':
                $targetName = trim((string)($newName ?: $name));
                return $this->splitSequence((int)$sequenceId, (int)$splitIndex, $targetName);

            case 'delete':
                return $this->deleteSequence((int)$sequenceId);

            default:
                throw new Exception("Unknown manageSequence operation '{$operation}'. Permitted: create, edit, copy, split, delete.");
        }
    }

    public function editSequenceItems(
        int $sequenceId,
        string $operation,
        ?int $sketchId = null,
        ?int $frameId = null,
        int $insertIndex = -1,
        ?array $items = null,
        ?int $mapRunId = null,
        ?int $itemIndex = null,
        ?array $frameUpdates = null,
        mixed $order = null,
        ?array $indices = null,
        ?int $targetSequenceId = null,
        int $offset = 0,
        bool $isMove = false
    ): array {
        $op = strtolower(trim($operation));
        switch ($op) {
            case 'insert':
                if (is_array($items) && !empty($items)) {
                    return $this->insertItemsBatch($sequenceId, $items, $insertIndex);
                }
                return $this->insertSequenceItem($sequenceId, (int)$sketchId, (int)($frameId ?? 0), $insertIndex);

            case 'insert_map_run':
                return $this->insertMapRunItems($sequenceId, (int)$mapRunId, $insertIndex);

            case 'update_frame':
                if (is_array($frameUpdates) && !empty($frameUpdates)) {
                    return $this->updateItemFramesBatch($sequenceId, $frameUpdates);
                }
                return $this->updateItemFrame($sequenceId, (int)($itemIndex ?? -1), (int)($frameId ?? 0));

            case 'reorder':
                return $this->reorderSequence($sequenceId, $order ?? []);

            case 'remove':
                if (is_array($indices) && !empty($indices)) {
                    return $this->massRemoveSequenceItems($sequenceId, $indices);
                }
                return $this->removeSequenceItem($sequenceId, (int)($itemIndex ?? -1));

            case 'copy_or_move':
                return $this->massCopySequenceItems($sequenceId, (int)$targetSequenceId, $indices ?? [], $offset, $isMove);

            default:
                throw new Exception("Unknown editSequenceItems operation '{$operation}'. Permitted: insert, insert_map_run, update_frame, reorder, remove, copy_or_move.");
        }
    }

    // ── Ephemeral PDF Rendering (PyAPI /magazine-pdf, zero disk storage) ─────

    private function normalizePyapiUrl(string $pyapiUrl): string
    {
        $clean = rtrim(trim($pyapiUrl), '/');
        if ($clean === '') {
            $clean = rtrim((string)($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009'), '/');
        }
        $parts = @parse_url($clean);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            throw new Exception('Invalid PyAPI URL.');
        }
        if (str_contains($clean, 'localhost') || str_contains($clean, '127.0.0.1')) {
            $clean = preg_replace('#^https?://(localhost|127\.0\.0\.1)(:\d+)?#i', 'http://127.0.0.1$2', $clean);
        }
        return rtrim((string)$clean, '/');
    }

    public function resolveSequenceFramesForPdf(int $sequenceId): array
    {
        if ($sequenceId <= 0) {
            throw new Exception('Valid sequence_id is required.');
        }
        $stSeq = $this->pdo->prepare("SELECT id, name, description, sequence_data FROM narrative_sequences WHERE id = ?");
        $stSeq->execute([$sequenceId]);
        $seq = $stSeq->fetch(PDO::FETCH_ASSOC);
        if (!$seq) {
            throw new Exception("Sequence #{$sequenceId} not found.");
        }

        $items = json_decode((string)($seq['sequence_data'] ?? '[]'), true);
        if (!is_array($items) || empty($items)) {
            throw new Exception("Sequence #{$sequenceId} has no items.");
        }

        $pinnedIds = [];
        $sketchIds = [];
        foreach ($items as $it) {
            $sid = is_array($it) ? (int)($it['sketch_id'] ?? $it['sketchId'] ?? 0) : (int)$it;
            $fid = is_array($it) ? (int)($it['frame_id'] ?? $it['frameId'] ?? 0) : 0;
            if ($fid > 0) $pinnedIds[] = $fid;
            if ($sid > 0) $sketchIds[] = $sid;
        }
        $pinnedIds = array_values(array_unique($pinnedIds));
        $sketchIds = array_values(array_unique($sketchIds));

        $frameById = [];
        if (!empty($pinnedIds)) {
            $inF = implode(',', array_fill(0, count($pinnedIds), '?'));
            $fSt = $this->pdo->prepare("SELECT id, filename FROM frames WHERE id IN ({$inF})");
            $fSt->execute($pinnedIds);
            foreach ($fSt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                $frameById[(int)$fr['id']] = (string)$fr['filename'];
            }
        }

        $latestBySketch = [];
        if (!empty($sketchIds)) {
            $inS = implode(',', array_fill(0, count($sketchIds), '?'));
            $lSt = $this->pdo->prepare("
                SELECT f.id, f.filename, t.sketch_id
                FROM (
                    SELECT sketch_id, MAX(frame_id) AS max_fid
                    FROM (
                        SELECT entity_id AS sketch_id, id AS frame_id
                        FROM frames
                        WHERE entity_type = 'sketches' AND entity_id IN ({$inS})
                        UNION ALL
                        SELECT to_id AS sketch_id, from_id AS frame_id
                        FROM frames_2_sketches
                        WHERE to_id IN ({$inS})
                    ) u
                    GROUP BY sketch_id
                ) t
                JOIN frames f ON f.id = t.max_fid
            ");
            $lSt->execute(array_merge($sketchIds, $sketchIds));
            foreach ($lSt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
                $latestBySketch[(int)$lr['sketch_id']] = [
                    'frame_id' => (int)$lr['id'],
                    'filename' => (string)$lr['filename'],
                ];
            }
        }

        $resolved = [];
        $skipped = 0;
        foreach ($items as $it) {
            $sid = is_array($it) ? (int)($it['sketch_id'] ?? $it['sketchId'] ?? 0) : (int)$it;
            $fid = is_array($it) ? (int)($it['frame_id'] ?? $it['frameId'] ?? 0) : 0;
            $fn = '';

            if ($fid > 0 && isset($frameById[$fid])) {
                $fn = $frameById[$fid];
            } elseif ($sid > 0 && isset($latestBySketch[$sid])) {
                $fid = $latestBySketch[$sid]['frame_id'];
                $fn = $latestBySketch[$sid]['filename'];
            }

            if ($fid > 0 && $fn !== '') {
                $resolved[] = [
                    'frame_id'  => $fid,
                    'sketch_id' => $sid,
                    'filename'  => $fn,
                ];
            } else {
                $skipped++;
            }
        }

        return [
            'sequence'      => $seq,
            'frames'        => $resolved,
            'items_total'   => count($items),
            'skipped_count' => $skipped,
        ];
    }

    public function resolveMapRunFramesForPdf(int $mapRunId): array
    {
        if ($mapRunId <= 0) {
            throw new Exception('Valid map_run_id is required.');
        }
        $mrSt = $this->pdo->prepare("SELECT id, entity_type, note, created_at FROM map_runs WHERE id = ?");
        $mrSt->execute([$mapRunId]);
        $mr = $mrSt->fetch(PDO::FETCH_ASSOC);
        if (!$mr) {
            throw new Exception("Map Run #{$mapRunId} not found.");
        }

        $fSt = $this->pdo->prepare("
            SELECT f.id AS frame_id, COALESCE(f.entity_id, q.entity_id, 0) AS sketch_id, f.filename
            FROM frames f
            LEFT JOIN map_run_queue q ON q.map_run_id = f.map_run_id AND q.asset_id = f.id
            WHERE f.map_run_id = ?
            ORDER BY COALESCE(q.id, 999999999) ASC, f.id ASC
        ");
        $fSt->execute([$mapRunId]);
        $rows = $fSt->fetchAll(PDO::FETCH_ASSOC);

        $frames = [];
        foreach ($rows as $r) {
            $fid = (int)($r['frame_id'] ?? 0);
            $fn  = (string)($r['filename'] ?? '');
            if ($fid > 0 && $fn !== '') {
                $frames[] = [
                    'frame_id'  => $fid,
                    'sketch_id' => (int)($r['sketch_id'] ?? 0),
                    'filename'  => $fn,
                ];
            }
        }

        if (empty($frames)) {
            throw new Exception("Map Run #{$mapRunId} has no generated frames.");
        }

        $note = trim((string)($mr['note'] ?? ''));
        $title = $note !== '' ? "MapRun #{$mapRunId} — {$note}" : "MapRun #{$mapRunId}";

        return [
            'map_run' => $mr,
            'title'   => $title,
            'frames'  => $frames,
        ];
    }

    public function resolveFrameIdsForPdf(array $frameIds): array
    {
        $clean = array_values(array_unique(array_filter(array_map('intval', $frameIds), fn($id) => $id > 0)));
        if (empty($clean)) {
            throw new Exception('No valid frame_ids provided.');
        }
        $in = implode(',', array_fill(0, count($clean), '?'));
        $st = $this->pdo->prepare("SELECT id, entity_id, filename FROM frames WHERE id IN ({$in})");
        $st->execute($clean);
        $byId = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $byId[(int)$r['id']] = $r;
        }
        $frames = [];
        foreach ($clean as $fid) {
            if (!empty($byId[$fid]['filename'])) {
                $frames[] = [
                    'frame_id'  => $fid,
                    'sketch_id' => (int)($byId[$fid]['entity_id'] ?? 0),
                    'filename'  => (string)$byId[$fid]['filename'],
                ];
            }
        }
        if (empty($frames)) {
            throw new Exception('None of the specified frame_ids exist.');
        }
        return $frames;
    }

    public function resolveSketchIdsFramesForPdf(array $sketchIds): array
    {
        $clean = array_values(array_unique(array_filter(array_map('intval', $sketchIds), fn($id) => $id > 0)));
        if (empty($clean)) {
            throw new Exception('No valid sketch_ids provided.');
        }
        $in = implode(',', array_fill(0, count($clean), '?'));
        $st = $this->pdo->prepare("
            SELECT f.id AS frame_id, f.filename, t.sketch_id
            FROM (
                SELECT sketch_id, MAX(frame_id) AS max_fid
                FROM (
                    SELECT entity_id AS sketch_id, id AS frame_id
                    FROM frames
                    WHERE entity_type = 'sketches' AND entity_id IN ({$in})
                    UNION ALL
                    SELECT to_id AS sketch_id, from_id AS frame_id
                    FROM frames_2_sketches
                    WHERE to_id IN ({$in})
                ) u
                GROUP BY sketch_id
            ) t
            JOIN frames f ON f.id = t.max_fid
        ");
        $st->execute(array_merge($clean, $clean));
        $bySketch = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $bySketch[(int)$r['sketch_id']] = $r;
        }
        $frames = [];
        foreach ($clean as $sid) {
            if (!empty($bySketch[$sid]['filename'])) {
                $frames[] = [
                    'frame_id'  => (int)$bySketch[$sid]['frame_id'],
                    'sketch_id' => $sid,
                    'filename'  => (string)$bySketch[$sid]['filename'],
                ];
            }
        }
        if (empty($frames)) {
            throw new Exception('No generated frames found for the specified sketch_ids.');
        }
        return $frames;
    }

    public function submitEphemeralPdfFromFrames(
        string $title,
        int $sequenceId,
        array $frames,
        string $pyapiUrl,
        string $publicPathAbs,
        array $options = []
    ): array {
        $cleanPyUrl = $this->normalizePyapiUrl($pyapiUrl);
        $publicRoot = rtrim($publicPathAbs, '/');

        $safeFrames = [];
        $filesToUpload = [];
        $seenFrameIds = [];
        $missingFiles = 0;

        foreach ($frames as $f) {
            $fid = (int)($f['frame_id'] ?? 0);
            $sid = (int)($f['sketch_id'] ?? 0);
            $fn  = ltrim(str_replace("\0", '', (string)($f['filename'] ?? '')), '/');
            if ($fid <= 0 || $fn === '' || preg_match('#(^|/)\.\.(/|$)#', $fn)) {
                $missingFiles++;
                continue;
            }
            $absPath = $publicRoot . '/' . $fn;
            if (!is_file($absPath) || !is_readable($absPath)) {
                $missingFiles++;
                continue;
            }
            $safeFrames[] = [
                'frame_id'      => $fid,
                'sketch_id'     => $sid,
                'overlay_texts' => new \stdClass(),
                'fuki_texts'    => new \stdClass(),
            ];
            if (!isset($seenFrameIds[$fid])) {
                $seenFrameIds[$fid] = true;
                $filesToUpload[] = ['frame_id' => $fid, 'abs_path' => $absPath];
            }
        }

        if (empty($safeFrames)) {
            throw new Exception('No readable frame image files found on disk for this sequence.');
        }

        $jobMeta = [
            'series_title'             => $title ?: "Sequence #{$sequenceId}",
            'sequence_name'            => $title ?: "Sequence #{$sequenceId}",
            'sequence_id'              => $sequenceId,
            'series_id'                => 0,
            'languages'                => ['en'],
            'asset_url_prefix'         => '',
            'description'              => '',
            'localized_sequence_names' => new \stdClass(),
            'localized_descriptions'   => new \stdClass(),
            'cover_frame_id'           => null,
            'frames'                   => $safeFrames,
            'pdf_full_upright'         => $options['pdf_full_upright']   ?? true,
            'pdf_full_landscape'       => $options['pdf_full_landscape'] ?? true,
            'pdf_disable_texts'        => $options['pdf_disable_texts']  ?? true,
            'pdf_disable_fuki'         => $options['pdf_disable_fuki']   ?? true,
            'pdf_layout'               => (string)($options['pdf_layout']    ?? 'anime_bleed'),
            'pdf_page_size'            => (string)($options['pdf_page_size'] ?? 'A4_auto'),
            'ephemeral'                => true,
            'ttl_seconds'              => isset($options['ttl_seconds']) ? max(60, min(86400, (int)$options['ttl_seconds'])) : 300,
        ];

        $boundary = '----SAGEEphemeralPDF' . bin2hex(random_bytes(12));
        $body = "--{$boundary}\r\n"
              . "Content-Disposition: form-data; name=\"job_meta\"\r\n\r\n"
              . json_encode($jobMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\r\n";

        $imagesSent = 0;
        foreach ($filesToUpload as $fu) {
            $content = @file_get_contents($fu['abs_path']);
            if ($content === false) {
                $missingFiles++;
                continue;
            }
            $ext  = strtolower(pathinfo($fu['abs_path'], PATHINFO_EXTENSION)) ?: 'jpg';
            $mime = @mime_content_type($fu['abs_path']) ?: 'image/jpeg';
            $body .= "--{$boundary}\r\n"
                   . "Content-Disposition: form-data; name=\"images\"; filename=\"image_{$fu['frame_id']}.{$ext}\"\r\n"
                   . "Content-Type: {$mime}\r\n\r\n"
                   . $content . "\r\n";
            $imagesSent++;
        }
        $body .= "--{$boundary}--\r\n";

        if ($imagesSent === 0) {
            throw new Exception('Failed to read any frame images from disk.');
        }

        $ch = curl_init($cleanPyUrl . '/magazine-pdf/submit');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: multipart/form-data; boundary=' . $boundary,
                'Content-Length: ' . strlen($body),
            ],
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new Exception("cURL error connecting to PyAPI ({$cleanPyUrl}): {$err}");
        }
        if ($code >= 400 || !$resp) {
            throw new Exception("PyAPI error HTTP {$code}: {$resp}");
        }
        $pyData = json_decode($resp, true);
        if (!is_array($pyData) || empty($pyData['job_id'])) {
            throw new Exception("Invalid response from PyAPI: {$resp}");
        }

        return [
            'success'       => true,
            'pyapi_job_id'  => (string)$pyData['job_id'],
            'pyapi_url'     => $cleanPyUrl,
            'frames_count'  => count($safeFrames),
            'images_sent'   => $imagesSent,
            'missing_files' => $missingFiles,
        ];
    }

    public function submitEphemeralPdfJob(int $sequenceId, string $pyapiUrl, string $publicPathAbs, array $options = []): array
    {
        $resolved = $this->resolveSequenceFramesForPdf($sequenceId);
        $seq      = $resolved['sequence'];
        $res      = $this->submitEphemeralPdfFromFrames(
            (string)($seq['name'] ?: "Sequence #{$sequenceId}"),
            $sequenceId,
            $resolved['frames'],
            $pyapiUrl,
            $publicPathAbs,
            $options
        );
        $res['sequence_id']   = $sequenceId;
        $res['sequence_name'] = (string)$seq['name'];
        $res['items_total']   = $resolved['items_total'];
        $res['skipped_items'] = $resolved['skipped_count'];
        return $res;
    }

    public function pollEphemeralPdfJob(string $pyJobId, string $pyapiUrl): array
    {
        $pyJobId = trim($pyJobId);
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $pyJobId)) {
            throw new Exception('Invalid pyapi_job_id.');
        }
        $cleanPyUrl = $this->normalizePyapiUrl($pyapiUrl);

        $ch = curl_init($cleanPyUrl . '/magazine-pdf/status/' . rawurlencode($pyJobId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($code === 404 || $code === 410) {
            return [
                'success'       => true,
                'status'        => 'error',
                'error_message' => "Job expired or missing on PyAPI (HTTP {$code}).",
            ];
        }
        if ($code >= 400 || !$resp) {
            throw new Exception("PyAPI returned HTTP {$code}: {$err}");
        }
        $data = json_decode($resp, true);
        if (!is_array($data)) {
            throw new Exception('Invalid JSON from PyAPI.');
        }
        return [
            'success'       => true,
            'pyapi_job_id'  => $pyJobId,
            'status'        => (string)($data['status'] ?? 'pending'),
            'error_message' => $data['error_message'] ?? null,
        ];
    }

    public function fetchEphemeralPdfBytes(string $pyJobId, string $pyapiUrl, string $lang = 'en'): array
    {
        $pyJobId = trim($pyJobId);
        $lang    = preg_replace('/[^a-zA-Z0-9_-]/', '', $lang) ?: 'en';
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $pyJobId)) {
            throw new Exception('Invalid pyapi_job_id.');
        }
        $cleanPyUrl = $this->normalizePyapiUrl($pyapiUrl);

        $ch = curl_init($cleanPyUrl . '/magazine-pdf/download/' . rawurlencode($pyJobId) . '/' . rawurlencode($lang));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 120,
        ]);
        $bytes = curl_exec($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        curl_close($ch);

        if ($bytes === false || $bytes === '' || $code >= 400) {
            throw new Exception("Failed to stream PDF from PyAPI (HTTP {$code}: {$err}).");
        }
        return ['bytes' => $bytes, 'size' => strlen($bytes)];
    }

    public function cleanupEphemeralPdfJob(string $pyJobId, string $pyapiUrl): bool
    {
        $pyJobId = trim($pyJobId);
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $pyJobId)) {
            return false;
        }
        $cleanPyUrl = $this->normalizePyapiUrl($pyapiUrl);

        $ch = curl_init($cleanPyUrl . '/magazine-pdf/cleanup/' . rawurlencode($pyJobId));
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'DELETE',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 8,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 300;
    }
}
