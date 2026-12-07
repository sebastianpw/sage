<?php
// public/db_migration_api.php
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';

require_once PROJECT_ROOT . '/src/Core/DatabaseMigrationManager.php';
require_once PROJECT_ROOT . '/src/Core/ShadowDatabaseMigrationManager.php';

use App\Core\DatabaseMigrationManager;
use App\Core\ShadowDatabaseMigrationManager;

header('Content-Type: application/json');
if (session_status() === PHP_SESSION_ACTIVE) { @session_write_close(); }

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
$fileLogger = $spw->getFileLogger();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($action) {
        case 'compare_schemas':
            handleCompareSchemas();
            break;

        case 'generate_migration':
            handleGenerateMigration();
            break;

        case 'execute_migration':
            handleExecuteMigration();
            break;

        case 'get_rollout_info':
            handleGetRolloutInfo();
            break;

        case 'publish_rollout':
            handlePublishRollout();
            break;

        case 'list_db_tables':
            handleListDbTables();
            break;

        case 'get_seed_table_config':
            handleGetSeedTableConfig();
            break;

        case 'save_seed_table_config':
            handleSaveSeedTableConfig();
            break;

        case 'get_doc_tree':
            handleGetDocTree();
            break;

        case 'search_docs':
            handleSearchDocs();
            break;

        default:
            throw new Exception('Invalid action');
    }
} catch (\Throwable $e) {
    if (isset($fileLogger)) {
        $fileLogger->error(['Migration API error' => [
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]]);
    }
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}

function handleCompareSchemas() {
    global $pdo, $fileLogger;

    $input = json_decode(file_get_contents('php://input'), true);
    $sourceDb = $input['source_db'] ?? '';
    $targetDb = $input['target_db'] ?? '';

    if (empty($sourceDb) || empty($targetDb)) {
        throw new Exception('Source and target databases are required');
    }

    $migrationManager = new DatabaseMigrationManager($pdo, $fileLogger);
    $differences = $migrationManager->compareSchemas($sourceDb, $targetDb);

    echo json_encode([
        'status' => 'ok',
        'source_db' => $sourceDb,
        'target_db' => $targetDb,
        'differences' => $differences,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

function handleGenerateMigration() {
    global $pdo, $fileLogger;

    $input = json_decode(file_get_contents('php://input'), true);
    $comparison = $input['comparison'] ?? null;

    if (!$comparison) {
        throw new Exception('Comparison data is required');
    }

    $sourceDb = $comparison['source_db'] ?? '';
    $targetDb = $comparison['target_db'] ?? '';
    $differences = $comparison['differences'] ?? [];

    $migrationManager = new DatabaseMigrationManager($pdo, $fileLogger);
    $statements = $migrationManager->generateMigrationSQL($sourceDb, $targetDb, $differences);

    echo json_encode([
        'status' => 'ok',
        'statements' => $statements,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

function handleExecuteMigration() {
    global $fileLogger, $spw;

    $input = json_decode(file_get_contents('php://input'), true);
    $statements = $input['statements'] ?? [];
    $dryRun = $input['dry_run'] ?? true;
    $targetDb = $input['target_db'] ?? '';

    if (empty($statements)) {
        throw new Exception('No statements to execute');
    }

    if (empty($targetDb)) {
        throw new Exception('Target database is required');
    }

    $targetPdo = $spw->getPDOForDatabase($targetDb);

    $migrationManager = new DatabaseMigrationManager($targetPdo, $fileLogger);
    $results = $migrationManager->executeMigration($targetDb, $statements, $dryRun);

    echo json_encode([
        'status' => 'ok',
        'results' => $results,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

function handleGetRolloutInfo() {
    global $pdo, $fileLogger;

    $canonicalPath = DatabaseMigrationManager::resolveCanonicalStructurePath();
    $seedPath = PROJECT_ROOT . '/rollout/init_main_data.sql';

    $structExists = file_exists($canonicalPath);
    $seedExists = file_exists($seedPath);

    $mgr = new DatabaseMigrationManager($pdo, $fileLogger);

    echo json_encode([
        'status' => 'ok',
        'structure' => [
            'exists'      => $structExists,
            'path'        => str_replace(PROJECT_ROOT . '/', '', $canonicalPath),
            'size'        => $structExists ? filesize($canonicalPath) : 0,
            'modified_at' => $structExists ? gmdate('Y-m-d H:i:s', filemtime($canonicalPath)) . ' UTC' : null,
        ],
        'seed_data' => [
            'exists'      => $seedExists,
            'path'        => 'rollout/init_main_data.sql',
            'size'        => $seedExists ? filesize($seedPath) : 0,
            'modified_at' => $seedExists ? gmdate('Y-m-d H:i:s', filemtime($seedPath)) . ' UTC' : null,
        ],
        'path_rewrites' => $mgr->getRolloutPathRewrites(),
    ]);
}

function handlePublishRollout() {
    global $pdo, $fileLogger;

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        throw new Exception('Invalid JSON payload');
    }

    $mgr = new DatabaseMigrationManager($pdo, $fileLogger);
    $res = $mgr->publishRolloutBaseline($input);

    echo json_encode([
        'status' => 'ok',
        'rollout' => $res,
        'timestamp' => date('Y-m-d H:i:s'),
    ]);
}

function handleListDbTables() {
    global $pdo, $fileLogger;

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $dbName = trim((string)($input['db_name'] ?? $_GET['db_name'] ?? ''));
    if ($dbName === '') {
        throw new Exception('Database name is required');
    }

    $mgr = new DatabaseMigrationManager($pdo, $fileLogger);
    $tables = $mgr->listDatabaseTables($dbName);

    echo json_encode([
        'status' => 'ok',
        'db_name' => $dbName,
        'tables' => $tables,
    ]);
}

function handleGetSeedTableConfig() {
    global $pdo, $fileLogger;

    $mgr = new DatabaseMigrationManager($pdo, $fileLogger);
    $config = $mgr->getSeedTableConfig();

    echo json_encode([
        'status' => 'ok',
        'config' => $config,
    ]);
}

function handleSaveSeedTableConfig() {
    global $pdo, $fileLogger;

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $sources = is_array($input['sources'] ?? null) ? $input['sources'] : [];
    $checked = is_array($input['checked'] ?? null) ? $input['checked'] : [];
    $docIds = is_array($input['doc_ids'] ?? null) ? $input['doc_ids'] : [];

    $mgr = new DatabaseMigrationManager($pdo, $fileLogger);
    $config = $mgr->saveSeedTableConfig($sources, $checked, $docIds);

    echo json_encode([
        'status' => 'ok',
        'config' => $config,
    ]);
}

function handleGetDocTree() {
    global $spw;

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $dbName = trim((string)($input['db_name'] ?? $_GET['db_name'] ?? ''));
    if ($dbName === '') {
        $dbName = $spw->getDbName();
    }

    $targetPdo = $spw->getPDOForDatabase($dbName);

    $cats = [];
    $docs = [];
    try {
        $stmtCats = $targetPdo->query("SELECT id, name FROM `{$dbName}`.`documentation_categories` ORDER BY name ASC");
        $cats = $stmtCats ? $stmtCats->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $e) {}

    try {
        $stmtDocs = $targetPdo->query("SELECT id, name, category_id FROM `{$dbName}`.`documentations` WHERE is_active = 1 ORDER BY id DESC");
        $docs = $stmtDocs ? $stmtDocs->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $e) {}

    echo json_encode([
        'status' => 'ok',
        'categories' => $cats,
        'docs' => $docs,
    ]);
}

function handleSearchDocs() {
    global $spw;

    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $dbName = trim((string)($input['db_name'] ?? $_GET['db_name'] ?? ''));
    $q = trim((string)($input['q'] ?? $_GET['q'] ?? ''));
    if ($dbName === '') {
        $dbName = $spw->getDbName();
    }

    $targetPdo = $spw->getPDOForDatabase($dbName);

    if ($q === '') {
        echo json_encode(['status' => 'ok', 'hits' => []]);
        return;
    }

    $term = '%' . $q . '%';
    if (is_numeric($q)) {
        $stmt = $targetPdo->prepare("SELECT id, name, content FROM `{$dbName}`.`documentations` WHERE is_active = 1 AND (id = ? OR name LIKE ? OR content LIKE ?)");
        $stmt->execute([(int)$q, $term, $term]);
    } else {
        $stmt = $targetPdo->prepare("SELECT id, name, content FROM `{$dbName}`.`documentations` WHERE is_active = 1 AND (name LIKE ? OR content LIKE ?)");
        $stmt->execute([$term, $term]);
    }
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $hits = [];
    foreach ($results as $r) {
        $nameHit = htmlspecialchars($r['name']);
        $nameHit = preg_replace("/(" . preg_quote($q, '/') . ")/i", "<mark style='background:rgba(245,158,11,0.4); color:inherit; border-radius:2px; padding:0 2px;'>$1</mark>", $nameHit);

        $excerpt = '';
        $snippet = strip_tags($r['content'] ?? '');
        $pos = stripos($snippet, $q);
        if ($pos !== false) {
            $start = max(0, $pos - 40);
            $snippetSub = mb_substr($snippet, $start, 100);
            $snippetSub = htmlspecialchars($snippetSub);
            $snippetSub = preg_replace("/(" . preg_quote($q, '/') . ")/i", "<mark style='background:rgba(245,158,11,0.4); color:inherit; border-radius:2px; padding:0 2px;'>$1</mark>", $snippetSub);
            $excerpt = '...' . $snippetSub . '...';
        }

        $hits[] = [
            'id' => (int)$r['id'],
            'name_hl' => $nameHit,
            'excerpt' => $excerpt
        ];
    }
    echo json_encode(['status' => 'ok', 'hits' => $hits]);
}