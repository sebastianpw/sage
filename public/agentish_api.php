<?php
// public/agentish_api.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/AgentToolService.php';
require_once dirname(__DIR__) . '/src/Service/RecipeEngine.php';
require_once dirname(__DIR__) . '/src/Service/AgentishEngine.php';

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

$engine = new \App\Service\AgentishEngine();
$toolService = new \App\Service\AgentToolService();
$recipeEngine = new \App\Service\RecipeEngine();

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';

try {
    switch ($action) {
        case 'list_deps':
            $tools = $toolService->listTools((int)$userId, true);
            $recipes = $recipeEngine->listRecipes((int)$userId, true);
            global $spw;
            $pdo = $spw->getPDO();
            $kickstarters = [];
            try {
                $kSt = $pdo->prepare("SELECT id, slug, title, description, fields_json, prompt_template, is_default FROM chatty_kickstarters WHERE user_id = ? AND is_enabled = 1 ORDER BY is_default DESC, id ASC");
                $kSt->execute([(int)$userId]);
                foreach ($kSt->fetchAll(PDO::FETCH_ASSOC) as $kr) {
                    $kr['id'] = (int)$kr['id'];
                    $kr['is_default'] = (bool)$kr['is_default'];
                    $kr['fields'] = json_decode((string)($kr['fields_json'] ?? '[]'), true) ?: [];
                    unset($kr['fields_json']);
                    $kickstarters[] = $kr;
                }
            } catch (\Throwable $e) {}
            $wtfWorkflows = [];
            try {
                $wSt = $pdo->prepare("SELECT id, title FROM wtf_workflows WHERE user_id = ? AND is_active = 1 ORDER BY updated_at DESC LIMIT 100");
                $wSt->execute([(int)$userId]);
                $wtfWorkflows = $wSt->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {}
            if (ob_get_length()) ob_clean(); echo json_encode([
                'success' => true,
                'tools' => array_map(fn($t) => [
                    'name' => $t['name'],
                    'category' => $t['category'],
                    'autoload' => $t['autoload'],
                    'description' => $t['description'],
                ], $tools),
                'recipes' => array_map(fn($r) => [
                    'slug' => $r['slug'],
                    'title' => $r['title'],
                    'tool_profile' => $r['tool_profile'],
                    'description' => $r['description'],
                ], $recipes),
                'kickstarters' => $kickstarters,
                'wtf_workflows' => $wtfWorkflows,
            ]);
            break;

        case 'list_templates':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 12));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true] + $engine->listTemplatesPaged((int)$userId, $page, $limit));
            break;

        case 'save_template':
            $tpl = $engine->saveTemplate((int)$userId, $data['template'] ?? []);
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'template' => $tpl]);
            break;

        case 'copy_template':
            $tpl = $engine->copyTemplate((int)$userId, (int)($data['id'] ?? 0));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'template' => $tpl]);
            break;

        case 'delete_template':
            $engine->deleteTemplate((int)$userId, (int)($data['id'] ?? 0));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true]);
            break;

        case 'list_runs':
            $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
            $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 12));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true] + $engine->listRunsPaged((int)$userId, $page, $limit));
            break;

        case 'get_run':
            $id = (int)($_GET['id'] ?? $data['id'] ?? 0);
            $run = $engine->getRun((int)$userId, $id);
            if (ob_get_length()) ob_clean(); echo json_encode($run ? ['success' => true, 'run' => $run] : ['error' => 'Not found']);
            break;

        case 'start_run':
            $run = $engine->startRun(
                (int)$userId,
                (int)($data['template_id'] ?? 0),
                (string)($data['source_text'] ?? ''),
                $data['shared_text'] ?? null,
                $data['title'] ?? null,
                true,
                $data['model_override'] ?? null,
                !empty($data['kickstarter_id']) ? (int)$data['kickstarter_id'] : null,
                is_array($data['kickstarter_values'] ?? null) ? $data['kickstarter_values'] : null,
                $data['fallback_model'] ?? null
            );
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'reply_human':
            $run = $engine->resumeWithHumanReply(
                (int)$userId,
                (int)($data['run_id'] ?? 0),
                (string)($data['reply'] ?? '')
            );
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        case 'stop_run':
            $run = $engine->stopRun((int)$userId, (int)($data['run_id'] ?? 0));
            if (ob_get_length()) ob_clean(); echo json_encode(['success' => true, 'run' => $run]);
            break;

        default:
            if (ob_get_length()) ob_clean(); echo json_encode(['error' => "Unknown action '{$action}'"]);
    }
} catch (\Throwable $e) {
    if (ob_get_length()) ob_clean(); echo json_encode(['error' => $e->getMessage()]);
}
