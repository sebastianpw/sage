<?php
// public/sage_updater_api.php
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');

// Ensure .env.local is loaded via SpwBase before safety checks
$spw = \App\Core\SpwBase::getInstance();

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$projectDir = PROJECT_ROOT;
$logFile = $projectDir . '/temp/system_update.log';
$lockFile = $projectDir . '/temp/system_update.lock';
$startingFile = $projectDir . '/temp/system_update.starting';
$statusFile = $projectDir . '/temp/system_update.status';
$opcacheFlagFile = $projectDir . '/temp/opcache_flush_pending';

function resolve_php_cli_binary(): string {
    $candidates = [];
    if (defined('PHP_BINDIR') && PHP_BINDIR) {
        $candidates[] = rtrim(PHP_BINDIR, '/') . '/php';
    }
    $candidates[] = '/data/data/com.termux/files/usr/bin/php';
    $candidates[] = '/usr/bin/php';
    $candidates[] = '/usr/local/bin/php';
    foreach ($candidates as $path) {
        if ($path && @is_file($path) && @is_executable($path)) {
            return $path;
        }
    }
    $which = trim((string)@shell_exec('command -v php 2>/dev/null'));
    return $which !== '' ? $which : 'php';
}

function is_update_lock_active(string $lockFile): bool {
    if (!file_exists($lockFile)) {
        return false;
    }
    $pid = (int)trim((string)@file_get_contents($lockFile));
    if ($pid <= 0) {
        return (time() - @filemtime($lockFile)) < 600;
    }
    if (function_exists('posix_kill')) {
        return @posix_kill($pid, 0);
    }
    if (is_dir("/proc/{$pid}")) {
        return true;
    }
    return (time() - @filemtime($lockFile)) < 600;
}

function run_git_cmd(string $dir, string $args): array {
    $out = [];
    $ret = 0;
    $safe = '-c safe.directory=' . escapeshellarg($dir);
    exec("cd " . escapeshellarg($dir) . " && GIT_TERMINAL_PROMPT=0 git " . $safe . " " . $args . " 2>&1", $out, $ret);
    return ['ok' => ($ret === 0), 'code' => $ret, 'output' => trim(implode("\n", $out))];
}

function get_env_flag(string $key, string $default = ''): string {
    $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($val === false || $val === null || $val === '') {
        return $default;
    }
    return (string)$val;
}

function check_update_safety(string $dir): array {
    $flag = get_env_flag('SAGE_ALLOW_SELF_UPDATE', '0');
    $configuredBranch = trim(get_env_flag('SAGE_UPDATE_BRANCH', ''));
    $procUser = function_exists('posix_geteuid') && function_exists('posix_getpwuid')
        ? ((posix_getpwuid(posix_geteuid())['name'] ?? '') ?: 'php')
        : 'php';

    if (trim((string)@shell_exec('command -v git 2>/dev/null')) === '') {
        return [
            'allowed' => false,
            'reason'  => "🔒 Git binary not installed or not in PATH (running as {$procUser}).",
            'branch'  => $configuredBranch !== '' ? $configuredBranch : 'main',
        ];
    }

    if (!is_dir($dir . '/.git')) {
        return [
            'allowed' => false,
            'reason'  => "🔒 Missing .git directory in {$dir}. Ensure the Docker image retains .git (not excluded in .dockerignore).",
            'branch'  => $configuredBranch !== '' ? $configuredBranch : 'main',
        ];
    }

    $branchRes = run_git_cmd($dir, 'rev-parse --abbrev-ref HEAD');
    $branch = $branchRes['ok'] ? $branchRes['output'] : '';

    if ($flag !== '1' && strtolower($flag) !== 'true') {
        return [
            'allowed' => false,
            'reason'  => '🔒 Dev Protection: SAGE_ALLOW_SELF_UPDATE is disabled in .env.local',
            'branch'  => $configuredBranch !== '' ? $configuredBranch : ($branch ?: 'main'),
        ];
    }

    if (!$branchRes['ok']) {
        return [
            'allowed' => false,
            'reason'  => "🔒 Git Error (running as {$procUser}): " . ($branchRes['output'] ?: 'git rev-parse failed'),
            'branch'  => $configuredBranch !== '' ? $configuredBranch : 'main',
        ];
    }

    if (!is_writable($dir) || !is_writable($dir . '/.git')) {
        return [
            'allowed' => false,
            'reason'  => "🔒 Permission Error: {$dir} or .git/ is not writable by PHP user '{$procUser}'. Run chown -R {$procUser} {$dir} in container template.",
            'branch'  => $configuredBranch !== '' ? $configuredBranch : ($branch ?: 'main'),
        ];
    }

    $remoteUrlRes = run_git_cmd($dir, 'remote get-url origin');
    if ($remoteUrlRes['ok'] && (strpos($remoteUrlRes['output'], 'git@') === 0 || strpos($remoteUrlRes['output'], 'ssh://') === 0)) {
        return [
            'allowed' => false,
            'reason'  => "🔒 Git origin uses SSH ({$remoteUrlRes['output']}). Switch origin to HTTPS for unattended sandbox updates.",
            'branch'  => $configuredBranch !== '' ? $configuredBranch : ($branch ?: 'main'),
        ];
    }

    $statusRes = run_git_cmd($dir, 'status --porcelain --untracked-files=no');
    if (!$statusRes['ok']) {
        return [
            'allowed' => false,
            'reason'  => "🔒 Git Error (running as {$procUser}): " . ($statusRes['output'] ?: 'git status failed'),
            'branch'  => $configuredBranch !== '' ? $configuredBranch : ($branch ?: 'main'),
        ];
    }

    if ($statusRes['output'] !== '') {
        $dirtyLines = array_values(array_filter(
            explode("\n", $statusRes['output']),
            function($line) {
                $t = trim($line);
                if ($t === '') return false;
                if (preg_match('/(?:^|\s)\.env(?:\.local)?$/', $t)) return false;
                if (preg_match('/^D\s+.*(?:__pycache__\/|\.(?:pyc|pyo|swp)$)/', $t)) return false;
                return true;
            }
        ));
        if (!empty($dirtyLines)) {
            $preview = implode(', ', array_map('trim', array_slice($dirtyLines, 0, 5)));
            return [
                'allowed' => false,
                'reason'  => "🔒 Dev Protection: Local uncommitted changes ({$preview}).",
                'branch'  => $configuredBranch !== '' ? $configuredBranch : ($branch ?: 'main'),
            ];
        }
    }

    if ($configuredBranch !== '') {
        if ($branch !== $configuredBranch) {
            return [
                'allowed' => false,
                'reason'  => "🔒 Dev Protection: Active branch is '{$branch}', expected SAGE_UPDATE_BRANCH='{$configuredBranch}'.",
                'branch'  => $configuredBranch,
            ];
        }
        return ['allowed' => true, 'reason' => '', 'branch' => $configuredBranch];
    }

    if ($branch !== 'main' && $branch !== 'master') {
        return [
            'allowed' => false,
            'reason'  => "🔒 Dev Protection: Active branch is '{$branch}', refusing to reset.",
            'branch'  => 'main',
        ];
    }
    return ['allowed' => true, 'reason' => '', 'branch' => $branch];
}

// ── 1. CHECK FOR UPDATES ─────────────────────────────────────────────────
if ($action === 'check') {
    $safety = check_update_safety($projectDir);
    $branch = $safety['branch'] ?: 'main';

    $hasGit = is_dir($projectDir . '/.git');
    $localHashRes = $hasGit ? run_git_cmd($projectDir, 'rev-parse HEAD') : ['ok' => false, 'output' => ''];
    $localHash = $localHashRes['ok'] && $localHashRes['output'] !== '' ? $localHashRes['output'] : 'unknown';
    $localDate = $hasGit ? run_git_cmd($projectDir, 'log -1 --format=%cd --date=relative')['output'] : '';
    $localSubject = $hasGit ? run_git_cmd($projectDir, 'log -1 --format=%s')['output'] : '';

    $remoteError = null;
    $remoteHash = $localHash;
    if ($hasGit) {
        $lsRes = run_git_cmd($projectDir, 'ls-remote origin -h ' . escapeshellarg("refs/heads/{$branch}"));
        if (!$lsRes['ok'] && strpos($lsRes['output'], 'terminal prompts disabled') !== false) {
            $ehRes = run_git_cmd($projectDir, 'config --local --get-all http.https://github.com/.extraheader');
            if ($ehRes['ok'] && $ehRes['output'] !== '') {
                run_git_cmd($projectDir, 'config --local --unset-all http.https://github.com/.extraheader');
                $lsRes = run_git_cmd($projectDir, 'ls-remote origin -h ' . escapeshellarg("refs/heads/{$branch}"));
            }
        }
        if (!$lsRes['ok']) {
            $remoteError = $lsRes['output'];
        } elseif ($lsRes['output'] !== '') {
            $firstLine = explode("\n", $lsRes['output'])[0];
            $parts = preg_split('/\s+/', trim($firstLine));
            if (!empty($parts[0])) {
                $remoteHash = $parts[0];
            }
        }
    } else {
        $remoteError = 'No .git repository present in ' . $projectDir;
    }

    $hasUpdate = ($remoteError === null && $localHash !== 'unknown' && $remoteHash !== '' && $localHash !== $remoteHash);

    $changelog = [];
    if ($hasUpdate && $safety['allowed']) {
        run_git_cmd($projectDir, 'fetch origin ' . escapeshellarg($branch));
        $logRes = run_git_cmd($projectDir, "log --pretty=format:'%h|%an|%cr|%s' " . escapeshellarg("HEAD..origin/{$branch}"));
        if ($logRes['ok'] && $logRes['output'] !== '') {
            foreach (explode("\n", trim($logRes['output'])) as $line) {
                if (!$line) continue;
                $parts = explode('|', $line, 4);
                $changelog[] = [
                    'hash'    => $parts[0] ?? '',
                    'author'  => $parts[1] ?? '',
                    'date'    => $parts[2] ?? '',
                    'message' => $parts[3] ?? ''
                ];
            }
        }
    }

    $startingActive = file_exists($startingFile) && (time() - (int)@filemtime($startingFile)) < 15;

    echo json_encode([
        'success'       => true,
        'branch'        => $branch,
        'local_hash'    => substr($localHash, 0, 7),
        'local_date'    => $localDate,
        'local_subject' => $localSubject,
        'remote_hash'   => substr($remoteHash, 0, 7),
        'remote_error'  => $remoteError,
        'has_update'    => $hasUpdate,
        'changelog'     => $changelog,
        'is_updating'   => is_update_lock_active($lockFile) || $startingActive,
        'can_update'    => $safety['allowed'],
        'lock_reason'   => $safety['reason']
    ]);
    exit;
}

// ── 2. START UPDATE ──────────────────────────────────────────────────────
if ($action === 'start_update') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed; use POST']);
        exit;
    }

    $safety = check_update_safety($projectDir);
    if (!$safety['allowed']) {
        http_response_code(403);
        echo json_encode(['error' => $safety['reason']]);
        exit;
    }

    if (is_update_lock_active($lockFile)) {
        echo json_encode(['error' => 'An update is already running.']);
        exit;
    }

    if (!is_dir(dirname($logFile))) {
        mkdir(dirname($logFile), 0775, true);
    }

    @unlink($statusFile);
    @file_put_contents($startingFile, (string)time());
    @file_put_contents($logFile, "[" . date('H:i:s') . "] Update requested from UI...\n");

    $phpCli = resolve_php_cli_binary();
    $runnerScript = $projectDir . '/bash/sage_update_runner.php';
    $cmd = escapeshellarg($phpCli) . " " . escapeshellarg($runnerScript) . " > /dev/null 2>&1 &";
    exec($cmd);

    echo json_encode(['success' => true, 'status' => 'started']);
    exit;
}

// ── 3. POLL LOG ──────────────────────────────────────────────────────────
if ($action === 'poll_log') {
    $startingActive = file_exists($startingFile) && (time() - (int)@filemtime($startingFile)) < 15;
    $isRunning = is_update_lock_active($lockFile) || $startingActive;
    $opcacheFlushed = false;

    if (!$isRunning && file_exists($opcacheFlagFile)) {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
            $opcacheFlushed = true;
        }
        @unlink($opcacheFlagFile);
    }

    $log = file_exists($logFile) ? file_get_contents($logFile) : '';
    $status = file_exists($statusFile) ? (json_decode((string)file_get_contents($statusFile), true) ?: null) : null;

    echo json_encode([
        'success'         => true,
        'log'             => $log,
        'is_running'      => $isRunning,
        'status'          => $status,
        'opcache_flushed' => $opcacheFlushed,
    ]);
    exit;
}

echo json_encode(['error' => 'Unknown action']);