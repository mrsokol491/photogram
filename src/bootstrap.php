<?php

declare(strict_types=1);

use App\Support\Json;

define('PROJECT_ROOT', dirname(__DIR__));

$envFile = PROJECT_ROOT . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    $envLines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($envLines as $envLine) {
        $envLine = trim($envLine);
        if ($envLine === '' || str_starts_with($envLine, '#')) {
            continue;
        }
        $envPos = strpos($envLine, '=');
        if ($envPos === false) {
            continue;
        }
        $envKey = trim(substr($envLine, 0, $envPos));
        $envValue = trim(substr($envLine, $envPos + 1));
        if (
            strlen($envValue) >= 2
            && ($envValue[0] === '"' || $envValue[0] === "'")
            && str_ends_with($envValue, $envValue[0])
        ) {
            $envValue = substr($envValue, 1, -1);
        }
        if ($envKey !== '' && !array_key_exists($envKey, $_ENV)) {
            $_ENV[$envKey] = $envValue;
        }
    }
}
if (isset($_ENV['APP_BASE_PATH'])) {
    $_SERVER['APP_BASE_PATH'] = (string) $_ENV['APP_BASE_PATH'];
}

define('BASE_PATH', rtrim((string) ($_SERVER['APP_BASE_PATH'] ?? '/photogram'), '/'));

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', PROJECT_ROOT . '/storage/php-error.log');
error_reporting(E_ALL);

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = PROJECT_ROOT . '/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require PROJECT_ROOT . '/config/config.php';
    }
    return $config;
}

function csrf_token(): string
{
    if (PHP_SAPI === 'cli') {
        return '';
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function csrf_valid(string $given): bool
{
    $known = (string) ($_SESSION['csrf_token'] ?? '');
    return $known !== '' && $given !== '' && hash_equals($known, $given);
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        Json::error('Эндпоинт принимает только POST', 'METHOD_NOT_ALLOWED', 405);
    }
}

function read_json_body(): array
{
    $limit = (int) app_config()['security']['body_limit'];
    $declared = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($declared > $limit) {
        Json::error('Тело запроса превышает лимит 2 МБ', 'BODY_TOO_LARGE', 413);
    }
    $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
    if ($raw === false) {
        $raw = '';
    }
    if (strlen($raw) > $limit) {
        Json::error('Тело запроса превышает лимит 2 МБ', 'BODY_TOO_LARGE', 413);
    }
    $decoded = json_decode($raw);
    if (!($decoded instanceof stdClass)) {
        Json::error('Ожидался JSON-объект в теле запроса', 'INVALID_JSON', 400);
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function require_csrf(array $body): void
{
    if (!csrf_valid((string) ($body['csrf_token'] ?? ''))) {
        Json::error('Неверный CSRF-токен', 'CSRF_INVALID', 403);
    }
}

function require_auth(): string
{
    $hash = (string) ($_SESSION['vk_id_hash'] ?? '');
    if ($hash === '') {
        Json::error('Нет авторизованной сессии', 'NOT_AUTHORIZED', 401);
    }
    return $hash;
}

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    $sessionSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_PATH === '' ? '/' : BASE_PATH,
        'domain' => '',
        'secure' => $sessionSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('photogram_sid');
    session_start();
}
