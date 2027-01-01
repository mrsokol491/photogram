<?php

declare(strict_types=1);

use App\Support\Db;
use App\Support\Json;
use App\Support\Logger;
use App\Support\VkClient;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

require_post();
$body = read_json_body();
require_csrf($body);
require_auth();

$method = (string) ($body['method'] ?? '');
if (preg_match('/^[a-zA-Z]+\.[a-zA-Z]+$/', $method) !== 1) {
    Json::error('Некорректное имя метода', 'BAD_METHOD', 400);
}

$blockedSections = [
    'secure', 'ads', 'account', 'auth', 'apps', 'payments',
    'orders', 'market', 'donut', 'calls', 'storage',
];
$section = strtolower(explode('.', $method)[0]);
if (in_array($section, $blockedSections, true)) {
    Json::error('Секция метода запрещена', 'METHOD_FORBIDDEN', 403);
}

$allowedMethods = [
    'users.get', 'users.getFollowers', 'friends.get',
    'photos.getAlbums', 'photos.createAlbum', 'photos.get', 'photos.getById',
    'photos.getComments', 'photos.createComment', 'photos.edit',
    'likes.add', 'likes.delete', 'likes.getList', 'likes.isLiked',
    'groups.get', 'groups.getById', 'wall.get', 'newsfeed.get',
    'stories.get', 'utils.getServerTime',
];
$debug = (bool) app_config()['app']['debug'];
if (!in_array($method, $allowedMethods, true) && !$debug) {
    Json::error('Метод вне белого списка, доступен только при APP_DEBUG=true', 'METHOD_NOT_ALLOWED', 403);
}

$params = $body['params'] ?? [];
if (!is_array($params) || ($params !== [] && array_is_list($params))) {
    Json::error('params должен быть JSON-объектом', 'PARAMS_INVALID', 400);
}
if (count($params) > 30) {
    Json::error('Слишком много параметров (лимит 30)', 'TOO_MANY_PARAMS', 400);
}
unset($params['access_token'], $params['v'], $params['csrf_token']);

$accessToken = (string) ($body['access_token'] ?? '');
if ($accessToken === '') {
    Json::error('Не передан access_token', 'NO_TOKEN', 400);
}

$start = hrtime(true);
$vkError = null;
$response = null;
$rawKeys = [];
try {
    $decoded = VkClient::call($method, $params, $accessToken);
    $rawKeys = array_keys($decoded);
    if (isset($decoded['error']) && is_array($decoded['error'])) {
        $vkError = Logger::mask($decoded['error']);
    } else {
        $response = $decoded['response'] ?? null;
    }
} catch (Throwable $e) {
    $vkError = ['error_code' => null, 'error_msg' => $e->getMessage()];
    Logger::log('error', 'Вызов метода VK не удался', [
        'method' => $method,
        'exception' => $e->getMessage(),
    ]);
}
$elapsedMs = (int) round((hrtime(true) - $start) / 1000000);

$errorCode = null;
if (is_array($vkError) && isset($vkError['error_code']) && is_int($vkError['error_code'])) {
    $errorCode = $vkError['error_code'];
}
$stmt = Db::pdo()->prepare(
    'INSERT INTO api_probe_log (method, ok, error_code, elapsed_ms, created_at)
     VALUES (:method, :ok, :error_code, :elapsed_ms, :created_at)'
);
$stmt->execute([
    ':method' => $method,
    ':ok' => $vkError === null ? 1 : 0,
    ':error_code' => $errorCode,
    ':elapsed_ms' => $elapsedMs,
    ':created_at' => time(),
]);

Json::success([
    'method' => $method,
    'elapsed_ms' => $elapsedMs,
    'vk_error' => $vkError,
    'response' => $response,
    'raw_keys' => $rawKeys,
]);
