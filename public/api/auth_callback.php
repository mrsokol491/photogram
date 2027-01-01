<?php

declare(strict_types=1);

use App\Support\Db;
use App\Support\Logger;
use App\Support\Url;
use App\Support\VkClient;
use App\Support\VkIdHasher;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

$redirectHome = static function (string $key, string $value): never {
    header('Location: ' . Url::to('?' . $key . '=' . rawurlencode($value)), true, 302);
    exit;
};

$pkce = $_SESSION['pkce'] ?? null;
if (!is_array($pkce)) {
    $redirectHome('auth_error', 'NO_SESSION');
}

if (isset($_GET['error'])) {
    Logger::log('warning', 'VK ID вернул ошибку авторизации', ['error' => (string) $_GET['error']]);
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'VK_DENIED');
}

$state = (string) ($_GET['state'] ?? '');
if (!hash_equals((string) $pkce['state'], $state)) {
    $redirectHome('auth_error', 'STATE_MISMATCH');
}

$ttl = (int) app_config()['security']['auth_session_ttl'];
if (time() - (int) $pkce['created_at'] > $ttl) {
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'SESSION_EXPIRED');
}

$code = (string) ($_GET['code'] ?? '');
if ($code === '') {
    $redirectHome('auth_error', 'NO_CODE');
}

// VK ID может вернуть device_id в callback; он важнее сгенерированного на старте.
$deviceId = (string) $pkce['device_id'];
if (isset($_GET['device_id']) && (string) $_GET['device_id'] !== '') {
    $deviceId = (string) $_GET['device_id'];
}

try {
    $tokenResponse = VkClient::exchangeCode($code, (string) $pkce['code_verifier'], $deviceId);
} catch (Throwable $e) {
    Logger::log('error', 'Обмен кода не удался', ['exception' => $e->getMessage()]);
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'TOKEN_EXCHANGE_FAILED');
}

if (empty($tokenResponse['access_token']) || !is_string($tokenResponse['access_token'])) {
    Logger::log('warning', 'Обмен кода вернул ошибку', [
        'error' => $tokenResponse['error'] ?? null,
        'keys' => array_keys($tokenResponse),
    ]);
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'TOKEN_EXCHANGE_FAILED');
}

try {
    $profile = VkClient::userInfo($tokenResponse['access_token']);
} catch (Throwable $e) {
    Logger::log('error', 'Запрос профиля не удался', ['exception' => $e->getMessage()]);
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'PROFILE_FAILED');
}

$candidates = [$profile];
if (isset($profile['user']) && is_array($profile['user'])) {
    $candidates[] = $profile['user'];
}
$vkId = null;
foreach ($candidates as $candidate) {
    foreach (['user_id', 'sub', 'id'] as $key) {
        if (
            isset($candidate[$key])
            && (is_int($candidate[$key]) || (is_string($candidate[$key]) && $candidate[$key] !== ''))
        ) {
            $vkId = $candidate[$key];
            break 2;
        }
    }
}
if ($vkId === null) {
    Logger::log('warning', 'Профиль без идентификатора', ['keys' => array_keys($profile)]);
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'NO_USER_ID');
}

try {
    $vkIdHash = VkIdHasher::hash($vkId);
} catch (Throwable $e) {
    Logger::log('error', 'Псевдонимизация не удалась', ['exception' => $e->getMessage()]);
    unset($_SESSION['pkce']);
    $redirectHome('auth_error', 'CONFIG_SALT');
}
$profileKeys = array_keys($profile);
unset($vkId, $candidates, $candidate, $profile);

$now = time();
$stmt = Db::pdo()->prepare(
    'INSERT INTO users (vk_id_hash, created_at, last_seen_at)
     VALUES (:hash, :created, :seen)
     ON CONFLICT(vk_id_hash) DO UPDATE SET last_seen_at = :seen2'
);
$stmt->execute([':hash' => $vkIdHash, ':created' => $now, ':seen' => $now, ':seen2' => $now]);

session_regenerate_id(true);
$_SESSION['vk_id_hash'] = $vkIdHash;
$_SESSION['auth_at'] = $now;
$_SESSION['transient'] = [
    'access_token' => $tokenResponse['access_token'],
    'refresh_token' => (string) ($tokenResponse['refresh_token'] ?? ''),
    'expires_in' => (int) ($tokenResponse['expires_in'] ?? 0),
    'issued_at' => $now,
];
$_SESSION['probe_meta'] = [
    'token_keys' => array_keys($tokenResponse),
    'profile_keys' => $profileKeys,
    'scopes' => (string) $pkce['scopes'],
];
unset($_SESSION['pkce'], $tokenResponse);
csrf_token();

$redirectHome('auth', 'ok');
