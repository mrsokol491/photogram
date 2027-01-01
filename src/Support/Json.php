<?php

declare(strict_types=1);

namespace App\Support;

final class Json
{
    public static function success(mixed $data, int $status = 200): never
    {
        self::send(['ok' => true, 'data' => $data], $status);
    }

    public static function error(string $message, string $code, int $status = 400): never
    {
        self::send(['ok' => false, 'error' => $message, 'code' => $code], $status);
    }

    private static function send(array $payload, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }
}
