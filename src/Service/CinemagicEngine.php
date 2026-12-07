<?php
// src/Service/CinemagicEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// CINEMAGIC — Episodic Collections & Seasons Engine
// Reusable service class encapsulating cinemagics CRUD, sequence attachment,
// chapter labels, episode reordering, covers, SEO metadata, and social links.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class CinemagicEngine
{
    private PDO $pdo;
    private $spw;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
    }

    private function resolveFrameUrlById(int $frameId): string
    {
        $stmt = $this->pdo->prepare("SELECT filename FROM frames WHERE id = ?");
        $stmt->execute([$frameId]);
        $fn = $stmt->fetchColumn();
        if (!$fn) {
            throw new Exception("Frame #{$frameId} not found.");
        }
        return str_starts_with((string)$fn, '/') ? (string)$fn : ('/' . ltrim((string)$fn, '/'));
    }

    private function encodeSocialLinks(mixed $socialLinks): ?string
    {
        if ($socialLinks === null || $socialLinks === '') {
            return null;
        }
        if (is_string($socialLinks)) {
            $trim = trim($socialLinks);
            if ($trim === '') return null;
            $decoded = json_decode($trim, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                throw new Exception('social_links must be a valid JSON array.');
            }
            return empty($decoded) ? null : json_encode(array_values($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        if (is_array($socialLinks)) {
            return empty($socialLinks) ? null : json_encode(array_values($socialLinks), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        throw new Exception('social_links must be an array or JSON string.');
    }

    // ── Discovery & Inspection ───────────────────────────────────────────────

    public function getAllSimple(): array
    {
        try {
            $stmt = $this->pdo->query("SELECT id, name FROM cinemagics ORDER BY name ASC");
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getSequenceCinemagics(int $sequenceId): array
    {
        if (!$sequenceId) {
            throw new Exception('Sequence ID required.');
        }
        $stmt = $this->pdo->prepare("
            SELECT c.id, c.name, cs.sort_order, cs.chapter_label
            FROM cinemagics c
            JOIN cinemagics_2_sequences cs ON cs.cinemagic_id = c.id
            WHERE cs.sequence_id = ?
            ORDER BY c.name ASC
        ");
        $stmt->execute([$sequenceId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function listCollections(
        string $search = '',
        ?int $sequenceId = null,
        ?int $seriesId = null,
        int $page = 1,
        int $perPage = 30
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $search = trim($search);

        $where = ["1=1"];
        $params = [];

        if ($search !== '') {
            $where[] = "(c.name LIKE ? OR c.description LIKE ? OR c.id = ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = (int)$search;
        }
        if ($sequenceId !== null && $sequenceId > 0) {
            $where[] = "EXISTS (SELECT 1 FROM cinemagics_2_sequences cs_f WHERE cs_f.cinemagic_id = c.id AND cs_f.sequence_id = ?)";
            $params[] = $sequenceId;
        }
        if ($seriesId !== null && $seriesId > 0) {
            $where[] = "EXISTS (SELECT 1 FROM cinemagic_series_2_cinemagics sc_f WHERE sc_f.cinemagic_id = c.id AND sc_f.series_id = ?)";
            $params[] = $seriesId;
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM cinemagics c WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare("
            SELECT c.id, c.name, c.description, c.created_at, c.updated_at,
                   COUNT(DISTINCT cs.sequence_id) AS episode_count
            FROM cinemagics c
            LEFT JOIN cinemagics_2_sequences cs ON cs.cinemagic_id = c.id
            WHERE $whereSql
            GROUP BY c.id
            ORDER BY c.id DESC
            LIMIT $perPage OFFSET $offset
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['episode_count'] = (int)$r['episode_count'];
        }
        unset($r);

        return [
            'ok' => true,
            'data' => $rows,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
            ],
        ];
    }

    public function getCollectionDetails(int $cinemagicId): array
    {
        if (!$cinemagicId) {
            throw new Exception('cinemagic_id is required.');
        }

        $stmt = $this->pdo->prepare("SELECT * FROM cinemagics WHERE id = ?");
        $stmt->execute([$cinemagicId]);
        $cm = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cm) {
            throw new Exception("Cinemagic #{$cinemagicId} not found.");
        }

        $epStmt = $this->pdo->prepare("
            SELECT cs.sequence_id, cs.sort_order, cs.chapter_label,
                   cs.cover_image_url, cs.seo_keywords, cs.seo_description, cs.social_links,
                   ns.name AS sequence_name, ns.description AS sequence_description,
                   JSON_LENGTH(ns.sequence_data) AS item_count
            FROM cinemagics_2_sequences cs
            JOIN narrative_sequences ns ON ns.id = cs.sequence_id
            WHERE cs.cinemagic_id = ?
            ORDER BY cs.sort_order ASC, ns.id ASC
        ");
        $epStmt->execute([$cinemagicId]);
        $episodes = $epStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($episodes as &$ep) {
            $ep['sequence_id'] = (int)$ep['sequence_id'];
            $ep['sort_order'] = (int)$ep['sort_order'];
            $ep['item_count'] = (int)($ep['item_count'] ?? 0);
            $ep['social_links'] = !empty($ep['social_links']) ? (json_decode((string)$ep['social_links'], true) ?: []) : [];
        }
        unset($ep);

        $serStmt = $this->pdo->prepare("
            SELECT s.id AS series_id, s.title AS series_title, sc.sort_order, sc.season_id, sc.cover_image_url
            FROM cinemagic_series_2_cinemagics sc
            JOIN cinemagic_series s ON s.id = sc.series_id
            WHERE sc.cinemagic_id = ?
            ORDER BY s.id ASC
        ");
        $serStmt->execute([$cinemagicId]);
        $seriesLinks = $serStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'ok' => true,
            'cinemagic' => [
                'id' => (int)$cm['id'],
                'name' => $cm['name'],
                'description' => $cm['description'],
                'created_at' => $cm['created_at'],
                'updated_at' => $cm['updated_at'],
            ],
            'series_memberships' => $seriesLinks,
            'episode_count' => count($episodes),
            'episodes' => $episodes,
        ];
    }

    // ── Collection CRUD ──────────────────────────────────────────────────────

    public function createCinemagic(
        string $name,
        string $description = '',
        int $sequenceId = 0,
        string $chapterLabel = '',
        ?array $episodes = null
    ): array {
        $name = trim($name);
        if ($name === '') {
            throw new Exception('Name required');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO cinemagics (name, description) VALUES (?, ?)");
            $stmt->execute([$name, $description]);
            $newCmId = (int)$this->pdo->lastInsertId();

            $attachedCount = 0;
            if ($sequenceId > 0) {
                $this->attachEpisodeInternal($newCmId, $sequenceId, null, $chapterLabel);
                $attachedCount++;
            }
            if (is_array($episodes) && !empty($episodes)) {
                foreach ($episodes as $ep) {
                    if (is_numeric($ep) && (int)$ep > 0) {
                        $this->attachEpisodeInternal($newCmId, (int)$ep, null, '');
                        $attachedCount++;
                    } elseif (is_array($ep) && !empty($ep['sequence_id'])) {
                        $this->attachEpisodeInternal(
                            $newCmId,
                            (int)$ep['sequence_id'],
                            isset($ep['sort_order']) ? (int)$ep['sort_order'] : null,
                            (string)($ep['chapter_label'] ?? ''),
                            $ep['cover_image_url'] ?? null,
                            isset($ep['cover_frame_id']) ? (int)$ep['cover_frame_id'] : null,
                            $ep['seo_keywords'] ?? null,
                            $ep['seo_description'] ?? null,
                            $ep['social_links'] ?? null
                        );
                        $attachedCount++;
                    }
                }
            }

            $this->pdo->commit();
            return [
                'success' => true,
                'cinemagic_id' => $newCmId,
                'name' => $name,
                'attached_episodes' => $attachedCount,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function editCinemagic(int $cinemagicId, ?string $name = null, ?string $description = null): array
    {
        if (!$cinemagicId) {
            throw new Exception('cinemagic_id is required.');
        }
        $chk = $this->pdo->prepare("SELECT id FROM cinemagics WHERE id = ?");
        $chk->execute([$cinemagicId]);
        if (!$chk->fetchColumn()) {
            throw new Exception("Cinemagic #{$cinemagicId} not found.");
        }

        $fields = [];
        $params = [];
        if ($name !== null) {
            $trimmed = trim($name);
            if ($trimmed === '') {
                throw new Exception('Cinemagic name cannot be empty.');
            }
            $fields[] = "name = ?";
            $params[] = $trimmed;
        }
        if ($description !== null) {
            $fields[] = "description = ?";
            $params[] = $description;
        }
        if (empty($fields)) {
            throw new Exception('Provide name and/or description to update.');
        }

        $params[] = $cinemagicId;
        $stmt = $this->pdo->prepare("UPDATE cinemagics SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($params);

        return ['ok' => true, 'cinemagic_id' => $cinemagicId];
    }

    public function deleteCinemagic(int $cinemagicId): array
    {
        if (!$cinemagicId) {
            throw new Exception('cinemagic_id is required.');
        }
        $stmt = $this->pdo->prepare("DELETE FROM cinemagics WHERE id = ?");
        $stmt->execute([$cinemagicId]);
        if ($stmt->rowCount() === 0) {
            throw new Exception("Cinemagic #{$cinemagicId} not found.");
        }
        return ['ok' => true, 'deleted_cinemagic_id' => $cinemagicId];
    }

    // ── Episode / Sequence Assignment & Metadata ─────────────────────────────

    private function attachEpisodeInternal(
        int $cinemagicId,
        int $sequenceId,
        ?int $sortOrder = null,
        string $chapterLabel = '',
        ?string $coverImageUrl = null,
        ?int $coverFrameId = null,
        ?string $seoKeywords = null,
        ?string $seoDescription = null,
        mixed $socialLinks = null
    ): void {
        $chkCm = $this->pdo->prepare("SELECT id FROM cinemagics WHERE id = ?");
        $chkCm->execute([$cinemagicId]);
        if (!$chkCm->fetchColumn()) {
            throw new Exception("Cinemagic #{$cinemagicId} not found.");
        }

        $chkSeq = $this->pdo->prepare("SELECT id FROM narrative_sequences WHERE id = ?");
        $chkSeq->execute([$sequenceId]);
        if (!$chkSeq->fetchColumn()) {
            throw new Exception("Sequence #{$sequenceId} not found.");
        }

        if ($sortOrder === null) {
            $maxStmt = $this->pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) FROM cinemagics_2_sequences WHERE cinemagic_id = ?");
            $maxStmt->execute([$cinemagicId]);
            $sortOrder = (int)$maxStmt->fetchColumn() + 1;
        }

        $label = trim($chapterLabel);
        $resolvedCover = $coverImageUrl !== null ? trim($coverImageUrl) : null;
        if ($coverFrameId !== null && $coverFrameId > 0) {
            $resolvedCover = $this->resolveFrameUrlById($coverFrameId);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO cinemagics_2_sequences
                (cinemagic_id, sequence_id, sort_order, chapter_label, cover_image_url, seo_keywords, seo_description, social_links)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                sort_order = VALUES(sort_order),
                chapter_label = COALESCE(VALUES(chapter_label), chapter_label),
                cover_image_url = COALESCE(VALUES(cover_image_url), cover_image_url),
                seo_keywords = COALESCE(VALUES(seo_keywords), seo_keywords),
                seo_description = COALESCE(VALUES(seo_description), seo_description),
                social_links = COALESCE(VALUES(social_links), social_links)
        ");
        $stmt->execute([
            $cinemagicId,
            $sequenceId,
            $sortOrder,
            $label !== '' ? $label : null,
            ($resolvedCover !== null && $resolvedCover !== '') ? $resolvedCover : null,
            $seoKeywords !== null ? trim($seoKeywords) : null,
            $seoDescription !== null ? trim($seoDescription) : null,
            $socialLinks !== null ? $this->encodeSocialLinks($socialLinks) : null,
        ]);
    }

    public function assignToCinemagic(int $cinemagicId, int $sequenceId, int $sortOrder = 0, string $chapterLabel = ''): array
    {
        if (!$cinemagicId || !$sequenceId) {
            throw new Exception('cinemagic_id and sequence_id required');
        }
        $label = trim($chapterLabel);
        $stmt = $this->pdo->prepare("
            INSERT INTO cinemagics_2_sequences (cinemagic_id, sequence_id, sort_order, chapter_label)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order), chapter_label = VALUES(chapter_label)
        ");
        $stmt->execute([$cinemagicId, $sequenceId, $sortOrder, $label !== '' ? $label : null]);
        return ['success' => true];
    }

    public function removeFromCinemagic(int $cinemagicId, int $sequenceId): array
    {
        if (!$cinemagicId || !$sequenceId) {
            throw new Exception('cinemagic_id and sequence_id required');
        }
        $stmt = $this->pdo->prepare("DELETE FROM cinemagics_2_sequences WHERE cinemagic_id = ? AND sequence_id = ?");
        $stmt->execute([$cinemagicId, $sequenceId]);
        return ['success' => true, 'deleted_rows' => $stmt->rowCount()];
    }

    public function reorderCinemagicSequences(int $cinemagicId, array|string $order): array
    {
        if (!$cinemagicId || $order === '' || $order === []) {
            throw new Exception('cinemagic_id and order required');
        }

        $rawIds = is_string($order) ? explode(',', $order) : $order;
        $ids = array_values(array_map('intval', array_filter($rawIds, fn($v) => is_numeric($v) && (int)$v > 0)));
        if (empty($ids)) {
            throw new Exception('No valid IDs in order');
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw new Exception('Order contains duplicate sequence_ids.');
        }

        $this->pdo->beginTransaction();
        try {
            $curStmt = $this->pdo->prepare("SELECT sequence_id FROM cinemagics_2_sequences WHERE cinemagic_id = ?");
            $curStmt->execute([$cinemagicId]);
            $existing = array_map('intval', $curStmt->fetchAll(PDO::FETCH_COLUMN));

            if (count($ids) !== count($existing)) {
                throw new Exception('Order count (' . count($ids) . ') does not match attached episodes (' . count($existing) . ').');
            }
            $existingSet = array_flip($existing);
            foreach ($ids as $sid) {
                if (!isset($existingSet[$sid])) {
                    throw new Exception("Sequence #{$sid} is not attached to Cinemagic #{$cinemagicId}.");
                }
            }

            $stmt = $this->pdo->prepare("UPDATE cinemagics_2_sequences SET sort_order = ? WHERE cinemagic_id = ? AND sequence_id = ?");
            foreach ($ids as $i => $seqId) {
                $stmt->execute([$i, $cinemagicId, $seqId]);
            }
            $this->pdo->commit();
            return ['success' => true, 'count' => count($ids)];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateEpisodeMeta(
        int $cinemagicId,
        int $sequenceId,
        ?string $chapterLabel = null,
        ?string $coverImageUrl = null,
        ?int $coverFrameId = null,
        ?string $seoKeywords = null,
        ?string $seoDescription = null,
        mixed $socialLinks = null,
        ?int $sortOrder = null
    ): array {
        $chk = $this->pdo->prepare("SELECT 1 FROM cinemagics_2_sequences WHERE cinemagic_id = ? AND sequence_id = ?");
        $chk->execute([$cinemagicId, $sequenceId]);
        if (!$chk->fetchColumn()) {
            throw new Exception("Sequence #{$sequenceId} is not assigned to Cinemagic #{$cinemagicId}.");
        }

        $fields = [];
        $params = [];

        if ($chapterLabel !== null) {
            $fields[] = "chapter_label = ?";
            $t = trim($chapterLabel);
            $params[] = $t !== '' ? $t : null;
        }
        if ($coverFrameId !== null && $coverFrameId > 0) {
            $fields[] = "cover_image_url = ?";
            $params[] = $this->resolveFrameUrlById($coverFrameId);
        } elseif ($coverImageUrl !== null) {
            $fields[] = "cover_image_url = ?";
            $c = trim($coverImageUrl);
            $params[] = $c !== '' ? $c : null;
        }
        if ($seoKeywords !== null) {
            $fields[] = "seo_keywords = ?";
            $params[] = trim($seoKeywords) !== '' ? trim($seoKeywords) : null;
        }
        if ($seoDescription !== null) {
            $fields[] = "seo_description = ?";
            $params[] = trim($seoDescription) !== '' ? trim($seoDescription) : null;
        }
        if ($socialLinks !== null) {
            $fields[] = "social_links = ?";
            $params[] = $this->encodeSocialLinks($socialLinks);
        }
        if ($sortOrder !== null) {
            $fields[] = "sort_order = ?";
            $params[] = $sortOrder;
        }

        if (empty($fields)) {
            throw new Exception('No metadata fields provided to update.');
        }

        $params[] = $cinemagicId;
        $params[] = $sequenceId;
        $stmt = $this->pdo->prepare("UPDATE cinemagics_2_sequences SET " . implode(', ', $fields) . " WHERE cinemagic_id = ? AND sequence_id = ?");
        $stmt->execute($params);

        return ['ok' => true, 'cinemagic_id' => $cinemagicId, 'sequence_id' => $sequenceId];
    }

    // ── Unified Agent Dispatchers ────────────────────────────────────────────

    public function manageCollection(
        string $operation,
        ?int $cinemagicId = null,
        ?string $name = null,
        ?string $description = null,
        ?int $sequenceId = null,
        ?string $chapterLabel = null,
        ?array $episodes = null
    ): array {
        $op = strtolower(trim($operation));
        switch ($op) {
            case 'create':
                return $this->createCinemagic(
                    (string)$name,
                    (string)($description ?? ''),
                    (int)($sequenceId ?? 0),
                    (string)($chapterLabel ?? ''),
                    $episodes
                );

            case 'edit':
                return $this->editCinemagic((int)$cinemagicId, $name, $description);

            case 'delete':
                return $this->deleteCinemagic((int)$cinemagicId);

            default:
                throw new Exception("Unknown manageCollection operation '{$operation}'. Permitted: create, edit, delete.");
        }
    }

    public function manageEpisodes(
        int $cinemagicId,
        string $operation,
        ?int $sequenceId = null,
        ?array $sequenceIds = null,
        ?array $episodes = null,
        ?string $chapterLabel = null,
        ?int $sortOrder = null,
        ?string $coverImageUrl = null,
        ?int $coverFrameId = null,
        ?string $seoKeywords = null,
        ?string $seoDescription = null,
        mixed $socialLinks = null,
        mixed $order = null
    ): array {
        if (!$cinemagicId) {
            throw new Exception('cinemagic_id is required.');
        }
        $op = strtolower(trim($operation));

        switch ($op) {
            case 'assign':
                $list = (is_array($episodes) && !empty($episodes)) ? $episodes : [[
                    'sequence_id' => $sequenceId,
                    'chapter_label' => $chapterLabel,
                    'sort_order' => $sortOrder,
                    'cover_image_url' => $coverImageUrl,
                    'cover_frame_id' => $coverFrameId,
                    'seo_keywords' => $seoKeywords,
                    'seo_description' => $seoDescription,
                    'social_links' => $socialLinks,
                ]];

                $this->pdo->beginTransaction();
                try {
                    $assigned = [];
                    foreach ($list as $ep) {
                        if (!is_array($ep) || empty($ep['sequence_id'])) {
                            throw new Exception('Each episode entry requires sequence_id.');
                        }
                        $sid = (int)$ep['sequence_id'];
                        $this->attachEpisodeInternal(
                            $cinemagicId,
                            $sid,
                            isset($ep['sort_order']) ? (int)$ep['sort_order'] : null,
                            (string)($ep['chapter_label'] ?? ''),
                            $ep['cover_image_url'] ?? null,
                            isset($ep['cover_frame_id']) ? (int)$ep['cover_frame_id'] : null,
                            $ep['seo_keywords'] ?? null,
                            $ep['seo_description'] ?? null,
                            $ep['social_links'] ?? null
                        );
                        $assigned[] = $sid;
                    }
                    $this->pdo->commit();
                    return ['ok' => true, 'operation' => 'assign', 'cinemagic_id' => $cinemagicId, 'assigned_sequence_ids' => $assigned];
                } catch (\Throwable $e) {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                    throw $e;
                }

            case 'remove':
                $targets = [];
                if ($sequenceId !== null && $sequenceId > 0) $targets[] = $sequenceId;
                if (is_array($sequenceIds)) {
                    foreach ($sequenceIds as $sid) {
                        if ((int)$sid > 0) $targets[] = (int)$sid;
                    }
                }
                $targets = array_values(array_unique($targets));
                if (empty($targets)) {
                    throw new Exception("Operation 'remove' requires sequence_id or sequence_ids.");
                }

                $in = implode(',', array_fill(0, count($targets), '?'));
                $stmt = $this->pdo->prepare("DELETE FROM cinemagics_2_sequences WHERE cinemagic_id = ? AND sequence_id IN ($in)");
                $stmt->execute(array_merge([$cinemagicId], $targets));
                if ($stmt->rowCount() === 0) {
                    throw new Exception("None of the specified sequence_id(s) were attached to Cinemagic #{$cinemagicId}.");
                }
                return ['ok' => true, 'operation' => 'remove', 'removed_rows' => $stmt->rowCount()];

            case 'reorder':
                return $this->reorderCinemagicSequences($cinemagicId, $order ?? []);

            case 'update_meta':
                $list = (is_array($episodes) && !empty($episodes)) ? $episodes : [[
                    'sequence_id' => $sequenceId,
                    'chapter_label' => $chapterLabel,
                    'sort_order' => $sortOrder,
                    'cover_image_url' => $coverImageUrl,
                    'cover_frame_id' => $coverFrameId,
                    'seo_keywords' => $seoKeywords,
                    'seo_description' => $seoDescription,
                    'social_links' => $socialLinks,
                ]];

                $this->pdo->beginTransaction();
                try {
                    $updated = [];
                    foreach ($list as $ep) {
                        if (!is_array($ep) || empty($ep['sequence_id'])) {
                            throw new Exception('Each update_meta entry requires sequence_id.');
                        }
                        $sid = (int)$ep['sequence_id'];
                        $this->updateEpisodeMeta(
                            $cinemagicId,
                            $sid,
                            $ep['chapter_label'] ?? null,
                            $ep['cover_image_url'] ?? null,
                            isset($ep['cover_frame_id']) ? (int)$ep['cover_frame_id'] : null,
                            $ep['seo_keywords'] ?? null,
                            $ep['seo_description'] ?? null,
                            $ep['social_links'] ?? null,
                            isset($ep['sort_order']) ? (int)$ep['sort_order'] : null
                        );
                        $updated[] = $sid;
                    }
                    $this->pdo->commit();
                    return ['ok' => true, 'operation' => 'update_meta', 'cinemagic_id' => $cinemagicId, 'updated_sequence_ids' => $updated];
                } catch (\Throwable $e) {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                    throw $e;
                }

            default:
                throw new Exception("Unknown manageEpisodes operation '{$operation}'. Permitted: assign, remove, reorder, update_meta.");
        }
    }
}
