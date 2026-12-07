<?php
// public/cinemagic_editor_api.php
// Handles overlay CRUD for the Cinemagic Editor, with full multilingual support
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/NarseqEngine.php';
require_once dirname(__DIR__) . '/src/Service/CineditEngine.php';
require_once dirname(__DIR__) . '/src/Service/CinemagicEngine.php';

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
$narseqEngine = new \App\Service\NarseqEngine();
$cineditEngine = new \App\Service\CineditEngine();
$cinemagicEngine = new \App\Service\CinemagicEngine();

header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {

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

        case 'search_sequences':
            $q = trim($_GET['q'] ?? '');
            echo json_encode(['status' => 'success', 'data' => $narseqEngine->searchSequences($q, 20)]);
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

        case 'add_overlay':
            $sketchId = (int)($_POST['sketch_id'] ?? 0);
            echo json_encode($cineditEngine->addOverlay($sketchId));
            break;

        case 'update_overlay':
            $sketchId     = (int)($_POST['sketch_id'] ?? 0);
            $displayOrder = (int)($_POST['display_order'] ?? 0);
            $lang         = $_POST['lang'] ?? 'en';
            $text         = $_POST['text'] ?? '';
            $overlayId    = (int)($_POST['overlay_id'] ?? 0);
            echo json_encode($cineditEngine->updateSingleOverlay($sketchId, $displayOrder, $lang, $text, $overlayId));
            break;

        case 'delete_overlay':
            $overlayId = (int)($_POST['overlay_id'] ?? 0);
            echo json_encode($cineditEngine->deleteOverlayById($overlayId));
            break;

        case 'reorder_overlays':
            $sketchId = (int)($_POST['sketch_id'] ?? 0);
            $orderRaw = $_POST['order'] ?? '';
            echo json_encode($cineditEngine->reorderOverlays($sketchId, $orderRaw));
            break;
            
        case 'export_overlay_texts':
            $overwrite = (isset($_POST['overwrite']) && $_POST['overwrite'] === '1');
            $beatsJson = $_POST['beats'] ?? '[]';
            $beats = json_decode($beatsJson, true);

            if (!is_array($beats)) {
                throw new Exception('Invalid beats payload');
            }

            echo json_encode($cineditEngine->importBeatSummaries($beats, $overwrite));
            break;

        // ── Sequence Overlay Texts (1:1 per sequence per language) ─────────
        case 'get_sequence_overlay':
            $sequenceId = (int)($_GET['sequence_id'] ?? 0);
            $lang       = strtolower(trim($_GET['lang'] ?? 'en'));
            echo json_encode($cineditEngine->getSequenceOverlay($sequenceId, $lang));
            break;

        case 'save_sequence_overlay':
            $sequenceId  = (int)($_POST['sequence_id'] ?? 0);
            $lang        = strtolower(trim($_POST['lang'] ?? 'en'));
            $nameOverlay = trim($_POST['name_overlay'] ?? '');
            $descOverlay = trim($_POST['description_overlay'] ?? '');
            echo json_encode($cineditEngine->saveSequenceOverlay($sequenceId, $lang, $nameOverlay, $descOverlay));
            break;

        // ── System Languages CRUD ───────────────────────────────────────────
        case 'get_languages':
            echo json_encode(['success' => true, 'languages' => $cineditEngine->getLanguages()]);
            break;

        case 'save_language':
            $code = strtolower(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            echo json_encode($cineditEngine->saveLanguage($code, $name));
            break;

        case 'delete_language':
            $code = strtolower(trim($_POST['code'] ?? ''));
            echo json_encode($cineditEngine->deleteLanguage($code));
            break;

        // ── Cinemagic management ────────────────────────────────────────────
        case 'create_cinemagic':
            $name = trim($_POST['name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            echo json_encode($cinemagicEngine->createCinemagic($name, $desc));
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

        case 'reorder_cinemagic_sequences':
            $cinemagicId = (int)($_POST['cinemagic_id'] ?? 0);
            $orderRaw    = $_POST['order'] ?? '';
            echo json_encode($cinemagicEngine->reorderCinemagicSequences($cinemagicId, $orderRaw));
            break;

        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
