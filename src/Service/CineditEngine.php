<?php
// src/Service/CineditEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// CINEDIT — Cinemagic Editor Engine (Captions, Sequence Overlays, Fuki, Langs)
// Reusable service class encapsulating multilingual narrative text blocks
// (sketch_overlay_texts), sequence title/desc overrides (sequence_overlay_texts),
// positioned comic speech bubbles (fuki_texts), and system_languages.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class CineditEngine
{
    private PDO $pdo;
    private $spw;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
    }

    private function normalizeLang(string $lang): string
    {
        $code = strtolower(trim($lang));
        if (!preg_match('/^[a-z]{2}$/', $code)) {
            throw new Exception("Valid 2-letter language code is required (got '{$lang}').");
        }
        return $code;
    }

    // ── System Languages CRUD ────────────────────────────────────────────────

    public function getLanguages(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM system_languages ORDER BY is_main DESC, code ASC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function saveLanguage(string $code, string $name): array
    {
        $code = $this->normalizeLang($code);
        $name = trim($name);
        if ($name === '') {
            throw new Exception('Language name is required.');
        }
        $stmt = $this->pdo->prepare("INSERT INTO system_languages (code, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = ?");
        $stmt->execute([$code, $name, $name]);
        return ['success' => true, 'code' => $code, 'name' => $name];
    }

    public function deleteLanguage(string $code): array
    {
        $code = $this->normalizeLang($code);
        if ($code === 'en') {
            throw new Exception('Cannot delete main language (en).');
        }
        $stmt = $this->pdo->prepare("DELETE FROM system_languages WHERE code = ?");
        $stmt->execute([$code]);
        if ($stmt->rowCount() === 0) {
            throw new Exception("Language '{$code}' not found.");
        }
        return ['success' => true, 'deleted_code' => $code];
    }

    public function manageLanguages(string $operation, ?string $code = null, ?string $name = null): array
    {
        $op = strtolower(trim($operation));
        switch ($op) {
            case 'list':
                return ['ok' => true, 'languages' => $this->getLanguages()];
            case 'save':
                return $this->saveLanguage((string)$code, (string)$name);
            case 'delete':
                return $this->deleteLanguage((string)$code);
            default:
                throw new Exception("Unknown manageLanguages operation '{$operation}'. Permitted: list, save, delete.");
        }
    }

    // ── Sequence Overlays (1:1 per sequence per language) ────────────────────

    public function getSequenceOverlay(int $sequenceId, string $lang = 'en'): array
    {
        if (!$sequenceId) {
            throw new Exception('sequence_id required');
        }
        $lang = $this->normalizeLang($lang);

        $stmt = $this->pdo->prepare("SELECT name_overlay, description_overlay FROM sequence_overlay_texts WHERE sequence_id = ? AND language_code = ?");
        $stmt->execute([$sequenceId, $lang]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'success' => true,
            'sequence_id' => $sequenceId,
            'language_code' => $lang,
            'name_overlay' => $row['name_overlay'] ?? '',
            'description_overlay' => $row['description_overlay'] ?? '',
        ];
    }

    public function saveSequenceOverlay(int $sequenceId, string $lang = 'en', ?string $nameOverlay = '', ?string $descriptionOverlay = ''): array
    {
        if (!$sequenceId) {
            throw new Exception('sequence_id required');
        }
        $lang = $this->normalizeLang($lang);

        $chk = $this->pdo->prepare("SELECT id FROM narrative_sequences WHERE id = ?");
        $chk->execute([$sequenceId]);
        if (!$chk->fetchColumn()) {
            throw new Exception("Sequence #{$sequenceId} not found.");
        }

        $nameTrim = $nameOverlay !== null ? trim($nameOverlay) : '';
        $descTrim = $descriptionOverlay !== null ? trim($descriptionOverlay) : '';

        $stmt = $this->pdo->prepare("
            INSERT INTO sequence_overlay_texts (sequence_id, language_code, name_overlay, description_overlay)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                name_overlay = VALUES(name_overlay),
                description_overlay = VALUES(description_overlay)
        ");
        $stmt->execute([$sequenceId, $lang, $nameTrim !== '' ? $nameTrim : null, $descTrim !== '' ? $descTrim : null]);

        return [
            'success' => true,
            'sequence_id' => $sequenceId,
            'language_code' => $lang,
            'name_overlay' => $nameTrim !== '' ? $nameTrim : null,
            'description_overlay' => $descTrim !== '' ? $descTrim : null,
        ];
    }

    // ── Inspection (Sequence Overlays + Sketch Blocks + Fuki) ────────────────

    public function getSequenceOverlays(
        ?int $sequenceId = null,
        ?array $sketchIds = null,
        string $lang = 'en',
        bool $includeFuki = true,
        bool $includeLanguages = false,
        int $offset = 0,
        int $limit = 50
    ): array {
        $lang = $this->normalizeLang($lang);
        $offset = max(0, $offset);
        $limit = max(1, min(150, $limit));

        $seqInfo = null;
        $seqOverlayEn = null;
        $seqOverlayLang = null;
        $orderedSketchIds = [];

        if ($sequenceId !== null && $sequenceId > 0) {
            $stmt = $this->pdo->prepare("SELECT id, name, description, sequence_data FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$sequenceId]);
            $seq = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$seq) {
                throw new Exception("Sequence #{$sequenceId} not found.");
            }
            $seqInfo = [
                'id' => (int)$seq['id'],
                'name' => $seq['name'],
                'description' => $seq['description'],
            ];

            $seqOverlayEn = $this->getSequenceOverlay($sequenceId, 'en');
            if ($lang !== 'en') {
                $seqOverlayLang = $this->getSequenceOverlay($sequenceId, $lang);
            }

            $rawItems = json_decode($seq['sequence_data'] ?? '[]', true) ?: [];
            $seqInfo['total_items'] = count($rawItems);
            $slice = array_slice($rawItems, $offset, $limit, true);
            foreach ($slice as $it) {
                $sid = is_array($it) ? (int)($it['sketch_id'] ?? 0) : (int)$it;
                if ($sid > 0) {
                    $orderedSketchIds[] = $sid;
                }
            }
            $orderedSketchIds = array_values(array_unique($orderedSketchIds));
        } elseif (is_array($sketchIds) && !empty($sketchIds)) {
            $orderedSketchIds = array_values(array_unique(array_filter(array_map('intval', $sketchIds), fn($v) => $v > 0)));
            $orderedSketchIds = array_slice($orderedSketchIds, $offset, $limit);
        } else {
            throw new Exception('Provide either sequence_id or sketch_ids.');
        }

        $sketchNames = [];
        $enOverlays = [];
        $langOverlays = [];
        $fukiBySketch = [];

        if (!empty($orderedSketchIds)) {
            $in = implode(',', array_fill(0, count($orderedSketchIds), '?'));

            $sStmt = $this->pdo->prepare("SELECT id, name FROM sketches WHERE id IN ($in)");
            $sStmt->execute($orderedSketchIds);
            foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $sketchNames[(int)$s['id']] = $s['name'];
            }

            $oStmt = $this->pdo->prepare("
                SELECT id, sketch_id, text_content, language_code, display_order
                FROM sketch_overlay_texts
                WHERE sketch_id IN ($in) AND language_code IN ('en', ?)
                ORDER BY display_order ASC, id ASC
            ");
            $oStmt->execute(array_merge($orderedSketchIds, [$lang]));
            foreach ($oStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $sid = (int)$r['sketch_id'];
                $dOrd = (int)$r['display_order'];
                if ($r['language_code'] === 'en') {
                    $enOverlays[$sid][] = [
                        'overlay_id' => (int)$r['id'],
                        'display_order' => $dOrd,
                        'text_content' => $r['text_content'],
                    ];
                } else {
                    $langOverlays[$sid][$dOrd] = [
                        'overlay_id' => (int)$r['id'],
                        'display_order' => $dOrd,
                        'text_content' => $r['text_content'],
                    ];
                }
            }

            if ($includeFuki) {
                if ($sequenceId) {
                    $fStmt = $this->pdo->prepare("
                        SELECT * FROM fuki_texts
                        WHERE sequence_id = ? AND sketch_id IN ($in) AND language_code IN ('en', ?)
                        ORDER BY id ASC
                    ");
                    $fStmt->execute(array_merge([$sequenceId], $orderedSketchIds, [$lang]));
                } else {
                    $fStmt = $this->pdo->prepare("
                        SELECT * FROM fuki_texts
                        WHERE sketch_id IN ($in) AND language_code IN ('en', ?)
                        ORDER BY id ASC
                    ");
                    $fStmt->execute(array_merge($orderedSketchIds, [$lang]));
                }
                foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                    $sid = (int)$fr['sketch_id'];
                    $uid = $fr['element_uid'];
                    if ($fr['language_code'] === 'en') {
                        $fukiBySketch[$sid][$uid]['en'] = $fr;
                    } else {
                        $fukiBySketch[$sid][$uid][$lang] = $fr;
                    }
                }
            }
        }

        $sketchesOut = [];
        foreach ($orderedSketchIds as $sid) {
            $blocks = [];
            $enList = $enOverlays[$sid] ?? [];
            $seenOrders = [];

            foreach ($enList as $enRow) {
                $dOrd = $enRow['display_order'];
                $seenOrders[$dOrd] = true;
                $block = [
                    'overlay_id' => $enRow['overlay_id'],
                    'display_order' => $dOrd,
                    'en_text' => $enRow['text_content'],
                ];
                if ($lang !== 'en') {
                    $block["{$lang}_text"] = $langOverlays[$sid][$dOrd]['text_content'] ?? '';
                }
                $blocks[] = $block;
            }
            if ($lang !== 'en' && !empty($langOverlays[$sid])) {
                foreach ($langOverlays[$sid] as $dOrd => $lRow) {
                    if (!isset($seenOrders[$dOrd])) {
                        $blocks[] = [
                            'overlay_id' => $lRow['overlay_id'],
                            'display_order' => $dOrd,
                            'en_text' => '',
                            "{$lang}_text" => $lRow['text_content'],
                        ];
                    }
                }
            }

            $entry = [
                'sketch_id' => $sid,
                'sketch_name' => $sketchNames[$sid] ?? '',
                'overlay_blocks' => $blocks,
            ];

            if ($includeFuki) {
                $bubbles = [];
                foreach ($fukiBySketch[$sid] ?? [] as $uid => $langsMap) {
                    $base = $langsMap['en'] ?? reset($langsMap);
                    $b = [
                        'element_uid' => $uid,
                        'sequence_id' => (int)$base['sequence_id'],
                        'en_text' => $langsMap['en']['text_content'] ?? '',
                        'x' => (float)$base['x'],
                        'y' => (float)$base['y'],
                        'width' => (float)$base['width'],
                        'rotation' => (float)$base['rotation'],
                        'font_family' => $base['font_family'],
                        'font_size' => (float)$base['font_size'],
                        'fill_color' => $base['fill_color'],
                        'text_align' => $base['text_align'],
                        'is_bold' => (int)$base['is_bold'],
                        'is_italic' => (int)$base['is_italic'],
                        'is_underline' => (int)$base['is_underline'],
                    ];
                    if ($lang !== 'en') {
                        $b["{$lang}_text"] = $langsMap[$lang]['text_content'] ?? '';
                    }
                    $bubbles[] = $b;
                }
                $entry['fuki_bubbles'] = $bubbles;
            }

            $sketchesOut[] = $entry;
        }

        $res = [
            'ok' => true,
            'language' => $lang,
            'offset' => $offset,
            'limit' => $limit,
            'returned_sketches' => count($sketchesOut),
            'sketches' => $sketchesOut,
        ];
        if ($seqInfo !== null) {
            $res['sequence'] = $seqInfo;
            $res['sequence_overlay_en'] = [
                'name_overlay' => $seqOverlayEn['name_overlay'] ?? '',
                'description_overlay' => $seqOverlayEn['description_overlay'] ?? '',
            ];
            if ($seqOverlayLang !== null) {
                $res["sequence_overlay_{$lang}"] = [
                    'name_overlay' => $seqOverlayLang['name_overlay'] ?? '',
                    'description_overlay' => $seqOverlayLang['description_overlay'] ?? '',
                ];
            }
        }
        if ($includeLanguages) {
            $res['system_languages'] = $this->getLanguages();
        }
        return $res;
    }

    // ── Sketch Overlay Texts CRUD (UI + Agent) ───────────────────────────────

    public function addOverlay(int $sketchId, string $text = ''): array
    {
        if (!$sketchId) {
            throw new Exception('Sketch ID required');
        }

        $this->pdo->beginTransaction();
        try {
            $maxStmt = $this->pdo->prepare("SELECT COALESCE(MAX(display_order), -1) FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = 'en'");
            $maxStmt->execute([$sketchId]);
            $newOrder = (int)$maxStmt->fetchColumn() + 1;

            $stmt = $this->pdo->prepare("INSERT INTO sketch_overlay_texts (sketch_id, text_content, language_code, display_order) VALUES (?, ?, 'en', ?)");
            $stmt->execute([$sketchId, $text, $newOrder]);
            $overlayId = (int)$this->pdo->lastInsertId();

            $this->pdo->commit();
            return ['success' => true, 'overlay_id' => $overlayId, 'display_order' => $newOrder];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateSingleOverlay(int $sketchId, int $displayOrder, string $lang, string $text, int $overlayId = 0): array
    {
        if (!$sketchId) {
            throw new Exception('Sketch ID required');
        }
        $lang = $this->normalizeLang($lang);

        if ($lang === 'en') {
            if ($overlayId > 0) {
                $stmt = $this->pdo->prepare("UPDATE sketch_overlay_texts SET text_content = ? WHERE id = ? AND language_code = 'en'");
                $stmt->execute([$text, $overlayId]);
            } else {
                $stmt = $this->pdo->prepare("SELECT id FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = 'en' AND display_order = ?");
                $stmt->execute([$sketchId, $displayOrder]);
                $existingId = $stmt->fetchColumn();
                if ($existingId) {
                    $uStmt = $this->pdo->prepare("UPDATE sketch_overlay_texts SET text_content = ? WHERE id = ?");
                    $uStmt->execute([$text, $existingId]);
                } else {
                    $iStmt = $this->pdo->prepare("INSERT INTO sketch_overlay_texts (sketch_id, text_content, language_code, display_order) VALUES (?, ?, 'en', ?)");
                    $iStmt->execute([$sketchId, $text, $displayOrder]);
                }
            }
        } else {
            $stmt = $this->pdo->prepare("SELECT id FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = ? AND display_order = ?");
            $stmt->execute([$sketchId, $lang, $displayOrder]);
            $existingId = $stmt->fetchColumn();

            if ($existingId) {
                $uStmt = $this->pdo->prepare("UPDATE sketch_overlay_texts SET text_content = ? WHERE id = ?");
                $uStmt->execute([$text, $existingId]);
            } else {
                $iStmt = $this->pdo->prepare("INSERT INTO sketch_overlay_texts (sketch_id, text_content, language_code, display_order) VALUES (?, ?, ?, ?)");
                $iStmt->execute([$sketchId, $text, $lang, $displayOrder]);
            }
        }

        return ['success' => true];
    }

    public function deleteOverlayById(int $overlayId): array
    {
        if (!$overlayId) {
            throw new Exception('Overlay ID required');
        }

        $stmt = $this->pdo->prepare("SELECT sketch_id, display_order FROM sketch_overlay_texts WHERE id = ? AND language_code = 'en'");
        $stmt->execute([$overlayId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $delStmt = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE sketch_id = ? AND display_order = ?");
            $delStmt->execute([$row['sketch_id'], $row['display_order']]);
        }

        return ['success' => true];
    }

    public function reorderOverlays(int $sketchId, array|string $order): array
    {
        if (!$sketchId || $order === '' || $order === []) {
            throw new Exception('Sketch ID and order required');
        }

        $rawIds = is_string($order) ? explode(',', $order) : $order;
        $ids = array_values(array_map('intval', array_filter($rawIds, fn($v) => is_numeric($v) && (int)$v > 0)));
        if (empty($ids)) {
            throw new Exception('No valid IDs in order');
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw new Exception('Duplicate overlay IDs in reorder list.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT id, display_order FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = 'en'");
            $stmt->execute([$sketchId]);
            $oldOrders = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $oldOrders[(int)$row['id']] = (int)$row['display_order'];
            }

            if (count($ids) !== count($oldOrders)) {
                throw new Exception('Reorder list count (' . count($ids) . ') does not match existing English overlay blocks (' . count($oldOrders) . ').');
            }
            foreach ($ids as $oid) {
                if (!isset($oldOrders[$oid])) {
                    throw new Exception("Overlay #{$oid} does not belong to sketch #{$sketchId}.");
                }
            }

            $uEn = $this->pdo->prepare("UPDATE sketch_overlay_texts SET display_order = ? WHERE id = ?");
            $uTr = $this->pdo->prepare("UPDATE sketch_overlay_texts SET display_order = ? WHERE sketch_id = ? AND language_code != 'en' AND display_order = ?");

            foreach ($ids as $newIndex => $overlayId) {
                $oldIndex = $oldOrders[$overlayId];
                $uTr->execute([-$newIndex - 1000, $sketchId, $oldIndex]);
                $uEn->execute([$newIndex, $overlayId]);
            }

            $uTrFinal = $this->pdo->prepare("UPDATE sketch_overlay_texts SET display_order = ? WHERE sketch_id = ? AND language_code != 'en' AND display_order = ?");
            foreach ($ids as $newIndex => $overlayId) {
                $uTrFinal->execute([$newIndex, $sketchId, -$newIndex - 1000]);
            }

            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function importBeatSummaries(array $beats, bool $overwrite = false): array
    {
        $inserted = 0;
        $skipped = 0;

        $this->pdo->beginTransaction();
        try {
            $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = 'en'");
            $delStmt = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE sketch_id = ?");
            $insStmt = $this->pdo->prepare("INSERT INTO sketch_overlay_texts (sketch_id, text_content, language_code, display_order) VALUES (?, ?, 'en', 0)");

            foreach ($beats as $b) {
                if (!is_array($b)) continue;
                $sketchId = (int)($b['sketch_id'] ?? 0);
                $summary = trim((string)($b['beat_summary'] ?? $b['text'] ?? ''));

                if (!$sketchId || $summary === '') {
                    continue;
                }

                $checkStmt->execute([$sketchId]);
                $count = (int)$checkStmt->fetchColumn();

                if ($count > 0) {
                    if (!$overwrite) {
                        $skipped++;
                        continue;
                    }
                    $delStmt->execute([$sketchId]);
                }

                $insStmt->execute([$sketchId, $summary]);
                $inserted++;
            }

            $this->pdo->commit();
            return ['success' => true, 'inserted' => $inserted, 'skipped' => $skipped];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Unified agent tool method for creating, updating, replacing, appending,
     * reordering, or deleting sketch overlay text blocks across one or many sketches.
     */
    public function saveSketchOverlays(
        string $mode = 'upsert',
        string $lang = 'en',
        ?int $sketchId = null,
        ?array $texts = null,
        ?array $blocks = null,
        ?array $entries = null,
        ?int $overlayId = null,
        ?int $displayOrder = null,
        mixed $order = null,
        bool $overwrite = true
    ): array {
        $lang = $this->normalizeLang($lang);
        $mode = strtolower(trim($mode));

        if ($mode === 'reorder') {
            return $this->reorderOverlays((int)$sketchId, $order ?? []);
        }

        if ($mode === 'delete_block') {
            if ($overlayId !== null && $overlayId > 0) {
                $stmt = $this->pdo->prepare("SELECT sketch_id, display_order FROM sketch_overlay_texts WHERE id = ?");
                $stmt->execute([$overlayId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    throw new Exception("Overlay #{$overlayId} not found.");
                }
                if ($lang === 'en') {
                    $del = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE sketch_id = ? AND display_order = ?");
                    $del->execute([$row['sketch_id'], $row['display_order']]);
                } else {
                    $del = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE id = ?");
                    $del->execute([$overlayId]);
                }
                return ['ok' => true, 'mode' => 'delete_block', 'deleted_overlay_id' => $overlayId];
            }
            if ($sketchId !== null && $sketchId > 0 && $displayOrder !== null) {
                if ($lang === 'en') {
                    $del = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE sketch_id = ? AND display_order = ?");
                    $del->execute([$sketchId, $displayOrder]);
                } else {
                    $del = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = ? AND display_order = ?");
                    $del->execute([$sketchId, $lang, $displayOrder]);
                }
                return ['ok' => true, 'mode' => 'delete_block', 'deleted_rows' => $del->rowCount()];
            }
            throw new Exception("delete_block requires 'overlay_id' or both 'sketch_id' and 'display_order'.");
        }

        // Normalize into a list of entries: [{sketch_id, blocks: [{display_order, text}]}]
        $workList = [];
        if (is_array($entries) && !empty($entries)) {
            $workList = $entries;
        } elseif ($sketchId !== null && $sketchId > 0) {
            $workList[] = [
                'sketch_id' => $sketchId,
                'texts' => $texts,
                'blocks' => $blocks,
            ];
        } else {
            throw new Exception("Provide either 'entries' array or 'sketch_id' with 'texts'/'blocks'.");
        }

        $sketchesUpdated = 0;
        $sketchesSkipped = 0;
        $blocksWritten = 0;

        $this->pdo->beginTransaction();
        try {
            $checkLangStmt = $this->pdo->prepare("SELECT COUNT(*) FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = ?");
            $delLangStmt = $this->pdo->prepare("DELETE FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = ?");
            $maxOrderStmt = $this->pdo->prepare("SELECT COALESCE(MAX(display_order), -1) FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = ?");
            $findStmt = $this->pdo->prepare("SELECT id FROM sketch_overlay_texts WHERE sketch_id = ? AND language_code = ? AND display_order = ?");
            $updStmt = $this->pdo->prepare("UPDATE sketch_overlay_texts SET text_content = ? WHERE id = ?");
            $insStmt = $this->pdo->prepare("INSERT INTO sketch_overlay_texts (sketch_id, text_content, language_code, display_order) VALUES (?, ?, ?, ?)");

            foreach ($workList as $entry) {
                if (!is_array($entry)) continue;
                $sid = (int)($entry['sketch_id'] ?? 0);
                if ($sid <= 0) continue;

                $entryBlocks = [];
                if (!empty($entry['blocks']) && is_array($entry['blocks'])) {
                    foreach ($entry['blocks'] as $idx => $b) {
                        if (!is_array($b)) continue;
                        $dOrd = isset($b['display_order']) ? (int)$b['display_order'] : (int)$idx;
                        $txt = (string)($b['text'] ?? $b['text_content'] ?? '');
                        $entryBlocks[] = ['display_order' => $dOrd, 'text' => $txt];
                    }
                } elseif (isset($entry['texts']) && is_array($entry['texts'])) {
                    foreach (array_values($entry['texts']) as $idx => $txt) {
                        $entryBlocks[] = ['display_order' => $idx, 'text' => (string)$txt];
                    }
                } elseif (isset($entry['text']) || isset($entry['beat_summary'])) {
                    $entryBlocks[] = [
                        'display_order' => isset($entry['display_order']) ? (int)$entry['display_order'] : 0,
                        'text' => (string)($entry['text'] ?? $entry['beat_summary']),
                    ];
                }

                if ($mode === 'replace') {
                    if (!$overwrite) {
                        $checkLangStmt->execute([$sid, $lang]);
                        if ((int)$checkLangStmt->fetchColumn() > 0) {
                            $sketchesSkipped++;
                            continue;
                        }
                    }
                    $delLangStmt->execute([$sid, $lang]);
                    foreach ($entryBlocks as $idx => $eb) {
                        $insStmt->execute([$sid, $eb['text'], $lang, $idx]);
                        $blocksWritten++;
                    }
                    $sketchesUpdated++;
                } elseif ($mode === 'append') {
                    $maxOrderStmt->execute([$sid, $lang]);
                    $nextOrder = (int)$maxOrderStmt->fetchColumn() + 1;
                    foreach ($entryBlocks as $eb) {
                        $insStmt->execute([$sid, $eb['text'], $lang, $nextOrder]);
                        $nextOrder++;
                        $blocksWritten++;
                    }
                    $sketchesUpdated++;
                } elseif ($mode === 'upsert') {
                    foreach ($entryBlocks as $eb) {
                        $dOrd = $eb['display_order'];
                        $findStmt->execute([$sid, $lang, $dOrd]);
                        $exId = $findStmt->fetchColumn();
                        if ($exId) {
                            $updStmt->execute([$eb['text'], $exId]);
                        } else {
                            $insStmt->execute([$sid, $eb['text'], $lang, $dOrd]);
                        }
                        $blocksWritten++;
                    }
                    $sketchesUpdated++;
                } else {
                    throw new Exception("Unknown mode '{$mode}'. Permitted: upsert, replace, append, delete_block, reorder.");
                }
            }

            $this->pdo->commit();
            return [
                'ok' => true,
                'mode' => $mode,
                'language' => $lang,
                'sketches_updated' => $sketchesUpdated,
                'sketches_skipped' => $sketchesSkipped,
                'blocks_written' => $blocksWritten,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    // ── Fuki Speech Bubbles CRUD ─────────────────────────────────────────────

    public function manageFuki(
        string $operation,
        int $sequenceId,
        ?int $sketchId = null,
        string $lang = 'en',
        ?array $bubbles = null,
        ?string $elementUid = null,
        ?string $textContent = null,
        ?float $x = null,
        ?float $y = null,
        ?float $width = null,
        ?float $rotation = null,
        ?string $fontFamily = null,
        ?float $fontSize = null,
        ?string $fillColor = null,
        ?string $textAlign = null,
        ?int $isBold = null,
        ?int $isItalic = null,
        ?int $isUnderline = null,
        ?int $id = null
    ): array {
        if ($sequenceId <= 0) {
            throw new Exception('sequence_id is required for fuki operations.');
        }
        $lang = $this->normalizeLang($lang);
        $op = strtolower(trim($operation));

        if ($op === 'list') {
            $sql = "SELECT * FROM fuki_texts WHERE sequence_id = ?";
            $params = [$sequenceId];
            if ($sketchId !== null && $sketchId > 0) {
                $sql .= " AND sketch_id = ?";
                $params[] = $sketchId;
            }
            $sql .= " AND language_code IN ('en', ?) ORDER BY sketch_id ASC, id ASC";
            $params[] = $lang;

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return [
                'ok' => true,
                'sequence_id' => $sequenceId,
                'language' => $lang,
                'bubbles' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ];
        }

        if ($op === 'delete') {
            if ($id !== null && $id > 0) {
                $stmt = $this->pdo->prepare("DELETE FROM fuki_texts WHERE id = ? AND sequence_id = ?");
                $stmt->execute([$id, $sequenceId]);
                if ($stmt->rowCount() === 0) {
                    throw new Exception("Fuki bubble #{$id} not found in sequence #{$sequenceId}.");
                }
                return ['ok' => true, 'operation' => 'delete', 'deleted_rows' => $stmt->rowCount()];
            }
            if ($sketchId !== null && $sketchId > 0 && $elementUid !== null && trim($elementUid) !== '') {
                $stmt = $this->pdo->prepare("DELETE FROM fuki_texts WHERE sequence_id = ? AND sketch_id = ? AND element_uid = ? AND language_code = ?");
                $stmt->execute([$sequenceId, $sketchId, trim($elementUid), $lang]);
                return ['ok' => true, 'operation' => 'delete', 'deleted_rows' => $stmt->rowCount()];
            }
            throw new Exception("Delete requires either 'id' or ('sketch_id', 'element_uid', 'lang').");
        }

        if ($op !== 'upsert') {
            throw new Exception("Unknown manageFuki operation '{$operation}'. Permitted: list, upsert, delete.");
        }

        $items = (is_array($bubbles) && !empty($bubbles)) ? $bubbles : [[
            'sketch_id' => $sketchId,
            'element_uid' => $elementUid,
            'text_content' => $textContent,
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'rotation' => $rotation,
            'font_family' => $fontFamily,
            'font_size' => $fontSize,
            'fill_color' => $fillColor,
            'text_align' => $textAlign,
            'is_bold' => $isBold,
            'is_italic' => $isItalic,
            'is_underline' => $isUnderline,
        ]];

        $this->pdo->beginTransaction();
        try {
            $findEnStmt = $this->pdo->prepare("SELECT * FROM fuki_texts WHERE sequence_id = ? AND sketch_id = ? AND element_uid = ? AND language_code = 'en' LIMIT 1");
            $upsertStmt = $this->pdo->prepare("
                INSERT INTO fuki_texts (
                    sequence_id, sketch_id, element_uid, language_code, text_content,
                    x, y, width, rotation, font_family, font_size, fill_color, text_align,
                    is_bold, is_italic, is_underline
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    text_content = VALUES(text_content),
                    x = VALUES(x),
                    y = VALUES(y),
                    width = VALUES(width),
                    rotation = VALUES(rotation),
                    font_family = VALUES(font_family),
                    font_size = VALUES(font_size),
                    fill_color = VALUES(fill_color),
                    text_align = VALUES(text_align),
                    is_bold = VALUES(is_bold),
                    is_italic = VALUES(is_italic),
                    is_underline = VALUES(is_underline)
            ");

            $savedUids = [];
            foreach ($items as $b) {
                if (!is_array($b)) continue;
                $sid = (int)($b['sketch_id'] ?? $sketchId ?? 0);
                if ($sid <= 0) {
                    throw new Exception('Each fuki bubble requires a valid sketch_id.');
                }
                $uid = trim((string)($b['element_uid'] ?? ''));
                if ($uid === '') {
                    $uid = 'fuki_' . bin2hex(random_bytes(5));
                }

                // When writing a non-English translation, inherit layout/styling from the English bubble if omitted
                $base = [];
                if ($lang !== 'en') {
                    $findEnStmt->execute([$sequenceId, $sid, $uid]);
                    $base = $findEnStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                }

                $txt = (string)($b['text_content'] ?? $b['text'] ?? ($base['text_content'] ?? ''));
                $bx = isset($b['x']) ? (float)$b['x'] : (float)($base['x'] ?? 0);
                $by = isset($b['y']) ? (float)$b['y'] : (float)($base['y'] ?? 0);
                $bw = isset($b['width']) ? (float)$b['width'] : (float)($base['width'] ?? 200);
                $brot = isset($b['rotation']) ? (float)$b['rotation'] : (float)($base['rotation'] ?? 0);
                $bfam = trim((string)($b['font_family'] ?? ($base['font_family'] ?? 'Bangers'))) ?: 'Bangers';
                $bsize = isset($b['font_size']) ? (float)$b['font_size'] : (float)($base['font_size'] ?? 24);
                $bcol = trim((string)($b['fill_color'] ?? ($base['fill_color'] ?? '#111111'))) ?: '#111111';
                $balign = strtolower(trim((string)($b['text_align'] ?? ($base['text_align'] ?? 'center'))));
                if (!in_array($balign, ['left', 'center', 'right'], true)) $balign = 'center';
                $bbold = isset($b['is_bold']) ? ((int)(bool)$b['is_bold']) : (int)($base['is_bold'] ?? 0);
                $bital = isset($b['is_italic']) ? ((int)(bool)$b['is_italic']) : (int)($base['is_italic'] ?? 0);
                $bunder = isset($b['is_underline']) ? ((int)(bool)$b['is_underline']) : (int)($base['is_underline'] ?? 0);

                $upsertStmt->execute([
                    $sequenceId, $sid, $uid, $lang, $txt,
                    $bx, $by, $bw, $brot, $bfam, $bsize, $bcol, $balign,
                    $bbold, $bital, $bunder,
                ]);
                $savedUids[] = ['sketch_id' => $sid, 'element_uid' => $uid];
            }

            $this->pdo->commit();
            return [
                'ok' => true,
                'operation' => 'upsert',
                'sequence_id' => $sequenceId,
                'language' => $lang,
                'saved_count' => count($savedUids),
                'bubbles' => $savedUids,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
