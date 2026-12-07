<?php
// public/swarmish_api.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/GeneratorRepository.php';
require_once dirname(__DIR__) . '/src/Service/SwarmishEngine.php';
require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

ob_start();
header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    if (ob_get_length()) ob_clean(); echo json_encode(['error' => 'Unauthorized']);
    exit;
}

global $spw;
$pdo = $spw->getPDO();
$engine = new \App\Service\SwarmishEngine();

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';

try {
    switch ($action) {
        case 'list_deps':
            $splashStmt = $pdo->prepare("SELECT id, name FROM splash_templates WHERE user_id = ? AND is_active = 1 ORDER BY name ASC");
            $splashStmt->execute([$userId]);
            $wfStmt = $pdo->prepare("SELECT id, title AS name FROM wtf_workflows WHERE user_id = ? AND is_active = 1 ORDER BY title ASC");
            $wfStmt->execute([$userId]);
            $genStmt = $pdo->prepare("SELECT config_id AS id, title AS name, model FROM generator_config WHERE active = 1 AND (user_id = ? OR is_public = 1) ORDER BY title ASC");
            $genStmt->execute([$userId]);

            if (ob_get_length()) ob_clean(); echo json_encode([
                'success' => true,
                'splash_templates' => $splashStmt->fetchAll(PDO::FETCH_ASSOC),
                'wtf_workflows' => $wfStmt->fetchAll(PDO::FETCH_ASSOC),
                'generator_configs' => $genStmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
            break;

        case 'list_templates':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 12));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true] + $engine->listTemplatesPaged($userId, $page, $limit));
            break;

        case 'save_template':
            $tpl = $engine->saveTemplate($userId, $data['template'] ?? []);
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'template' => $tpl]);
            break;

        case 'copy_template':
            $tpl = $engine->copyTemplate($userId, (int)($data['id'] ?? 0));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'template' => $tpl]);
            break;

        case 'delete_template':
            $engine->deleteTemplate($userId, (int)($data['id'] ?? 0));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true]);
            break;

        case 'list_runs':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 12));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true] + $engine->listRunsPaged($userId, $page, $limit));
            break;

        case 'get_run':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $run = $engine->getRun($userId, $id);
            if ($run) {
                try {
                    $childSplashMap = [];
                    foreach ($run['items'] ?? [] as $it) {
                        if (($it['resolved_target_type'] ?? '') === 'splash_template' && !empty($it['child_run_id'])) {
                            $childSplashMap[(int)$it['child_run_id']] = (int)$it['id'];
                        }
                    }
                    $tel = \App\Service\PolliTelemetry::getInstance();
                    $tel->syncIfStale(20);
                    $bd = $tel->getSwarmishRunBreakdown($id, $childSplashMap, $run['created_at'] ?? null, $run['finished_at'] ?? null);
                    $run['polli_summary'] = $bd['run_summary'];
                    $run['split_polli'] = $bd['split'];
                    $run['merge_polli'] = $bd['merge'];
                    foreach ($run['items'] as &$swIt) {
                        $itPolli = $bd['by_item'][(int)$swIt['id']] ?? null;
                        $swIt['polli'] = $itPolli;
                        if ($itPolli && !empty($itPolli['by_role']) && !empty($swIt['child_splash_roles'])) {
                            foreach ($swIt['child_splash_roles'] as &$cr) {
                                $cr['polli'] = $itPolli['by_role'][(int)$cr['sort_order']] ?? null;
                            }
                            unset($cr);
                        }
                    }
                    unset($swIt);
                } catch (\Throwable $e) {}
            }
            if (ob_get_length()) ob_clean(); echo json_encode($run ? ['success' => true, 'run' => $run] : ['error' => 'Not found']);
            break;

        case 'sync_polli_usage':
            $force = !isset($data['force']) || !empty($data['force']);
            $tel = \App\Service\PolliTelemetry::getInstance();
            $syncRes = $tel->syncUsage($force, 500);
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'sync' => $syncRes]);
            break;

        case 'start_run':
            $run = $engine->startRun(
                $userId,
                (int)($data['template_id'] ?? 0),
                (string)($data['source_text'] ?? ''),
                $data['shared_text'] ?? null,
                $data['title'] ?? null,
                true,
                $data['model_override'] ?? null,
                $data['fallback_model'] ?? null
            );
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'retry_failed':
            $runId = (int)($data['run_id'] ?? 0);
            $itemId = !empty($data['item_id']) ? (int)$data['item_id'] : null;
            $run = $engine->retryFailedItems($userId, $runId, $itemId);
            $engine->syncSwarmishStatusToWtf($runId, "Swarmish Run #{$runId} retried from Swarmish UI.", true);
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'resplit_run':
            $runId = (int)($data['run_id'] ?? 0);
            $modelOverride = array_key_exists('model_override', $data) ? (string)$data['model_override'] : null;
            $fallbackModel = array_key_exists('fallback_model', $data) ? (string)$data['fallback_model'] : null;
            $extraInstructions = (string)($data['extra_instructions'] ?? '');
            $run = $engine->resplitRun($userId, $runId, $modelOverride, $fallbackModel, $extraInstructions);
            $engine->syncSwarmishStatusToWtf($runId, "Swarmish Run #{$runId} splitter rerun dispatched from Swarmish UI.", true);
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'stop_run':
            $runId = (int)($data['run_id'] ?? 0);
            $run = $engine->stopRun($userId, $runId);
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        default:
            if (ob_get_length()) ob_clean(); echo json_encode(['error' => "Unknown action '{$action}'"]);
    }
} catch (\Throwable $e) {
    if (ob_get_length()) ob_clean(); echo json_encode(['error' => $e->getMessage()]);
}
