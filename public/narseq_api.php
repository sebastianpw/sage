<?php
// public/narseq_api.php
// API for the Narrative Sequencer Split/Copy & Reorder Tool
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/NarseqEngine.php';
require_once dirname(__DIR__) . '/src/Service/CinemagicEngine.php';

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
$narseqEngine = new \App\Service\NarseqEngine();
$cinemagicEngine = new \App\Service\CinemagicEngine();

$action = $_POST['action'] ?? $_GET['action'] ?? '';
if ($action !== 'download_ephemeral_pdf') {
    header('Content-Type: application/json; charset=utf-8');
}

try {
    switch ($action) {

        case 'update_sketch_name':
            $sketchId = (int)($_POST['sketch_id'] ?? 0);
            $newName = trim($_POST['name'] ?? '');
            
            if (!$sketchId || !$newName) {
                throw new Exception('Sketch ID and name are required.');
            }
            
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE sketches SET name = ? WHERE id = ?");
            $stmt->execute([$newName, $sketchId]);
            $pdo->commit();
            
            echo json_encode(['success' => true]);
            break;

        case 'list_storyboards':
            $q = trim($_GET['q'] ?? '');
            $sql = "SELECT id, name, description FROM storyboards";
            $params = [];
            if ($q !== '') {
                $sql .= " WHERE name LIKE ? OR description LIKE ?";
                $params[] = "%$q%";
                $params[] = "%$q%";
            }
            $sql .= " ORDER BY id DESC LIMIT 50";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $res = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $meta = $row['description'] ?? '';
                if (mb_strlen($meta) > 40) {
                    $meta = mb_substr($meta, 0, 40) . '...';
                }
                $res[] = [
                    'id' => $row['id'],
                    'label' => $row['name'],
                    'meta' => $meta
                ];
            }
            echo json_encode(['status' => 'success', 'data' => $res]);
            break;

        case 'search_sequences':
            $q = trim($_GET['q'] ?? '');
            echo json_encode(['status' => 'success', 'data' => $narseqEngine->searchSequences($q, 20)]);
            break;

        case 'get_sequence_categories':
            echo json_encode(['success' => true, 'data' => $narseqEngine->getCategories()]);
            break;

        case 'list_sequence_categories':
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = max(1, min(100, (int)($_GET['per_page'] ?? 8)));
            $search = trim($_GET['search'] ?? '');
            try {
                echo json_encode($narseqEngine->listCategories($page, $perPage, $search));
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;

        case 'create_sequence_category':
            echo json_encode($narseqEngine->createCategory($_POST['name'] ?? ''));
            break;

        case 'update_sequence_category':
            echo json_encode($narseqEngine->updateCategory((int)($_POST['id'] ?? 0), $_POST['name'] ?? ''));
            break;

        case 'delete_sequence_category':
            echo json_encode($narseqEngine->deleteCategory((int)($_POST['id'] ?? 0)));
            break;

        case 'get_cinemagics':
            echo json_encode(['success' => true, 'data' => $cinemagicEngine->getAllSimple()]);
            break;

        case 'get_sequence_cinemagics':
            $seqId = (int)($_GET['sequence_id'] ?? 0);
            if (!$seqId) throw new Exception('Sequence ID required.');
            try {
                echo json_encode(['success' => true, 'data' => $cinemagicEngine->getSequenceCinemagics($seqId)]);
            } catch (Exception $e) {
                echo json_encode(['success' => true, 'data' => []]);
            }
            break;

        case 'assign_to_cinemagic':
            $cinemagicId = (int)($_POST['cinemagic_id'] ?? 0);
            $sequenceId  = (int)($_POST['sequence_id']  ?? 0);
            $sortOrder   = (int)($_POST['sort_order']   ?? 0);
            $label       = trim($_POST['chapter_label'] ?? '');
            echo json_encode($cinemagicEngine->assignToCinemagic($cinemagicId, $sequenceId, $sortOrder, $label));
            break;

        case 'remove_from_cinemagic':
            $cinemagicId = (int)($_POST['cinemagic_id'] ?? 0);
            $sequenceId  = (int)($_POST['sequence_id']  ?? 0);
            echo json_encode($cinemagicEngine->removeFromCinemagic($cinemagicId, $sequenceId));
            break;

        case 'create_cinemagic':
            $name = trim($_POST['name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $label = trim($_POST['chapter_label'] ?? '');
            echo json_encode($cinemagicEngine->createCinemagic($name, $desc, $sequenceId, $label));
            break;
            
        case 'edit_sequence':
            $id = (int)($_POST['sequence_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $catId = (int)($_POST['category_id'] ?? 0);
            echo json_encode($narseqEngine->editSequence($id, $name, $catId));
            break;

        case 'delete_sequence':
            $id = (int)($_POST['sequence_id'] ?? 0);
            echo json_encode($narseqEngine->deleteSequence($id));
            break;

        case 'get_sequences_list':
            $page = max(1, (int)($_GET['page'] ?? 1));
            $search = trim($_GET['search'] ?? '');
            $categoryId = (int)($_GET['category_id'] ?? 0);
            try {
                echo json_encode($narseqEngine->listSequences($search, $categoryId, $page, 30));
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;

        case 'list_storyboard_frames':
            $sbId = (int)($_GET['storyboard_id'] ?? 0);
            $page = (int)($_GET['page'] ?? 1);
            $perPage = (int)($_GET['per_page'] ?? 9);
            if ($page < 1) $page = 1;
            $offset = ($page - 1) * $perPage;
            
            $where = ["sf.storyboard_id = ?"];
            $params = [$sbId];
            
            if (!empty($_GET['entity_type'])) {
                $where[] = "f.entity_type = ?";
                $params[] = $_GET['entity_type'];
            }
            
            if (!empty($_GET['search'])) {
                $where[] = "(s.name LIKE ? OR f.name LIKE ?)";
                $params[] = "%" . $_GET['search'] . "%";
                $params[] = "%" . $_GET['search'] . "%";
            }
            if (!empty($_GET['entity_id'])) {
                $where[] = "f.entity_id = ?";
                $params[] = (int)$_GET['entity_id'];
            }
            if (!empty($_GET['frame_id'])) {
                $where[] = "sf.frame_id = ?";
                $params[] = (int)$_GET['frame_id'];
            }
            
            $whereClause = implode(" AND ", $where);
            
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM storyboard_frames sf JOIN frames f ON f.id = sf.frame_id LEFT JOIN sketches s ON s.id = f.entity_id WHERE $whereClause");
            $countStmt->execute($params);
            $total = (int)$countStmt->fetchColumn();
            
            $sql = "
                SELECT sf.frame_id, sf.filename as sf_filename, f.entity_id as sketch_id, f.name as frame_name, s.name as sketch_name, f.filename as f_filename
                FROM storyboard_frames sf
                JOIN frames f ON f.id = sf.frame_id
                LEFT JOIN sketches s ON s.id = f.entity_id
                WHERE $whereClause
                ORDER BY sf.sort_order ASC, sf.id ASC
                LIMIT $perPage OFFSET $offset
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $data = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $filename = $row['sf_filename'] ?: $row['f_filename'];
                if (strpos($filename, 'http') !== 0 && strpos($filename, 'view_frame.php') === false) {
                    $parts = array_map('rawurlencode', explode('/', ltrim($filename, '/')));
                    $filename = '/' . implode('/', $parts);
                }
                $data[] = [
                    'entity_id' => $row['sketch_id'],
                    'frame_id' => $row['frame_id'],
                    'filename' => $filename,
                    'entity_name' => $row['sketch_name'],
                    'frame_name' => $row['frame_name']
                ];
            }
            
            echo json_encode([
                'status' => 'success',
                'meta' => [
                    'total' => $total,
                    'pages' => max(1, ceil($total / $perPage))
                ],
                'data' => $data
            ]);
            break;

        case 'copy_sequence':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $newName    = trim($_POST['new_name'] ?? '');
            echo json_encode($narseqEngine->copySequence($sequenceId, $newName));
            break;

        case 'split_sequence':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $splitIndex = (int)($_POST['split_index'] ?? 0);
            $newName    = trim($_POST['new_name'] ?? '');
            echo json_encode($narseqEngine->splitSequence($sequenceId, $splitIndex, $newName));
            break;

        case 'reorder_sequence':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $orderRaw   = $_POST['order'] ?? '';
            echo json_encode($narseqEngine->reorderSequence($sequenceId, $orderRaw));
            break;
            
        case 'create_sequence':
            $name = trim($_POST['name'] ?? '');
            $catId = (int)($_POST['category_id'] ?? 0);
            $cinemagicId = (int)($_POST['cinemagic_id'] ?? 0);
            $newCmName = trim($_POST['new_cinemagic_name'] ?? '');
            $chapterLabel = trim($_POST['chapter_label'] ?? '');
            echo json_encode($narseqEngine->createSequence($name, $catId, $cinemagicId, $newCmName, $chapterLabel));
            break;

        case 'update_item_frame':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $itemIndex  = (int)($_POST['item_index'] ?? -1);
            $frameId    = (int)($_POST['frame_id'] ?? 0);
            echo json_encode($narseqEngine->updateItemFrame($sequenceId, $itemIndex, $frameId));
            break;

        case 'insert_map_run_items':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $mapRunId   = (int)($_POST['map_run_id'] ?? 0);
            echo json_encode($narseqEngine->insertMapRunItems($sequenceId, $mapRunId));
            break;
            
        case 'insert_sequence_item':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $sketchId   = (int)($_POST['sketch_id'] ?? 0);
            $frameId    = (int)($_POST['frame_id'] ?? 0);
            $insertIdx  = (int)($_POST['insert_index'] ?? -1);
            echo json_encode($narseqEngine->insertSequenceItem($sequenceId, $sketchId, $frameId, $insertIdx));
            break;
            
        case 'remove_sequence_item':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $itemIndex  = (int)($_POST['item_index'] ?? -1);
            echo json_encode($narseqEngine->removeSequenceItem($sequenceId, $itemIndex));
            break;

        case 'mass_remove_sequence_items':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $indices = json_decode($_POST['indices'] ?? '[]', true) ?: [];
            echo json_encode($narseqEngine->massRemoveSequenceItems($sequenceId, $indices));
            break;

        case 'mass_copy_sequence_items':
            $sourceId = (int)($_POST['source_id'] ?? 0);
            $targetId = (int)($_POST['target_id'] ?? 0);
            $offset   = (int)($_POST['offset'] ?? 0);
            $isMove   = (int)($_POST['is_move'] ?? 0);
            $indices  = json_decode($_POST['indices'] ?? '[]', true) ?: [];
            echo json_encode($narseqEngine->massCopySequenceItems($sourceId, $targetId, $indices, $offset, (bool)$isMove));
            break;

        case 'export_sequence':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            echo json_encode(['success' => true, 'export' => $narseqEngine->exportSequence($sequenceId)]);
            break;

        case 'get_continuity_export_items':
            $sequenceId = (int)($_POST['sequence_id'] ?? $_GET['sequence_id'] ?? 0);
            if ($sequenceId <= 0) {
                throw new Exception('Invalid sequence ID');
            }

            $stSeq = $pdo->prepare("SELECT id, name, description, sequence_data FROM narrative_sequences WHERE id = ?");
            $stSeq->execute([$sequenceId]);
            $seqRow = $stSeq->fetch(PDO::FETCH_ASSOC);
            if (!$seqRow) {
                throw new Exception('Sequence not found');
            }

            $seqData = json_decode($seqRow['sequence_data'] ?? '[]', true);
            if (!is_array($seqData)) {
                $seqData = [];
            }

            $stSk = $pdo->prepare("SELECT id, name, description FROM sketches WHERE id = ?");
            $stLatest = $pdo->prepare("
                SELECT id FROM frames WHERE entity_type = 'sketches' AND entity_id = ?
                UNION
                SELECT from_id AS id FROM frames_2_sketches WHERE to_id = ?
                ORDER BY id DESC LIMIT 1
            ");

            $items = [];
            foreach ($seqData as $idx => $entry) {
                $sid = is_array($entry) ? (int)($entry['sketch_id'] ?? 0) : (int)$entry;
                $fid = (is_array($entry) && !empty($entry['frame_id'])) ? (int)$entry['frame_id'] : null;
                if ($sid <= 0) {
                    continue;
                }

                $stSk->execute([$sid]);
                $sk = $stSk->fetch(PDO::FETCH_ASSOC);
                if (!$sk) {
                    continue;
                }

                if (!$fid) {
                    $stLatest->execute([$sid, $sid]);
                    $foundFid = $stLatest->fetchColumn();
                    $fid = $foundFid ? (int)$foundFid : null;
                }

                $items[] = [
                    'order'       => $idx + 1,
                    'sketch_id'   => (int)$sk['id'],
                    'frame_id'    => $fid,
                    'sketch_name' => (string)$sk['name'],
                    'description' => (string)($sk['description'] ?? ''),
                ];
            }

            echo json_encode([
                'success'       => true,
                'sequence_id'   => (int)$seqRow['id'],
                'sequence_name' => (string)$seqRow['name'],
                'items'         => $items,
            ]);
            break;

        case 'submit_ephemeral_pdf':
            $sequenceId = (int)($_POST['sequence_id'] ?? 0);
            $pyapiUrl   = trim((string)($_POST['pyapi_url'] ?? ''));
            $pubRoot    = isset($publicPathAbs) ? (string)$publicPathAbs : $spw->getPublicPath();
            echo json_encode($narseqEngine->submitEphemeralPdfJob($sequenceId, $pyapiUrl, $pubRoot));
            break;

        case 'poll_ephemeral_pdf':
            $pyJobId  = trim((string)($_POST['pyapi_job_id'] ?? $_GET['pyapi_job_id'] ?? ''));
            $pyapiUrl = trim((string)($_POST['pyapi_url'] ?? $_GET['pyapi_url'] ?? ''));
            echo json_encode($narseqEngine->pollEphemeralPdfJob($pyJobId, $pyapiUrl));
            break;

        case 'download_ephemeral_pdf':
            $pyJobId    = trim((string)($_GET['pyapi_job_id'] ?? $_POST['pyapi_job_id'] ?? ''));
            $pyapiUrl   = trim((string)($_GET['pyapi_url'] ?? $_POST['pyapi_url'] ?? ''));
            $sequenceId = (int)($_GET['sequence_id'] ?? $_POST['sequence_id'] ?? 0);
            $titleHint  = trim((string)($_GET['title'] ?? $_POST['title'] ?? ''));

            $pdfRes = $narseqEngine->fetchEphemeralPdfBytes($pyJobId, $pyapiUrl, 'en');

            $slug = $sequenceId > 0 ? "sequence_{$sequenceId}" : 'narseq_pdf';
            if ($sequenceId > 0) {
                $stName = $pdo->prepare("SELECT name FROM narrative_sequences WHERE id = ?");
                $stName->execute([$sequenceId]);
                $seqName = trim((string)($stName->fetchColumn() ?: ''));
                if ($seqName !== '') {
                    $cleanSlug = trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '_', $seqName), '_');
                    if ($cleanSlug !== '') {
                        $slug = "seq{$sequenceId}_" . substr($cleanSlug, 0, 60);
                    }
                }
            } elseif ($titleHint !== '') {
                $cleanSlug = trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '_', $titleHint), '_');
                if ($cleanSlug !== '') {
                    $slug = substr($cleanSlug, 0, 72);
                }
            }

            if (function_exists('ob_get_level')) {
                while (ob_get_level() > 0) {
                    @ob_end_clean();
                }
            }
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $slug . '.pdf"');
            header('Content-Length: ' . $pdfRes['size']);
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $pdfRes['bytes'];
            exit;

        case 'cleanup_ephemeral_pdf':
            $pyJobId  = trim((string)($_POST['pyapi_job_id'] ?? $_GET['pyapi_job_id'] ?? ''));
            $pyapiUrl = trim((string)($_POST['pyapi_url'] ?? $_GET['pyapi_url'] ?? ''));
            echo json_encode(['success' => $narseqEngine->cleanupEphemeralPdfJob($pyJobId, $pyapiUrl)]);
            break;

        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    if ($action === 'download_ephemeral_pdf') {
        header('Content-Type: text/plain; charset=utf-8');
        echo $e->getMessage();
    } else {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
