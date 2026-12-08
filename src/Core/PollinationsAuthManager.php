<?php

namespace App\Core;

use PDO;

/**
 * PollinationsAuthManager
 *
 * Handles verification of Pollinations `sk_` tokens, OAuth2 PKCE (client_id-less
 * so dynamic sandbox / Codespaces redirect URIs work out-of-the-box),
 * automatic first-admin provisioning on E2B VMs, and re-login binding.
 */
class PollinationsAuthManager
{
    public const TOKEN_REL_PATH = '/token/.pollinationsaitoken';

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

        $proto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if (strpos($proto, ',') !== false) {
            $proto = trim(explode(',', $proto)[0]);
        }
        if ($proto !== 'https' && $proto !== 'http') {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
                || preg_match('/\.(pollinations\.app|github\.dev|app\.github\.dev)(:\d+)?$/i', $host);
            $proto = $isHttps ? 'https' : 'http';
        }

        return $proto . '://' . $host;
    }

    public static function buildAuthorizeUrl(
        string $redirectUri,
        string $state,
        string $codeChallenge,
        string $scope = 'profile usage'
    ): string {
        $params = [
            'response_type'         => 'code',
            'redirect_uri'          => $redirectUri,
            'scope'                 => $scope,
            'state'                 => $state,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];
        return 'https://enter.pollinations.ai/authorize?' . http_build_query($params);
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

        // Fetch account profile as supplement/fallback
        $profRes = self::httpGetJson('https://gen.pollinations.ai/account/profile', $token);
        $prof = $profRes['ok'] ? ($profRes['data'] ?? []) : [];

        $sub = trim((string)($ui['sub'] ?? ''));
        $ghUser = trim((string)($prof['githubUsername'] ?? ''));
        $prefUser = trim((string)($ui['preferred_username'] ?? $ghUser));
        $name = trim((string)($ui['name'] ?? $prof['name'] ?? $prefUser));
        $email = trim((string)($ui['email'] ?? $prof['email'] ?? ''));
        $picture = trim((string)($ui['picture'] ?? $prof['image'] ?? ''));

        if ($sub === '' && $ghUser !== '') {
            $sub = 'gh:' . $ghUser;
        }
        if ($sub === '') {
            return ['ok' => false, 'error' => 'Could not resolve Pollinations account identity for this key.'];
        }

        return [
            'ok'       => true,
            'sub'      => $sub,
            'username' => $prefUser,
            'name'     => $name,
            'email'    => $email,
            'picture'  => $picture,
        ];
    }

    public static function authenticateOrProvision(PDO $pdo, string $token): array
    {
        $id = self::verifyTokenAndIdentity($token);
        if (!$id['ok']) {
            return $id;
        }

        self::ensureUserColumns($pdo);

        $sub = $id['sub'];
        $polliUser = $id['username'];
        $name = $id['name'];
        $email = $id['email'];
        $picture = $id['picture'];

        // 1. Existing user bound to this Pollinations sub
        $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `pollinations_sub` = ? LIMIT 1");
        $stmt->execute([$sub]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $upd = $pdo->prepare("
                UPDATE `user` SET
                    `pollinations_username` = :puser,
                    `pollinations_avatar`   = :pavatar,
                    `name`  = CASE WHEN (`name` IS NULL OR `name` = '') THEN :name ELSE `name` END,
                    `email` = CASE WHEN (`email` IS NULL OR `email` = '') THEN :email ELSE `email` END,
                    `updated_at` = NOW()
                WHERE `id` = :id
            ");
            $upd->execute([
                ':puser'   => $polliUser ?: null,
                ':pavatar' => $picture ?: null,
                ':name'    => $name ?: null,
                ':email'   => $email ?: null,
                ':id'      => (int)$user['id'],
            ]);

            self::saveToken($token);

            $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `id` = ? LIMIT 1");
            $stmt->execute([(int)$user['id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            return ['ok' => true, 'user' => $user, 'is_new' => false];
        }

        // 2. Check if any admin already exists
        $adminExists = SetupManager::adminExists($pdo);

        if (!$adminExists) {
            // Fresh VM / Setup: create first admin automatically from Pollinations Connect!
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

        // 3. Legacy unbound admin rescue: if the exact saved server token matches and admin has no pollinations_sub yet, bind it safely
        $savedToken = self::readSavedToken();
        if ($savedToken !== '' && hash_equals($savedToken, $token)) {
            $stUnbound = $pdo->query("SELECT * FROM `user` WHERE `role` = 'admin' AND (`pollinations_sub` IS NULL OR `pollinations_sub` = '') ORDER BY `id` ASC LIMIT 1");
            $unboundAdmin = $stUnbound ? $stUnbound->fetch(PDO::FETCH_ASSOC) : false;
            if ($unboundAdmin) {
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
                    ':psub'    => $sub,
                    ':puser'   => $polliUser ?: null,
                    ':pavatar' => $picture ?: null,
                    ':name'    => $name ?: null,
                    ':email'   => $email ?: null,
                    ':id'      => (int)$unboundAdmin['id'],
                ]);
                $stmt = $pdo->prepare("SELECT * FROM `user` WHERE `id` = ? LIMIT 1");
                $stmt->execute([(int)$unboundAdmin['id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                return ['ok' => true, 'user' => $user, 'is_new' => false];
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