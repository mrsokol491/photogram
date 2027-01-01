<?php

declare(strict_types=1);

use App\Support\Db;
use App\Support\Json;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = app_config();
$vkIdHash = (string) ($_SESSION['vk_id_hash'] ?? '');
$transient = $_SESSION['transient'] ?? null;

$probeCount = 0;
$lastProbes = [];
try {
    $pdo = Db::pdo();
    $probeCount = (int) $pdo->query('SELECT COUNT(*) FROM api_probe_log')->fetchColumn();
    $lastProbes = $pdo->query(
        'SELECT method, ok, error_code, elapsed_ms, created_at
         FROM api_probe_log ORDER BY id DESC LIMIT 20'
    )->fetchAll();
} catch (Throwable $e) {
    $lastProbes = [];
}

$scopesString = trim((string) $config['vk']['scopes']);
$scopes = $scopesString === '' ? [] : (preg_split('/\s+/', $scopesString) ?: []);

Json::success([
    'authorized' => $vkIdHash !== '',
    'vk_id_hash' => $vkIdHash !== '' ? $vkIdHash : null,
    'vk_id_hash_short' => $vkIdHash !== '' ? substr($vkIdHash, 0, 12) : null,
    'auth_at' => $_SESSION['auth_at'] ?? null,
    'has_transient' => is_array($transient),
    'csrf_token' => csrf_token(),
    'configured_scopes' => $scopes,
    'api_version' => (string) $config['vk']['api_version'],
    'debug' => (bool) $config['app']['debug'],
    'probe_count' => $probeCount,
    'last_probes' => $lastProbes,
    'probe_meta' => $_SESSION['probe_meta'] ?? null,
]);
