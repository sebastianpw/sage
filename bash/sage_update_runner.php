<?php
/**
 * bash/sage_update_runner.php
 * CLI background worker for running SAGE self-updates.
 * Two-phase execution ensures Composer, ShadowDB schema convergence,
 * idempotent seed updates, and seeders run using the newly pulled code.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require dirname(__DIR__) . '/public/bootstrap.php';
require_once dirname(__DIR__) . '/src/Core/ShadowDatabaseMigrationManager.php';
require_once dirname(__DIR__) . '/src/Core/DatabaseMigrationManager.php';

$spw = \App\Core\SpwBase::getInstance();

$projectDir      = PROJECT_ROOT;
$logFile         = $projectDir . '/temp/system_update.log';
$lockFile        = $projectDir . '/temp/system_update.lock';
$startingFile    = $projectDir . '/temp/system_update.starting';
$statusFile      = $projectDir . '/temp/system_update.status';
$opcacheFlagFile = $projectDir . '/temp/opcache_flush_pending';

if (!is_dir(dirname($logFile))) {
    mkdir(dirname($logFile), 0775, true);
}

$isPostPhase = in_array('--phase=post', $argv, true);
$fromHash = '';
foreach ($argv as $arg) {
    if (strpos($arg, '--from=') === 0) {
        $fromHash = substr($arg, 7);
    }
}

function out(string $msg) {
    global $logFile;
    $line = "[" . date('H:i:s') . "] " . $msg . "\n";
    echo $line;
    @file_put_contents($logFile, $line, FILE_APPEND);
}

function write_update_status(bool $ok, string $message): void {
    global $statusFile;
    @file_put_contents($statusFile, json_encode([
        'ok' => $ok,
        'message' => $message,
        'finished_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ]));
}

// ── HARD SAFETY CHECK ──
putenv("PATH=" . (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin') . ':/usr/local/bin:/usr/bin:/bin:/data/data/com.termux/files/usr/bin');
if (!getenv('HOME')) {
    putenv('HOME=' . sys_get_temp_dir());
}
if (!getenv('COMPOSER_HOME')) {
    putenv('COMPOSER_HOME=' . sys_get_temp_dir() . '/.composer');
}
$gitSafePrefix = 'GIT_TERMINAL_PROMPT=0 git -c safe.directory=' . escapeshellarg($projectDir);

$flag = $_ENV['SAGE_ALLOW_SELF_UPDATE'] ?? $_SERVER['SAGE_ALLOW_SELF_UPDATE'] ?? getenv('SAGE_ALLOW_SELF_UPDATE') ?: '0';
if ($flag !== '1' && strtolower((string)$flag) !== 'true') {
    out("[-] ABORT: SAGE_ALLOW_SELF_UPDATE is not set to 1 in .env.local. Refusing to run on dev machine.");
    @unlink($startingFile);
    write_update_status(false, 'SAGE_ALLOW_SELF_UPDATE disabled');
    exit(1);
}

chdir($projectDir);

// =========================================================================
// PHASE 2: POST-RESET (Fresh PHP process using newly pulled code)
// =========================================================================
if ($isPostPhase) {
    // 2. Composer Check
    $composerDiff = '';
    if ($fromHash !== '' && preg_match('/^[a-f0-9]{7,40}$/i', $fromHash)) {
        $composerDiff = trim((string)shell_exec(
            $gitSafePrefix . " diff --name-only " . escapeshellarg($fromHash) . " HEAD -- composer.json composer.lock 2>/dev/null"
        ));
    }
    if ($composerDiff !== '') {
        out("[2/5] composer.json/lock modified, running composer install...");
        if (trim((string)@shell_exec("command -v composer 2>/dev/null")) === "") { out("  [i] composer binary not found in container, skipping."); $compOut = []; $compRet = 0; } else { exec("composer install --no-dev --optimize-autoloader --no-interaction 2>&1", $compOut, $compRet); }
        foreach ($compOut as $line) out("  " . $line);
        if ($compRet !== 0) {
            out("[-] Warning: composer install exited with code {$compRet}");
        }
    } else {
        out("[2/5] Composer packages unchanged, skipping.");
    }

    // 3. Shadow Database Migration + Idempotent Seed Sync
    out("[3/5] Starting Shadow Database Schema & Seed Sync...");
    $livePdo = $spw->getPDO();
    $rootPdo = $spw->getRootPDO();
    $liveDb  = $spw->getDbName();
    $logger  = $spw->getFileLogger();

    $canonicalSql = $projectDir . '/rollout/init_main_structure.sql';
    if (!file_exists($canonicalSql) && file_exists($projectDir . '/rollout/schema_canonical.sql')) {
        $canonicalSql = $projectDir . '/rollout/schema_canonical.sql';
    }

    if (!file_exists($canonicalSql)) {
        out("[-] Canonical schema dump not found in rollout/. Skipping DB schema sync.");
    } else {
        $shadowMigrator = new \App\Core\ShadowDatabaseMigrationManager(
            $livePdo,
            $rootPdo,
            $liveDb,
            $logger
        );

        $res = $shadowMigrator->runAutoMigration($canonicalSql, function($msg) {
            out("  " . $msg);
        });

        if ($res['success']) {
            out("[✓] Schema sync completed: " . ($res['applied_count'] ?? 0) . " statement(s) applied.");
        } else {
            out("[-] Schema sync warning: " . ($res['error'] ?? 'Unknown error'));
        }
    }

    $initDataSql = $projectDir . '/rollout/init_main_data.sql';
    if (file_exists($initDataSql)) {
        try {
            $mgr = new \App\Core\DatabaseMigrationManager($livePdo, $logger);
            $seedRes = $mgr->applySeedUpdateFile($liveDb, false);
            $exCount = count($seedRes['results']['executed'] ?? []);
            $faCount = count($seedRes['results']['failed'] ?? []);
            if ($exCount > 0 || $faCount > 0) {
                out("[*] Idempotent init_main_data.sql: {$exCount} applied, {$faCount} failed.");
                foreach ($seedRes['results']['failed'] ?? [] as $f) {
                    out("  [-] Seed error: " . $f['error']);
                }
            } else {
                out("[i] init_main_data.sql had no executable seed statements.");
            }
        } catch (\Throwable $e) {
            out("[-] init_main_data.sql warning: " . $e->getMessage());
        }
    }

    // 4. Seed Core Data
    out("[4/5] Synchronizing default Agent Tools & Playbooks...");
    try {
        if (class_exists('\App\Service\AgentToolService')) {
            $ts = new \App\Service\AgentToolService();
            $ts->seedDefaultTools(1, false);
            out("  [+] Agent tools verified and seeded.");
        }
        if (class_exists('\App\Service\RecipeEngine')) {
            $re = new \App\Service\RecipeEngine();
            $re->syncSystemRecipes(true);
            out("  [+] Agent recipes verified and synced.");
        }
        if (function_exists('chattySeedDefaultKickstarters')) {
            chattySeedDefaultKickstarters($livePdo, 1, false);
            out("  [+] Kickstarters verified and synced.");
        }
    } catch (\Throwable $e) {
        out("  [-] Seed warning: " . $e->getMessage());
    }

    // 5. Signal PHP-FPM OPcache flush + CLI OPcache reset
    out("[5/5] Signaling OPcache refresh...");
    @file_put_contents($opcacheFlagFile, (string)time());
    if (function_exists('opcache_reset')) {
        opcache_reset();
        out("  [+] CLI OPcache flushed (FPM flush queued).");
    } else {
        out("  [i] FPM OPcache flush queued.");
    }

    out("==========================================");
    out("  ✓ SAGE Update Finished Successfully!");
    out("==========================================");
    write_update_status(true, 'Update finished successfully');
    exit(0);
}

// =========================================================================
// PHASE 1: PRE-RESET (Safety checks, lock acquisition, git fetch + reset)
// =========================================================================
$dirtyRaw = trim((string)shell_exec($gitSafePrefix . " status --porcelain --untracked-files=no 2>/dev/null"));
$dirtyLines = array_values(array_filter(
    $dirtyRaw !== '' ? explode("\n", $dirtyRaw) : [],
    function($line) {
        $t = trim($line);
        if ($t === '') return false;
        if (preg_match('/(?:^|\s)\.env(?:\.local)?$/', $t)) return false;
        if (preg_match('/^D\s+.*(?:__pycache__\/|\.(?:pyc|pyo|swp)$)/', $t)) return false;
        return true;
    }
));
if (!empty($dirtyLines)) {
    out("[-] ABORT: Uncommitted changes detected in working tree:\n" . implode("\n", $dirtyLines));
    @unlink($startingFile);
    write_update_status(false, 'Dirty working tree');
    exit(1);
}

$configuredBranch = trim((string)($_ENV['SAGE_UPDATE_BRANCH'] ?? $_SERVER['SAGE_UPDATE_BRANCH'] ?? getenv('SAGE_UPDATE_BRANCH') ?: ''));
$branch = trim((string)shell_exec($gitSafePrefix . " rev-parse --abbrev-ref HEAD 2>/dev/null"));
if ($configuredBranch !== '') {
    if ($branch !== $configuredBranch) {
        out("[-] ABORT: Active branch is '{$branch}', expected SAGE_UPDATE_BRANCH='{$configuredBranch}'.");
        @unlink($startingFile);
        write_update_status(false, 'Branch mismatch');
        exit(1);
    }
} elseif ($branch !== 'main' && $branch !== 'master') {
    out("[-] ABORT: Active branch is '{$branch}', expected 'main' or 'master'.");
    @unlink($startingFile);
    write_update_status(false, 'Unsupported branch');
    exit(1);
}

// Stale-safe PID lock check
if (file_exists($lockFile)) {
    $existingPid = (int)trim((string)@file_get_contents($lockFile));
    $alive = false;
    if ($existingPid > 0) {
        if (function_exists('posix_kill')) {
            $alive = @posix_kill($existingPid, 0);
        } elseif (is_dir("/proc/{$existingPid}")) {
            $alive = true;
        }
    }
    if ($alive) {
        out("[-] An update is already in progress (PID {$existingPid}). Exiting.");
        exit(1);
    }
    out("[i] Cleaning stale lock file (previous PID {$existingPid}).");
    @unlink($lockFile);
}

file_put_contents($lockFile, (string)getmypid());
@unlink($startingFile);
register_shutdown_function(function() use ($lockFile) {
    if (file_exists($lockFile)) {
        @unlink($lockFile);
    }
});

out("==========================================");
out("  SAGE Self-Update Started (branch: {$branch})");
out("==========================================");

// 1. Git Fetch & Reset
out("[1/5] Fetching newest commits from origin/{$branch}...");
exec($gitSafePrefix . " fetch origin " . escapeshellarg($branch) . " 2>&1", $fetchOutput, $fetchRet);
foreach ($fetchOutput as $line) out("  " . $line);

if ($fetchRet !== 0) {
    out("[-] ABORT: git fetch failed with exit code {$fetchRet}.");
    write_update_status(false, 'git fetch failed');
    exit(1);
}

$localHash  = trim((string)shell_exec($gitSafePrefix . " rev-parse HEAD 2>/dev/null"));
$remoteHash = trim((string)shell_exec($gitSafePrefix . " rev-parse " . escapeshellarg("origin/{$branch}") . " 2>/dev/null"));

if ($localHash === '' || $remoteHash === '') {
    out("[-] ABORT: Could not resolve local or remote commit hash.");
    write_update_status(false, 'Missing git hashes');
    exit(1);
}

if ($localHash === $remoteHash) {
    out("[i] Code is already at latest commit: " . substr($localHash, 0, 7));
} else {
    out("[+] Updating codebase from " . substr($localHash, 0, 7) . " to " . substr($remoteHash, 0, 7) . "...");
    $envPath = $projectDir . '/.env.local';
    $envBackup = is_file($envPath) ? @file_get_contents($envPath) : null;
    exec($gitSafePrefix . " reset --hard " . escapeshellarg("origin/{$branch}") . " 2>&1", $resetOut, $resetRet);
    foreach ($resetOut as $line) out("  " . $line);
    if ($envBackup !== null && $envBackup !== false) {
        @file_put_contents($envPath, $envBackup);
        out("  [i] Preserved local .env.local configuration.");
    }
    if ($resetRet !== 0) {
        out("[-] ABORT: git reset --hard failed with exit code {$resetRet}.");
        write_update_status(false, 'git reset failed');
        exit(1);
    }
}

// Spawn Phase 2 in a fresh PHP CLI process so updated classes/files are loaded
$cmd = PHP_BINARY . " " . escapeshellarg(__FILE__) . " --phase=post " . escapeshellarg("--from={$localHash}");
passthru($cmd, $postRet);
exit($postRet);