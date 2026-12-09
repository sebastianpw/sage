<?php
// public/pollinations_callback.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

use App\Core\PollinationsAuthManager;

if (!empty($_GET['error'])) {
    $desc = (string)($_GET['error_description'] ?? $_GET['error']);
    header('Location: /login.php?polli_err=' . rawurlencode('Pollinations sign-in cancelled: ' . $desc));
    exit;
}

$state = (string)($_GET['state'] ?? '');
$code = (string)($_GET['code'] ?? '');
$expectedState = (string)($_SESSION['polli_oauth_state'] ?? '');
$codeVerifier = (string)($_SESSION['polli_pkce_verifier'] ?? '');
$redirectUri = (string)($_SESSION['polli_redirect_uri'] ?? (PollinationsAuthManager::getBaseUrl() . '/pollinations_callback.php'));

unset($_SESSION['polli_oauth_state'], $_SESSION['polli_pkce_verifier'], $_SESSION['polli_redirect_uri']);

if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
    header('Location: /login.php?polli_err=' . rawurlencode('Invalid Pollinations OAuth state. Please try again.'));
    exit;
}

if ($code === '' || $codeVerifier === '') {
    header('Location: /login.php?polli_err=' . rawurlencode('Missing authorization code. Please try again.'));
    exit;
}

$tokRes = PollinationsAuthManager::exchangeCodeForToken($code, $redirectUri, $codeVerifier);
if (empty($tokRes['ok']) || empty($tokRes['access_token'])) {
    header('Location: /login.php?polli_err=' . rawurlencode($tokRes['error'] ?? 'Failed to exchange Pollinations code.'));
    exit;
}

$currentSessionUserId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$authRes = PollinationsAuthManager::authenticateOrProvision($pdo, $tokRes['access_token'], $currentSessionUserId);
if (empty($authRes['ok']) || empty($authRes['user'])) {
    header('Location: /login.php?polli_err=' . rawurlencode($authRes['error'] ?? 'Pollinations authentication failed.'));
    exit;
}

PollinationsAuthManager::establishSession($authRes['user'], 'pollinations');

$target = AccessManager::consumePendingRedirect('/index.php');
header('Location: ' . $target, true, 303);
exit;