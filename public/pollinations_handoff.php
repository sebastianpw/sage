<?php
// public/pollinations_handoff.php
// Secure POST (or #fragment JS-assisted) landing endpoint from dist/index.html.
// Verifies the Pollinations `sk_` key, saves token/.pollinationsaitoken,
// auto-provisions the first admin on a fresh E2B VM (or logs in the bound user),
// and redirects cleanly via 303 with zero token in the URL.

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

use App\Core\PollinationsAuthManager;

$token = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim((string)($_POST['polli_token'] ?? ''));
    if ($token === '') {
        $rawJson = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($rawJson) && !empty($rawJson['polli_token'])) {
            $token = trim((string)$rawJson['polli_token']);
        }
    }
}

$redirect = $_POST['redirect'] ?? $_GET['redirect'] ?? '/index.php';
if (!is_string($redirect) || !preg_match('#^/[a-zA-Z0-9/_\-\.\?=&%]*$#', $redirect)) {
    $redirect = '/index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $token === '') {
    // Support #polli_token=... URL fragments gracefully if ever used, stripping from history immediately
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connecting to SAGE...</title>
<link rel="stylesheet" href="/css/base.css">
</head>
<body>
<div class="container" style="max-width:420px;margin:60px auto;padding:0 12px;">
  <div class="card" style="padding:22px;text-align:center;">
    <h3>Connecting to SAGE…</h3>
    <p class="text-muted" id="msg">Completing Pollinations verification…</p>
  </div>
</div>
<script>
(function() {
  var hash = new URLSearchParams((window.location.hash || '').replace(/^#/, ''));
  var tok = hash.get('polli_token');
  if (window.history && window.history.replaceState) {
    window.history.replaceState(null, '', window.location.pathname + window.location.search);
  }
  if (!tok) {
    window.location.replace('/login.php');
    return;
  }
  var form = document.createElement('form');
  form.method = 'POST';
  form.action = '/pollinations_handoff.php';
  var inp = document.createElement('input');
  inp.type = 'hidden';
  inp.name = 'polli_token';
  inp.value = tok;
  form.appendChild(inp);
  document.body.appendChild(form);
  form.submit();
})();
</script>
</body>
</html>
<?php
    exit;
}

if ($token === '') {
    header('Location: /login.php');
    exit;
}

$res = PollinationsAuthManager::authenticateOrProvision($pdo, $token);

if (!empty($res['ok']) && !empty($res['user'])) {
    PollinationsAuthManager::establishSession($res['user'], 'pollinations');
    header('Location: ' . $redirect, true, 303);
    exit;
}

$errMsg = $res['error'] ?? 'Pollinations authentication failed.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SAGE Pollinations Sign-In</title>
<link rel="stylesheet" href="/css/base.css">
<script>
(function() {
  try {
    var t = localStorage.getItem('spw_theme');
    if (t) document.documentElement.setAttribute('data-theme', t);
  } catch (e) {}
})();
</script>
</head>
<body>
<div class="container" style="max-width:460px; margin:60px auto; padding:0 14px;">
  <div class="card" style="padding:24px;">
    <h2 style="margin-top:0;">Unable to Sign In</h2>
    <div class="notification notification-danger" style="margin:14px 0;">
      <?= htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:16px;">
      <a href="/login.php" class="btn btn-primary">Go to Login</a>
      <a href="/pollinations_login.php" class="btn btn-secondary">Try Pollinations Sign-In</a>
    </div>
  </div>
</div>
</body>
</html>