<?php

declare(strict_types=1);

$basePath = '/photogram';
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    $envLines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($envLines as $envLine) {
        if (preg_match('/^\s*APP_BASE_PATH\s*=\s*(.*)$/', $envLine, $m) === 1) {
            $basePath = rtrim(trim($m[1], " \t\"'"), '/');
        }
    }
}

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = rawurldecode(is_string($uri) ? $uri : '/');
$path = $uri;
if ($basePath !== '' && str_starts_with($path, $basePath . '/')) {
    $path = substr($path, strlen($basePath));
} elseif ($basePath !== '' && $path === $basePath) {
    $path = '/';
}
$path = '/' . ltrim($path, '/');

$deny = static function (): never {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo '403 Forbidden';
    exit;
};

$blockedDirs = ['src', 'config', 'data', 'storage', 'migrations', 'vendor', '.git', 'bin', 'tests'];
$blockedFiles = ['.env', '.gitignore', 'composer.json', 'composer.lock'];
$blockedExt = ['sqlite', 'sqlite-wal', 'sqlite-shm', 'log', 'bak', 'env', 'ini', 'sh'];

$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== ''));
foreach ($segments as $segment) {
    if (in_array(strtolower($segment), $blockedDirs, true)) {
        $deny();
    }
}
$last = strtolower((string) end($segments));
if ($last !== '') {
    if (in_array($last, $blockedFiles, true)) {
        $deny();
    }
    if (str_starts_with($last, '.')) {
        $deny();
    }
    if (str_ends_with($last, '.md')) {
        $deny();
    }
    if (in_array(strtolower(pathinfo($last, PATHINFO_EXTENSION)), $blockedExt, true)) {
        $deny();
    }
}

$docroot = realpath(__DIR__);
if ($docroot === false) {
    $deny();
}
$file = realpath($docroot . $path);
if ($file !== false) {
    if ($file !== $docroot && !str_starts_with($file, $docroot . DIRECTORY_SEPARATOR)) {
        $deny();
    }
    if (is_file($file)) {
        return false;
    }
    if (is_dir($file) && is_file($file . '/index.php')) {
        require $file . '/index.php';
        return true;
    }
}

http_response_code(404);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
echo '{"ok":false,"error":"Не найдено","code":"NOT_FOUND"}';
return true;
