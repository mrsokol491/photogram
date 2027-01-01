<?php

declare(strict_types=1);

use App\Support\Json;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

require_post();
$body = read_json_body();
require_csrf($body);
$vkIdHash = require_auth();

$transient = $_SESSION['transient'] ?? null;
if (!is_array($transient)) {
    Json::error('Токен уже выдан клиенту', 'TOKEN_ALREADY_FETCHED', 410);
}

$ttl = (int) app_config()['security']['transient_ttl'];
if (time() - (int) $transient['issued_at'] > $ttl) {
    unset($_SESSION['transient']);
    Json::error('Транзитный токен истёк, войдите заново', 'TRANSIENT_EXPIRED', 410);
}

$data = [
    'access_token' => (string) $transient['access_token'],
    'refresh_token' => (string) $transient['refresh_token'],
    'expires_in' => (int) $transient['expires_in'],
    'vk_id_hash' => $vkIdHash,
    'meta' => $_SESSION['probe_meta'] ?? null,
];
unset($_SESSION['transient']);

Json::success($data);
