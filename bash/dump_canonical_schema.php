<?php
// bash/dump_canonical_schema.php
require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Core/DatabaseMigrationManager.php';

$spw = \App\Core\SpwBase::getInstance();
$mgr = new \App\Core\DatabaseMigrationManager($spw->getPDO(), $spw->getFileLogger());
$sql = $mgr->generateFullRolloutSQL($spw->getDbName(), true);

$targetFile = PROJECT_ROOT . '/rollout/init_main_structure.sql';
if (!is_dir(dirname($targetFile))) {
    mkdir(dirname($targetFile), 0775, true);
}

file_put_contents($targetFile, $sql);
echo "✓ Canonical schema written to rollout/init_main_structure.sql (" . strlen($sql) . " bytes)\n";