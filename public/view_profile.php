<?php
require "error_reporting.php";
require "eruda_var.php";
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';

use App\Core\PollinationsAuthManager;

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
PollinationsAuthManager::ensureUserColumns($pdo);

$userId = (int)($_SESSION['user_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM user WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("User not found.");
}

$errors = [];
$successMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    $newUsername = trim((string)($_POST['username'] ?? $user['username']));
    $newName = trim((string)($_POST['name'] ?? ''));
    $newEmail = trim((string)($_POST['email'] ?? ''));
    $newPass = (string)($_POST['password'] ?? '');
    $newPass2 = (string)($_POST['password2'] ?? '');

    if ($newUsername === '') {
        $errors[] = 'Username cannot be empty.';
    } elseif ($newUsername !== $user['username']) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM user WHERE username = ? AND id <> ?");
        $chk->execute([$newUsername, $userId]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'Username is already taken.';
        }
    }

    if ($newPass !== '' || $newPass2 !== '') {
        if (strlen($newPass) < 6) {
            $errors[] = 'New password must be at least 6 characters.';
        } elseif ($newPass !== $newPass2) {
            $errors[] = 'Passwords do not match.';
        }
    }

    if (empty($errors)) {
        if ($newPass !== '') {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE user SET username = ?, name = ?, email = ?, password = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$newUsername, $newName !== '' ? $newName : null, $newEmail !== '' ? $newEmail : null, $hash, $userId]);
            $successMsg = 'Profile and local login password updated.';
        } else {
            $upd = $pdo->prepare("UPDATE user SET username = ?, name = ?, email = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$newUsername, $newName !== '' ? $newName : null, $newEmail !== '' ? $newEmail : null, $userId]);
            $successMsg = 'Profile updated.';
        }
        $_SESSION['username'] = $newUsername;

        $stmt = $pdo->prepare("SELECT * FROM user WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

$savedToken = PollinationsAuthManager::readSavedToken();
$tokenMasked = $savedToken !== '' ? (substr($savedToken, 0, 6) . '••••' . substr($savedToken, -4)) : '';
$avatarUrl = !empty($user['pollinations_avatar']) ? (string)$user['pollinations_avatar'] : '';

$pageTitle = "Profile";
ob_start();
?>
<link rel="stylesheet" href="/css/base.css">
<script>
(function() {
  try {
    var t = localStorage.getItem('spw_theme');
    if (t) document.documentElement.setAttribute('data-theme', t);
  } catch(e) {}
})();
</script>

<div class="container" style="max-width: 560px; margin: 28px auto; padding: 0 12px;">
  <div class="card" style="padding: 20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:16px;">
      <h2 style="margin:0;">Account Profile</h2>
      <div style="display:flex; gap:8px;">
        <a href="/index.php" class="btn btn-secondary">Home</a>
        <a href="/logout.php" class="btn btn-secondary">Logout</a>
      </div>
    </div>

    <?php if (!empty($user['google_picture_blob'])): ?>
      <div style="text-align:center; margin-bottom: 14px;">
        <img src="data:image/jpeg;base64,<?= base64_encode($user['google_picture_blob']) ?>"
             alt="Profile Picture" style="border-radius: 50%; width: 84px; height: 84px; object-fit: cover;">
      </div>
    <?php elseif ($avatarUrl !== ''): ?>
      <div style="text-align:center; margin-bottom: 14px;">
        <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>"
             alt="Profile Picture" style="border-radius: 50%; width: 84px; height: 84px; object-fit: cover;">
      </div>
    <?php endif; ?>

    <div style="padding:10px 12px; border:1px solid var(--border, #2a3a52); border-radius:8px; margin-bottom:16px; font-size:0.9rem;">
      <div><strong>Role:</strong> <?= htmlspecialchars((string)($user['role'] ?? 'user'), ENT_QUOTES, 'UTF-8') ?></div>
      <div>
        <strong>Pollinations Account:</strong>
        <?php if (!empty($user['pollinations_sub'])): ?>
          Linked<?= !empty($user['pollinations_username']) ? ' (@' . htmlspecialchars((string)$user['pollinations_username'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
          — <a href="/pollinations_login.php?redirect=%2Fview_profile.php">Refresh Key</a>
        <?php else: ?>
          Not linked — <a href="/pollinations_login.php?redirect=%2Fview_profile.php">Link / Re-auth with Pollinations</a>
        <?php endif; ?>
      </div>
      <div>
        <strong>Server API Key:</strong>
        <?= $tokenMasked !== '' ? 'Active (<code>' . htmlspecialchars($tokenMasked, ENT_QUOTES, 'UTF-8') . '</code>)' : 'Not configured' ?>
      </div>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="notification notification-danger" style="margin-bottom:14px;">
        <ul style="margin:0; padding-left:18px;">
          <?php foreach ($errors as $e): ?>
            <li><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if ($successMsg !== ''): ?>
      <div class="notification notification-success" style="margin-bottom:14px;">
        <?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <form method="post" action="">
      <input type="hidden" name="action" value="update_profile">

      <div class="form-group">
        <label class="form-label" for="username">Local Username (for password login)</label>
        <input id="username" name="username" type="text" required class="form-control"
               value="<?= htmlspecialchars((string)$user['username'], ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="form-group">
        <label class="form-label" for="name">Display Name</label>
        <input id="name" name="name" type="text" class="form-control"
               value="<?= htmlspecialchars((string)($user['name'] ?? $user['google_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="form-group">
        <label class="form-label" for="email">Email</label>
        <input id="email" name="email" type="email" class="form-control"
               value="<?= htmlspecialchars((string)($user['email'] ?? $user['google_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <hr style="margin:16px 0;">
      <p class="text-muted" style="font-size:0.85rem; margin-top:0;">
        Optional: Set or update a local password if you also want to sign in without Pollinations.
      </p>

      <div class="form-group">
        <label class="form-label" for="password">New Password (leave blank to keep current)</label>
        <input id="password" name="password" type="password" class="form-control" autocomplete="new-password">
      </div>

      <div class="form-group">
        <label class="form-label" for="password2">Confirm New Password</label>
        <input id="password2" name="password2" type="password" class="form-control" autocomplete="new-password">
      </div>

      <div style="margin-top:14px;">
        <button type="submit" class="btn btn-primary" style="width:100%;">Save Profile</button>
      </div>
    </form>
  </div>
</div>

<?php
require_once "forge_tool.php";
$content = ob_get_clean();
$content .= $eruda;
$spw->renderLayout($content, $pageTitle);