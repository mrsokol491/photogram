<?php

declare(strict_types=1);

namespace App\Support;

final class Url
{
    public static function to(string $path = ''): string
    {
        $path = '/' . ltrim($path, '/');
        return BASE_PATH . $path;
    }

    public static function asset(string $path): string
    {
        return self::to('assets/' . ltrim($path, '/'));
    }

    public static function api(string $endpoint): string
    {
        return self::to('api/' . ltrim($endpoint, '/'));
    }

    public static function baseMetaTag(): string
    {
        return '<meta name="app-base" content="'
            . htmlspecialchars(BASE_PATH, ENT_QUOTES, 'UTF-8')
            . '">';
    }
}
