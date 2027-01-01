const SENSITIVE_KEYS = new Set([
    'access_token', 'refresh_token', 'id_token', 'code', 'code_verifier',
    'client_secret', 'token', 'password', 'email', 'phone',
]);

const $ = (id) => document.getElementById(id);

let lastResultText = '';

export function getResultText() {
    return lastResultText;
}

export function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined) {
        node.textContent = text;
    }
    return node;
}

export function toast(message, kind = 'info') {
    const node = el('div', `toast toast--${kind}`, message);
    $('toasts').appendChild(node);
    setTimeout(() => node.remove(), 4500);
}

export function showBanner(message) {
    $('banner-text').textContent = message;
    $('banner').hidden = false;
}

export function hideBanner() {
    $('banner').hidden = true;
}

function escapeText(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function highlightJson(value) {
    const json = escapeText(JSON.stringify(value, null, 2));
    return json.replace(
        /("(\\u[a-zA-Z0-9]{4}|\\[^u]|[^\\"])*"(\s*:)?|\b(true|false)\b|\bnull\b|-?\d+(?:\.\d*)?(?:[eE][+-]?\d+)?)/g,
        (match) => {
            let cls = 'j-num';
            if (match.startsWith('"')) {
                cls = /:$/.test(match) ? 'j-key' : 'j-str';
            } else if (match === 'true' || match === 'false') {
                cls = 'j-bool';
            } else if (match === 'null') {
                cls = 'j-null';
            }
            return `<span class="${cls}">${match}</span>`;
        },
    );
}

export function renderKeys(listId, keys) {
    const list = $(listId);
    list.replaceChildren();
    if (!Array.isArray(keys) || keys.length === 0) {
        list.appendChild(el('li', 'keys__empty', 'нет данных'));
        return;
    }
    for (const key of keys) {
        const sensitive = SENSITIVE_KEYS.has(String(key).toLowerCase());
        const item = el('li', sensitive ? 'keys__item--sensitive' : '');
        item.appendChild(el('span', '', String(key)));
        if (sensitive) {
            item.appendChild(el('span', 'keys__mark', 'скрыт'));
        }
        list.appendChild(item);
    }
}

export function renderJournal(meData) {
    const rows = $('probe-rows');
    rows.replaceChildren();
    const probes = meData && Array.isArray(meData.last_probes) ? meData.last_probes : [];
    $('probe-count').textContent = String(meData ? meData.probe_count : 0);
    if (probes.length === 0) {
        const tr = el('tr');
        const td = el('td', 'journal__empty', 'Проб пока нет.');
        td.colSpan = 5;
        tr.appendChild(td);
        rows.appendChild(tr);
        return;
    }
    for (const probe of probes) {
        const tr = el('tr');
        tr.appendChild(el('td', 'mono', probe.method));
        const ok = Number(probe.ok) === 1;
        tr.appendChild(el('td', ok ? 'is-ok' : 'is-fail', ok ? 'OK' : 'FAIL'));
        tr.appendChild(el('td', 'mono', probe.error_code === null ? '—' : String(probe.error_code)));
        tr.appendChild(el('td', 'mono', probe.elapsed_ms === null ? '—' : String(probe.elapsed_ms)));
        const time = new Date(Number(probe.created_at) * 1000).toLocaleTimeString('ru-RU');
        tr.appendChild(el('td', 'mono', time));
        rows.appendChild(tr);
    }
}

export function renderAccess(meData) {
    const authorized = Boolean(meData && meData.authorized);
    const session = $('session-state');
    session.textContent = authorized ? 'авторизована' : 'нет';
    session.className = authorized ? 'is-ok' : 'is-fail';
    $('alias-short').textContent = (meData && meData.vk_id_hash_short) || '—';
    if (meData) {
        const badge = $('mode-badge');
        badge.textContent = meData.debug ? 'DEBUG' : 'STRICT';
        badge.className = meData.debug ? 'badge badge--warn' : 'badge badge--info';
        if (!$('scopes-input').value && Array.isArray(meData.configured_scopes)) {
            $('scopes-input').placeholder = meData.configured_scopes.join(' ');
        }
    }
}

export function renderTokenState(hasToken) {
    const state = $('client-token-state');
    if (hasToken) {
        state.textContent = 'есть (sessionStorage)';
        state.className = 'is-ok';
    } else {
        state.textContent = 'нет';
        state.className = 'is-fail';
        $('token-ttl-text').textContent = '—';
        $('token-progress').value = 0;
    }
}

export function renderTokenTtl(remainingMs, totalMs) {
    const total = totalMs > 0 ? totalMs : remainingMs;
    $('token-progress').value = Math.max(0, Math.min(100, (remainingMs / total) * 100));
    const seconds = Math.floor(remainingMs / 1000);
    const mm = String(Math.floor(seconds / 60)).padStart(2, '0');
    const ss = String(seconds % 60).padStart(2, '0');
    $('token-ttl-text').textContent = `${mm}:${ss}`;
}

export function renderCtx(ctx) {
    const albumSelect = $('album-select');
    albumSelect.replaceChildren();
    albumSelect.appendChild(el('option', '', '— выберите альбом —'));
    albumSelect.firstChild.value = '';
    for (const album of ctx.albums) {
        const option = el('option', '', `${album.title} (#${album.id})`);
        option.value = String(album.id);
        albumSelect.appendChild(option);
    }
    albumSelect.value = ctx.albumId === null ? '' : String(ctx.albumId);

    const photoSelect = $('photo-select');
    photoSelect.replaceChildren();
    photoSelect.appendChild(el('option', '', '— выберите фото —'));
    photoSelect.firstChild.value = '';
    for (const photo of ctx.photos) {
        const label = photo.text ? `#${photo.id} ${photo.text.slice(0, 40)}` : `#${photo.id}`;
        const option = el('option', '', label);
        option.value = String(photo.id);
        photoSelect.appendChild(option);
    }
    photoSelect.value = ctx.photoId === null ? '' : String(ctx.photoId);

    $('ctx-owner').textContent = ctx.ownerId === null ? '—' : String(ctx.ownerId);
}

function collectUrls(value, keyName, out, seen) {
    if (out.length >= 12) {
        return;
    }
    if (typeof value === 'string') {
        const isUrlKey = keyName.toLowerCase().startsWith('url');
        const isImageLink = /\.(jpe?g|png|webp|gif)(\?|#|$)/i.test(value);
        if (/^https:\/\//i.test(value) && (isUrlKey || isImageLink) && !seen.has(value)) {
            seen.add(value);
            out.push({ url: value, key: keyName });
        }
        return;
    }
    if (Array.isArray(value)) {
        for (const item of value) {
            collectUrls(item, keyName, out, seen);
        }
        return;
    }
    if (value && typeof value === 'object') {
        for (const [key, item] of Object.entries(value)) {
            collectUrls(item, key, out, seen);
        }
    }
}

export function renderPreview(response) {
    const grid = $('preview-grid');
    grid.replaceChildren();
    const summary = $('preview-summary');
    const urls = [];
    collectUrls(response, '', urls, new Set());
    if (urls.length === 0) {
        summary.textContent = 'Прямых ссылок в ответе нет.';
        return;
    }
    let okCount = 0;
    let failCount = 0;
    const updateSummary = () => {
        summary.textContent =
            `Ссылок: ${urls.length} · загружено OK: ${okCount} · FAIL: ${failCount} · ожидание: ${urls.length - okCount - failCount}`;
    };
    updateSummary();
    for (const { url, key } of urls) {
        const figure = el('figure', 'preview-item');
        const img = document.createElement('img');
        img.referrerPolicy = 'no-referrer';
        img.loading = 'lazy';
        img.alt = key || 'photo';
        const badge = el('span', 'badge', '…');
        img.addEventListener('load', () => {
            okCount += 1;
            badge.textContent = 'OK';
            badge.className = 'badge badge--ok';
            updateSummary();
        });
        img.addEventListener('error', () => {
            failCount += 1;
            badge.textContent = 'FAIL';
            badge.className = 'badge badge--fail';
            updateSummary();
        });
        img.src = url;
        const caption = el('figcaption');
        const urlNode = el('span', 'preview-url', url);
        urlNode.title = url;
        caption.appendChild(urlNode);
        caption.appendChild(badge);
        figure.appendChild(img);
        figure.appendChild(caption);
        grid.appendChild(figure);
    }
}

export function renderResult(data) {
    lastResultText = JSON.stringify(data, null, 2);
    $('result-method').textContent = data.method || '—';
    $('result-elapsed').textContent = `${data.elapsed_ms ?? '—'} мс`;
    const ok = !data.vk_error && !data.error;
    const status = $('result-status');
    status.textContent = ok ? 'OK' : 'FAIL';
    status.className = ok ? 'badge badge--ok' : 'badge badge--fail';
    const code = el('code');
    code.innerHTML = highlightJson(data);
    $('result-json').replaceChildren(code);
    renderPreview(data.response);
}
