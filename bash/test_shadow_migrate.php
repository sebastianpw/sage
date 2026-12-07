<?php
// bash/test_shadow_migrate.php
require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Core/ShadowDatabaseMigrationManager.php';

$spw = \App\Core\SpwBase::getInstance();

// 1. Choose your test database (Make sure you ran: CREATE DATABASE sage_test_live;)
$testDbName = 'sage_test_live';

echo "========================================================\n";
echo "  Testing Shadow DB Migration against target: `{$testDbName}`\n";
echo "========================================================\n";

$canonicalSqlPath = PROJECT_ROOT . '/rollout/init_main_structure.sql';
if (!file_exists($canonicalSqlPath) && file_exists(PROJECT_ROOT . '/rollout/schema_canonical.sql')) {
    $canonicalSqlPath = PROJECT_ROOT . '/rollout/schema_canonical.sql';
}

if (!file_exists($canonicalSqlPath)) {
    die("[-] Error: File not found: {$canonicalSqlPath}\n");
}

// 2. Obtain connection to the test database
try {
    $testPdo = $spw->getPDOForDatabase($testDbName);
} catch (Exception $e) {
    die("[-] Error connecting to test database `{$testDbName}`: " . $e->getMessage() . "\n"
      . "    Did you create it? Run: mysql -e \"CREATE DATABASE {$testDbName};\"\n");
}

// 3. Instantiate the engine
$migrator = new \App\Core\ShadowDatabaseMigrationManager(
    $testPdo,
    $spw->getRootPDO(),
    $testDbName,
    $spw->getFileLogger()
);

// 4. Run the automated migration with live console logging
$result = $migrator->runAutoMigration($canonicalSqlPath, function($msg) {
    echo $msg . "\n";
});

echo "========================================================\n";
echo "Result:\n";
print_r($result);