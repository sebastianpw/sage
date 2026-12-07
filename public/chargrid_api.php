<?php
// public/chargrid_api.php
// Backend API for CharGrid Studio (clones cvbatch_api patterns without Fuzz, adds async PyAPI bridge)
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
$userId = $_SESSION['user_id'] ?? null;

_ensureChargridTables($pdo);

$raw = file_get_contents('php://input');
$input = ($raw ? json_decode($raw, true) : null) ?: $_POST;
$action = $input['action'] ?? $_GET['action'] ?? '';
// Resolve PyAPI URL using the project's echo script (same as PyApiVectorService::getApiUrl)
$script = $spw->getProjectPath() . '/bash/pyapi_echo.sh';
$detectedPyapiUrl = trim((string)shell_exec('sh ' . escapeshellarg($script)));

$pyapiUrl = rtrim((string)($input['pyapi_url'] ?? $_GET['pyapi_url'] ?? ($detectedPyapiUrl ?: 'http://127.0.0.1:8009')), '/');

try {
    switch ($action) {

        case 'pyapi_health': {
            $res = _pyapiGet("$pyapiUrl/chargrid/health", 5);
            echo json_encode(['ok' => (bool)$res, 'pyapi' => $res]);
            break;
        }

        // ── Session CRUD ─────────────────────────────────────────────────────
        case 'list_sessions': {
            $stmt = $pdo->query("
                SELECT id, name, status, current_stage, narrative_sequence_id, updated_at
                FROM chargrid_sessions
                ORDER BY updated_at DESC, id DESC
                LIMIT 60
            ");
            echo json_encode(['ok' => true, 'sessions' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;
        }

        case 'save_session': {
            $id = !empty($input['id']) ? (int)$input['id'] : 0;
            $name = trim((string)($input['name'] ?? '')) ?: ('CharGrid ' . date('Y-m-d H:i'));
            $configJson = json_encode($input['config'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE chargrid_sessions SET name = ?, config_json = ? WHERE id = ?");
                $stmt->execute([$name, $configJson, $id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO chargrid_sessions (name, status, current_stage, config_json) VALUES (?, 'idle', 'idle', ?)");
                $stmt->execute([$name, $configJson]);
                $id = (int)$pdo->lastInsertId();
            }
            echo json_encode(['ok' => true, 'id' => $id, 'name' => $name]);
            break;
        }

        case 'load_session': {
            $id = (int)($input['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) throw new Exception('Session ID required');
            $payload = _fetchSessionStatusPayload($pdo, $id, $pyapiUrl);
            echo json_encode(['ok' => true] + $payload);
            break;
        }

        case 'delete_session': {
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) throw new Exception('Session ID required');
            $pdo->prepare("DELETE FROM chargrid_items WHERE session_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM chargrid_sessions WHERE id = ?")->execute([$id]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'get_session_status': {
            $id = (int)($input['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) throw new Exception('Session ID required');
            $payload = _fetchSessionStatusPayload($pdo, $id, $pyapiUrl);
            echo json_encode(['ok' => true] + $payload);
            break;
        }

        // ── Autocompletes (NO Fuzz) ──────────────────────────────────────────
        case 'search_sketches': {
            $q = trim((string)($input['q'] ?? ''));
            if (is_numeric($q)) {
                $stmt = $pdo->prepare("SELECT id, name FROM sketches WHERE id = ? OR name LIKE ? ORDER BY id DESC LIMIT 25");
                $stmt->execute([(int)$q, "%$q%"]);
            } else {
                $stmt = $pdo->prepare("SELECT id, name FROM sketches WHERE name LIKE ? ORDER BY id DESC LIMIT 25");
                $stmt->execute(["%$q%"]);
            }
            echo json_encode(['ok' => true, 'results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;
        }

        case 'search_map_runs': {
            $q = trim((string)($input['q'] ?? ''));
            if ($q === '') {
                $stmt = $pdo->query("SELECT id, note, created_at FROM map_runs WHERE entity_type = 'sketches' ORDER BY id DESC LIMIT 25");
            } elseif (is_numeric($q)) {
                $stmt = $pdo->prepare("SELECT id, note, created_at FROM map_runs WHERE entity_type = 'sketches' AND (id = ? OR note LIKE ?) ORDER BY id DESC LIMIT 25");
                $stmt->execute([(int)$q, "%$q%"]);
            } else {
                $stmt = $pdo->prepare("SELECT id, note, created_at FROM map_runs WHERE entity_type = 'sketches' AND note LIKE ? ORDER BY id DESC LIMIT 25");
                $stmt->execute(["%$q%"]);
            }
            echo json_encode(['ok' => true, 'results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;
        }

        case 'search_narrative_sequences': {
            $q = trim((string)($input['q'] ?? ''));
            if ($q === '') {
                $stmt = $pdo->query("SELECT id, name FROM narrative_sequences ORDER BY id DESC LIMIT 25");
            } elseif (is_numeric($q)) {
                $stmt = $pdo->prepare("SELECT id, name FROM narrative_sequences WHERE id = ? OR name LIKE ? ORDER BY id DESC LIMIT 25");
                $stmt->execute([(int)$q, "%$q%"]);
            } else {
                $stmt = $pdo->prepare("SELECT id, name FROM narrative_sequences WHERE name LIKE ? ORDER BY id DESC LIMIT 25");
                $stmt->execute(["%$q%"]);
            }
            echo json_encode(['ok' => true, 'results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;
        }

        case 'resolve_sequence_sketches': {
            $seqId = (int)($input['sequence_id'] ?? 0);
            if ($seqId <= 0) throw new Exception('sequence_id required');
            $stmt = $pdo->prepare("SELECT id, name, sequence_data FROM narrative_sequences WHERE id = ?");
            $stmt->execute([$seqId]);
            $seq = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$seq) throw new Exception('Sequence not found');

            $seqData = json_decode($seq['sequence_data'] ?? '[]', true);
            if (!is_array($seqData)) $seqData = [];

            $sketchIdMap = [];
            $frameCount = 0;
            foreach ($seqData as $entry) {
                if (is_numeric($entry)) {
                    $sketchIdMap[(int)$entry] = true;
                } elseif (is_array($entry)) {
                    $sid = (int)($entry['sketch_id'] ?? $entry['sketchId'] ?? 0);
                    $fid = (int)($entry['frame_id'] ?? $entry['frameId'] ?? 0);
                    if ($sid > 0) $sketchIdMap[$sid] = true;
                    if ($fid > 0) $frameCount++;
                }
            }

            $sketches = [];
            if (!empty($sketchIdMap)) {
                $ids = array_keys($sketchIdMap);
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $stS = $pdo->prepare("SELECT id, name FROM sketches WHERE id IN ($ph) ORDER BY id ASC");
                $stS->execute($ids);
                $sketches = $stS->fetchAll(PDO::FETCH_ASSOC);
            }
            echo json_encode(['ok' => true, 'sketches' => $sketches, 'frame_count' => $frameCount, 'sequence_id' => $seqId]);
            break;
        }

        case 'list_scheduled_tasks': {
            $rows = $pdo->query("SELECT id, name, script_path, args, active FROM scheduled_tasks WHERE script_path LIKE '%genworker%' OR script_path LIKE '%genhance%' OR script_path LIKE '%genframe%' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'tasks' => $rows]);
            break;
        }

        case 'fetch_frames_for_calibrator': {
            $q = trim((string)($input['q'] ?? $_GET['q'] ?? ''));
            if ($q !== '' && is_numeric($q)) {
                $stmt = $pdo->prepare("
                    SELECT f.id, f.filename, f.name, f.entity_id, s.name AS sketch_name
                    FROM frames f
                    LEFT JOIN sketches s ON s.id = f.entity_id AND f.entity_type = 'sketches'
                    WHERE f.id = ? OR (f.entity_type = 'sketches' AND f.entity_id = ?)
                    ORDER BY f.id DESC LIMIT 24
                ");
                $stmt->execute([(int)$q, (int)$q]);
            } elseif ($q !== '') {
                $stmt = $pdo->prepare("
                    SELECT f.id, f.filename, f.name, f.entity_id, s.name AS sketch_name
                    FROM frames f
                    LEFT JOIN sketches s ON s.id = f.entity_id AND f.entity_type = 'sketches'
                    WHERE f.name LIKE ? OR s.name LIKE ?
                    ORDER BY f.id DESC LIMIT 24
                ");
                $stmt->execute(["%$q%", "%$q%"]);
            } else {
                $stmt = $pdo->query("
                    SELECT f.id, f.filename, f.name, f.entity_id, s.name AS sketch_name
                    FROM frames f
                    LEFT JOIN sketches s ON s.id = f.entity_id AND f.entity_type = 'sketches'
                    WHERE f.entity_type = 'sketches'
                    ORDER BY f.id DESC LIMIT 24
                ");
            }
            echo json_encode(['ok' => true, 'frames' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;
        }

        // ── Resolve Source Items & Start Async Pipeline ──────────────────────
        case 'start_pipeline': {
            $sessionId = !empty($input['session_id']) ? (int)$input['session_id'] : 0;
            $sessionName = trim((string)($input['name'] ?? '')) ?: ('CharGrid ' . date('Y-m-d H:i'));
            $config = $input['config'] ?? [];
            $mode = $input['mode'] ?? 'full'; // full | resume | cut_only

            if ($sessionId <= 0) {
                $stmt = $pdo->prepare("INSERT INTO chargrid_sessions (name, status, current_stage, config_json) VALUES (?, 'idle', 'idle', ?)");
                $stmt->execute([$sessionName, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                $sessionId = (int)$pdo->lastInsertId();
            } else {
                $pdo->prepare("UPDATE chargrid_sessions SET name = ?, config_json = ? WHERE id = ?")
                    ->execute([$sessionName, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $sessionId]);
            }

            if ($mode === 'full') {
                $resolvedItems = _resolveSourceItems($pdo, $config, $pyapiUrl);
                if (empty($resolvedItems)) {
                    throw new Exception('No source sketches/frames resolved from your selection.');
                }

                $pdo->beginTransaction();
                $pdo->prepare("DELETE FROM chargrid_items WHERE session_id = ?")->execute([$sessionId]);
                $ins = $pdo->prepare("
                    INSERT INTO chargrid_items (session_id, sort_order, source_sketch_id, source_sketch_name, group_frame_id, status, message)
                    VALUES (?, ?, ?, ?, ?, 'pending', ?)
                ");
                foreach ($resolvedItems as $idx => $ri) {
                    $msg = !empty($ri['group_frame_id'])
                        ? "Ready (existing Frame #{$ri['group_frame_id']})"
                        : "Pending group generation";
                    $ins->execute([
                        $sessionId,
                        $idx + 1,
                        $ri['sketch_id'],
                        $ri['sketch_name'],
                        $ri['group_frame_id'],
                        $msg,
                    ]);
                }
                $newSeqId = null;
                if (!empty($config['step3']['create_narseq'])) {
                    $seqName = trim((string)($config['step3']['narseq_name'] ?? ''));
                    if ($seqName === '') {
                        $seqName = "CharGrid: $sessionName (#$sessionId)";
                    }
                    $seqDesc = "Auto-extracted character references from CharGrid Session #$sessionId";
                    $stNs = $pdo->prepare("INSERT INTO narrative_sequences (name, description, sequence_data) VALUES (?, ?, '[]')");
                    $stNs->execute([mb_substr($seqName, 0, 255), $seqDesc]);
                    $newSeqId = (int)$pdo->lastInsertId();
                }

                $pdo->prepare("UPDATE chargrid_sessions SET logs_text = '', error_message = NULL, cancel_requested = 0, narrative_sequence_id = ? WHERE id = ?")
                    ->execute([$newSeqId, $sessionId]);
                $pdo->commit();
            }

            $pyPayload = [
                'session_id'     => $sessionId,
                'project_root'   => $spw->getProjectPath(),
                'frames_dir_abs' => rtrim($spw->getFramesDir(), '/'),
                'frames_dir_rel' => rtrim($spw->getFramesDirRel(), '/'),
                'user_id'        => $userId ? (int)$userId : null,
                'mode'           => $mode,
            ];
            $pyRes = _pyapiPost("$pyapiUrl/chargrid/start", $pyPayload);

            $statusPayload = _fetchSessionStatusPayload($pdo, $sessionId, $pyapiUrl);
            echo json_encode(['ok' => true, 'pyapi' => $pyRes] + $statusPayload);
            break;
        }

        case 'stop_pipeline': {
            $sessionId = (int)($input['session_id'] ?? 0);
            if ($sessionId <= 0) throw new Exception('session_id required');
            $pdo->prepare("UPDATE chargrid_sessions SET cancel_requested = 1 WHERE id = ?")->execute([$sessionId]);
            // Stop must also work when PyAPI was restarted mid-run: then
            // RUNNING_SESSIONS is empty, no worker will ever consume
            // cancel_requested, and the DB would stay running forever.
            // So: try PyAPI, then check if a live thread still exists.
            // If not, force-stop here in the DB, the source of truth for the UI.
            $pyRes = null;
            $pyErr = null;
            try {
                $pyRes = _pyapiPost("$pyapiUrl/chargrid/stop/$sessionId", []);
            } catch (Throwable $e) {
                $pyErr = $e->getMessage();
            }
            $pyRunning = false;
            $chk = _pyapiGet("$pyapiUrl/chargrid/running/$sessionId", 2);
            if (is_array($chk)) $pyRunning = !empty($chk['running']);
            if ($pyRunning === false) {
                $forceStmt = $pdo->prepare("UPDATE chargrid_sessions SET status = 'stopped', current_stage = 'stopped', cancel_requested = 0, error_message = 'Stopped: no live PyAPI pipeline thread (orphaned after PyAPI restart or already finished)' WHERE id = ? AND status IN ('running','queued')");
                $forceStmt->execute([$sessionId]);
                if ($forceStmt->rowCount() > 0) {
                    $pdo->prepare("UPDATE chargrid_items SET status = 'pending', message = 'Reset after force-stop - will re-queue on Resume' WHERE session_id = ? AND status IN ('step1_queued','step1_running','step2_queued','step2_running','step3_cutting','step4_cv')")->execute([$sessionId]);
                    $pdo->prepare("UPDATE map_run_queue SET status = 'cancelled', error_msg = 'CharGrid session force-stopped' WHERE map_run_id IN (SELECT group_map_run_id FROM chargrid_items WHERE session_id = ? UNION SELECT grid_map_run_id FROM chargrid_items WHERE session_id = ?) AND status IN ('pending','processing')")->execute([$sessionId, $sessionId]);
                    $pdo->prepare("UPDATE chargrid_sessions SET logs_text = CONCAT(COALESCE(logs_text, ''), CONCAT('[', DATE_FORMAT(NOW(), '%H:%i:%s'), '] Stop: force-stopped orphaned session (no live PyAPI thread)\n')) WHERE id = ?")->execute([$sessionId]);
                }
            }
            $statusPayload = _fetchSessionStatusPayload($pdo, $sessionId, $pyapiUrl);
            echo json_encode(['ok' => true, 'pyapi' => $pyRes, 'pyapi_error' => $pyErr, 'pyapi_thread_active' => $pyRunning] + $statusPayload);
            break;
        }

        case 'retry_failed': {
            $sessionId = (int)($input['session_id'] ?? 0);
            if ($sessionId <= 0) throw new Exception('session_id required');
            $upd = $pdo->prepare("UPDATE chargrid_items SET status = 'pending', message = 'Queued for retry' WHERE session_id = ? AND status = 'failed'");
            $upd->execute([$sessionId]);
            echo json_encode(['ok' => true, 'reset_count' => $upd->rowCount()]);
            break;
        }

        case 'recut_item': {
            $sessionId = (int)($input['session_id'] ?? 0);
            $itemId = (int)($input['item_id'] ?? 0);
            if ($sessionId <= 0 || $itemId <= 0) throw new Exception('session_id and item_id required');

            // Save latest step3/step4 config first if provided
            if (!empty($input['config'])) {
                $pdo->prepare("UPDATE chargrid_sessions SET config_json = ? WHERE id = ?")
                    ->execute([json_encode($input['config'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $sessionId]);
            }

            $pyPayload = [
                'session_id'     => $sessionId,
                'item_id'        => $itemId,
                'project_root'   => $spw->getProjectPath(),
                'frames_dir_abs' => rtrim($spw->getFramesDir(), '/'),
                'frames_dir_rel' => rtrim($spw->getFramesDirRel(), '/'),
                'user_id'        => $userId ? (int)$userId : null,
            ];
            $pyRes = _pyapiPost("$pyapiUrl/chargrid/cut_item", $pyPayload, 120);
            $statusPayload = _fetchSessionStatusPayload($pdo, $sessionId, $pyapiUrl);
            echo json_encode(['ok' => true, 'cut_result' => $pyRes] + $statusPayload);
            break;
        }

        default:
            throw new Exception("Unknown action: $action");
    }
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

// ── Helpers ──────────────────────────────────────────────────────────────────

function _ensureChargridTables(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `chargrid_sessions` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `name` varchar(255) NOT NULL,
          `status` enum('idle','queued','running','completed','stopped','error') NOT NULL DEFAULT 'idle',
          `current_stage` varchar(64) NOT NULL DEFAULT 'idle',
          `config_json` longtext DEFAULT NULL,
          `progress_json` longtext DEFAULT NULL,
          `logs_text` longtext DEFAULT NULL,
          `narrative_sequence_id` int(11) DEFAULT NULL,
          `cancel_requested` tinyint(1) NOT NULL DEFAULT 0,
          `error_message` text DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `chargrid_items` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `session_id` int(11) NOT NULL,
          `sort_order` int(11) NOT NULL DEFAULT 0,
          `source_sketch_id` int(11) NOT NULL,
          `source_sketch_name` varchar(100) DEFAULT NULL,
          `group_frame_id` int(11) DEFAULT NULL,
          `group_map_run_id` int(11) DEFAULT NULL,
          `group_queue_id` bigint(20) DEFAULT NULL,
          `enhancement_id` int(11) DEFAULT NULL,
          `grid_frame_id` int(11) DEFAULT NULL,
          `grid_map_run_id` int(11) DEFAULT NULL,
          `grid_queue_id` bigint(20) DEFAULT NULL,
          `cut_map_run_id` int(11) DEFAULT NULL,
          `output_json` longtext DEFAULT NULL,
          `status` varchar(32) NOT NULL DEFAULT 'pending',
          `message` text DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`),
          KEY `idx_cg_session` (`session_id`),
          KEY `idx_cg_source_sketch` (`source_sketch_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    ");
}

function _getLatestFrameForSketch(PDO $pdo, int $sketchId): ?int
{
    $st1 = $pdo->prepare("SELECT id FROM frames WHERE entity_type = 'sketches' AND entity_id = ? ORDER BY id DESC LIMIT 1");
    $st1->execute([$sketchId]);
    $fid = $st1->fetchColumn();
    if (!$fid) {
        $st2 = $pdo->prepare("SELECT from_id FROM frames_2_sketches WHERE to_id = ? ORDER BY from_id DESC LIMIT 1");
        $st2->execute([$sketchId]);
        $fid = $st2->fetchColumn();
    }
    return $fid ? (int)$fid : null;
}

function _resolveSourceItems(PDO $pdo, array $config, string $pyapiUrl = 'http://127.0.0.1:8009'): array
{
    $mode = $config['source_mode'] ?? 'standard';
    $items = [];
    $seenKeys = [];

    $pushItem = function (int $sketchId, string $sketchName, ?int $frameId) use (&$items, &$seenKeys) {
        $key = $sketchId . ':' . ($frameId ?? 0);
        if (isset($seenKeys[$key])) return;
        $seenKeys[$key] = true;
        $items[] = [
            'sketch_id'      => $sketchId,
            'sketch_name'    => $sketchName,
            'group_frame_id' => $frameId,
        ];
    };

    if ($mode === 'prompts') {
        $rawPrompts = trim((string)($config['batch_prompts'] ?? ''));
        $prefix = trim((string)($config['batch_prefix'] ?? 'CharGroup')) ?: 'CharGroup';
        if ($rawPrompts === '') {
            throw new Exception('Batch prompt text is empty');
        }

        $prompts = [];
        $decoded = json_decode($rawPrompts, true);
        if (is_array($decoded)) {
            foreach ($decoded as $p) {
                if (is_string($p) && trim($p) !== '') $prompts[] = ['name' => '', 'description' => trim($p)];
                elseif (is_array($p) && !empty($p['description'] ?? $p['prompt'] ?? '')) {
                    $prompts[] = ['name' => trim((string)($p['name'] ?? '')), 'description' => trim((string)($p['description'] ?? $p['prompt']))];
                }
            }
        } else {
            $chunks = preg_split('/(?:\r?\n\s*---\s*\r?\n|\r?\n\s*\r?\n)/', $rawPrompts);
            foreach ($chunks as $c) {
                $c = trim($c);
                if ($c !== '') $prompts[] = ['name' => '', 'description' => $c];
            }
        }

        if (empty($prompts)) {
            throw new Exception('No valid prompts parsed from batch text');
        }

        $styleTags = [];
        foreach (($config['style_tags'] ?? []) as $st) {
            $cleanSt = strtoupper((string)preg_replace('/[^A-Za-z0-9_]/', '', trim((string)$st)));
            if ($cleanSt !== '') $styleTags[] = $cleanSt;
        }
        $styleTags = array_values(array_unique($styleTags));

        $ins = $pdo->prepare("INSERT INTO sketches (`name`, `description`, `description_raw`, `searchable`, `regenerate_images`) VALUES (?, ?, ?, 1, 0)");
        foreach ($prompts as $idx => $pr) {
            $rawDesc = $pr['description'];
            if (!empty($styleTags)) {
                $missingTokens = [];
                foreach ($styleTags as $st) {
                    if (!preg_match('/\{' . preg_quote($st, '/') . '\}/i', $rawDesc)) {
                        $missingTokens[] = '{' . $st . '}';
                    }
                }
                if (!empty($missingTokens)) {
                    $rawDesc = rtrim($rawDesc) . "\n" . implode(' ', $missingTokens);
                }
            }

            $expandedDesc = _expandContinuityTags($pdo, $pyapiUrl, $rawDesc);

            $baseName = $pr['name'] !== '' ? $pr['name'] : ($prefix . '_' . date('ymd_His') . '_' . str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT));
            $name = mb_substr($baseName, 0, 100);
            $chk = $pdo->prepare("SELECT id FROM sketches WHERE name = ? LIMIT 1");
            $chk->execute([$name]);
            if ($chk->fetchColumn()) {
                $suf = '_' . substr(bin2hex(random_bytes(3)), 0, 5);
                $name = mb_substr($name, 0, 100 - strlen($suf)) . $suf;
            }
            $ins->execute([$name, $expandedDesc, $rawDesc]);
            $newId = (int)$pdo->lastInsertId();
            $pushItem($newId, $name, null);
        }
        return $items;
    }

    if ($mode === 'sequence') {
        $seqId = (int)($config['selected_sequence']['id'] ?? $config['sequence_id'] ?? 0);
        if ($seqId <= 0) throw new Exception('Select a Narrative Sequence');

        $stmt = $pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ?");
        $stmt->execute([$seqId]);
        $seqData = json_decode((string)$stmt->fetchColumn(), true) ?: [];

        $stSk = $pdo->prepare("SELECT id, name FROM sketches WHERE id = ?");
        foreach ($seqData as $entry) {
            $sid = is_array($entry) ? (int)($entry['sketch_id'] ?? 0) : (int)$entry;
            $fid = is_array($entry) && !empty($entry['frame_id']) ? (int)$entry['frame_id'] : null;
            if ($sid <= 0 && $fid) {
                $stF = $pdo->prepare("SELECT entity_id FROM frames WHERE id = ? AND entity_type = 'sketches'");
                $stF->execute([$fid]);
                $sid = (int)$stF->fetchColumn();
            }
            if ($sid <= 0) continue;
            $stSk->execute([$sid]);
            $sk = $stSk->fetch(PDO::FETCH_ASSOC);
            if (!$sk) continue;
            if (!$fid) $fid = _getLatestFrameForSketch($pdo, $sid);
            $pushItem($sid, $sk['name'], $fid);
        }
        return $items;
    }

    // Standard mode: Specific Sketches, Sketch Ranges, Frame Ranges, Map Runs
    $sketchIds = array_map('intval', $config['sketch_ids'] ?? []);
    foreach (($config['sketch_ranges'] ?? []) as $r) {
        $s = (int)($r['start'] ?? 0);
        $e = (int)($r['end'] ?? 0);
        if ($s > 0 && $e >= $s) {
            $st = $pdo->prepare("SELECT id FROM sketches WHERE id BETWEEN ? AND ? ORDER BY id ASC");
            $st->execute([$s, $e]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $sid) $sketchIds[] = (int)$sid;
        }
    }

    foreach (($config['map_run_ids'] ?? []) as $mrId) {
        $mrId = (int)$mrId;
        if ($mrId <= 0) continue;
        $st = $pdo->prepare("
            SELECT DISTINCT entity_id FROM frames WHERE map_run_id = ? AND entity_type = 'sketches' AND entity_id IS NOT NULL
            UNION
            SELECT DISTINCT f2s.to_id FROM frames f JOIN frames_2_sketches f2s ON f2s.from_id = f.id WHERE f.map_run_id = ?
        ");
        $st->execute([$mrId, $mrId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            $fidSt = $pdo->prepare("SELECT id FROM frames WHERE map_run_id = ? AND entity_type = 'sketches' AND entity_id = ? ORDER BY id DESC LIMIT 1");
            $fidSt->execute([$mrId, (int)$sid]);
            $fid = $fidSt->fetchColumn() ?: _getLatestFrameForSketch($pdo, (int)$sid);
            $skRow = $pdo->prepare("SELECT name FROM sketches WHERE id = ?");
            $skRow->execute([(int)$sid]);
            $skName = (string)($skRow->fetchColumn() ?: ('Sketch #' . $sid));
            $pushItem((int)$sid, $skName, $fid ? (int)$fid : null);
        }
    }

    foreach (($config['frame_ranges'] ?? []) as $fr) {
        $s = (int)($fr['start'] ?? 0);
        $e = (int)($fr['end'] ?? 0);
        if ($s > 0 && $e >= $s) {
            $st = $pdo->prepare("
                SELECT f.id AS frame_id, COALESCE(NULLIF(f.entity_id, 0), f2s.to_id) AS sketch_id, s.name AS sketch_name
                FROM frames f
                LEFT JOIN frames_2_sketches f2s ON f2s.from_id = f.id
                LEFT JOIN sketches s ON s.id = COALESCE(NULLIF(f.entity_id, 0), f2s.to_id)
                WHERE f.id BETWEEN ? AND ?
                ORDER BY f.id ASC
            ");
            $st->execute([$s, $e]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!empty($row['sketch_id'])) {
                    $pushItem((int)$row['sketch_id'], (string)($row['sketch_name'] ?: 'Sketch #' . $row['sketch_id']), (int)$row['frame_id']);
                }
            }
        }
    }

    $sketchIds = array_values(array_unique(array_filter($sketchIds)));
    if (!empty($sketchIds)) {
        $ph = implode(',', array_fill(0, count($sketchIds), '?'));
        $st = $pdo->prepare("SELECT id, name FROM sketches WHERE id IN ($ph) ORDER BY id ASC");
        $st->execute($sketchIds);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sk) {
            $sid = (int)$sk['id'];
            $pushItem($sid, $sk['name'], _getLatestFrameForSketch($pdo, $sid));
        }
    }

    return $items;
}

function _fetchSessionStatusPayload(PDO $pdo, int $sessionId, string $pyapiUrl): array
{
    $stmt = $pdo->prepare("SELECT * FROM chargrid_sessions WHERE id = ?");
    $stmt->execute([$sessionId]);
    $sess = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$sess) throw new Exception("Session #$sessionId not found");

    $itStmt = $pdo->prepare("SELECT * FROM chargrid_items WHERE session_id = ? ORDER BY sort_order ASC, id ASC");
    $itStmt->execute([$sessionId]);
    $items = $itStmt->fetchAll(PDO::FETCH_ASSOC);

    // Live-sync in-flight Step 1 & Step 2 items from map_run_queue so thumbnails appear one-by-one immediately
    $pollQids = [];
    foreach ($items as $it) {
        $st = (string)($it['status'] ?? '');
        if (in_array($st, ['step1_queued', 'step1_running'], true) && !empty($it['group_queue_id'])) {
            $pollQids[(int)$it['group_queue_id']] = true;
        }
        if (in_array($st, ['step2_queued', 'step2_running'], true) && !empty($it['grid_queue_id'])) {
            $pollQids[(int)$it['grid_queue_id']] = true;
        }
    }

    if (!empty($pollQids)) {
        $qIdsList = array_keys($pollQids);
        $qPh = implode(',', array_fill(0, count($qIdsList), '?'));
        $qStmt = $pdo->prepare("SELECT id, status, asset_id, error_msg FROM map_run_queue WHERE id IN ($qPh)");
        $qStmt->execute($qIdsList);
        $qMap = [];
        foreach ($qStmt->fetchAll(PDO::FETCH_ASSOC) as $qr) {
            $qMap[(int)$qr['id']] = $qr;
        }

        $updS1 = $pdo->prepare("UPDATE chargrid_items SET group_frame_id = COALESCE(?, group_frame_id), status = ?, message = ? WHERE id = ? AND status IN ('step1_queued', 'step1_running')");
        $updS2 = $pdo->prepare("UPDATE chargrid_items SET grid_frame_id = COALESCE(?, grid_frame_id), status = ?, message = ? WHERE id = ? AND status IN ('step2_queued', 'step2_running')");

        foreach ($items as &$it) {
            $st = (string)($it['status'] ?? '');
            if (in_array($st, ['step1_queued', 'step1_running'], true) && !empty($it['group_queue_id'])) {
                $qr = $qMap[(int)$it['group_queue_id']] ?? null;
                if ($qr) {
                    if ($qr['status'] === 'processing' && $st !== 'step1_running') {
                        $it['status'] = 'step1_running';
                        $it['message'] = 'Generating group image…';
                        $updS1->execute([null, 'step1_running', $it['message'], (int)$it['id']]);
                    } elseif ($qr['status'] === 'completed' && !empty($qr['asset_id'])) {
                        $fid = (int)$qr['asset_id'];
                        $it['group_frame_id'] = $fid;
                        $it['status'] = 'step1_done';
                        $it['message'] = "Group Frame #$fid generated";
                        $updS1->execute([$fid, 'step1_done', $it['message'], (int)$it['id']]);
                    } elseif (in_array($qr['status'], ['failed', 'cancelled'], true)) {
                        $it['status'] = 'failed';
                        $it['message'] = "Step 1 {$qr['status']}: " . ($qr['error_msg'] ?: 'unknown');
                        $updS1->execute([null, 'failed', $it['message'], (int)$it['id']]);
                    }
                }
            } elseif (in_array($st, ['step2_queued', 'step2_running'], true) && !empty($it['grid_queue_id'])) {
                $qr = $qMap[(int)$it['grid_queue_id']] ?? null;
                if ($qr) {
                    if ($qr['status'] === 'processing' && $st !== 'step2_running') {
                        $it['status'] = 'step2_running';
                        $it['message'] = 'Generating 3×3 Grid…';
                        $updS2->execute([null, 'step2_running', $it['message'], (int)$it['id']]);
                    } elseif ($qr['status'] === 'completed' && !empty($qr['asset_id'])) {
                        $fid = (int)$qr['asset_id'];
                        $it['grid_frame_id'] = $fid;
                        $it['status'] = 'step2_done';
                        $it['message'] = "Grid Frame #$fid generated";
                        $updS2->execute([$fid, 'step2_done', $it['message'], (int)$it['id']]);
                    } elseif (in_array($qr['status'], ['failed', 'cancelled'], true)) {
                        $it['status'] = 'failed';
                        $it['message'] = "Step 2 {$qr['status']}: " . ($qr['error_msg'] ?: 'unknown');
                        $updS2->execute([null, 'failed', $it['message'], (int)$it['id']]);
                    }
                }
            }
        }
        unset($it);
    }

    // Gather all frame IDs to attach filenames in a single query
    $frameIds = [];
    foreach ($items as &$it) {
        $it['id'] = (int)$it['id'];
        $it['source_sketch_id'] = (int)$it['source_sketch_id'];
        if (!empty($it['group_frame_id'])) $frameIds[(int)$it['group_frame_id']] = true;
        if (!empty($it['grid_frame_id'])) $frameIds[(int)$it['grid_frame_id']] = true;
        $it['outputs'] = !empty($it['output_json']) ? (json_decode($it['output_json'], true) ?: []) : [];
        foreach ($it['outputs'] as $o) {
            if (!empty($o['frame_id'])) $frameIds[(int)$o['frame_id']] = true;
        }
    }
    unset($it);

    $frameMap = [];
    if (!empty($frameIds)) {
        $fids = array_keys($frameIds);
        $ph = implode(',', array_fill(0, count($fids), '?'));
        $fSt = $pdo->prepare("SELECT id, filename, name FROM frames WHERE id IN ($ph)");
        $fSt->execute($fids);
        foreach ($fSt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $frameMap[(int)$fr['id']] = '/' . ltrim((string)$fr['filename'], '/');
        }
    }

    foreach ($items as &$it) {
        $it['group_frame_url'] = !empty($it['group_frame_id']) ? ($frameMap[(int)$it['group_frame_id']] ?? null) : null;
        $it['grid_frame_url']  = !empty($it['grid_frame_id'])  ? ($frameMap[(int)$it['grid_frame_id']]  ?? null) : null;
        foreach ($it['outputs'] as &$o) {
            if (!empty($o['frame_id']) && isset($frameMap[(int)$o['frame_id']])) {
                $o['url'] = $frameMap[(int)$o['frame_id']];
            } elseif (!empty($o['filename'])) {
                $o['url'] = '/' . ltrim((string)$o['filename'], '/');
            }
        }
        unset($o);
        unset($it['output_json']);
    }
    unset($it);

    // Verify with PyAPI if thread is still live when DB says running/queued
    $pyRunning = false;
    if (in_array($sess['status'], ['running', 'queued'], true)) {
        $chk = _pyapiGet("$pyapiUrl/chargrid/running/$sessionId", 2);
        $pyRunning = !empty($chk['running']);
    }

    return [
        'session' => [
            'id'                    => (int)$sess['id'],
            'name'                  => $sess['name'],
            'status'                => $sess['status'],
            'current_stage'         => $sess['current_stage'],
            'config'                => json_decode((string)($sess['config_json'] ?? '{}'), true) ?: [],
            'progress'              => _computeLiveProgress($sess, $items),
            'logs_text'             => $sess['logs_text'] ?? '',
            'narrative_sequence_id' => $sess['narrative_sequence_id'] ? (int)$sess['narrative_sequence_id'] : null,
            'error_message'         => $sess['error_message'],
            'pyapi_thread_active'   => $pyRunning,
            'updated_at'            => $sess['updated_at'],
        ],
        'items' => $items,
    ];
}

function _expandContinuityTags(PDO $pdo, string $pyapiUrl, string $rawText): string
{
    if (strpos($rawText, '{') === false) {
        return $rawText;
    }

    $expanded = $rawText;
    $ch = curl_init(rtrim($pyapiUrl, '/') . '/continuity/process');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['payload' => $rawText, 'overrides' => null], JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200 && $resp) {
        $json = json_decode($resp, true);
        if (!empty($json['ok']) && isset($json['data']) && is_string($json['data'])) {
            $expanded = $json['data'];
        }
    }

    // Fresh DB fallback pass in case a newly added tag wasn't yet visible on PyAPI's cached connection
    if (strpos($expanded, '{') !== false) {
        static $tagMap = null;
        if ($tagMap === null) {
            $tagMap = [];
            foreach ($pdo->query("SELECT tag_name, description FROM continuity_entities WHERE active = 1")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $tagMap[strtoupper((string)$r['tag_name'])] = (string)$r['description'];
            }
        }
        $expanded = (string)preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', function ($m) use ($tagMap) {
            $k = strtoupper($m[1]);
            return $tagMap[$k] ?? $m[0];
        }, $expanded);
    }

    return $expanded;
}

function _computeLiveProgress(array $sess, array $items): array
{
    $prog = json_decode((string)($sess['progress_json'] ?? '{}'), true) ?: [];
    $stage = (string)($sess['current_stage'] ?? '');
    $total = count($items);
    if ($total === 0) return $prog;

    if ($stage === 'step1_group_gen') {
        $ready = count(array_filter($items, fn($it) => !empty($it['group_frame_id']) || $it['status'] === 'failed'));
        $prog['total'] = $total;
        $prog['message'] = "Step 1: $ready / $total group frame(s) ready";
    } elseif ($stage === 'step2_grid_edit') {
        $ready = count(array_filter($items, fn($it) => !empty($it['grid_frame_id']) || $it['status'] === 'failed'));
        $prog['total'] = $total;
        $prog['message'] = "Step 2: $ready / $total 3×3 grid(s) ready";
    }
    return $prog;
}

function _pyapiGet(string $url, int $timeout = 5): ?array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false || $code !== 200) return null;
    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : null;
}

function _pyapiPost(string $url, array $payload, int $timeout = 15): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($err) throw new Exception("PyAPI connection failed ($url): $err");
    $decoded = json_decode((string)$res, true);
    if ($code >= 400) {
        throw new Exception("PyAPI error HTTP $code: " . ($decoded['detail'] ?? $res));
    }
    return is_array($decoded) ? $decoded : [];
}
