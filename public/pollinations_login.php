<?php
// public/pollinations_login.php
// Starts Pollinations OAuth2 Authorization Code + PKCE flow (no client_id needed,
// so dynamic sandbox / Codespaces redirect URLs work seamlessly).
require_once __DIR__ . '/bootstrap.php';

use App\Core\PollinationsAuthManager;

AccessManager::storePendingRedirectFromGet('/index.php');

$resolvedOrigin = '';
if (!empty($_GET['client_origin'])) {
    $resolvedOrigin = PollinationsAuthManager::resolveSafeOrigin((string)$_GET['client_origin']);
} elseif (!empty($_SERVER['HTTP_REFERER'])) {
    $refOrigin = PollinationsAuthManager::resolveSafeOrigin((string)$_SERVER['HTTP_REFERER'], false);
    if ($refOrigin !== '') {
        $resolvedOrigin = $refOrigin;
    }
}

if ($resolvedOrigin === '') {
    // Reverse proxies (e.g. *.pollinations.app -> *.e2b.app) may rewrite the Host header.
    // Capture window.location.origin so the OAuth callback returns to the same origin holding PHPSESSID.
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connecting to Pollinations…</title>
</head>
<body>
<script>
(function () {
    var u = new URL(window.location.href);
    u.searchParams.set('client_origin', window.location.origin);
    window.location.replace(u.toString());
})();
</script>
<noscript>
    <p>JavaScript is required to complete Pollinations sign-in.</p>
</noscript>
</body>
</html>
<?php
    exit;
}

$codeVerifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
$state = bin2hex(random_bytes(16));
$redirectUri = $resolvedOrigin . '/pollinations_callback.php';

$_SESSION['polli_oauth_state'] = $state;
$_SESSION['polli_pkce_verifier'] = $codeVerifier;
$_SESSION['polli_redirect_uri'] = $redirectUri;

// Ensure session cookie uses SameSite=Lax so it survives the cross-site OAuth return redirect
if (session_id() !== '') {
    @setcookie(session_name(), session_id(), [
        'expires'  => 0,
        'path'     => '/',
        'secure'   => (strpos($redirectUri, 'https://') === 0),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

session_write_close();

$authUrl = PollinationsAuthManager::buildAuthorizeUrl($redirectUri, $state, $codeChallenge);
header('Location: ' . $authUrl);
exit;