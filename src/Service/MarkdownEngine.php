<?php
// src/Service/MarkdownEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// MARKDOWN — Documentations, Categories & TTS Audio Trigger Engine
// Reusable service class for documentations & documentation_categories.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class MarkdownEngine
{
    private PDO $pdo;
    private $spw;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
    }

    public function listDocs(
        string $search = '',
        ?int $categoryId = null,
        string $sort = 'created_desc',
        int $page = 1,
        int $perPage = 30,
        bool $includeCategories = false
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $search = trim($search);

        $where = ["d.is_active = 1"];
        $params = [];

        if ($search !== '') {
            $where[] = "(d.name LIKE ? OR d.content LIKE ? OR d.description LIKE ? OR d.keywords LIKE ? OR d.id = ?)";
            $term = "%$search%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = (int)$search;
        }

        if ($categoryId !== null) {
            if ($categoryId === 0) {
                $where[] = "d.category_id IS NULL";
            } elseif ($categoryId > 0) {
                $where[] = "d.category_id = ?";
                $params[] = $categoryId;
            }
        }

        $orderSql = match ($sort) {
            'created_asc'  => 'd.created_at ASC',
            'updated_desc' => 'd.updated_at DESC',
            'name_asc'     => 'd.name ASC',
            'name_desc'    => 'd.name DESC',
            default        => 'd.created_at DESC',
        };

        $whereSql = implode(' AND ', $where);
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM documentations d WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare("
            SELECT d.id, d.name, d.desc_short, d.keywords, d.category_id, c.name AS category_name,
                   d.target_collection, d.regenerate_audios, d.created_at, d.updated_at,
                   CHAR_LENGTH(d.content) AS content_chars
            FROM documentations d
            LEFT JOIN documentation_categories c ON c.id = d.category_id
            WHERE $whereSql
            ORDER BY $orderSql
            LIMIT $perPage OFFSET $offset
        ");
        $stmt->execute($params);
        $docs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($docs as &$d) {
            $d['id'] = (int)$d['id'];
            $d['category_id'] = $d['category_id'] !== null ? (int)$d['category_id'] : null;
            $d['regenerate_audios'] = (int)$d['regenerate_audios'];
            $d['content_chars'] = (int)($d['content_chars'] ?? 0);
        }
        unset($d);

        $out = [
            'ok' => true,
            'data' => $docs,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
        if ($includeCategories) {
            $cats = $this->pdo->query("SELECT id, name FROM documentation_categories ORDER BY name ASC");
            $out['categories'] = $cats ? $cats->fetchAll(PDO::FETCH_ASSOC) : [];
        }
        return $out;
    }

    public function getDoc(int $docId, bool $includeContent = true): array
    {
        if (!$docId) {
            throw new Exception('doc_id is required.');
        }

        $cols = $includeContent
            ? "d.*, c.name AS category_name"
            : "d.id, d.name, d.description, d.desc_short, d.keywords, d.type, d.category_id, d.target_collection, d.is_active, d.created_at, d.updated_at, d.regenerate_audios, c.name AS category_name";

        $stmt = $this->pdo->prepare("
            SELECT $cols
            FROM documentations d
            LEFT JOIN documentation_categories c ON c.id = d.category_id
            WHERE d.id = ? AND d.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$docId]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) {
            throw new Exception("Markdown document #{$docId} not found.");
        }

        $latestAudio = null;
        try {
            $tblCheck = $this->pdo->query("SHOW TABLES LIKE 'audios_2_documentations'");
            if ($tblCheck && $tblCheck->rowCount() > 0) {
                $aStmt = $this->pdo->prepare("
                    SELECT a.id, a.filename, a.created_at
                    FROM audios a
                    JOIN audios_2_documentations m ON a.id = m.from_id
                    WHERE m.to_id = ?
                    ORDER BY a.created_at DESC, a.id DESC
                    LIMIT 1
                ");
                $aStmt->execute([$docId]);
                $latestAudio = $aStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        } catch (\Throwable $e) {}

        $doc['id'] = (int)$doc['id'];
        $doc['category_id'] = $doc['category_id'] !== null ? (int)$doc['category_id'] : null;
        $doc['regenerate_audios'] = (int)$doc['regenerate_audios'];

        return [
            'ok' => true,
            'document' => $doc,
            'latest_audio' => $latestAudio,
        ];
    }

    public function saveDoc(
        string $operation = 'save',
        ?int $docId = null,
        ?string $name = null,
        ?string $content = null,
        ?string $description = null,
        ?string $descShort = null,
        ?string $keywords = null,
        ?int $categoryId = null,
        ?string $targetCollection = null,
        ?string $categoryName = null
    ): array {
        $op = strtolower(trim($operation));

        if ($op === 'create_category') {
            $cName = trim((string)($categoryName ?: $name));
            if ($cName === '') throw new Exception('category_name is required.');
            $chk = $this->pdo->prepare("SELECT id FROM documentation_categories WHERE name = ?");
            $chk->execute([$cName]);
            $existingId = $chk->fetchColumn();
            if ($existingId) {
                return ['ok' => true, 'operation' => 'create_category', 'category_id' => (int)$existingId, 'name' => $cName, 'already_existed' => true];
            }
            $ins = $this->pdo->prepare("INSERT INTO documentation_categories (name) VALUES (?)");
            $ins->execute([$cName]);
            return ['ok' => true, 'operation' => 'create_category', 'category_id' => (int)$this->pdo->lastInsertId(), 'name' => $cName];
        }

        if ($op === 'delete') {
            if (!$docId) throw new Exception('doc_id is required for delete.');
            $stmt = $this->pdo->prepare("UPDATE documentations SET is_active = 0 WHERE id = ? AND is_active = 1");
            $stmt->execute([$docId]);
            if ($stmt->rowCount() === 0) {
                throw new Exception("Markdown document #{$docId} not found.");
            }
            return ['ok' => true, 'operation' => 'delete', 'deleted_doc_id' => $docId];
        }

        if ($op !== 'save' && $op !== 'create' && $op !== 'edit') {
            throw new Exception("Unknown saveDoc operation '{$operation}'. Permitted: save, create, edit, delete, create_category.");
        }

        if ($docId !== null && $docId > 0) {
            $curStmt = $this->pdo->prepare("SELECT * FROM documentations WHERE id = ? AND is_active = 1");
            $curStmt->execute([$docId]);
            $existing = $curStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                throw new Exception("Markdown document #{$docId} not found.");
            }

            $finalName = $name !== null ? trim($name) : $existing['name'];
            if ($finalName === '') throw new Exception('Document name cannot be empty.');
            $finalContent = $content !== null ? $content : ($existing['content'] ?? '');
            $finalDesc = $description !== null ? $description : ($existing['description'] ?? '');
            $finalDescShort = $descShort !== null ? $descShort : ($existing['desc_short'] ?? '');
            $finalKeywords = $keywords !== null ? $keywords : ($existing['keywords'] ?? '');
            $finalCatId = $categoryId !== null ? ($categoryId > 0 ? $categoryId : null) : $existing['category_id'];
            $finalTargetCol = $targetCollection !== null ? (trim($targetCollection) !== '' ? trim($targetCollection) : null) : $existing['target_collection'];

            $upd = $this->pdo->prepare("
                UPDATE documentations
                SET name = ?, content = ?, description = ?, desc_short = ?, keywords = ?, category_id = ?, target_collection = ?
                WHERE id = ?
            ");
            $upd->execute([$finalName, $finalContent, $finalDesc, $finalDescShort, $finalKeywords, $finalCatId, $finalTargetCol, $docId]);

            return ['ok' => true, 'operation' => 'updated', 'doc_id' => $docId, 'name' => $finalName];
        }

        $finalName = trim((string)($name ?: 'Untitled Doc'));
        $finalCatId = ($categoryId !== null && $categoryId > 0) ? $categoryId : null;
        $finalTargetCol = ($targetCollection !== null && trim($targetCollection) !== '') ? trim($targetCollection) : null;

        $ins = $this->pdo->prepare("
            INSERT INTO documentations (name, content, description, desc_short, keywords, category_id, target_collection, type)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'md')
        ");
        $ins->execute([
            $finalName,
            $content ?? '',
            $description ?? '',
            $descShort ?? '',
            $keywords ?? '',
            $finalCatId,
            $finalTargetCol,
        ]);

        return [
            'ok' => true,
            'operation' => 'created',
            'doc_id' => (int)$this->pdo->lastInsertId(),
            'name' => $finalName,
        ];
    }

    public function triggerAudio(
        ?int $docId = null,
        ?array $docIds = null,
        int $state = 1,
        bool $runScheduler = false,
        int $schedulerTaskId = 40
    ): array {
        $targets = [];
        if ($docId !== null && $docId > 0) $targets[] = $docId;
        if (is_array($docIds)) {
            foreach ($docIds as $did) {
                if ((int)$did > 0) $targets[] = (int)$did;
            }
        }
        $targets = array_values(array_unique($targets));
        if (empty($targets)) {
            throw new Exception('Provide doc_id or doc_ids to flag for audio generation.');
        }

        $flagVal = $state ? 1 : 0;
        $in = implode(',', array_fill(0, count($targets), '?'));
        $stmt = $this->pdo->prepare("UPDATE documentations SET regenerate_audios = ? WHERE id IN ($in) AND is_active = 1");
        $stmt->execute(array_merge([$flagVal], $targets));
        $affected = $stmt->rowCount();

        $schedulerTriggered = false;
        $schedulerNote = null;

        if ($runScheduler && $flagVal === 1) {
            try {
                $colsStmt = $this->pdo->query("SHOW COLUMNS FROM scheduled_tasks");
                $cols = $colsStmt ? $colsStmt->fetchAll(PDO::FETCH_COLUMN) : [];
                if (in_array('run_now', $cols, true)) {
                    $uStmt = $this->pdo->prepare("UPDATE scheduled_tasks SET run_now = 1 WHERE id = ?");
                    $uStmt->execute([$schedulerTaskId]);
                    $schedulerTriggered = ($uStmt->rowCount() > 0);
                    $schedulerNote = $schedulerTriggered
                        ? "Flagged scheduled_tasks #{$schedulerTaskId} (run_now = 1)."
                        : "scheduled_tasks #{$schedulerTaskId} not found or already queued.";
                } elseif (in_array('next_run', $cols, true)) {
                    $uStmt = $this->pdo->prepare("UPDATE scheduled_tasks SET next_run = NOW() WHERE id = ?");
                    $uStmt->execute([$schedulerTaskId]);
                    $schedulerTriggered = true;
                    $schedulerNote = "Set next_run = NOW() on scheduled_tasks #{$schedulerTaskId}.";
                } else {
                    $schedulerNote = 'scheduled_tasks table has no run_now/next_run column; document(s) flagged only.';
                }
            } catch (\Throwable $e) {
                $schedulerNote = 'Could not trigger scheduler directly: ' . $e->getMessage();
            }
        }

        return [
            'ok' => true,
            'flagged_doc_ids' => $targets,
            'affected_rows' => $affected,
            'regenerate_audios' => $flagVal,
            'scheduler_triggered' => $schedulerTriggered,
            'scheduler_note' => $schedulerNote,
        ];
    }
}
