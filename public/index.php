<?php
// public/index.php
// ─────────────────────────────────────────────────────────────────────────────
// SAGE NT Landing & Router
// Defaults to SAGE Studio (Guided Front Door) on fresh installs, while
// honoring user/profile landing preferences (Studio, Chatty, SAGE Dashboard,
// or Legacy Dashboard) via query param, DB setting (authoritative), or cookie.
// ─────────────────────────────────────────────────────────────────────────────

// 1. Intercept the Pollinations token passed from the landing page
if (isset($_GET['polli_token'])) {
    $tokenDir = dirname(__DIR__) . '/token';
    if (!is_dir($tokenDir)) {
        @mkdir($tokenDir, 0700, true);
    }
    $tokenFile = $tokenDir . '/.pollinationsaitoken';

    if (@file_put_contents($tokenFile, trim($_GET['polli_token'])) !== false) {
        @chmod($tokenFile, 0600);
    }
}

// 2. Boot the app (handles session and redirects to /setup.php if no admin exists)
require_once __DIR__ . '/bootstrap.php';

$allowedModes = ['studio', 'chatty', 'sage', 'legacy', 'dashboard'];

// 3. Determine landing mode (Query param > DB > Cookie > Default 'studio')
$landing = null;
$explicitParam = false;

if (isset($_GET['legacy']) && $_GET['legacy']) {
    $landing = 'legacy';
    $explicitParam = true;
} elseif (isset($_GET['sage'])) {
    $landing = 'sage';
    $explicitParam = true;
} elseif (isset($_GET['studio'])) {
    $landing = 'studio';
    $explicitParam = true;
} elseif (isset($_GET['chatty'])) {
    $landing = 'chatty';
    $explicitParam = true;
} elseif (!empty($_GET['landing'])) {
    $landing = strtolower(trim((string)$_GET['landing']));
    $explicitParam = true;
} elseif (!empty($_GET['ui'])) {
    $landing = strtolower(trim((string)$_GET['ui']));
    $explicitParam = true;
}

if ($explicitParam && in_array($landing, $allowedModes, true)) {
    if ($landing === 'dashboard') $landing = 'legacy';
    @setcookie('sage_landing_mode', $landing, time() + (86400 * 365), '/');
    $uid = $_SESSION['user_id'] ?? null;
    if ($uid && isset($pdo) && $pdo instanceof PDO) {
        try {
            $pdo->prepare("
                INSERT INTO chatty_settings (user_id, landing_mode)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE landing_mode = VALUES(landing_mode)
            ")->execute([(int)$uid, $landing]);
        } catch (\Throwable $e) {}
    }
}

// Authoritative server-side DB preference (per-user chatty_settings, then Default sage_settings)
if (!$landing && isset($pdo) && $pdo instanceof PDO) {
    $uid = $_SESSION['user_id'] ?? null;
    if ($uid) {
        try {
            $st = $pdo->prepare("SELECT landing_mode FROM chatty_settings WHERE user_id = ? LIMIT 1");
            $st->execute([(int)$uid]);
            $dbMode = strtolower(trim((string)($st->fetchColumn() ?: '')));
            if ($dbMode === 'dashboard') $dbMode = 'legacy';
            if (in_array($dbMode, $allowedModes, true)) {
                $landing = $dbMode;
            }
        } catch (\Throwable $e) {}
    }

    if (!$landing) {
        try {
            $st = $pdo->prepare("SELECT settings_json FROM sage_settings WHERE profile_name = 'Default' LIMIT 1");
            $st->execute();
            $json = $st->fetchColumn();
            if ($json) {
                $cfg = json_decode((string)$json, true);
                $profMode = strtolower(trim((string)($cfg['landing_mode'] ?? '')));
                if ($profMode === 'dashboard') $profMode = 'legacy';
                if (in_array($profMode, $allowedModes, true)) {
                    $landing = $profMode;
                }
            }
        } catch (\Throwable $e) {}
    }
}

// Fallback to cookie if DB had no explicit setting
if (!$landing && !empty($_COOKIE['sage_landing_mode'])) {
    $cookieMode = strtolower(trim((string)$_COOKIE['sage_landing_mode']));
    if ($cookieMode === 'dashboard') $cookieMode = 'legacy';
    if (in_array($cookieMode, $allowedModes, true)) {
        $landing = $cookieMode;
    }
}

if (!$landing || !in_array($landing, $allowedModes, true)) {
    $landing = 'studio';
}

// Keep cookie aligned with resolved landing mode
if (($_COOKIE['sage_landing_mode'] ?? '') !== $landing) {
    @setcookie('sage_landing_mode', $landing, time() + (86400 * 365), '/');
}

// Prevent mobile browsers from caching the 302 redirect target
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

// 4. Route to preferred interface
if ($landing === 'chatty') {
    header('Location: /chatty.php');
    exit;
}

if ($landing === 'sage') {
    header('Location: /sage.php');
    exit;
}

if ($landing === 'legacy' || $landing === 'dashboard') {
    header('Location: /dashboard.php');
    exit;
}

// Default (SAGE NT Front Door): Studio
header('Location: /studio.php');
exit;