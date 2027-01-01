<?php

declare(strict_types=1);

return [
    'app' => [
        'env' => (string) ($_ENV['APP_ENV'] ?? 'development'),
        'debug' => filter_var($_ENV['APP_DEBUG'] ?? 'true', FILTER_VALIDATE_BOOLEAN),
        'base_path' => rtrim((string) ($_ENV['APP_BASE_PATH'] ?? '/photogram'), '/'),
    ],
    'vk' => [
        'client_id' => (string) ($_ENV['VK_CLIENT_ID'] ?? ''),
        'client_secret' => (string) ($_ENV['VK_CLIENT_SECRET'] ?? ''),
        'redirect_uri' => (string) ($_ENV['VK_REDIRECT_URI'] ?? ''),
        'api_version' => (string) ($_ENV['VK_API_VERSION'] ?? '5.199'),
        'scopes' => (string) ($_ENV['VK_SCOPES'] ?? 'openid email phone photos wall'),
        'authorize_url' => 'https://id.vk.ru/authorize',
        'token_url' => 'https://id.vk.ru/oauth2/auth',
        'user_info_url' => 'https://id.vk.ru/oauth2/user_info',
        'api_base_url' => 'https://api.vk.com/method/',
    ],
    'security' => [
        'vk_id_hash_salt' => (string) ($_ENV['VK_ID_HASH_SALT'] ?? ''),
        'transient_ttl' => 60,
        'auth_session_ttl' => 600,
        'body_limit' => 2 * 1024 * 1024,
    ],
    'db' => [
        'path' => (string) ($_ENV['DB_PATH'] ?? 'data/photogram.sqlite'),
    ],
    'log' => [
        'path' => 'storage/app.log',
        'max_bytes' => 5 * 1024 * 1024,
        'max_files' => 5,
    ],
];
