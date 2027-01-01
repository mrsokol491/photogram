<?php

declare(strict_types=1);

use App\Support\Json;

require dirname(__DIR__, 2) . '/src/bootstrap.php';

require_post();
$body = read_json_body();
require_csrf($body);

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ]);
}
session_destroy();

Json::success(['logged_out' => true]);
