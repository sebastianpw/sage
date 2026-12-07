<?php
/**
 * imgrid.php — Git Asset URL Transformer + Cinemagic Hub Integration
 *
 * Paste GitHub sync job logs OR drag & drop frames from Cinemagic Hub →
 * auto-calculate raw GitHub URLs → persist to imgrid_batches / imgrid_items →
 * copy, preview, and manage.
 */

// ─── Config ────────────────────────────────────────────────────────────────
$repoBase = getenv('GITPAGES_RAW_BASE') ?: 'https://raw.githubusercontent.com/sebastianpw/sg_showcase_01/main/';

// ─── Bootstrap ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();

// ─── Helper: slug calculation identical to CinemagicHubManager ─────────────
function cmSlug(string $title, int $id): string {
    $s = preg_replace('/[^a-z0-9]+/', '-', strtolower($title));
    $s = trim($s, '-');
    return $s ?: ('series_' . $id);
}

function resolveLocalThumb(string $filename, int $frameId = 0): string {
    if (empty($filename)) {
        return $frameId > 0 ? "view_frame.php?frame_id={$frameId}" : '';
    }
    if (str_starts_with($filename, 'http')) {
        return $filename;
    }
    $clean = ltrim($filename, '/');
    $parts = array_map('rawurlencode', explode('/', $clean));
    return '/' . implode('/', $parts);
}

// ─── Auto-init schema ──────────────────────────────────────────────────────
function ensureImgridSchema(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `imgrid_batches` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `batch_key` CHAR(32) NOT NULL,
            `label` VARCHAR(255) NOT NULL DEFAULT '',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_batch_key` (`batch_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS `imgrid_items` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `batch_id` INT NOT NULL,
            `path` VARCHAR(500) NOT NULL,
            `path_hash` CHAR(40) NOT NULL,
            `filename` VARCHAR(255) NOT NULL,
            `raw_url` TEXT NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uniq_path_hash` (`path_hash`),
            INDEX (`batch_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}
ensureImgridSchema($pdo);

// ─── AJAX handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];
    try {
        if ($action === 'delete_item') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) { echo json_encode(['success'=>false,'error'=>'Bad id']); exit; }
            $stmt = $pdo->prepare("SELECT batch_id FROM `imgrid_items` WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) { echo json_encode(['success'=>false,'error'=>'Item not found']); exit; }
            $batchId = (int)$row['batch_id'];
            $pdo->prepare("DELETE FROM `imgrid_items` WHERE id = ?")->execute([$id]);

            // If batch is now empty, remove it
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM `imgrid_items` WHERE batch_id = ?");
            $stmt->execute([$batchId]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->prepare("DELETE FROM `imgrid_batches` WHERE id = ?")->execute([$batchId]);
            }
            echo json_encode(['success'=>true, 'batch_id'=>$batchId]);
            exit;
        }

        if ($action === 'delete_batch') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) { echo json_encode(['success'=>false,'error'=>'Bad id']); exit; }
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM `imgrid_items` WHERE batch_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM `imgrid_batches` WHERE id = ?")->execute([$id]);
            $pdo->commit();
            echo json_encode(['success'=>true]);
            exit;
        }

        // ── Cinemagic Hub Series List ──
        if ($action === 'get_cm_series') {
            $stmt = $pdo->query("SELECT id, title, status FROM cinemagic_series ORDER BY sort_order DESC, id DESC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['slug'] = cmSlug($r['title'], (int)$r['id']);
            }
            echo json_encode(['success' => true, 'series' => $rows]);
            exit;
        }

        // ── Cinemagic Hub Episodes for Series ──
        if ($action === 'get_cm_episodes') {
            $seriesId = (int)($_POST['series_id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT ns.id, ns.name, c.name AS season_name, sc.cinemagic_id
                FROM cinemagic_series_2_cinemagics sc
                JOIN cinemagics_2_sequences cs ON cs.cinemagic_id = sc.cinemagic_id
                JOIN narrative_sequences ns ON ns.id = cs.sequence_id
                JOIN cinemagics c ON c.id = sc.cinemagic_id
                WHERE sc.series_id = ?
                ORDER BY sc.sort_order ASC, cs.sort_order ASC
            ");
            $stmt->execute([$seriesId]);
            $episodes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'episodes' => $episodes]);
            exit;
        }

        // ── Cinemagic Hub Frames for Episode ──
        if ($action === 'get_cm_frames') {
            $seriesId = (int)($_POST['series_id'] ?? 0);
            $seqId    = (int)($_POST['sequence_id'] ?? 0);

            $sStmt = $pdo->prepare("SELECT title FROM cinemagic_series WHERE id = ?");
            $sStmt->execute([$seriesId]);
            $seriesTitle = $sStmt->fetchColumn() ?: "Series #{$seriesId}";
            $seriesSlug  = cmSlug($seriesTitle, $seriesId);

            $stmt = $pdo->prepare("SELECT sequence_data, name FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$seqId]);
            $seqRow = $stmt->fetch(PDO::FETCH_ASSOC);
            $items  = json_decode($seqRow['sequence_data'] ?? '[]', true) ?: [];

            $frames = [];
            foreach ($items as $idx => $item) {
                $sid    = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
                $pinned = is_array($item) ? (int)($item['frame_id']  ?? 0) : 0;
                if ($sid <= 0) continue;

                $frameRow = null;
                if ($pinned > 0) {
                    $fStmt = $pdo->prepare("SELECT id, name, filename FROM frames WHERE id = ?");
                    $fStmt->execute([$pinned]);
                    $frameRow = $fStmt->fetch(PDO::FETCH_ASSOC);
                }
                if (!$frameRow) {
                    $fStmt = $pdo->prepare("
                        SELECT f.id, f.name, f.filename
                        FROM frames f
                        INNER JOIN frames_2_sketches m ON m.from_id = f.id
                        WHERE f.entity_id = ?
                        ORDER BY f.id DESC
                        LIMIT 1
                    ");
                    $fStmt->execute([$sid]);
                    $frameRow = $fStmt->fetch(PDO::FETCH_ASSOC);
                }
                if ($frameRow && !empty($frameRow['filename'])) {
                    $fn       = ltrim($frameRow['filename'], '/');
                    $base     = basename($fn);
                    $relPath  = "cinemagic_hub/{$seriesSlug}/assets/{$base}";
                    $rawUrl   = rtrim($repoBase, '/') . '/' . $relPath;
                    $localTh  = resolveLocalThumb($fn, (int)$frameRow['id']);

                    $frames[] = [
                        'frame_id'    => (int)$frameRow['id'],
                        'idx'         => $idx + 1,
                        'name'        => $frameRow['name'] ?: ('Frame #' . $frameRow['id']),
                        'path'        => $relPath,
                        'filename'    => $base,
                        'raw_url'     => $rawUrl,
                        'local_thumb' => $localTh,
                    ];
                }
            }

            echo json_encode([
                'success'       => true,
                'series_title'  => $seriesTitle,
                'series_slug'   => $seriesSlug,
                'sequence_name' => $seqRow['name'] ?? '',
                'frames'        => $frames,
            ]);
            exit;
        }

        // ── Add single dropped/picked item to batch ──
        if ($action === 'add_cm_item') {
            $path       = trim($_POST['path'] ?? '');
            $filename   = trim($_POST['filename'] ?? '');
            $rawUrl     = trim($_POST['raw_url'] ?? '');
            $batchId    = (int)($_POST['batch_id'] ?? 0);
            $batchLabel = trim($_POST['batch_label'] ?? '');

            if ($path === '' || $rawUrl === '') {
                echo json_encode(['success' => false, 'error' => 'Path and raw_url required']);
                exit;
            }

            $pdo->beginTransaction();
            if ($batchId <= 0) {
                $batchKey = md5('batch_' . time() . '_' . mt_rand(1000, 9999));
                $insB = $pdo->prepare("INSERT INTO imgrid_batches (batch_key, label) VALUES (?, ?)");
                $insB->execute([$batchKey, $batchLabel ?: ('Batch ' . date('M j, Y H:i'))]);
                $batchId = (int)$pdo->lastInsertId();
            }

            $hash = sha1($path);
            $stmtCheck = $pdo->prepare("SELECT id, batch_id FROM imgrid_items WHERE path_hash = ?");
            $stmtCheck->execute([$hash]);
            $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            $isNew = false;
            if ($existing) {
                $itemId = (int)$existing['id'];
                // Move or keep attached to targeted batch
                $upd = $pdo->prepare("UPDATE imgrid_items SET batch_id = ? WHERE id = ?");
                $upd->execute([$batchId, $itemId]);
            } else {
                $insI = $pdo->prepare("INSERT INTO imgrid_items (batch_id, path, path_hash, filename, raw_url) VALUES (?, ?, ?, ?, ?)");
                $insI->execute([$batchId, $path, $hash, $filename ?: basename($path), $rawUrl]);
                $itemId = (int)$pdo->lastInsertId();
                $isNew  = true;
            }
            $pdo->commit();

            echo json_encode([
                'success'  => true,
                'batch_id' => $batchId,
                'item'     => [
                    'id'       => $itemId,
                    'batch_id' => $batchId,
                    'path'     => $path,
                    'filename' => $filename ?: basename($path),
                    'raw_url'  => $rawUrl,
                    'is_new'   => $isNew,
                ]
            ]);
            exit;
        }

        // ── Add entire episode (all frames) to batch ──
        if ($action === 'add_cm_batch') {
            $seriesId   = (int)($_POST['series_id'] ?? 0);
            $seqId      = (int)($_POST['sequence_id'] ?? 0);
            $batchId    = (int)($_POST['batch_id'] ?? 0);
            $batchLabel = trim($_POST['batch_label'] ?? '');

            $sStmt = $pdo->prepare("SELECT title FROM cinemagic_series WHERE id = ?");
            $sStmt->execute([$seriesId]);
            $seriesTitle = $sStmt->fetchColumn() ?: "Series #{$seriesId}";
            $seriesSlug  = cmSlug($seriesTitle, $seriesId);

            $stmt = $pdo->prepare("SELECT sequence_data, name FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$seqId]);
            $seqRow = $stmt->fetch(PDO::FETCH_ASSOC);
            $items  = json_decode($seqRow['sequence_data'] ?? '[]', true) ?: [];

            if (empty($items)) {
                echo json_encode(['success' => false, 'error' => 'No items in sequence']);
                exit;
            }

            $pdo->beginTransaction();
            if ($batchId <= 0) {
                $batchKey = md5('batch_' . time() . '_' . mt_rand(1000, 9999));
                $label = $batchLabel ?: ("[" . $seriesTitle . "] " . ($seqRow['name'] ?? "Ep #{$seqId}"));
                $insB = $pdo->prepare("INSERT INTO imgrid_batches (batch_key, label) VALUES (?, ?)");
                $insB->execute([$batchKey, $label]);
                $batchId = (int)$pdo->lastInsertId();
            }

            $addedItems = [];
            foreach ($items as $item) {
                $sid    = is_array($item) ? (int)($item['sketch_id'] ?? 0) : (int)$item;
                $pinned = is_array($item) ? (int)($item['frame_id']  ?? 0) : 0;
                if ($sid <= 0) continue;

                $frameRow = null;
                if ($pinned > 0) {
                    $fStmt = $pdo->prepare("SELECT id, name, filename FROM frames WHERE id = ?");
                    $fStmt->execute([$pinned]);
                    $frameRow = $fStmt->fetch(PDO::FETCH_ASSOC);
                }
                if (!$frameRow) {
                    $fStmt = $pdo->prepare("SELECT f.id, f.name, f.filename FROM frames f INNER JOIN frames_2_sketches m ON m.from_id = f.id WHERE f.entity_id = ? ORDER BY f.id DESC LIMIT 1");
                    $fStmt->execute([$sid]);
                    $frameRow = $fStmt->fetch(PDO::FETCH_ASSOC);
                }

                if ($frameRow && !empty($frameRow['filename'])) {
                    $fn      = ltrim($frameRow['filename'], '/');
                    $base    = basename($fn);
                    $relPath = "cinemagic_hub/{$seriesSlug}/assets/{$base}";
                    $rawUrl  = rtrim($repoBase, '/') . '/' . $relPath;
                    $hash    = sha1($relPath);

                    $chk = $pdo->prepare("SELECT id FROM imgrid_items WHERE path_hash = ?");
                    $chk->execute([$hash]);
                    $foundId = $chk->fetchColumn();

                    $isNew = false;
                    if ($foundId) {
                        $itemId = (int)$foundId;
                        $pdo->prepare("UPDATE imgrid_items SET batch_id = ? WHERE id = ?")->execute([$batchId, $itemId]);
                    } else {
                        $insI = $pdo->prepare("INSERT INTO imgrid_items (batch_id, path, path_hash, filename, raw_url) VALUES (?, ?, ?, ?, ?)");
                        $insI->execute([$batchId, $relPath, $hash, $base, $rawUrl]);
                        $itemId = (int)$pdo->lastInsertId();
                        $isNew  = true;
                    }

                    $addedItems[] = [
                        'id'       => $itemId,
                        'batch_id' => $batchId,
                        'path'     => $relPath,
                        'filename' => $base,
                        'raw_url'  => $rawUrl,
                        'is_new'   => $isNew,
                    ];
                }
            }
            $pdo->commit();

            echo json_encode([
                'success'     => true,
                'batch_id'    => $batchId,
                'batch_label' => $batchLabel ?: ($seriesTitle . ' — ' . ($seqRow['name'] ?? '')),
                'count'       => count($addedItems),
                'items'       => $addedItems,
            ]);
            exit;
        }

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action']);
    exit;
}

// ─── Main form submit: parse + persist from sync log ───────────────────────
$inputLog    = '';
$didSubmit   = false;
$parsedItems = [];
$batchInfo   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $inputLog = (string)($_POST['log'] ?? '');
    if (trim($inputLog) !== '') {
        $didSubmit = true;

        $pattern = '/(?:^[ \t]*\?\?[ \t]+|^[ \t]*create mode[ \t]+\d+[ \t]+)(\S+\.(?:jpe?g|png|gif|webp|bmp|svg))/im';
        $paths = [];
        if (preg_match_all($pattern, $inputLog, $m)) {
            foreach ($m[1] as $p) {
                $p = ltrim($p, '/');
                $paths[$p] = true;
            }
            $paths = array_keys($paths);
        }

        if (!empty($paths)) {
            $sorted = $paths; sort($sorted);
            $batchKey = md5(implode('|', $sorted));

            $label = '';
            if (preg_match('/\[JOB #(\d+)\]\s*([A-Za-z0-9_]+)/', $inputLog, $jm)) {
                $label = 'JOB #' . $jm[1] . ' ' . $jm[2];
            }
            if (preg_match('/\[[a-z0-9]+\s+([a-f0-9]{7,})\]\s*(.+)/i', $inputLog, $cm)) {
                $commit = trim($cm[2]);
                if ($commit !== '') $label = $label !== '' ? $label . ' — ' . $commit : $commit;
            }
            if ($label === '') {
                foreach (explode("\n", $inputLog) as $line) {
                    $line = trim($line);
                    if ($line !== '' && strpos($line, '#') !== 0) { $label = substr($line, 0, 80); break; }
                }
            }
            $label = substr($label, 0, 250);

            $stmt = $pdo->prepare("SELECT id, label, created_at FROM `imgrid_batches` WHERE batch_key = ?");
            $stmt->execute([$batchKey]);
            $existingBatch = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $batchId = $existingBatch ? (int)$existingBatch['id'] : null;

            $stmtItem = $pdo->prepare("SELECT id FROM `imgrid_items` WHERE path_hash = ?");
            $newCount = 0;
            foreach ($paths as $path) {
                $hash = sha1($path);
                $stmtItem->execute([$hash]);
                $foundId = $stmtItem->fetchColumn();
                $dbId = $foundId ? (int)$foundId : null;
                if ($dbId === null) $newCount++;
                $parsedItems[] = [
                    'path'     => $path,
                    'filename' => basename($path),
                    'raw_url'  => rtrim($repoBase, '/') . '/' . $path,
                    'db_id'    => $dbId,
                    'is_new'   => $dbId === null,
                ];
            }

            if ($existingBatch === null && $newCount > 0) {
                $pdo->beginTransaction();
                $ins = $pdo->prepare("INSERT INTO `imgrid_batches` (batch_key, label) VALUES (?, ?)");
                $ins->execute([$batchKey, $label]);
                $batchId = (int)$pdo->lastInsertId();

                $insItem = $pdo->prepare("INSERT INTO `imgrid_items` (batch_id, path, path_hash, filename, raw_url) VALUES (?, ?, ?, ?, ?)");
                foreach ($parsedItems as &$it) {
                    if ($it['db_id'] === null) {
                        $insItem->execute([$batchId, $it['path'], sha1($it['path']), $it['filename'], $it['raw_url']]);
                        $it['db_id'] = (int)$pdo->lastInsertId();
                        $it['is_new'] = false;
                    }
                }
                unset($it);
                $pdo->commit();
            }

            $batchInfo = [
                'id'             => $batchId,
                'key'            => $batchKey,
                'label'          => $existingBatch ? $existingBatch['label'] : $label,
                'already_exists' => $existingBatch !== null,
                'created_at'     => $existingBatch ? $existingBatch['created_at'] : null,
                'new_count'      => $newCount,
                'total'          => count($parsedItems),
            ];
        }
    }
}

// ─── Load all batches for the reuse section ────────────────────────────────
$allBatches = $pdo->query("
    SELECT b.*, (SELECT COUNT(*) FROM `imgrid_items` i WHERE i.batch_id = b.id) AS item_count
    FROM `imgrid_batches` b
    ORDER BY b.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$stmtItems = $pdo->prepare("SELECT id, path, filename, raw_url FROM `imgrid_items` WHERE batch_id = ? ORDER BY id ASC");
foreach ($allBatches as &$b) {
    $stmtItems->execute([$b['id']]);
    $b['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
}
unset($b);

$totalStored = 0;
foreach ($allBatches as $b) $totalStored += (int)$b['item_count'];

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Git Asset URL Transformer + Cinemagic Hub</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
<style>
:root {
    --pl-bg:        #080b10;
    --pl-surface:   #0e1319;
    --pl-card:      #111820;
    --pl-border:    #1c2535;
    --pl-text:      #c8d4e8;
    --pl-text-dim:  #5a6a80;
    --pl-amber:     #f5a623;
    --pl-teal:      #3ab5c8;
    --pl-red:       #ff4444;
    --pl-green:     #42c56b;
}
*, *::before, *::after { box-sizing: border-box; }
html { font-size: 14px; -webkit-font-smoothing: antialiased; }
body {
    background: var(--pl-bg);
    color: var(--pl-text);
    font-family: 'Syne', system-ui, sans-serif;
    margin: 0;
    padding: 0;
    min-height: 100vh;
}

/* ── NAV ─────────────────────────────────────────────────────── */
.pl-nav {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 14px;
    background: rgba(0,0,0,.6);
    border-bottom: 1px solid var(--pl-border);
    position: sticky;
    top: 0;
    z-index: 100;
    backdrop-filter: blur(6px);
}
.pl-nav-title {
    font-family: 'Space Mono', monospace;
    font-size: .8rem;
    color: var(--pl-teal);
    text-transform: uppercase;
    letter-spacing: 2px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.pl-nav-badge {
    font-family: 'Space Mono', monospace;
    font-size: .65rem;
    padding: 2px 8px;
    border-radius: 10px;
    background: var(--pl-surface);
    color: var(--pl-text-dim);
    border: 1px solid var(--pl-border);
}

/* ── LAYOUT ──────────────────────────────────────────────────── */
.workspace { max-width: 1150px; margin: 0 auto; padding: 24px 15px 100px; }
.pl-card {
    background: var(--pl-card);
    border: 1px solid var(--pl-border);
    border-radius: 6px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(0,0,0,.2);
}
.label-tag {
    font-family: 'Space Mono', monospace;
    font-size: .65rem;
    color: var(--pl-amber);
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 8px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

/* ── INPUT ───────────────────────────────────────────────────── */
.su-input {
    width: 100%;
    background: var(--pl-surface);
    color: var(--pl-text);
    border: 1px solid var(--pl-border);
    border-radius: 4px;
    padding: 10px 12px;
    font-family: 'Space Mono', monospace;
    font-size: .8rem;
    line-height: 1.55;
    outline: none;
    transition: border-color .2s;
    resize: vertical;
    min-height: 160px;
}
.su-input:focus { border-color: var(--pl-teal); }
.su-input-sm {
    background: var(--pl-card);
    color: var(--pl-text);
    border: 1px solid var(--pl-border);
    border-radius: 4px;
    padding: 6px 10px;
    font-family: 'Space Mono', monospace;
    font-size: .75rem;
    outline: none;
    transition: border-color .2s;
}
.su-input-sm:focus { border-color: var(--pl-teal); }

/* ── BUTTONS ─────────────────────────────────────────────────── */
.pl-btn {
    padding: 7px 14px;
    border-radius: 4px;
    border: 1px solid;
    font-family: 'Space Mono', monospace;
    font-size: .72rem;
    cursor: pointer;
    transition: all .15s;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.pl-btn-teal   { border-color: var(--pl-teal); background: var(--pl-teal); color: #000; font-weight: bold; }
.pl-btn-teal:hover { filter: brightness(1.1); }
.pl-btn-primary{ border-color: var(--pl-amber); background: var(--pl-amber); color: #000; font-weight: bold; }
.pl-btn-primary:hover { filter: brightness(1.1); }
.pl-btn-secondary { border-color: var(--pl-border); background: var(--pl-card); color: var(--pl-text-dim); }
.pl-btn-secondary:hover { border-color: var(--pl-amber); color: var(--pl-amber); }
.pl-btn-danger { border-color: rgba(255,68,68,.5); background: transparent; color: var(--pl-red); }
.pl-btn-danger:hover { background: rgba(255,68,68,.1); border-color: var(--pl-red); }

/* ── BANNERS ─────────────────────────────────────────────────── */
.banner {
    padding: 12px 16px;
    border-radius: 4px;
    margin-top: 16px;
    font-family: 'Space Mono', monospace;
    font-size: .78rem;
    display: flex;
    align-items: center;
    gap: 10px;
    border: 1px solid;
}
.banner-success { background: rgba(66,197,107,.08); border-color: rgba(66,197,107,.35); color: var(--pl-green); }
.banner-info    { background: rgba(58,181,200,.08); border-color: rgba(58,181,200,.35); color: var(--pl-teal); }
.banner-warn    { background: rgba(245,166,35,.08); border-color: rgba(245,166,35,.35); color: var(--pl-amber); }

/* ── BATCH CARD ──────────────────────────────────────────────── */
.batch-card {
    background: var(--pl-card);
    border: 1px solid var(--pl-border);
    border-radius: 6px;
    padding: 16px;
    margin-top: 18px;
    transition: border-color .15s, box-shadow .15s;
}
.batch-card.is-current { border-color: rgba(58,181,200,.45); box-shadow: 0 0 0 1px rgba(58,181,200,.15); }
.batch-card.drag-target-hover { border-color: var(--pl-teal); box-shadow: 0 0 15px rgba(58,181,200,.25); }

.batch-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 14px;
    flex-wrap: wrap;
}
.batch-title {
    font-family: 'Space Mono', monospace;
    font-size: .85rem;
    color: var(--pl-text);
    font-weight: 700;
    word-break: break-word;
}
.batch-meta {
    font-family: 'Space Mono', monospace;
    font-size: .65rem;
    color: var(--pl-text-dim);
    margin-top: 3px;
}
.batch-actions { display: flex; gap: 6px; flex-wrap: wrap; }

/* ── THUMBNAIL GRID ──────────────────────────────────────────── */
.grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, 150px);
    gap: 12px;
    justify-content: start;
}
.tile {
    position: relative;
    background: var(--pl-card);
    border: 1px solid var(--pl-border);
    border-radius: 6px;
    overflow: hidden;
    cursor: pointer;
    transition: border-color .2s, transform .12s;
    user-select: none;
}
.tile:hover { border-color: var(--pl-teal); }
.tile:active { transform: scale(.97); }
.tile.copied { border-color: var(--pl-teal); box-shadow: 0 0 0 1px var(--pl-teal); }
.tile img {
    width: 100%;
    height: 150px;
    object-fit: cover;
    display: block;
    background: #000;
}
.tile .name {
    display: block;
    font-family: 'Space Mono', monospace;
    font-size: .6rem;
    color: var(--pl-text-dim);
    padding: 6px 8px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.tile.copied .name { color: var(--pl-teal); }
.tile .flag {
    position: absolute;
    top: 4px;
    left: 4px;
    font-family: 'Space Mono', monospace;
    font-size: .55rem;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 3px;
    text-transform: uppercase;
    letter-spacing: 1px;
    pointer-events: none;
}
.tile .flag.is-new { background: var(--pl-green); color: #001b0a; }
.tile .flag.is-old { background: rgba(0,0,0,.65); color: var(--pl-text-dim); border: 1px solid var(--pl-border); }

/* ❌ Delete button on tile */
.tile .del-btn {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: rgba(0,0,0,.75);
    color: #fff;
    border: 1px solid rgba(255,255,255,.25);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    line-height: 1;
    cursor: pointer;
    opacity: 0;
    transition: opacity .15s, background .15s, border-color .15s;
    z-index: 2;
    padding: 0;
}
.tile:hover .del-btn { opacity: 1; }
.tile .del-btn:hover { background: var(--pl-red); border-color: var(--pl-red); }

/* ── NEW BATCH DROP ZONE ─────────────────────────────────────── */
.new-batch-drop-zone {
    border: 2px dashed rgba(58,181,200,0.35);
    border-radius: 6px;
    padding: 20px;
    text-align: center;
    font-family: 'Space Mono', monospace;
    font-size: .75rem;
    color: var(--pl-text-dim);
    margin-top: 18px;
    transition: all 0.2s;
    cursor: pointer;
}
.new-batch-drop-zone:hover, .new-batch-drop-zone.drag-target-hover {
    border-color: var(--pl-teal);
    background: rgba(58,181,200,0.06);
    color: var(--pl-teal);
}

/* ── SECTION HEADING ─────────────────────────────────────────── */
.section-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 40px;
    margin-bottom: 6px;
    flex-wrap: wrap;
}
.section-head-title {
    font-family: 'Space Mono', monospace;
    font-size: .8rem;
    color: var(--pl-teal);
    text-transform: uppercase;
    letter-spacing: 2px;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* ── CINEMAGIC HUB MODAL (BOTTOM SHEET / DRAWER) ─────────────── */
.cm-modal-backdrop {
    position: fixed; inset: 0; background: rgba(0,0,0,0.75);
    z-index: 300000; display: none; align-items: flex-end; justify-content: center;
    backdrop-filter: blur(3px);
}
.cm-modal-backdrop.active { display: flex; }
.cm-modal-sheet {
    width: 100%; max-width: 900px;
    background: var(--pl-surface); border: 1px solid var(--pl-border);
    border-bottom: none; border-radius: 14px 14px 0 0;
    box-shadow: 0 -8px 40px rgba(0,0,0,0.6);
    animation: slideUp 0.2s ease;
    height: 75vh; max-height: 85vh; display: flex; flex-direction: column; overflow: hidden;
}
@keyframes slideUp { from { transform: translateY(60px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

.cm-handle { text-align: center; padding: 10px 0 4px; cursor: pointer; flex-shrink: 0; }
.cm-handle-bar { display: inline-block; width: 40px; height: 4px; background: var(--pl-border); border-radius: 2px; }
.cm-header {
    padding: 6px 16px 12px; display: flex; align-items: center; justify-content: space-between;
    border-bottom: 1px solid var(--pl-border); flex-shrink: 0;
}
.cm-title {
    font-size: 0.9rem; font-weight: 700; color: var(--pl-teal); text-transform: uppercase;
    letter-spacing: 1px; font-family: 'Space Mono', monospace; display: flex; align-items: center; gap: 8px;
}
.cm-close-btn {
    background: transparent; border: 1px solid var(--pl-border); color: var(--pl-text-dim);
    border-radius: 4px; width: 28px; height: 28px; cursor: pointer; display: flex; align-items: center; justify-content: center;
}
.cm-close-btn:hover { color: var(--pl-text); border-color: var(--pl-text); }

.cm-controls-bar {
    padding: 10px 16px; border-bottom: 1px solid var(--pl-border);
    display: flex; gap: 8px; align-items: center; flex-wrap: wrap; background: var(--pl-card);
}
.cm-grid-container {
    flex: 1; overflow-y: auto; padding: 14px 16px; position: relative; min-height: 120px;
}
.cm-frames-grid {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 10px;
}
.cm-frame-card {
    position: relative; aspect-ratio: 1; background: #000; border: 1px solid var(--pl-border);
    border-radius: 4px; overflow: hidden; transition: border-color 0.15s; user-select: none;
}
.cm-frame-card:hover { border-color: var(--pl-teal); }
.cm-frame-card img { width: 100%; height: 100%; object-fit: cover; display: block; pointer-events: none; }
.cm-frame-label {
    position: absolute; bottom: 0; left: 0; right: 0; background: rgba(0,0,0,0.72);
    color: #fff; font-size: 0.6rem; padding: 3px 5px; font-family: 'Space Mono', monospace;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; pointer-events: none;
}
.cm-drag-handle {
    position: absolute; top: 4px; left: 4px; background: rgba(0,0,0,0.65); color: #fff;
    border-radius: 4px; width: 26px; height: 26px; display: flex; align-items: center; justify-content: center;
    font-size: 0.8rem; z-index: 5; cursor: grab; touch-action: none; border: 1px solid rgba(255,255,255,0.15);
}
.cm-drag-handle:active { cursor: grabbing; background: var(--pl-teal); color: #000; }
.cm-add-btn {
    position: absolute; top: 4px; right: 4px; background: rgba(0,0,0,0.65); color: var(--pl-teal);
    border-radius: 4px; width: 26px; height: 26px; display: flex; align-items: center; justify-content: center;
    font-size: 0.8rem; z-index: 5; cursor: pointer; border: 1px solid rgba(58,181,200,0.3); transition: all 0.15s;
}
.cm-add-btn:hover { background: var(--pl-teal); color: #000; }

/* ── TOAST ───────────────────────────────────────────────────── */
#toast {
    position: fixed; left: 50%; bottom: 28px;
    transform: translateX(-50%) translateY(16px);
    background: var(--pl-teal); color: #000;
    font-family: 'Space Mono', monospace; font-size: .75rem; font-weight: bold;
    padding: 10px 18px; border-radius: 999px; opacity: 0; pointer-events: none;
    transition: opacity .25s, transform .25s; max-width: 90vw;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; z-index: 400000;
}
#toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }
#toast.error { background: var(--pl-red); color: #fff; }

@media (max-width: 480px) {
    .pl-nav { padding: 6px 8px; }
    .pl-nav-title { font-size: .7rem; letter-spacing: 1px; }
    .cm-controls-bar { flex-direction: column; align-items: stretch; }
    .cm-controls-bar select { width: 100%; }
}
</style>
</head>
<body>

<div class="pl-nav">
    <span class="pl-nav-title">
        <i class="bi bi-file-earmark-image"></i> Git Asset URL Transformer
    </span>
    <span class="pl-nav-badge" id="totalStoredBadge"><?= (int)$totalStored ?> items stored</span>

    <button type="button" class="pl-btn pl-btn-teal" style="margin-left:auto;" onclick="openCmModal()">
        <i class="bi bi-collection-play"></i> Cinemagic Hub
    </button>
</div>

<div class="workspace" id="mainWorkspace">

    <!-- Optional New Batch Drag Drop Zone -->
    <div id="newBatchDropZone" class="new-batch-drop-zone">
        <i class="bi bi-folder-plus"></i> Drop frame here or on any batch to add from Cinemagic Hub
    </div>

    <!-- Paste GitHub Log Form -->
    <form method="post" action="" style="margin-top:16px;">
        <div class="pl-card">
            <label class="label-tag" for="log"><i class="bi bi-clipboard-data"></i> Paste GitHub Sync Job Log</label>
            <textarea id="log" name="log" class="su-input"
                      placeholder="Paste a [JOB #NNN] github_sync log here..."><?= h($inputLog) ?></textarea>

            <div style="display:flex; gap:8px; margin-top:12px; align-items:center; flex-wrap:wrap;">
                <button type="submit" class="pl-btn pl-btn-teal">
                    <i class="bi bi-magic"></i> Parse &amp; Save
                </button>
                <button type="button" class="pl-btn pl-btn-secondary" onclick="this.form.log.value=''; this.form.submit();">
                    <i class="bi bi-x-circle"></i> Clear
                </button>
                <span style="font-family:'Space Mono',monospace; font-size:.65rem; color:var(--pl-text-dim); margin-left:auto;">
                    Base: <?= h($repoBase) ?>
                </span>
            </div>
        </div>
    </form>

    <?php if ($didSubmit && $batchInfo !== null): ?>
        <?php
        $bc = $batchInfo;
        if ($bc['already_exists'] && $bc['new_count'] === 0) {
            $bannerClass = 'banner-info';
            $bannerIcon  = 'bi-info-circle';
            $bannerText  = 'This exact batch was already posted '
                          . ($bc['created_at'] ? 'on ' . date('M j, Y H:i', strtotime($bc['created_at'])) : '')
                          . ' — ' . (int)$bc['total'] . ' items. No new items added.';
        } elseif ($bc['already_exists'] && $bc['new_count'] > 0) {
            $bannerClass = 'banner-success';
            $bannerIcon  = 'bi-check2-circle';
            $bannerText  = 'Saved ' . (int)$bc['new_count'] . ' new item(s) into existing batch.';
        } elseif (!$bc['already_exists'] && $bc['new_count'] > 0) {
            $bannerClass = 'banner-success';
            $bannerIcon  = 'bi-check2-circle';
            $bannerText  = 'New batch saved — ' . (int)$bc['new_count'] . ' item(s) stored.';
        } else {
            $bannerClass = 'banner-warn';
            $bannerIcon  = 'bi-exclamation-triangle';
            $bannerText  = 'All ' . (int)$bc['total'] . ' items already exist in other batches. No new batch created.';
        }
        ?>
        <div class="banner <?= $bannerClass ?>">
            <i class="bi <?= $bannerIcon ?>"></i> <?= h($bannerText) ?>
        </div>

        <?php if (!empty($parsedItems)): ?>
        <div class="batch-card is-current"<?= $bc['id'] !== null ? ' data-batch-id="' . (int)$bc['id'] . '"' : '' ?>>
            <div class="batch-header">
                <div>
                    <div class="batch-title">
                        <?= $bc['id'] !== null ? h($bc['label']) : 'Parsed (unsaved)' ?>
                    </div>
                    <div class="batch-meta">
                        <?= count($parsedItems) ?> items ·
                        <?= (int)$bc['new_count'] ?> new ·
                        <?= (int)($bc['total'] - $bc['new_count']) ?> already existed
                    </div>
                </div>
                <div class="batch-actions">
                    <button type="button" class="pl-btn pl-btn-primary" onclick="copyCurrent()">
                        <i class="bi bi-clipboard-check"></i> Copy All URLs
                    </button>
                    <?php if ($bc['id'] !== null && $bc['already_exists'] === false): ?>
                    <button type="button" class="pl-btn pl-btn-danger" onclick="deleteBatch(<?= (int)$bc['id'] ?>)">
                        <i class="bi bi-trash"></i> Delete Batch
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="grid" id="currentGrid" data-grid-batch-id="<?= $bc['id'] !== null ? (int)$bc['id'] : '' ?>">
                <?php foreach ($parsedItems as $it): ?>
                    <div class="tile"
                         data-url="<?= h($it['raw_url']) ?>"
                         data-item-id="<?= (int)$it['db_id'] ?>"
                         data-batch-id="<?= $bc['id'] !== null ? (int)$bc['id'] : '' ?>"
                         title="<?= h($it['raw_url']) ?>">
                        <span class="flag <?= $it['is_new'] ? 'is-new' : 'is-old' ?>">
                            <?= $it['is_new'] ? 'NEW' : 'EXISTING' ?>
                        </span>
                        <button type="button" class="del-btn" title="Delete item"
                                onclick="event.stopPropagation(); deleteItem(<?= (int)$it['db_id'] ?>, <?= json_encode($it['filename'], JSON_UNESCAPED_SLASHES) ?>)">
                            ✕
                        </button>
                        <img loading="lazy" src="<?= h($it['raw_url']) ?>" alt="<?= h($it['filename']) ?>"
                             onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22150%22 height=%22150%22 fill=%22%23080b10%22><text x=%2250%25%22 y=%2250%25%22 fill=%22%235a6a80%22 font-family=%22monospace%22 font-size=%2210%22 text-anchor=%22middle%22 dy=%224%22>No Image</text></svg>';">
                        <span class="name"><?= h($it['filename']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    <?php elseif ($didSubmit): ?>
        <div class="banner banner-warn">
            <i class="bi bi-exclamation-triangle"></i> No image paths found in the provided log.
        </div>
    <?php endif; ?>

    <div class="section-head">
        <div class="section-head-title">
            <i class="bi bi-archive"></i> Saved Batches (<span id="savedBatchesCount"><?= count($allBatches) ?></span>)
        </div>
    </div>

    <div id="batchesContainer">
        <?php foreach ($allBatches as $b):
            if ($batchInfo !== null && $batchInfo['id'] !== null && (int)$b['id'] === (int)$batchInfo['id']) continue;
        ?>
        <div class="batch-card" data-batch-id="<?= (int)$b['id'] ?>">
            <div class="batch-header">
                <div>
                    <div class="batch-title"><?= h($b['label'] !== '' ? $b['label'] : 'Untitled batch') ?></div>
                    <div class="batch-meta">
                        <?= (int)$b['item_count'] ?> item<?= (int)$b['item_count'] === 1 ? '' : 's' ?> ·
                        <?= h(date('M j, Y H:i', strtotime($b['created_at']))) ?>
                    </div>
                </div>
                <div class="batch-actions">
                    <button type="button" class="pl-btn pl-btn-primary" onclick="copyBatch(<?= (int)$b['id'] ?>)">
                        <i class="bi bi-clipboard-check"></i> Copy All
                    </button>
                    <button type="button" class="pl-btn pl-btn-danger" onclick="deleteBatch(<?= (int)$b['id'] ?>)">
                        <i class="bi bi-trash"></i> Delete
                    </button>
                </div>
            </div>
            <div class="grid" data-grid-batch-id="<?= (int)$b['id'] ?>">
                <?php foreach ($b['items'] as $it): ?>
                    <div class="tile"
                         data-url="<?= h($it['raw_url']) ?>"
                         data-item-id="<?= (int)$it['id'] ?>"
                         data-batch-id="<?= (int)$b['id'] ?>"
                         title="<?= h($it['raw_url']) ?>">
                        <button type="button" class="del-btn" title="Delete item"
                                onclick="event.stopPropagation(); deleteItem(<?= (int)$it['id'] ?>, <?= json_encode($it['filename'], JSON_UNESCAPED_SLASHES) ?>)">
                            ✕
                        </button>
                        <img loading="lazy" src="<?= h($it['raw_url']) ?>" alt="<?= h($it['filename']) ?>"
                             onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22150%22 height=%22150%22 fill=%22%23080b10%22><text x=%2250%25%22 y=%2250%25%22 fill=%22%235a6a80%22 font-family=%22monospace%22 font-size=%2210%22 text-anchor=%22middle%22 dy=%224%22>No Image</text></svg>';">
                        <span class="name"><?= h($it['filename']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

</div>

<!-- ── CINEMAGIC HUB ASSET PICKER MODAL ───────────────────────── -->
<div class="cm-modal-backdrop" id="cmModalBackdrop" onmousedown="if(event.target===this) closeCmModal()">
    <div class="cm-modal-sheet" id="cmModalSheet">
        <div class="cm-handle" onclick="closeCmModal()"><div class="cm-handle-bar"></div></div>
        <div class="cm-header">
            <div class="cm-title"><i class="bi bi-collection-play"></i> Cinemagic Hub Asset Picker</div>
            <button class="cm-close-btn" onclick="closeCmModal()">✕</button>
        </div>

        <!-- Filter Selectors -->
        <div class="cm-controls-bar">
            <select id="cmSeriesSelect" class="su-input-sm" style="flex:2; min-width:180px;" onchange="onCmSeriesChange()">
                <option value="">— Select Series —</option>
            </select>
            <select id="cmEpisodeSelect" class="su-input-sm" style="flex:2; min-width:180px;" onchange="onCmEpisodeChange()">
                <option value="">— Select Episode —</option>
            </select>
            <button type="button" class="pl-btn pl-btn-teal" id="cmAddAllBtn" onclick="addAllCurrentEpisode()" disabled style="flex-shrink:0;">
                <i class="bi bi-plus-square"></i> Add All (<span id="cmFrameCount">0</span>)
            </button>
        </div>

        <!-- Frame Grid Area -->
        <div class="cm-grid-container" id="cmGridContainer">
            <div style="text-align:center; padding:30px; color:var(--pl-text-dim); font-size:0.8rem;" id="cmGridNotice">
                Select a series and episode above to load frames.
            </div>
            <div class="cm-frames-grid" id="cmFramesGrid" style="display:none;"></div>
        </div>
    </div>
</div>

<div id="toast"></div>

<script>
const toast = document.getElementById('toast');
let toastTimer;
function showToast(msg, isError) {
    toast.textContent = msg;
    toast.classList.toggle('error', !!isError);
    toast.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('show'), 2000);
}

function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    return new Promise((res, rej) => {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy') ? res() : rej(); }
        catch (e) { rej(e); }
        finally { ta.remove(); }
    });
}

function bindTileClick(tile) {
    tile.addEventListener('click', () => {
        const url = tile.dataset.url;
        if (!url) return;
        copyText(url).then(() => {
            tile.classList.add('copied');
            setTimeout(() => tile.classList.remove('copied'), 1400);
            showToast('✓ Copied');
        }).catch(() => showToast('✗ Copy failed', true));
    });
}

document.querySelectorAll('.tile').forEach(bindTileClick);

function copyCurrent() {
    const urls = Array.from(document.querySelectorAll('#currentGrid .tile'))
                      .map(t => t.dataset.url);
    copyText(urls.join('\n')).then(() => showToast('✓ Copied ' + urls.length + ' URLs'));
}

function copyBatch(batchId) {
    const grid = document.querySelector(`.grid[data-grid-batch-id="${batchId}"]`);
    if (!grid) return;
    const urls = Array.from(grid.querySelectorAll('.tile')).map(t => t.dataset.url);
    copyText(urls.join('\n')).then(() => showToast('✓ Copied ' + urls.length + ' URLs'));
}

async function postAction(action, data = {}) {
    const fd = new FormData();
    fd.append('action', action);
    for (const [k, v] of Object.entries(data)) {
        fd.append(k, v);
    }
    const r = await fetch(location.pathname, { method: 'POST', body: fd });
    return r.json();
}

async function deleteItem(id, filename) {
    if (!id) return;
    if (!confirm(`Delete "${filename}" from the archive?`)) return;
    try {
        const res = await postAction('delete_item', { id });
        if (!res.success) throw new Error(res.error || 'Failed');

        document.querySelectorAll(`.tile[data-item-id="${id}"]`).forEach(el => el.remove());

        document.querySelectorAll(`.batch-card[data-batch-id="${res.batch_id}"]`).forEach(card => {
            const grid = card.querySelector('.grid');
            const remaining = grid ? grid.querySelectorAll('.tile').length : 0;
            if (remaining === 0) {
                card.remove();
            } else {
                const meta = card.querySelector('.batch-meta');
                if (meta) meta.textContent = meta.textContent.replace(/\d+ items?/, `${remaining} item${remaining === 1 ? '' : 's'}`);
            }
        });

        updateTotalBadgeCount(-1);
        showToast('✓ Deleted');
    } catch (e) {
        showToast('✗ ' + e.message, true);
    }
}

async function deleteBatch(id) {
    if (!id) return;
    if (!confirm('Delete this entire batch and all of its items?')) return;
    try {
        const res = await postAction('delete_batch', { id });
        if (!res.success) throw new Error(res.error || 'Failed');

        const card = document.querySelector(`.batch-card[data-batch-id="${id}"]`);
        const itemCount = card ? card.querySelectorAll('.tile').length : 0;

        document.querySelectorAll(`.batch-card[data-batch-id="${id}"]`).forEach(el => el.remove());
        document.querySelectorAll(`.tile[data-batch-id="${id}"]`).forEach(el => el.remove());

        updateTotalBadgeCount(-itemCount);
        showToast('✓ Batch deleted');
    } catch (e) {
        showToast('✗ ' + e.message, true);
    }
}

function updateTotalBadgeCount(delta) {
    const badge = document.getElementById('totalStoredBadge');
    if (!badge) return;
    const cur = parseInt(badge.textContent) || 0;
    const updated = Math.max(0, cur + delta);
    badge.textContent = `${updated} items stored`;
}

// ── CINEMAGIC HUB MODAL & DRAG/DROP LOGIC ──────────────────────
let cmSeriesCache   = [];
let cmEpisodesCache = [];
let cmFramesCache   = [];

function openCmModal() {
    document.getElementById('cmModalBackdrop').classList.add('active');
    if (cmSeriesCache.length === 0) {
        loadCmSeries();
    }
}

function closeCmModal() {
    document.getElementById('cmModalBackdrop').classList.remove('active');
}

async function loadCmSeries() {
    const res = await postAction('get_cm_series');
    if (res.success && res.series) {
        cmSeriesCache = res.series;
        const sel = document.getElementById('cmSeriesSelect');
        sel.innerHTML = '<option value="">— Select Series —</option>' +
            cmSeriesCache.map(s => `<option value="${s.id}">${s.title} (${s.status})</option>`).join('');
    }
}

async function onCmSeriesChange() {
    const seriesId = document.getElementById('cmSeriesSelect').value;
    const epSel = document.getElementById('cmEpisodeSelect');
    epSel.innerHTML = '<option value="">— Loading Episodes… —</option>';
    document.getElementById('cmAddAllBtn').disabled = true;
    document.getElementById('cmFrameCount').textContent = '0';
    document.getElementById('cmFramesGrid').style.display = 'none';
    document.getElementById('cmGridNotice').style.display = 'block';
    document.getElementById('cmGridNotice').textContent = 'Loading episodes…';

    if (!seriesId) {
        epSel.innerHTML = '<option value="">— Select Episode —</option>';
        document.getElementById('cmGridNotice').textContent = 'Select a series and episode above to load frames.';
        return;
    }

    const res = await postAction('get_cm_episodes', { series_id: seriesId });
    if (res.success && res.episodes) {
        cmEpisodesCache = res.episodes;
        if (cmEpisodesCache.length === 0) {
            epSel.innerHTML = '<option value="">— No episodes found —</option>';
            document.getElementById('cmGridNotice').textContent = 'No episodes attached to this series.';
            return;
        }
        epSel.innerHTML = '<option value="">— Select Episode —</option>' +
            cmEpisodesCache.map(ep => `<option value="${ep.id}">[${ep.season_name}] ${ep.name}</option>`).join('');
        document.getElementById('cmGridNotice').textContent = 'Select an episode to view frames.';
    } else {
        epSel.innerHTML = '<option value="">— Error loading episodes —</option>';
        document.getElementById('cmGridNotice').textContent = 'Error loading episodes.';
    }
}

async function onCmEpisodeChange() {
    const seriesId = document.getElementById('cmSeriesSelect').value;
    const seqId = document.getElementById('cmEpisodeSelect').value;
    const notice = document.getElementById('cmGridNotice');
    const grid = document.getElementById('cmFramesGrid');
    const addAllBtn = document.getElementById('cmAddAllBtn');

    if (!seqId || !seriesId) {
        grid.style.display = 'none';
        notice.style.display = 'block';
        notice.textContent = 'Select an episode to view frames.';
        addAllBtn.disabled = true;
        document.getElementById('cmFrameCount').textContent = '0';
        return;
    }

    notice.style.display = 'block';
    notice.textContent = 'Loading frames from Cinemagic Hub…';
    grid.style.display = 'none';

    const res = await postAction('get_cm_frames', { series_id: seriesId, sequence_id: seqId });
    if (res.success && res.frames) {
        cmFramesCache = res.frames;
        document.getElementById('cmFrameCount').textContent = cmFramesCache.length;
        addAllBtn.disabled = cmFramesCache.length === 0;

        if (cmFramesCache.length === 0) {
            notice.textContent = 'No frames found in this sequence.';
            return;
        }

        notice.style.display = 'none';
        grid.style.display = 'grid';

        const seriesTitle = res.series_title;
        const seqName = res.sequence_name;

        grid.innerHTML = cmFramesCache.map(f => {
            return `
            <div class="cm-frame-card"
                 data-frame-id="${f.frame_id}"
                 data-path="${f.path}"
                 data-filename="${f.filename}"
                 data-raw-url="${f.raw_url}"
                 data-local-thumb="${f.local_thumb}"
                 data-series-title="${seriesTitle.replace(/"/g, '&quot;')}"
                 data-episode-name="${seqName.replace(/"/g, '&quot;')}">
                <div class="cm-drag-handle" title="Drag to add to batch"><i class="bi bi-arrows-move"></i></div>
                <button type="button" class="cm-add-btn" title="Add to current batch" onclick="event.stopPropagation(); addSingleCmItem(this)">
                    <i class="bi bi-plus-lg"></i>
                </button>
                <img src="${f.local_thumb}" loading="lazy" alt="${f.filename}" onerror="this.onerror=null;this.src='${f.raw_url}';">
                <div class="cm-frame-label">#${f.frame_id} · ${f.filename}</div>
            </div>`;
        }).join('');
    } else {
        notice.textContent = res.error || 'Failed to load frames.';
    }
}

// ── ADD ITEMS TO BATCH (DOM + DB) ───────────────────────────────
function createTileElement(item) {
    const tile = document.createElement('div');
    tile.className = 'tile';
    tile.dataset.url = item.raw_url;
    tile.dataset.itemId = item.id;
    tile.dataset.batchId = item.batch_id;
    tile.title = item.raw_url;

    tile.innerHTML = `
        <span class="flag ${item.is_new ? 'is-new' : 'is-old'}">${item.is_new ? 'NEW' : 'EXISTING'}</span>
        <button type="button" class="del-btn" title="Delete item"
                onclick="event.stopPropagation(); deleteItem(${item.id}, ${JSON.stringify(item.filename)})">
            ✕
        </button>
        <img loading="lazy" src="${item.raw_url}" alt="${item.filename}"
             onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22150%22 height=%22150%22 fill=%22%23080b10%22><text x=%2250%25%22 y=%2250%25%22 fill=%22%235a6a80%22 font-family=%22monospace%22 font-size=%2210%22 text-anchor=%22middle%22 dy=%224%22>No Image</text></svg>';">
        <span class="name">${item.filename}</span>
    `;

    bindTileClick(tile);
    return tile;
}

function appendItemToBatchDom(batchId, batchLabel, item) {
    let card = document.querySelector(`.batch-card[data-batch-id="${batchId}"]`);
    if (!card) {
        // Create new batch card in DOM
        card = document.createElement('div');
        card.className = 'batch-card';
        card.dataset.batchId = batchId;
        card.innerHTML = `
            <div class="batch-header">
                <div>
                    <div class="batch-title">${batchLabel || 'New Batch'}</div>
                    <div class="batch-meta">1 item · Just now</div>
                </div>
                <div class="batch-actions">
                    <button type="button" class="pl-btn pl-btn-primary" onclick="copyBatch(${batchId})">
                        <i class="bi bi-clipboard-check"></i> Copy All
                    </button>
                    <button type="button" class="pl-btn pl-btn-danger" onclick="deleteBatch(${batchId})">
                        <i class="bi bi-trash"></i> Delete
                    </button>
                </div>
            </div>
            <div class="grid" data-grid-batch-id="${batchId}"></div>
        `;
        const container = document.getElementById('batchesContainer');
        container.insertBefore(card, container.firstChild);
    } else {
        // Update batch meta count
        const grid = card.querySelector('.grid');
        const count = grid ? grid.querySelectorAll('.tile').length + 1 : 1;
        const meta = card.querySelector('.batch-meta');
        if (meta) meta.textContent = meta.textContent.replace(/\d+ items?/, `${count} item${count === 1 ? '' : 's'}`);
    }

    const grid = card.querySelector('.grid');
    if (grid) {
        grid.appendChild(createTileElement(item));
    }
    updateTotalBadgeCount(1);
}

// Quick add single item via click
async function addSingleCmItem(btn) {
    const card = btn.closest('.cm-frame-card');
    if (!card) return;

    btn.disabled = true;
    const origHtml = btn.innerHTML;
    btn.innerHTML = '⋯';

    // Target active or latest batch if exists
    const firstBatch = document.querySelector('.batch-card');
    const targetBatchId = firstBatch ? parseInt(firstBatch.dataset.batchId) : 0;
    const batchLabel = `[Cinemagic] ${card.dataset.seriesTitle} — ${card.dataset.episodeName}`;

    try {
        const res = await postAction('add_cm_item', {
            path: card.dataset.path,
            filename: card.dataset.filename,
            raw_url: card.dataset.rawUrl,
            batch_id: targetBatchId,
            batch_label: batchLabel
        });

        if (res.success && res.item) {
            appendItemToBatchDom(res.batch_id, batchLabel, res.item);
            btn.innerHTML = '✓';
            showToast('✓ Added to batch');
            setTimeout(() => { btn.innerHTML = origHtml; btn.disabled = false; }, 1200);
        } else {
            throw new Error(res.error || 'Failed');
        }
    } catch (e) {
        showToast('✗ ' + e.message, true);
        btn.innerHTML = origHtml;
        btn.disabled = false;
    }
}

// Add all frames in currently selected episode
async function addAllCurrentEpisode() {
    const seriesId = document.getElementById('cmSeriesSelect').value;
    const seqId = document.getElementById('cmEpisodeSelect').value;
    if (!seriesId || !seqId) return;

    const btn = document.getElementById('cmAddAllBtn');
    btn.disabled = true;
    const origHtml = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Adding…';

    const firstBatch = document.querySelector('.batch-card');
    const targetBatchId = firstBatch ? parseInt(firstBatch.dataset.batchId) : 0;

    try {
        const res = await postAction('add_cm_batch', {
            series_id: seriesId,
            sequence_id: seqId,
            batch_id: targetBatchId
        });

        if (res.success && res.items) {
            for (const item of res.items) {
                appendItemToBatchDom(res.batch_id, res.batch_label, item);
            }
            showToast(`✓ Added ${res.count} frames to batch`);
            closeCmModal();
        } else {
            throw new Error(res.error || 'Failed');
        }
    } catch (e) {
        showToast('✗ ' + e.message, true);
    } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
}

// ── POINTER DRAG & DROP FROM MODAL ONTO BATCHES ─────────────────
let pointerCmDragSrc = null;
let pointerCmClone   = null;
let cmOffsetX = 0;
let cmOffsetY = 0;

document.addEventListener('pointerdown', e => {
    const handle = e.target.closest('.cm-drag-handle');
    if (!handle) return;
    const card = handle.closest('.cm-frame-card');
    if (!card) return;

    pointerCmDragSrc = card;
    const rect = card.getBoundingClientRect();
    cmOffsetX = e.clientX - rect.left;
    cmOffsetY = e.clientY - rect.top;

    pointerCmClone = card.cloneNode(true);
    pointerCmClone.style.cssText = `
        position: fixed; left: ${rect.left}px; top: ${rect.top}px;
        width: ${rect.width}px; height: ${rect.height}px;
        opacity: 0.95; pointer-events: none; z-index: 999999;
        border: 2px solid var(--pl-teal); border-radius: 6px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.8);
    `;
    document.body.appendChild(pointerCmClone);

    // Minimize modal during drag so page drop targets are visible
    closeCmModal();

    handle.setPointerCapture(e.pointerId);
    e.preventDefault();
}, { passive: false });

document.addEventListener('pointermove', e => {
    if (!pointerCmClone || !pointerCmDragSrc) return;
    e.preventDefault();

    pointerCmClone.style.left = (e.clientX - cmOffsetX) + 'px';
    pointerCmClone.style.top  = (e.clientY - cmOffsetY) + 'px';

    // Clear previous drag-target-hover
    document.querySelectorAll('.drag-target-hover').forEach(el => el.classList.remove('drag-target-hover'));

    // Check hovered elements under pointer
    const target = document.elementFromPoint(e.clientX, e.clientY);
    if (!target) return;

    const batchCard = target.closest('.batch-card');
    const newZone   = target.closest('#newBatchDropZone');

    if (batchCard) {
        batchCard.classList.add('drag-target-hover');
    } else if (newZone) {
        newZone.classList.add('drag-target-hover');
    }
}, { passive: false });

document.addEventListener('pointerup', async e => {
    if (!pointerCmDragSrc) return;

    const card = pointerCmDragSrc;
    pointerCmDragSrc = null;
    if (pointerCmClone) {
        pointerCmClone.remove();
        pointerCmClone = null;
    }

    document.querySelectorAll('.drag-target-hover').forEach(el => el.classList.remove('drag-target-hover'));

    const target = document.elementFromPoint(e.clientX, e.clientY);
    if (!target) return;

    const batchCard = target.closest('.batch-card');
    const newZone   = target.closest('#newBatchDropZone');
    const workspace = target.closest('#mainWorkspace');

    if (batchCard || newZone || workspace) {
        const targetBatchId = batchCard ? parseInt(batchCard.dataset.batchId) : 0;
        const batchLabel = `[Cinemagic] ${card.dataset.seriesTitle} — ${card.dataset.episodeName}`;

        try {
            const res = await postAction('add_cm_item', {
                path: card.dataset.path,
                filename: card.dataset.filename,
                raw_url: card.dataset.rawUrl,
                batch_id: targetBatchId,
                batch_label: batchLabel
            });

            if (res.success && res.item) {
                appendItemToBatchDom(res.batch_id, batchLabel, res.item);
                showToast('✓ Added to batch');
            } else {
                throw new Error(res.error || 'Failed');
            }
        } catch (err) {
            showToast('✗ ' + err.message, true);
        }
    }
});
</script>

</body>
</html>