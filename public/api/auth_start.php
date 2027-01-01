<?php

declare(strict_types=1);

use App\Support\Url;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = app_config();
$vk = $config['vk'];

if ((string) $vk['client_id'] === '' || (string) $vk['redirect_uri'] === '') {
    header('Location: ' . Url::to('?auth_error=CONFIG_MISSING'), true, 302);
    exit;
}

$scopes = (string) ($_GET['scopes'] ?? '');
if ($scopes === '' || preg_match('/^[a-zA-Z0-9._ ]+$/', $scopes) !== 1) {
    $scopes = (string) $vk['scopes'];
}

$codeVerifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
$state = bin2hex(random_bytes(16));
$deviceId = bin2hex(random_bytes(8));

$_SESSION['pkce'] = [
    'code_verifier' => $codeVerifier,
    'state' => $state,
    'device_id' => $deviceId,
    'scopes' => $scopes,
    'created_at' => time(),
];

$query = http_build_query([
    'response_type' => 'code',
    'client_id' => (string) $vk['client_id'],
    'redirect_uri' => (string) $vk['redirect_uri'],
    'scope' => $scopes,
    'state' => $state,
    'code_challenge' => $codeChallenge,
    'code_challenge_method' => 'S256',
    'device_id' => $deviceId,
]);

header('Location: ' . (string) $vk['authorize_url'] . '?' . $query, true, 302);
exit;
