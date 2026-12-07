<?php
// public/batch_crop_api.php
// Backend API for Map-Run-based Batch Crop tool (adheres strictly to FramesManager contract)

require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';

use App\Core\FramesManager;
use App\Core\SpwBase;

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$raw = file_get_contents('php://input');
$jsonData = $raw ? json_decode($raw, true) : null;
$data = is_array($jsonData) ? $jsonData : $_REQUEST;

$action = $data['action'] ?? ($_GET['action'] ?? null);
$userId = $_SESSION['user_id'] ?? null;

try {
    $spw = SpwBase::getInstance();
    $mysqli = $spw->getMysqli();
    $fm = FramesManager::getInstance();

    if ($action === 'list_map_runs') {
        $q = trim((string)($data['q'] ?? ''));
        $page = max(1, intval($data['page'] ?? 1));
        $perPage = max(1, min(50, intval($data['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = "1=1";
        $params = [];
        $types = "";

        if ($q !== '') {
            if (ctype_digit($q)) {
                $where .= " AND (mr.id = ? OR mr.note LIKE ? OR mr.entity_type LIKE ?)";
                $like = '%' . $q . '%';
                $qId = intval($q);
                $params = [$qId, $like, $like];
                $types = "iss";
            } else {
                $where .= " AND (mr.note LIKE ? OR mr.entity_type LIKE ?)";
                $like = '%' . $q . '%';
                $params = [$like, $like];
                $types = "ss";
            }
        }

        // Total count of map runs that have at least one frame
        $countSql = "SELECT COUNT(DISTINCT mr.id) AS total
                     FROM map_runs mr
                     INNER JOIN frames f ON f.map_run_id = mr.id
                     WHERE {$where}";
        $cStmt = $mysqli->prepare($countSql);
        if (!$cStmt) throw new Exception("Prepare failed: " . $mysqli->error);
        if ($types !== '') {
            $cStmt->bind_param($types, ...$params);
        }
        $cStmt->execute();
        $total = intval($cStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $cStmt->close();

        $sql = "SELECT mr.id, mr.entity_type, mr.note, mr.created_at,
                       COUNT(f.id) AS frame_count,
                       (SELECT f2.id FROM frames f2 WHERE f2.map_run_id = mr.id ORDER BY f2.id ASC LIMIT 1) AS sample_frame_id,
                       (SELECT f2.filename FROM frames f2 WHERE f2.map_run_id = mr.id ORDER BY f2.id ASC LIMIT 1) AS sample_filename
                FROM map_runs mr
                INNER JOIN frames f ON f.map_run_id = mr.id
                WHERE {$where}
                GROUP BY mr.id, mr.entity_type, mr.note, mr.created_at
                ORDER BY mr.id DESC
                LIMIT ?, ?";

        $stmt = $mysqli->prepare($sql);
        if (!$stmt) throw new Exception("Prepare failed: " . $mysqli->error);

        $bindTypes = $types . "ii";
        $bindParams = array_merge($params, [$offset, $perPage]);
        $stmt->bind_param($bindTypes, ...$bindParams);
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $row['id'] = intval($row['id']);
            $row['frame_count'] = intval($row['frame_count']);
            $row['sample_frame_id'] = intval($row['sample_frame_id']);
            $rows[] = $row;
        }
        $stmt->close();

        echo json_encode([
            'success' => true,
            'data' => $rows,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'pages' => max(1, (int)ceil($total / $perPage))
            ]
        ]);
        exit;
    }

    if ($action === 'get_map_run_frames') {
        $mapRunId = intval($data['map_run_id'] ?? 0);
        if (!$mapRunId) throw new Exception("map_run_id is required");

        $mrStmt = $mysqli->prepare("SELECT id, entity_type, note, created_at FROM map_runs WHERE id = ? LIMIT 1");
        if (!$mrStmt) throw new Exception("Prepare failed: " . $mysqli->error);
        $mrStmt->bind_param('i', $mapRunId);
        $mrStmt->execute();
        $mapRun = $mrStmt->get_result()->fetch_assoc();
        $mrStmt->close();

        if (!$mapRun) throw new Exception("Map run #$mapRunId not found.");

        $fStmt = $mysqli->prepare(
            "SELECT id, map_run_id, name, filename, entity_type, entity_id, style, created_at
             FROM frames
             WHERE map_run_id = ?
             ORDER BY id ASC"
        );
        if (!$fStmt) throw new Exception("Prepare failed: " . $mysqli->error);
        $fStmt->bind_param('i', $mapRunId);
        $fStmt->execute();
        $res = $fStmt->get_result();

        $frames = [];
        while ($r = $res->fetch_assoc()) {
            $r['id'] = intval($r['id']);
            $r['map_run_id'] = intval($r['map_run_id']);
            $r['entity_id'] = intval($r['entity_id']);
            $frames[] = $r;
        }
        $fStmt->close();

        echo json_encode([
            'success' => true,
            'map_run' => $mapRun,
            'frames' => $frames
        ]);
        exit;
    }

    if ($action === 'get_frame_context') {
        $frameId = intval($data['frame_id'] ?? 0);
        if (!$frameId) throw new Exception("frame_id is required");

        $frame = $fm->loadFrameRow($frameId);
        if (!$frame) throw new Exception("Frame #$frameId not found.");

        $frame['id'] = intval($frame['id']);
        $frame['map_run_id'] = intval($frame['map_run_id'] ?? 0);
        $frame['entity_id'] = intval($frame['entity_id'] ?? 0);

        $mapRun = null;
        $frames = [$frame];

        if ($frame['map_run_id'] > 0) {
            $mrStmt = $mysqli->prepare("SELECT id, entity_type, note, created_at FROM map_runs WHERE id = ? LIMIT 1");
            if ($mrStmt) {
                $mrStmt->bind_param('i', $frame['map_run_id']);
                $mrStmt->execute();
                $mapRun = $mrStmt->get_result()->fetch_assoc() ?: null;
                $mrStmt->close();
            }

            $fStmt = $mysqli->prepare(
                "SELECT id, map_run_id, name, filename, entity_type, entity_id, style, created_at
                 FROM frames
                 WHERE map_run_id = ?
                 ORDER BY id ASC"
            );
            if ($fStmt) {
                $fStmt->bind_param('i', $frame['map_run_id']);
                $fStmt->execute();
                $res = $fStmt->get_result();
                $mrFrames = [];
                while ($r = $res->fetch_assoc()) {
                    $r['id'] = intval($r['id']);
                    $r['map_run_id'] = intval($r['map_run_id']);
                    $r['entity_id'] = intval($r['entity_id']);
                    $mrFrames[] = $r;
                }
                $fStmt->close();
                if (!empty($mrFrames)) {
                    $frames = $mrFrames;
                }
            }
        }

        echo json_encode([
            'success' => true,
            'frame' => $frame,
            'map_run' => $mapRun,
            'frames' => $frames
        ]);
        exit;
    }

    if ($action === 'get_frames_by_ids') {
        $rawIds = $data['frame_ids'] ?? [];
        if (!is_array($rawIds) || empty($rawIds)) {
            throw new Exception("frame_ids array is required");
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
        if (empty($ids)) throw new Exception("No valid frame IDs provided");

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $stmt = $mysqli->prepare(
            "SELECT id, map_run_id, name, filename, entity_type, entity_id, style, created_at
             FROM frames
             WHERE id IN ($placeholders)"
        );
        if (!$stmt) throw new Exception("Prepare failed: " . $mysqli->error);
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();

        $byId = [];
        while ($r = $res->fetch_assoc()) {
            $r['id'] = intval($r['id']);
            $r['map_run_id'] = intval($r['map_run_id'] ?? 0);
            $r['entity_id'] = intval($r['entity_id'] ?? 0);
            $byId[$r['id']] = $r;
        }
        $stmt->close();

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) $ordered[] = $byId[$id];
        }

        echo json_encode([
            'success' => true,
            'map_run' => null,
            'frames' => $ordered
        ]);
        exit;
    }

    if ($action === 'batch_crop') {
        @set_time_limit(300);

        $rawFrameIds = $data['frame_ids'] ?? [];
        if (!is_array($rawFrameIds) || empty($rawFrameIds)) {
            throw new Exception("At least one frame_id is required.");
        }
        $frameIds = array_values(array_unique(array_filter(array_map('intval', $rawFrameIds), fn($v) => $v > 0)));
        if (empty($frameIds)) {
            throw new Exception("No valid frame IDs provided.");
        }

        $hGuides = array_values(array_map('intval', $data['h_guides'] ?? []));
        $vGuides = array_values(array_map('intval', $data['v_guides'] ?? []));
        sort($hGuides);
        sort($vGuides);

        if (!in_array(count($hGuides), [0, 2], true)) {
            throw new Exception("Horizontal guides must contain either 0 or 2 markers.");
        }
        if (!in_array(count($vGuides), [0, 2], true)) {
            throw new Exception("Vertical guides must contain either 0 or 2 markers.");
        }
        if (count($hGuides) === 2 && $hGuides[1] <= $hGuides[0]) {
            throw new Exception("Horizontal crop markers must have non-zero height.");
        }
        if (count($vGuides) === 2 && $vGuides[1] <= $vGuides[0]) {
            throw new Exception("Vertical crop markers must have non-zero width.");
        }

        $refWidth = intval($data['ref_width'] ?? 0);
        $refHeight = intval($data['ref_height'] ?? 0);
        $sourceMapRunId = intval($data['source_map_run_id'] ?? 0);
        $customNote = trim((string)($data['note'] ?? ''));

        $projectRoot = rtrim($spw->getProjectPath(), '/');
        $framesDirRel = rtrim($spw->getFramesDirRel(), '/');
        $pyApiUrl = 'http://127.0.0.1:8009/griditor/crop';

        // Determine entity_type for the new map_run
        $entityType = 'sketches';
        if ($sourceMapRunId > 0) {
            $mrStmt = $mysqli->prepare("SELECT entity_type FROM map_runs WHERE id = ? LIMIT 1");
            if ($mrStmt) {
                $mrStmt->bind_param('i', $sourceMapRunId);
                $mrStmt->execute();
                $mrRow = $mrStmt->get_result()->fetch_assoc();
                if (!empty($mrRow['entity_type'])) {
                    $entityType = $mrRow['entity_type'];
                }
                $mrStmt->close();
            }
        } else {
            $firstOrig = $fm->loadFrameRow($frameIds[0]);
            if (!empty($firstOrig['entity_type'])) {
                $entityType = $firstOrig['entity_type'];
            }
        }

        $totalRequested = count($frameIds);
        $batchNote = $customNote !== ''
            ? $customNote
            : ($sourceMapRunId > 0
                ? "Batch Crop from Map Run #{$sourceMapRunId} ({$totalRequested} frames)"
                : "Batch Crop ({$totalRequested} frames)");

        $newMapRunId = null;
        $newFrames = [];
        $errors = [];

        $ch = curl_init($pyApiUrl);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        foreach ($frameIds as $idx => $fid) {
            $orig = $fm->loadFrameRow($fid);
            if (!$orig) {
                $errors[] = "Frame #{$fid} not found";
                continue;
            }

            $sourceFile = $orig['filename'] ?? '';
            $sourceFullPath = $projectRoot . '/public/' . ltrim($sourceFile, '/');
            if (!$sourceFile || !file_exists($sourceFullPath)) {
                $errors[] = "Source file missing for Frame #{$fid}";
                continue;
            }

            $imgInfo = @getimagesize($sourceFullPath);
            if (!$imgInfo || empty($imgInfo[0]) || empty($imgInfo[1])) {
                $errors[] = "Could not read image dimensions for Frame #{$fid}";
                continue;
            }
            $imgW = intval($imgInfo[0]);
            $imgH = intval($imgInfo[1]);

            // Compute crop box; scale proportionally if this frame differs from reference dimensions
            $scaleX = ($refWidth > 0 && $refWidth !== $imgW) ? ($imgW / $refWidth) : 1.0;
            $scaleY = ($refHeight > 0 && $refHeight !== $imgH) ? ($imgH / $refHeight) : 1.0;

            $x1 = count($vGuides) === 2 ? intval(round($vGuides[0] * $scaleX)) : 0;
            $x2 = count($vGuides) === 2 ? intval(round($vGuides[1] * $scaleX)) : $imgW;
            $y1 = count($hGuides) === 2 ? intval(round($hGuides[0] * $scaleY)) : 0;
            $y2 = count($hGuides) === 2 ? intval(round($hGuides[1] * $scaleY)) : $imgH;

            $x1 = max(0, min($x1, $imgW - 1));
            $x2 = max($x1 + 1, min($x2, $imgW));
            $y1 = max(0, min($y1, $imgH - 1));
            $y2 = max($y1 + 1, min($y2, $imgH));

            $mime = $imgInfo['mime'] ?? (mime_content_type($sourceFullPath) ?: 'image/png');
            $postData = [
                'file' => new CURLFile($sourceFullPath, $mime, basename($sourceFullPath)),
                'x1' => (string)$x1,
                'y1' => (string)$y1,
                'x2' => (string)$x2,
                'y2' => (string)$y2
            ];

            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            $responseBody = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);

            if ($curlError) {
                $errors[] = "Frame #{$fid}: PyAPI cURL error ($curlError)";
                continue;
            }
            if ($httpCode !== 200) {
                $err = json_decode($responseBody, true);
                $errors[] = "Frame #{$fid}: PyAPI Error ($httpCode) " . ($err['detail'] ?? $responseBody);
                continue;
            }

            $pyRes = json_decode($responseBody, true);
            if (empty($pyRes['success']) || empty($pyRes['crop'])) {
                $errors[] = "Frame #{$fid}: Python API failed to return crop.";
                continue;
            }

            $tempFullPath = $projectRoot . '/public/' . ltrim($pyRes['crop'], '/');
            if (!file_exists($tempFullPath)) {
                $errors[] = "Frame #{$fid}: Temp crop file missing.";
                continue;
            }

            // Lazily create map_run only once we have at least one valid crop ready to register
            if ($newMapRunId === null) {
                $createdRunId = $fm->createMapRun($entityType, $batchNote);
                if (!$createdRunId) {
                    @unlink($tempFullPath);
                    curl_close($ch);
                    throw new Exception("Failed to create map run: " . $fm->getLastError());
                }
                $newMapRunId = intval($createdRunId);
            }

            $basename = $fm->getNextFrameBasenameFromDB();
            $finalRel = $framesDirRel . '/' . $basename . '.png';
            $finalFull = $projectRoot . '/public/' . ltrim($finalRel, '/');

            if (!rename($tempFullPath, $finalFull)) {
                @unlink($tempFullPath);
                $errors[] = "Frame #{$fid}: Failed moving crop to frames directory.";
                continue;
            }

            $seqNum = $idx + 1;
            $note = "Batch Crop {$seqNum}/{$totalRequested} [{$x1},{$y1},{$x2},{$y2}]";
            $opts = [
                'tool'   => 'batch_crop',
                'mode'   => 'crop',
                'userId' => $userId,
                'note'   => $note,
                'coords' => [
                    'x1' => $x1,
                    'y1' => $y1,
                    'x2' => $x2,
                    'y2' => $y2,
                    'h_guides' => $hGuides,
                    'v_guides' => $vGuides,
                    'ref_width' => $refWidth,
                    'ref_height' => $refHeight,
                    'source_map_run_id' => $sourceMapRunId
                ]
            ];

            $result = $fm->registerDerivedFrameFromOriginal($orig, $finalRel, $newMapRunId, $opts);
            if (!empty($result['success'])) {
                $fm->applyVersion($result['image_edit_id']);
                $newFrames[] = [
                    'parent_frame_id' => $fid,
                    'frame_id' => $result['new_frame_id'],
                    'filename' => $finalRel
                ];
            } else {
                $errors[] = "Frame #{$fid}: DB registration failed (" . ($result['message'] ?? 'unknown error') . ")";
            }
        }

        curl_close($ch);

        if (empty($newFrames)) {
            $errDetail = !empty($errors) ? implode('; ', array_slice($errors, 0, 3)) : 'No frames could be cropped.';
            throw new Exception($errDetail);
        }

        $msg = "Successfully cropped " . count($newFrames) . " of {$totalRequested} frames.";
        if (!empty($errors)) {
            $msg .= " (" . count($errors) . " failed)";
        }

        echo json_encode([
            'success'    => true,
            'map_run_id' => $newMapRunId,
            'count'      => count($newFrames),
            'requested'  => $totalRequested,
            'frames'     => $newFrames,
            'errors'     => $errors,
            'message'    => $msg
        ]);
        exit;
    }

    throw new Exception("Unknown action: " . ($action ?? 'none'));
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}