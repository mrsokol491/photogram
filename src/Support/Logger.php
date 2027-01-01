<?php

declare(strict_types=1);

namespace App\Support;

final class Logger
{
    private const SENSITIVE_KEYS = [
        'access_token',
        'refresh_token',
        'id_token',
        'code',
        'code_verifier',
        'client_secret',
        'token',
        'password',
    ];

    public static function log(string $level, string $message, array $context = []): void
    {
        $logConfig = app_config()['log'];
        $path = PROJECT_ROOT . '/' . ltrim((string) $logConfig['path'], '/');
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            return;
        }
        self::rotate($path, (int) $logConfig['max_bytes'], (int) $logConfig['max_files']);
        $line = json_encode(
            [
                'ts' => date('c'),
                'level' => $level,
                'message' => $message,
                'context' => self::mask($context),
            ],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($line !== false) {
            file_put_contents($path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }

    public static function mask(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                    $out[$key] = '***';
                } else {
                    $out[$key] = self::mask($item);
                }
            }
            return $out;
        }
        return $value;
    }

    private static function rotate(string $path, int $maxBytes, int $maxFiles): void
    {
        if (!is_file($path) || (int) filesize($path) <= $maxBytes) {
            return;
        }
        $oldest = $path . '.' . $maxFiles;
        if (is_file($oldest)) {
            unlink($oldest);
        }
        for ($i = $maxFiles - 1; $i >= 1; $i--) {
            $from = $path . '.' . $i;
            if (is_file($from)) {
                rename($from, $path . '.' . ($i + 1));
            }
        }
        rename($path, $path . '.1');
    }
}
