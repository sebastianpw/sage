<?php
// public/superfish_api.php
ob_start();
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/SuperfishEngine.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$engine = new \App\Service\SuperfishEngine();
$recipeEngine = new \App\Service\RecipeEngine();

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';

try {
    switch ($action) {
        case 'list_deps':
            $recipes = $recipeEngine->listRecipes((int)$userId, true);
            if (ob_get_length()) ob_clean();
            echo json_encode([
                'success' => true,
                'recipes' => array_map(fn($r) => ['slug' => $r['slug'], 'title' => $r['title']], $recipes),
            ]);
            break;

        case 'list_policies':
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'policies' => $engine->listPolicies((int)$userId), 'global_enabled' => $engine->isGlobalEnabled((int)$userId)]);
            break;

        case 'toggle_global':
            $enabled = !empty($data['is_enabled']);
            $engine->setGlobalEnabled((int)$userId, $enabled);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'is_enabled' => $enabled]);
            break;

        case 'save_policy':
            $p = $engine->savePolicy((int)$userId, $data['policy'] ?? []);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'policy' => $p]);
            break;

        case 'reset_defaults':
            $policies = $engine->resetPoliciesToDefaults((int)$userId);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'policies' => $policies]);
            break;

        case 'list_incidents':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 15));
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true] + $engine->listIncidentsPaged((int)$userId, $page, $limit));
            break;

        case 'get_incident':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $inc = $engine->getIncident((int)$userId, $id);
            if (ob_get_length()) ob_clean();
            echo json_encode($inc ? ['success' => true, 'incident' => $inc] : ['error' => 'Incident not found']);
            break;

        case 'dispatch_manual':
            $mod = strtolower(trim((string)($data['module_key'] ?? 'splash')));
            $runId = trim((string)($data['target_run_id'] ?? ''));
            $stepRef = trim((string)($data['target_step_ref'] ?? ''));
            $err = trim((string)($data['error_summary'] ?? 'Manual Superfish inspection & rescue'));
            if ($runId === '') throw new Exception("target_run_id is required.");

            $inc = $engine->createIncident((int)$userId, $mod, $runId, $stepRef, 'manual', $err, [], true);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'incident' => $inc]);
            break;

        case 'stop_incident':
            $id = (int)($data['incident_id'] ?? 0);
            $inc = $engine->stopIncident((int)$userId, $id);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => true, 'incident' => $inc]);
            break;

        default:
            if (ob_get_length()) ob_clean();
            echo json_encode(['error' => "Unknown action '{$action}'"]);
    }
} catch (\Throwable $e) {
    if (ob_get_length()) ob_clean();
    echo json_encode(['error' => $e->getMessage()]);
}
