<?php
// src/Service/CruzzEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// CRUZZ — Generic Entity CRUD Engine
// Reusable service class encapsulating dynamic table schema discovery,
// multi-entity querying, updates, copying, deletions, and regenerations.
// Supports both single-row and batch/range operations with safety guardrails.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class CruzzEngine
{
    private PDO $pdo;
    private $spw;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
    }

    /**
     * Return list of permitted entity tables from entity_icons.php.
     */
    public function getAllowedEntities(): array
    {
        $iconsFile = defined('PROJECT_ROOT') ? PROJECT_ROOT . '/public/entity_icons.php' : dirname(__DIR__, 2) . '/public/entity_icons.php';
        $entityIcons = [];
        if (file_exists($iconsFile)) {
            require $iconsFile;
        }
        if (empty($entityIcons)) {
            return ['sketches'];
        }
        return array_keys($entityIcons);
    }

    /**
     * Return entity metadata (icons and scheduler IDs).
     */
    public function getEntityIcons(): array
    {
        $iconsFile = defined('PROJECT_ROOT') ? PROJECT_ROOT . '/public/entity_icons.php' : dirname(__DIR__, 2) . '/public/entity_icons.php';
        $entityIcons = [];
        $entitySchedulerIds = [];
        if (file_exists($iconsFile)) {
            require $iconsFile;
        }
        return [
            'icons' => $entityIcons,
            'scheduler_ids' => $entitySchedulerIds,
        ];
    }

    /**
     * Discover columns and capabilities of a given entity table.
     */
    public function discoverEntity(string $entity): array
    {
        $allowed = $this->getAllowedEntities();
        if (!in_array($entity, $allowed, true)) {
            throw new Exception("Entity '{$entity}' is not an allowed entity.");
        }

        $stmt = $this->pdo->query("SHOW COLUMNS FROM `$entity`");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $hasOrder = in_array('order', $columns, true);
        $hasName = in_array('name', $columns, true);
        $hasDescription = in_array('description', $columns, true);
        $regenCol = in_array('regenerate_images', $columns, true) ? 'regenerate_images' :
            (in_array('regenerate_videos', $columns, true) ? 'regenerate_videos' :
            (in_array('regenerate_audios', $columns, true) ? 'regenerate_audios' :
            (in_array('regenerate_meshes', $columns, true) ? 'regenerate_meshes' :
            (in_array('regenerate', $columns, true) ? 'regenerate' : null))));
        $hasRegenerate = !empty($regenCol);
        $hasMapRun = in_array('active_map_run_id', $columns, true);

        return [
            'columns' => $columns,
            'hasOrder' => $hasOrder,
            'hasName' => $hasName,
            'hasDescription' => $hasDescription,
            'regenCol' => $regenCol,
            'hasRegenerate' => $hasRegenerate,
            'hasMapRun' => $hasMapRun,
        ];
    }

    /**
     * Search and paginate entity rows with optional map_run_id filtering.
     */
    public function fetchRows(string $entity, string $search = '', ?int $mapRunId = null, int $page = 1, int $limit = 10): array
    {
        $disco = $this->discoverEntity($entity);
        $hasName = $disco['hasName'];

        if ($limit <= 0) $limit = 10;
        if ($page <= 0) $page = 1;
        $offset = ($page - 1) * $limit;

        $sqlSelect = "SELECT e.* FROM `$entity` e";
        $countSql  = "SELECT COUNT(*) FROM `$entity` e";

        $where = [];
        $params = [];
        if ($search !== '') {
            if ($hasName) {
                $where[] = "(e.id = :id OR e.name LIKE :search)";
                $params['id'] = (int)$search;
                $params['search'] = "%$search%";
            } else {
                $where[] = "e.id = :id";
                $params['id'] = (int)$search;
            }
        }

        if ($mapRunId !== null && $mapRunId > 0) {
            $mrStmt = $this->pdo->prepare("SELECT DISTINCT entity_id FROM frames WHERE map_run_id = :mrid AND entity_type = :etype AND entity_id IS NOT NULL");
            $mrStmt->execute(['mrid' => $mapRunId, 'etype' => $entity]);
            $mrIds = $mrStmt->fetchAll(PDO::FETCH_COLUMN);
            if (empty($mrIds)) {
                return [
                    'rows' => [],
                    'totalRows' => 0,
                    'totalPages' => 1,
                    'currentPage' => 1,
                ];
            }
            $inPlaceholders = [];
            foreach ($mrIds as $i => $mrEid) {
                $key = "mrid_$i";
                $inPlaceholders[] = ":$key";
                $params[$key] = (int)$mrEid;
            }
            $where[] = "e.id IN (" . implode(',', $inPlaceholders) . ")";
        }

        if (!empty($where)) {
            $clause = " WHERE " . implode(' AND ', $where);
            $sqlSelect .= $clause;
            $countSql  .= $clause;
        }

        $sqlSelect .= " ORDER BY e.id DESC LIMIT :limit OFFSET :offset";

        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params);
        $totalRows = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $limit));

        $stmt = $this->pdo->prepare($sqlSelect);
        foreach ($params as $k => $v) {
            $stmt->bindValue(":$k", $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
            'currentPage' => $page,
        ];
    }

    /**
     * Get a single entity row by ID.
     */
    public function getEntityRow(string $entity, int $id): ?array
    {
        $allowed = $this->getAllowedEntities();
        if (!in_array($entity, $allowed, true)) {
            throw new Exception("Entity '{$entity}' is not an allowed entity.");
        }
        $stmt = $this->pdo->prepare("SELECT * FROM `$entity` WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Resolve target IDs for single-row, array of IDs, range, or map run.
     */
    private function resolveTargetIds(
        string $entity,
        int|string|null $id = null,
        ?array $ids = null,
        ?array $idRange = null,
        ?int $mapRunId = null,
        bool $allowRange = true,
        bool $allowMapRun = true
    ): array {
        $targetIds = [];

        if ($id !== null && is_numeric($id) && (int)$id > 0) {
            $targetIds[] = (int)$id;
        }

        if (is_array($ids)) {
            foreach ($ids as $val) {
                if (is_numeric($val) && (int)$val > 0) {
                    $targetIds[] = (int)$val;
                }
            }
        }

        if ($allowRange && is_array($idRange)) {
            $start = (int)($idRange['start'] ?? $idRange['min'] ?? 0);
            $end = (int)($idRange['end'] ?? $idRange['max'] ?? 0);
            if ($start > 0 && $end >= $start) {
                $stmt = $this->pdo->prepare("SELECT id FROM `$entity` WHERE id BETWEEN ? AND ? ORDER BY id ASC");
                $stmt->execute([$start, $end]);
                $rangeIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($rangeIds as $rid) {
                    $targetIds[] = (int)$rid;
                }
            }
        }

        if ($allowMapRun && $mapRunId !== null && $mapRunId > 0) {
            $mrStmt = $this->pdo->prepare("SELECT DISTINCT entity_id FROM frames WHERE map_run_id = ? AND entity_type = ? AND entity_id IS NOT NULL");
            $mrStmt->execute([$mapRunId, $entity]);
            $mrIds = $mrStmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($mrIds as $mid) {
                $targetIds[] = (int)$mid;
            }
        }

        return array_values(array_unique($targetIds));
    }

    /**
     * Update a field on one or multiple entity rows.
     */
    public function updateField(
        string $entity,
        int|string|array|null $id = null,
        string $field = '',
        mixed $value = null,
        ?array $ids = null,
        ?array $idRange = null
    ): array {
        $disco = $this->discoverEntity($entity);
        if (!in_array($field, $disco['columns'], true)) {
            throw new Exception("Invalid field '{$field}' for entity '{$entity}'.");
        }

        $directIds = is_array($id) ? $id : $ids;
        $singleId = is_array($id) ? null : $id;
        $targetIds = $this->resolveTargetIds($entity, $singleId, $directIds, $idRange, null, true, false);

        if (empty($targetIds)) {
            throw new Exception("No matching rows found in '{$entity}' to update. Provide an 'id', 'ids' array, or 'id_range'.");
        }

        $inClause = implode(',', array_fill(0, count($targetIds), '?'));
        $stmt = $this->pdo->prepare("UPDATE `$entity` SET `$field` = ? WHERE id IN ($inClause)");
        $stmt->execute(array_merge([$value], $targetIds));
        $affected = $stmt->rowCount();

        return [
            'ok' => true,
            'entity' => $entity,
            'field' => $field,
            'count' => count($targetIds),
            'affected_rows' => $affected,
            'ids' => $targetIds,
            'message' => "Updated field '{$field}' on " . count($targetIds) . " row(s) in '{$entity}'.",
        ];
    }

    /**
     * Create a new entity row and return its ID.
     */
    public function createRow(string $entity, ?string $name = null, array $extraFields = []): int
    {
        $disco = $this->discoverEntity($entity);
        $columns = $disco['columns'];
        $hasName = $disco['hasName'];
        $hasOrder = $disco['hasOrder'];

        $cols = [];
        $vals = [];
        $params = [];

        if ($hasName) {
            $uniqueName = ($name !== null && trim($name) !== '') ? trim($name) : ("New " . ucfirst($entity) . " " . time());
            $cols[] = '`name`';
            $vals[] = ':name';
            $params['name'] = $uniqueName;
        }

        if ($hasOrder) {
            $cols[] = '`order`';
            $vals[] = '0';
        }

        foreach ($extraFields as $f => $v) {
            if (in_array($f, $columns, true) && !in_array($f, ['id', 'created_at', 'updated_at'], true)) {
                $paramKey = "extra_" . preg_replace('/[^a-zA-Z0-9_]/', '', $f);
                $cols[] = "`$f`";
                $vals[] = ":$paramKey";
                $params[$paramKey] = $v;
            }
        }

        if (empty($cols)) {
            $stmt = $this->pdo->prepare("INSERT INTO `$entity` () VALUES ()");
            $stmt->execute();
        } else {
            $stmt = $this->pdo->prepare("INSERT INTO `$entity` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")");
            $stmt->execute($params);
        }

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Duplicate a row, appending ' (Copy)' to name if present, and return new ID.
     */
    public function copyRow(string $entity, int $id): int
    {
        $disco = $this->discoverEntity($entity);
        $columns = $disco['columns'];
        $colsList = implode(", ", array_map(fn($c) => "`$c`", array_filter($columns, fn($c) => $c !== 'id')));

        $stmt = $this->pdo->prepare("SELECT $colsList FROM `$entity` WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new Exception("Row #{$id} not found in '{$entity}'.");
        }

        if (isset($row['name'])) {
            $row['name'] .= ' (Copy)';
        }

        $placeholders = implode(", ", array_fill(0, count($row), '?'));
        $insStmt = $this->pdo->prepare("INSERT INTO `$entity` ($colsList) VALUES ($placeholders)");
        $insStmt->execute(array_values($row));

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Delete entity rows. Strictly requires an explicit list of IDs.
     */
    public function deleteRow(string $entity, int|array|null $id = null, ?array $ids = null): array
    {
        $allowed = $this->getAllowedEntities();
        if (!in_array($entity, $allowed, true)) {
            throw new Exception("Entity '{$entity}' is not an allowed entity.");
        }

        $directIds = is_array($id) ? $id : $ids;
        $singleId = is_array($id) ? null : $id;
        $targetIds = $this->resolveTargetIds($entity, $singleId, $directIds, null, null, false, false);

        if (empty($targetIds)) {
            throw new Exception("Operation 'delete' requires an explicit 'id' or 'ids' array of IDs.");
        }
        if (count($targetIds) > 100) {
            throw new Exception("Batch delete is capped at 100 explicit IDs per operation for safety.");
        }

        $inClause = implode(',', array_fill(0, count($targetIds), '?'));
        $stmt = $this->pdo->prepare("DELETE FROM `$entity` WHERE id IN ($inClause)");
        $stmt->execute($targetIds);
        $deleted = $stmt->rowCount();

        return [
            'ok' => true,
            'operation' => 'delete',
            'count' => count($targetIds),
            'deleted_rows' => $deleted,
            'deleted_ids' => $targetIds,
            'message' => "Deleted " . count($targetIds) . " row(s) from '{$entity}'.",
        ];
    }

    /**
     * Trigger regeneration for one or multiple entity rows.
     */
    public function triggerRegenerate(
        string $entity,
        int|string|null $id = null,
        ?array $ids = null,
        ?array $idRange = null,
        ?int $mapRunId = null
    ): array {
        $disco = $this->discoverEntity($entity);
        if (!$disco['hasRegenerate'] || empty($disco['regenCol'])) {
            throw new Exception("Entity '{$entity}' does not have a regenerate column.");
        }
        $col = $disco['regenCol'];

        $targetIds = $this->resolveTargetIds($entity, $id, $ids, $idRange, $mapRunId, true, true);
        if (empty($targetIds)) {
            throw new Exception("No matching rows found in '{$entity}' to regenerate.");
        }

        $inClause = implode(',', array_fill(0, count($targetIds), '?'));
        $stmt = $this->pdo->prepare("UPDATE `$entity` SET `$col` = 1 WHERE id IN ($inClause)");
        $stmt->execute($targetIds);
        $affected = $stmt->rowCount();

        return [
            'ok' => true,
            'operation' => 'regenerate',
            'count' => count($targetIds),
            'affected_rows' => $affected,
            'ids' => $targetIds,
            'message' => "Flagged " . count($targetIds) . " row(s) in '{$entity}' for regeneration.",
        ];
    }

    /**
     * Batch update row ordering for an entity.
     */
    public function reorderRows(string $entity, array $orderData): bool
    {
        $disco = $this->discoverEntity($entity);
        if (!$disco['hasOrder']) {
            throw new Exception("Entity '{$entity}' does not have an order column.");
        }
        $stmt = $this->pdo->prepare("UPDATE `$entity` SET `order` = :order WHERE id = :id");
        foreach ($orderData as $item) {
            if (isset($item['id'], $item['order'])) {
                $stmt->execute(['order' => (int)$item['order'], 'id' => (int)$item['id']]);
            }
        }
        return true;
    }

    /**
     * Unified management dispatcher for agent tool calling.
     * Enforces explicit ID lists for deletion.
     */
    public function manageEntity(
        string $entity,
        string $operation,
        int|string|null $id = null,
        ?array $ids = null,
        ?array $idRange = null,
        ?int $mapRunId = null
    ): array {
        $op = strtolower(trim($operation));

        switch ($op) {
            case 'delete':
                if (!empty($idRange) || !empty($mapRunId)) {
                    throw new Exception("Operation 'delete' requires an explicit list of IDs ('id' or 'ids' array). Ranges and map_run_id are forbidden for delete for safety.");
                }
                return $this->deleteRow($entity, $id, $ids);

            case 'regenerate':
                return $this->triggerRegenerate($entity, $id, $ids, $idRange, $mapRunId);

            case 'copy':
                if (!empty($idRange) || !empty($mapRunId)) {
                    throw new Exception("Operation 'copy' requires an explicit list of IDs ('id' or 'ids' array). Ranges are not permitted for copy.");
                }
                $targetIds = $this->resolveTargetIds($entity, is_array($id) ? null : $id, is_array($id) ? $id : $ids, null, null, false, false);
                if (empty($targetIds)) {
                    throw new Exception("Operation 'copy' requires an explicit 'id' or 'ids' array.");
                }
                if (count($targetIds) > 50) {
                    throw new Exception("Batch copy is capped at 50 IDs per operation.");
                }
                $createdMap = [];
                foreach ($targetIds as $tid) {
                    $createdMap[$tid] = $this->copyRow($entity, $tid);
                }
                return [
                    'ok' => true,
                    'operation' => 'copy',
                    'count' => count($createdMap),
                    'copied' => $createdMap,
                    'message' => "Copied " . count($createdMap) . " row(s) in '{$entity}'.",
                ];

            default:
                throw new Exception("Unknown operation '{$operation}'. Permitted: 'copy', 'delete', 'regenerate'.");
        }
    }
}