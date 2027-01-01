<?php

declare(strict_types=1);

use App\Support\Db;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require dirname(__DIR__) . '/src/bootstrap.php';

$pdo = Db::pdo();
$pdo->beginTransaction();

try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (
            vk_id_hash   TEXT PRIMARY KEY,
            created_at   INTEGER NOT NULL,
            last_seen_at INTEGER NOT NULL
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS post_indexes (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            vk_id_hash     TEXT NOT NULL REFERENCES users(vk_id_hash) ON DELETE CASCADE,
            photo_owner_id INTEGER NOT NULL,
            photo_id       INTEGER NOT NULL,
            album_id       INTEGER,
            tags           TEXT NOT NULL DEFAULT \'[]\',
            direct_url     TEXT,
            url_thumb      TEXT,
            created_at     INTEGER NOT NULL,
            UNIQUE(photo_owner_id, photo_id)
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tag_weights (
            vk_id_hash TEXT NOT NULL REFERENCES users(vk_id_hash) ON DELETE CASCADE,
            tag        TEXT NOT NULL,
            weight     REAL NOT NULL DEFAULT 0,
            updated_at INTEGER NOT NULL,
            PRIMARY KEY (vk_id_hash, tag)
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS api_probe_log (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            method     TEXT NOT NULL,
            ok         INTEGER NOT NULL,
            error_code INTEGER,
            elapsed_ms INTEGER,
            created_at INTEGER NOT NULL
        )'
    );

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_post_indexes_created_at ON post_indexes(created_at DESC)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_post_indexes_vk_id_hash ON post_indexes(vk_id_hash)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_api_probe_log_method ON api_probe_log(method)');

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Миграция 001_init не выполнена: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo 'Миграция 001_init выполнена' . PHP_EOL;
