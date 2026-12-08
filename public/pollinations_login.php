<?php
// public/pollinations_login.php
// Starts Pollinations OAuth2 Authorization Code + PKCE flow (no client_id needed,
// so dynamic sandbox / Codespaces redirect URLs work seamlessly).
require_once __DIR__ . '/bootstrap.php';

use App\Core\PollinationsAuthManager;

AccessManager::storePendingRedirectFromGet('/index.php');

$codeVerifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
$state = bin2hex(random_bytes(16));
$redirectUri = PollinationsAuthManager::getBaseUrl() . '/pollinations_callback.php';

$_SESSION['polli_oauth_state'] = $state;
$_SESSION['polli_pkce_verifier'] = $codeVerifier;
$_SESSION['polli_redirect_uri'] = $redirectUri;

$authUrl = PollinationsAuthManager::buildAuthorizeUrl($redirectUri, $state, $codeChallenge, 'profile usage');
header('Location: ' . $authUrl);
exit;