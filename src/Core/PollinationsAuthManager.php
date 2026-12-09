<?php

namespace App\Core;

use PDO;

/**
 * PollinationsAuthManager
 *
 * Handles verification of Pollinations `sk_` tokens, OAuth2 PKCE (client_id-less
 * so dynamic sandbox / Codespaces redirect URIs work out-of-the-box),
 * automatic first-admin provisioning on E2B VMs, and re-login binding via `sub`.
 */
class PollinationsAuthManager
{
    public const TOKEN_REL_PATH = '/token/.pollinationsaitoken';
    public const DEFAULT_MODELS = 'text,image,video,audio,3d,embedding,realtime,decision';

    public static function getTokenFilePath(): string
    {
        $root = defined('PROJECT_ROOT') ? PROJECT_ROOT : dirname(__DIR__, 2);
        return $root . self::TOKEN_REL_PATH;
    }

    public static function readSavedToken(): string
    {
        $path = self::getTokenFilePath();
        if (!is_file($path) || !is_readable($path)) {
            return '';
        }
        return trim((string)@file_get_contents($path));
    }

    public static function saveToken(string $token): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }
        $path = self::getTokenFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (@file_put_contents($path, $token) === false) {
            return false;
        }
        @chmod($path, 0600);
        return true;
    }

    private static function saveTokenIfCapable(string $token, array $keyData = []): bool
    {
        $existing = self::readSavedToken();
        if ($existing === '') {
            return self::saveToken($token);
        }

        // If the new key carries model permissions (or has no restriction list), refresh saved token
        $hasModelAccess = !isset($keyData['permissions']) || !is_array($keyData['permissions'])
            || !isset($keyData['permissions']['models']) || !empty($keyData['permissions']['models']);

        if ($hasModelAccess) {
            return self::saveToken($token);
        }

        // Otherwise only overwrite if the existing saved token is no longer valid
        $existingCheck = self::httpGetJson('https://gen.pollinations.ai/account/key', $existing);
        if (!$existingCheck['ok'] || (isset($existingCheck['data']['valid']) && $existingCheck['data']['valid'] === false)) {
            return self::saveToken($token);
        }

        return true;
    }

    public static function ensureUserColumns(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            $cols = [];
            $st = $pdo->query("SHOW COLUMNS FROM `user`");
            if ($st) {
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $cols[(string)$r['Field']] = true;
                }
            }
            if (!isset($cols['email'])) {
                $pdo->exec("ALTER TABLE `user` ADD COLUMN `email` VARCHAR(255) NULL DEFAULT NULL");
            }
            if (!isset($cols['updated_at'])) {
                $pdo->exec("ALTER TABLE `user` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
            }
            if (!isset($cols['pollinations_sub'])) {
                $pdo->exec("ALTER TABLE `user` ADD COLUMN `pollinations_sub` VARCHAR(128) NULL DEFAULT NULL");
                try {
                    $pdo->exec("ALTER TABLE `user` ADD UNIQUE KEY `uq_user_polli_sub` (`pollinations_sub`)");
                } catch (\Throwable $e) {}
            }
            if (!isset($cols['pollinations_username'])) {
                $pdo->exec("ALTER TABLE `user` ADD COLUMN `pollinations_username` VARCHAR(128) NULL DEFAULT NULL");
            }
            if (!isset($cols['pollinations_avatar'])) {
                $pdo->exec("ALTER TABLE `user` ADD COLUMN `pollinations_avatar` TEXT NULL DEFAULT NULL");
            }
        } catch (\Throwable $e) {
            // Non-fatal if user lacks ALTER privilege
        }
    }

    public static function getBaseUrl(): string
    {
        $host = trim((string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost:8080'));
        if (strpos($host, ',') !== false) {
            $host = trim(explode(',', $host)[0]);
        }

        // TLS-terminated cloud hosts must always use https even if an internal proxy hop sets X-Forwarded-Proto: http
        if (preg_match('/\.(pollinations\.app|github\.dev|app\.github\.dev)(:\d+)?$/i', $host)) {
            return 'https://' . $host;
        }

        $proto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if (strpos($proto, ',') !== false) {
            $proto = trim(explode(',', $proto)[0]);
        }
        if ($proto !== 'https' && $proto !== 'http') {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
            $proto = $isHttps ? 'https' : 'http';
        }

        return $proto . '://' . $host;
    }

    private static function extractSandboxIdentity(string $host): ?array
    {
        $host = strtolower(trim($host));
        if (preg_match('/^(\d+)-([a-z0-9-]+)\.(pollinations\.app|e2b\.app)$/i', $host, $m)) {
            return ['port' => $m[1], 'id' => $m[2]];
        }
        if (preg_match('/^([a-z0-9-]+)--(\d+)\.[a-z0-9.-]+\.adcproxy\.io$/i', $host, $m)) {
            return ['port' => $m[2], 'id' => $m[1]];
        }
        return null;
    }

    public static function resolveSafeOrigin(?string $candidate, bool $fallbackToBaseUrl = true): string
    {
        $serverBase = self::getBaseUrl();
        $candidate = trim((string)$candidate);
        if ($candidate === '') {
            return $fallbackToBaseUrl ? $serverBase : '';
        }

        $parts = @parse_url($candidate);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return $fallbackToBaseUrl ? $serverBase : '';
        }

        $scheme = strtolower((string)$parts['scheme']);
        if ($scheme !== 'https' && $scheme !== 'http') {
            return $fallbackToBaseUrl ? $serverBase : '';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return $fallbackToBaseUrl ? $serverBase : '';
        }

        $candHost = strtolower((string)$parts['host']);
        $candPort = isset($parts['port']) ? (int)$parts['port'] : null;
        $candOrigin = $scheme . '://' . $candHost . ($candPort ? ':' . $candPort : '');

        $srvParts = @parse_url($serverBase);
        $srvHost = strtolower((string)($srvParts['host'] ?? ''));
        $srvPort = isset($srvParts['port']) ? (int)$srvParts['port'] : null;

        // 1. Exact host + port match
        if ($candHost === $srvHost && $candPort === $srvPort) {
            return $candOrigin;
        }

        // 2. Reverse-proxied sandbox host pair (e.g. *.pollinations.app <-> *.e2b.app or *.adcproxy.io)
        $srvSb = self::extractSandboxIdentity($srvHost);
        $candSb = self::extractSandboxIdentity($candHost);
        if ($srvSb !== null && $candSb !== null
            && $scheme === 'https'
            && $candPort === null
            && $srvSb['port'] === $candSb['port']
            && $srvSb['id'] === $candSb['id']
        ) {
            return $candOrigin;
        }

        return $fallbackToBaseUrl ? $serverBase : '';
    }

    public static function buildAuthorizeUrl(
        string $redirectUri,
        string $state,
        string $codeChallenge,
        string $scope = 'profile usage',
        string $models = self::DEFAULT_MODELS,
        int $budget = 10,
        int $expiry = 7
    ): string {
        $params = [
            'response_type'         => 'code',
            'redirect_uri'          => $redirectUri,
            'scope'                 => $scope,
            'models'                => $models,
            'budget'                => (string)$budget,
            'expiry'                => (string)$expiry,
            'state'                 => $state,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];
        return 'https://enter.pollinations.ai/authorize?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public static function exchangeCodeForToken(string $code, string $redirectUri, string $codeVerifier): array
    {
        $ch = curl_init('https://enter.pollinations.ai/api/oauth/token');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'redirect_uri'  => $redirectUri,
                'code_verifier' => $codeVerifier,
            ]),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);

        $raw = curl_exec($ch);
        $codeHttp = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'error' => 'Network error contacting Pollinations token endpoint: ' . $err];
        }

        $json = json_decode($raw, true);
        if (!is_array($json) || $codeHttp < 200 || $codeHttp >= 300 || empty($json['access_token'])) {
            $msg = $json['error_description'] ?? $json['error']['message'] ?? $json['error'] ?? ("HTTP {$codeHttp}");
            return ['ok' => false, 'error' => 'Token exchange failed: ' . (is_string($msg) ? $msg : json_encode($msg))];
        }

        return [
            'ok'           => true,
            'access_token' => (string)$json['access_token'],
            'scope'        => (string)($json['scope'] ?? ''),
            'expires_in'   => (int)($json['expires_in'] ?? 0),
        ];
    }

    private static function httpGetJson(string $url, string $token): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'http_code' => 0, 'data' => null, 'error' => $err];
        }
        $data = json_decode($raw, true);
        return [
            'ok'        => ($httpCode >= 200 && $httpCode < 300 && is_array($data)),
            'http_code' => $httpCode,
            'data'      => is_array($data) ? $data : null,
            'error'     => ($httpCode >= 200 && $httpCode < 300) ? '' : ($data['error']['message'] ?? $data['error'] ?? "HTTP {$httpCode}"),
        ];
    }

    public static function verifyTokenAndIdentity(string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            return ['ok' => false, 'error' => 'Empty Pollinations token.'];
        }

        $keyRes = self::httpGetJson('https://gen.pollinations.ai/account/key', $token);
        if (!$keyRes['ok']) {
            return ['ok' => false, 'error' => 'Invalid or expired Pollinations key (' . ($keyRes['error'] ?: 'verification failed') . ').'];
        }
        $keyData = $keyRes['data'] ?? [];
        if (isset($keyData['valid']) && $keyData['valid'] === false) {
            return ['ok' => false, 'error' => 'Pollinations key is no longer valid.'];
        }

        // Fetch OIDC userinfo (works for both GitHub and Google Pollinations accounts)
        $uiRes = self::httpGetJson('https://enter.pollinations.ai/api/oauth/userinfo', $token);
        $ui = $uiRes['ok'] ? ($uiRes['data'] ?? []) : [];

        if (empty($ui['sub'])) {
            $devUiRes = self::httpGetJson('https://enter.pollinations.ai/api/device/userinfo', $token);
            if ($devUiRes['ok'] && !empty($devUiRes['data'])) {
                $ui = array_merge($ui, $devUiRes['data']);
            }
        }

        // Fetch account profile as supplement/fallback
        $profRes = self::httpGetJson('https://gen.pollinations.ai/account/profile', $token);
        $prof = $profRes['ok'] ? ($profRes['data'] ?? []) : [];

        $sub = trim((string)($ui['sub'] ?? ''));
        $ghUser = trim((string)($prof['githubUsername'] ?? ''));
        $altSub = $ghUser !== '' ? ('gh:' . $ghUser) : '';
        $prefUser = trim((string)($ui['preferred_username'] ?? $ghUser));
        $name = trim((string)($ui['name'] ?? $prof['name'] ?? $prefUser));
        $email = trim((string)($ui['email'] ?? $prof['email'] ?? ''));
        $picture = trim((string)($ui['picture'] ?? $prof['image'] ?? ''));

        if ($sub === '' && $altSub !== '') {
            $sub = $altSub;
        }
        if ($sub === '') {
            return ['ok' => false, 'error' => 'Could not resolve Pollinations account identity for this key.'];
        }

        return [
            'ok'       => true,
            'sub'      => $sub,
            'alt_sub'  => $altSub,
            'username' => $prefUser,
            'name'     => $name,
            'email'    => $email,
            'picture'  => $picture,
            'key_data' => $keyData,
        ];
    }

    private static function bindAndFetchUser(PDO $pdo, int $userId, array $id, string $token): ?array
    {
        $upd = $pdo->prepare("
            UPDATE `user` SET
                `pollinations_sub`      = :psub,
                `pollinations_username` = :puser,
                `pollinations_avatar`   = :pavatar,
                `name`  = CASE WHEN (`name` IS NULL OR `name` = '') THEN :name ELSE `name` END,
                `email` = CASE WHEN (`email` IS NULL OR `email` = '') THEN :email ELSE `email` END,
                `updated_at` = NOW()
            WHERE `id` = :id
        ");
        $upd->execute([
            ':psub'    => $id['sub'],
            ':puser'   => $id['username'] ?: null,
            ':pavatar' => $id['picture'] ?: null,
            ':name'    => $id['name'] ?: null,
            ':email'   => $id['email'] ?: null,
            ':id'      => $userId,
        ]);

        self::saveTokenIfCapable($token, $id['key_data'] ?? []);

        $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `id` = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        return $user ?: null;
    }

    public static function authenticateOrProvision(PDO $pdo, string $token, ?int $currentSessionUserId = null): array
    {
        $id = self::verifyTokenAndIdentity($token);
        if (!$id['ok']) {
            return $id;
        }

        self::ensureUserColumns($pdo);

        $sub = $id['sub'];
        $altSub = (string)($id['alt_sub'] ?? '');
        $polliUser = $id['username'];
        $name = $id['name'];
        $email = $id['email'];
        $picture = $id['picture'];

        // 1. Existing user bound to this Pollinations sub (also match legacy gh:<user> fallback if present)
        $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `pollinations_sub` = ? LIMIT 1");
        $stmt->execute([$sub]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user && $altSub !== '' && $altSub !== $sub) {
            $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `pollinations_sub` = ? LIMIT 1");
            $stmt->execute([$altSub]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($user) {
            $updatedUser = self::bindAndFetchUser($pdo, (int)$user['id'], $id, $token);
            return ['ok' => true, 'user' => $updatedUser ?: $user, 'is_new' => false];
        }

        // 2. If user is already signed in (e.g., linking/re-authing from view_profile.php), bind to their active user
        if ($currentSessionUserId !== null && $currentSessionUserId > 0) {
            $stCur = $pdo->prepare("SELECT * FROM `user` WHERE `id` = ? LIMIT 1");
            $stCur->execute([$currentSessionUserId]);
            $curUser = $stCur->fetch(PDO::FETCH_ASSOC);
            if ($curUser && (empty($curUser['pollinations_sub']) || $curUser['pollinations_sub'] === $sub)) {
                $updatedUser = self::bindAndFetchUser($pdo, (int)$curUser['id'], $id, $token);
                if ($updatedUser) {
                    return ['ok' => true, 'user' => $updatedUser, 'is_new' => false];
                }
            }
        }

        // 3. Check if any admin already exists
        $adminExists = SetupManager::adminExists($pdo);

        if (!$adminExists) {
            // Fresh VM / Setup: create first admin automatically from Pollinations Connect
            $base = 'sage_admin';
            if ($polliUser !== '') {
                $base = preg_replace('/[^a-z0-9._-]/', '_', strtolower($polliUser));
            } elseif ($email !== '' && strpos($email, '@') !== false) {
                $base = preg_replace('/[^a-z0-9._-]/', '_', strtolower(strtok($email, '@')));
            }
            $base = trim((string)$base, '._-') ?: 'sage_admin';
            $base = substr($base, 0, 40);

            $candidate = $base;
            $i = 0;
            while (SetupManager::usernameExists($pdo, $candidate)) {
                $i++;
                $candidate = $base . ($i === 1 ? '1' : $i);
                if ($i > 9999) {
                    $candidate = $base . '_' . bin2hex(random_bytes(3));
                    break;
                }
            }

            $passwordHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);

            $ins = $pdo->prepare("
                INSERT INTO `user`
                (`username`, `password`, `name`, `email`, `role`, `pollinations_sub`, `pollinations_username`, `pollinations_avatar`, `created_at`)
                VALUES
                (:username, :password, :name, :email, 'admin', :psub, :puser, :pavatar, NOW())
            ");
            $ins->execute([
                ':username' => $candidate,
                ':password' => $passwordHash,
                ':name'     => $name !== '' ? $name : $candidate,
                ':email'    => $email !== '' ? $email : null,
                ':psub'     => $sub,
                ':puser'    => $polliUser ?: null,
                ':pavatar'  => $picture ?: null,
            ]);

            $newId = (int)$pdo->lastInsertId();
            self::saveToken($token);

            $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$newId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$user) {
                return ['ok' => false, 'error' => 'Failed to create admin account.'];
            }
            return ['ok' => true, 'user' => $user, 'is_new' => true];
        }

        // 4. Unbound admin rescue: if VM has an admin without pollinations_sub and a saved Pollinations key exists,
        // verify whether the new key belongs to the exact same Pollinations account (`sub`) or matches profile email/username.
        $savedToken = self::readSavedToken();
        if ($savedToken !== '') {
            $stUnbound = $pdo->query("SELECT * FROM `user` WHERE `role` = 'admin' AND (`pollinations_sub` IS NULL OR `pollinations_sub` = '') ORDER BY `id` ASC LIMIT 1");
            $unboundAdmin = $stUnbound ? $stUnbound->fetch(PDO::FETCH_ASSOC) : false;

            if ($unboundAdmin) {
                $canBind = hash_equals($savedToken, $token);
                if (!$canBind) {
                    $savedId = self::verifyTokenAndIdentity($savedToken);
                    if (!empty($savedId['ok']) && ($savedId['sub'] === $sub || ($altSub !== '' && $savedId['sub'] === $altSub))) {
                        $canBind = true;
                    }
                }
                if (!$canBind && $email !== '' && (strcasecmp((string)($unboundAdmin['email'] ?? ''), $email) === 0 || strcasecmp((string)($unboundAdmin['google_email'] ?? ''), $email) === 0)) {
                    $canBind = true;
                }
                if (!$canBind && $polliUser !== '' && strcasecmp((string)$unboundAdmin['username'], $polliUser) === 0) {
                    $canBind = true;
                }

                if ($canBind) {
                    $updatedUser = self::bindAndFetchUser($pdo, (int)$unboundAdmin['id'], $id, $token);
                    if ($updatedUser) {
                        return ['ok' => true, 'user' => $updatedUser, 'is_new' => false];
                    }
                }
            }
        }

        return [
            'ok'    => false,
            'error' => 'This SAGE instance is already claimed. Sign in with the linked Pollinations account or your local username and password.',
        ];
    }

    public static function establishSession(array $user, string $loginType = 'pollinations'): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = (string)$user['username'];
        $_SESSION['role'] = (string)($user['role'] ?? 'user');
        $_SESSION['login_type'] = $loginType;

        $lifetime = 60 * 60 * 24 * 30;
        @setcookie(session_name(), session_id(), [
            'expires'  => time() + $lifetime,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}