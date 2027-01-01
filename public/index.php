<?php

declare(strict_types=1);

use App\Support\Url;

require dirname(__DIR__) . '/src/bootstrap.php';

$config = app_config();
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$apiVersion = $e((string) $config['vk']['api_version']);
$debugMode = (bool) $config['app']['debug'];
$modeLabel = $debugMode ? 'DEBUG' : 'STRICT';
$modeClass = $debugMode ? 'badge badge--warn' : 'badge badge--info';

header('Content-Type: text/html; charset=utf-8');
header(
    "Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; "
    . "connect-src 'self'; img-src 'self' https: data:; form-action 'self'; "
    . "base-uri 'self'; frame-ancestors 'none'"
);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= Url::baseMetaTag() ?>
    <title>Photogram — стенд проб VK API</title>
    <link rel="stylesheet" href="<?= $e(Url::asset('css/app.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="topbar__inner">
        <h1 class="topbar__title">PHOTOGRAM<span class="topbar__sub">СТЕНД ПРОБ VK API</span></h1>
        <div class="topbar__meta">
            <span class="badge badge--vk">API <?= $apiVersion ?></span>
            <span class="<?= $modeClass ?>" id="mode-badge"><?= $e($modeLabel) ?></span>
        </div>
    </div>
</header>

<div class="banner" id="banner" hidden>
    <span class="banner__text" id="banner-text"></span>
    <button type="button" class="banner__close" id="banner-close" aria-label="Скрыть уведомление">×</button>
</div>

<noscript><p class="noscript">Стенду требуется JavaScript (ES-модули).</p></noscript>

<main class="layout">
    <section class="panel panel--access" aria-labelledby="h-access">
        <h2 class="panel__title" id="h-access">01 · Доступ</h2>
        <dl class="facts">
            <div class="facts__row"><dt>Сессия</dt><dd id="session-state">—</dd></div>
            <div class="facts__row"><dt>Псевдоним</dt><dd class="mono" id="alias-short">—</dd></div>
            <div class="facts__row"><dt>Токен на клиенте</dt><dd id="client-token-state">нет</dd></div>
            <div class="facts__row"><dt>Срок токена</dt><dd>
                <span class="mono" id="token-ttl-text">—</span>
                <progress id="token-progress" max="100" value="0"></progress>
            </dd></div>
        </dl>
        <label class="field">
            <span class="field__label">Скоупы (пробел — разделитель)</span>
            <input type="text" id="scopes-input" class="input mono" autocomplete="off"
                   placeholder="<?= $e((string) $config['vk']['scopes']) ?>">
        </label>
        <div class="btn-row">
            <button type="button" class="btn btn--vk" id="btn-login">Войти через VK ID</button>
            <button type="button" class="btn" id="btn-refresh">Обновить статус</button>
            <button type="button" class="btn btn--danger" id="btn-logout">Выйти</button>
        </div>
    </section>

    <section class="panel panel--keys" aria-labelledby="h-keys">
        <h2 class="panel__title" id="h-keys">02 · Ключи ответов VK ID</h2>
        <p class="hint">Только имена ключей. Чувствительные значения не передаются клиенту.</p>
        <div class="keys-grid">
            <div>
                <h3 class="keys__caption">Ответ токена</h3>
                <ul class="keys" id="token-keys"><li class="keys__empty">нет данных</li></ul>
            </div>
            <div>
                <h3 class="keys__caption">Ответ профиля</h3>
                <ul class="keys" id="profile-keys"><li class="keys__empty">нет данных</li></ul>
            </div>
        </div>
    </section>

    <section class="panel panel--probes" aria-labelledby="h-probes">
        <h2 class="panel__title" id="h-probes">03 · Пробы</h2>
        <div class="probe-grid">
            <button type="button" class="btn btn--probe" data-method="users.get">users.get</button>
            <button type="button" class="btn btn--probe" data-method="users.getFollowers">users.getFollowers</button>
            <button type="button" class="btn btn--probe" data-method="friends.get">friends.get</button>
            <button type="button" class="btn btn--probe" data-method="groups.get">groups.get</button>
            <button type="button" class="btn btn--probe" data-method="groups.getById">groups.getById</button>
            <button type="button" class="btn btn--probe" data-method="wall.get">wall.get</button>
            <button type="button" class="btn btn--probe" data-method="newsfeed.get">newsfeed.get</button>
            <button type="button" class="btn btn--probe" data-method="stories.get">stories.get</button>
            <button type="button" class="btn btn--probe" data-method="utils.getServerTime">utils.getServerTime</button>
            <button type="button" class="btn btn--probe" data-method="photos.getAlbums">photos.getAlbums</button>
            <button type="button" class="btn btn--probe" data-method="photos.createAlbum">photos.createAlbum</button>
            <button type="button" class="btn btn--probe" data-method="photos.get" data-needs="album">photos.get</button>
            <button type="button" class="btn btn--probe" data-method="photos.getById" data-needs="photo">photos.getById</button>
            <button type="button" class="btn btn--probe" data-method="photos.getComments" data-needs="photo">photos.getComments</button>
            <button type="button" class="btn btn--probe" data-method="photos.createComment" data-needs="photo">photos.createComment</button>
            <button type="button" class="btn btn--probe" data-method="photos.edit" data-needs="photo">photos.edit</button>
            <button type="button" class="btn btn--probe" data-method="likes.add" data-needs="photo">likes.add</button>
            <button type="button" class="btn btn--probe" data-method="likes.delete" data-needs="photo">likes.delete</button>
            <button type="button" class="btn btn--probe" data-method="likes.getList" data-needs="photo">likes.getList</button>
            <button type="button" class="btn btn--probe" data-method="likes.isLiked" data-needs="photo">likes.isLiked</button>
        </div>
        <div class="ctx">
            <h3 class="keys__caption">Цепочка контекста</h3>
            <div class="ctx__grid">
                <label class="field">
                    <span class="field__label">Альбом (после photos.getAlbums)</span>
                    <select id="album-select" class="input"></select>
                </label>
                <label class="field">
                    <span class="field__label">Фото (после photos.get)</span>
                    <select id="photo-select" class="input"></select>
                </label>
                <label class="field">
                    <span class="field__label">Текст комментария / подписи</span>
                    <input type="text" id="comment-input" class="input" value="Проба Photogram" autocomplete="off">
                </label>
                <div class="field">
                    <span class="field__label">owner_id контекста</span>
                    <span class="mono ctx__owner" id="ctx-owner">—</span>
                </div>
            </div>
        </div>
        <div class="manual">
            <h3 class="keys__caption">Ручной вызов (Ctrl/Cmd+Enter)</h3>
            <label class="field">
                <span class="field__label">Метод</span>
                <input type="text" id="manual-method" class="input mono" placeholder="utils.getServerTime" autocomplete="off">
            </label>
            <label class="field">
                <span class="field__label">Параметры (JSON-объект)</span>
                <textarea id="manual-params" class="input mono" rows="4" spellcheck="false">{}</textarea>
            </label>
            <button type="button" class="btn btn--vk" id="btn-manual">Вызвать метод</button>
        </div>
    </section>

    <section class="panel panel--result" aria-labelledby="h-result">
        <h2 class="panel__title" id="h-result">04 · Результат</h2>
        <div class="result-meta">
            <span class="mono" id="result-method">—</span>
            <span class="mono" id="result-elapsed">— мс</span>
            <span class="badge" id="result-status">—</span>
            <button type="button" class="btn btn--small" id="btn-copy">Копировать JSON</button>
        </div>
        <pre class="json mono" id="result-json"><code>Вызовите метод из блока «Пробы».</code></pre>
        <h3 class="keys__caption">Превью прямых ссылок</h3>
        <p class="hint" id="preview-summary">Ссылок пока нет.</p>
        <div class="preview-grid" id="preview-grid"></div>
    </section>

    <section class="panel panel--journal" aria-labelledby="h-journal">
        <h2 class="panel__title" id="h-journal">05 · Журнал проб <span class="badge badge--info" id="probe-count">0</span></h2>
        <div class="table-wrap">
            <table class="journal">
                <thead>
                <tr><th>Метод</th><th>Статус</th><th>Код ошибки</th><th>мс</th><th>Время</th></tr>
                </thead>
                <tbody id="probe-rows">
                <tr><td colspan="5" class="journal__empty">Проб пока нет.</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</main>

<footer class="footer">
    <span>Photogram Probe Stand · токены не хранятся на сервере · профиль живёт в VK</span>
</footer>

<div class="toasts" id="toasts" aria-live="polite"></div>

<script type="module" src="<?= $e(Url::asset('js/app-core.js')) ?>"></script>
</body>
</html>
