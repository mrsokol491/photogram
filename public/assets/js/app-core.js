import {
    apiGet,
    apiPost,
    callVk,
    apiUrl,
    loadToken,
    saveToken,
    clearToken,
    loadCtx,
    saveCtx,
    clearCtx,
} from './vk-api.js';
import {
    toast,
    showBanner,
    hideBanner,
    renderKeys,
    renderJournal,
    renderAccess,
    renderTokenState,
    renderTokenTtl,
    renderCtx,
    renderResult,
    getResultText,
} from './app-view.js';

const NEEDS_ALBUM = new Set(['photos.get']);
const NEEDS_PHOTO = new Set([
    'photos.getById', 'photos.getComments', 'photos.createComment', 'photos.edit',
    'likes.add', 'likes.delete', 'likes.getList', 'likes.isLiked',
]);
const CONFIRM_METHODS = new Map([
    ['photos.edit', 'photos.edit изменит подпись фото в VK. Продолжить?'],
    ['photos.createComment', 'photos.createComment создаст реальный комментарий в VK. Продолжить?'],
    ['photos.createAlbum', 'photos.createAlbum создаст новый альбом в VK. Продолжить?'],
]);

const defaultCtx = () => ({ albumId: null, photoId: null, ownerId: null, albums: [], photos: [] });

let meData = null;
let csrfToken = '';
let token = loadToken();
let ctx = { ...defaultCtx(), ...(loadCtx() || {}) };

const $ = (id) => document.getElementById(id);

function updateTokenState() {
    renderTokenState(Boolean(token && token.accessToken));
}

function tick() {
    if (!token || !token.accessToken || !token.expiresAt) {
        return;
    }
    const remaining = token.expiresAt - Date.now();
    if (remaining <= 0) {
        clearToken();
        token = null;
        updateTokenState();
        showBanner('Срок токена истёк — войдите через VK ID заново.');
        return;
    }
    renderTokenTtl(remaining, token.totalMs);
}

function applyContext(method, data) {
    if (!data || data.vk_error || !data.response) {
        return;
    }
    const items = Array.isArray(data.response.items) ? data.response.items : [];
    if (method === 'photos.getAlbums') {
        ctx.albums = items.map((a) => ({ id: a.id, title: a.title || 'без названия' }));
        if (!ctx.albums.some((a) => a.id === ctx.albumId)) {
            ctx.albumId = null;
        }
        saveCtx(ctx);
        renderCtx(ctx);
        toast(`Альбомов получено: ${ctx.albums.length}. Выберите альбом для photos.get.`, 'info');
    }
    if (method === 'photos.get') {
        ctx.photos = items.map((p) => ({ id: p.id, ownerId: p.owner_id, text: p.text || '' }));
        if (items.length > 0 && typeof items[0].owner_id === 'number') {
            ctx.ownerId = items[0].owner_id;
        }
        if (!ctx.photos.some((p) => p.id === ctx.photoId)) {
            ctx.photoId = null;
        }
        saveCtx(ctx);
        renderCtx(ctx);
        toast(`Фото получено: ${ctx.photos.length}. Выберите фото для комментариев и лайков.`, 'info');
    }
}

function buildParams(method) {
    if (NEEDS_ALBUM.has(method) && ctx.albumId === null) {
        toast('Сначала выполните photos.getAlbums и выберите альбом.', 'warn');
        return null;
    }
    if (NEEDS_PHOTO.has(method) && (ctx.photoId === null || ctx.ownerId === null)) {
        toast('Сначала выполните photos.get и выберите фото.', 'warn');
        return null;
    }
    const commentText = $('comment-input').value.trim() || 'Проба Photogram';
    switch (method) {
        case 'friends.get':
            return { count: 5 };
        case 'users.getFollowers':
            return { count: 5 };
        case 'groups.get':
            return { count: 10 };
        case 'wall.get':
            return { count: 5 };
        case 'newsfeed.get':
            return { count: 5 };
        case 'photos.getAlbums':
            return { need_covers: 1, photo_sizes: 1 };
        case 'photos.createAlbum':
            return { title: `Photogram probe ${new Date().toISOString()}` };
        case 'photos.get': {
            const params = { album_id: ctx.albumId, photo_sizes: 1 };
            if (ctx.ownerId !== null) {
                params.owner_id = ctx.ownerId;
            }
            return params;
        }
        case 'photos.getById':
            return { photos: `${ctx.ownerId}_${ctx.photoId}`, photo_sizes: 1 };
        case 'photos.getComments':
            return { owner_id: ctx.ownerId, photo_id: ctx.photoId, count: 20 };
        case 'photos.createComment':
            return { owner_id: ctx.ownerId, photo_id: ctx.photoId, message: commentText };
        case 'photos.edit':
            return { owner_id: ctx.ownerId, photo_id: ctx.photoId, caption: commentText };
        case 'likes.add':
        case 'likes.delete':
        case 'likes.isLiked':
            return { type: 'photo', owner_id: ctx.ownerId, item_id: ctx.photoId };
        case 'likes.getList':
            return { type: 'photo', owner_id: ctx.ownerId, item_id: ctx.photoId, count: 10 };
        default:
            return {};
    }
}

async function refreshStatus() {
    meData = await apiGet('me.php');
    csrfToken = meData.csrf_token;
    renderAccess(meData);
    updateTokenState();
    const meta = meData.probe_meta;
    renderKeys('token-keys', meta ? meta.token_keys : []);
    renderKeys('profile-keys', meta ? meta.profile_keys : []);
    renderJournal(meData);
}

async function refreshJournal() {
    try {
        meData = await apiGet('me.php');
        csrfToken = meData.csrf_token;
        renderJournal(meData);
    } catch {
        // журнал не критичен: ошибка не мешает результату пробы
    }
}

async function runProbe(method, params, button) {
    if (!token || !token.accessToken) {
        showBanner('Нужен вход через VK ID: токен отсутствует на клиенте.');
        return;
    }
    if (token.expiresAt && token.expiresAt <= Date.now()) {
        clearToken();
        token = null;
        updateTokenState();
        showBanner('Срок токена истёк — войдите через VK ID заново.');
        return;
    }
    const confirmText = CONFIRM_METHODS.get(method);
    if (confirmText && !confirm(confirmText)) {
        return;
    }
    if (button) {
        button.disabled = true;
        button.classList.add('is-busy');
    }
    try {
        const data = await callVk(method, params, token.accessToken, csrfToken);
        renderResult(data);
        applyContext(method, data);
        await refreshJournal();
        if (data.vk_error) {
            toast(`VK вернул ошибку: ${data.vk_error.error_msg || 'неизвестно'}`, 'error');
        } else {
            toast(`${method}: OK за ${data.elapsed_ms} мс`, 'ok');
        }
    } catch (error) {
        if (error.status === 401) {
            clearToken();
            token = null;
            updateTokenState();
            showBanner('Сессия недействительна — войдите через VK ID заново.');
        } else {
            toast(`Ошибка: ${error.message}${error.code ? ` [${error.code}]` : ''}`, 'error');
        }
        renderResult({ method, error: error.message, code: error.code || null });
    } finally {
        if (button) {
            button.disabled = false;
            button.classList.remove('is-busy');
        }
    }
}

function manualCall() {
    const method = $('manual-method').value.trim();
    if (!/^[a-zA-Z]+\.[a-zA-Z]+$/.test(method)) {
        toast('Формат метода: section.method (латиница).', 'warn');
        return;
    }
    const raw = $('manual-params').value.trim();
    let params = {};
    if (raw !== '') {
        try {
            params = JSON.parse(raw);
        } catch {
            toast('Параметры: некорректный JSON.', 'error');
            return;
        }
        if (params === null || typeof params !== 'object' || Array.isArray(params)) {
            toast('Параметры должны быть JSON-объектом.', 'warn');
            return;
        }
    }
    runProbe(method, params, $('btn-manual'));
}

async function copyResult() {
    const text = getResultText();
    if (!text) {
        toast('Пока нечего копировать.', 'warn');
        return;
    }
    try {
        if (globalThis.isSecureContext && navigator.clipboard) {
            await navigator.clipboard.writeText(text);
        } else {
            const area = document.createElement('textarea');
            area.value = text;
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }
        toast('JSON скопирован.', 'ok');
    } catch {
        toast('Не удалось скопировать.', 'error');
    }
}

async function fetchTransient() {
    const data = await apiPost('token_fetch.php', { csrf_token: csrfToken });
    token = {
        accessToken: data.access_token,
        refreshToken: data.refresh_token,
        expiresAt: Date.now() + Number(data.expires_in) * 1000,
        totalMs: Number(data.expires_in) * 1000,
        vkIdHash: data.vk_id_hash,
        meta: data.meta,
    };
    saveToken(token);
    updateTokenState();
    if (data.meta) {
        renderKeys('token-keys', data.meta.token_keys);
        renderKeys('profile-keys', data.meta.profile_keys);
    }
    toast('Токен получен и удалён с сервера.', 'ok');
}

function cleanUrlParam(name) {
    const url = new URL(location.href);
    url.searchParams.delete(name);
    history.replaceState(null, '', url.pathname + (url.searchParams.toString() ? `?${url.searchParams}` : ''));
}

async function logout() {
    try {
        await apiPost('logout.php', { csrf_token: csrfToken });
        toast('Сессия завершена.', 'ok');
    } catch (error) {
        toast(`Выход: ${error.message}`, 'warn');
    } finally {
        clearToken();
        clearCtx();
        token = null;
        ctx = defaultCtx();
        renderCtx(ctx);
        updateTokenState();
        hideBanner();
        try {
            await refreshStatus();
        } catch {
            toast('Не удалось обновить статус.', 'error');
        }
    }
}

function wireEvents() {
    document.querySelectorAll('.btn--probe').forEach((button) => {
        button.addEventListener('click', () => {
            const method = button.dataset.method;
            const params = buildParams(method);
            if (params === null) {
                return;
            }
            runProbe(method, params, button);
        });
    });

    $('btn-manual').addEventListener('click', manualCall);
    $('btn-copy').addEventListener('click', copyResult);
    $('btn-refresh').addEventListener('click', async () => {
        try {
            await refreshStatus();
            toast('Статус обновлён.', 'ok');
        } catch (error) {
            toast(`Статус: ${error.message}`, 'error');
        }
    });
    $('btn-login').addEventListener('click', () => {
        const scopes = $('scopes-input').value.trim();
        const suffix = scopes ? `?scopes=${encodeURIComponent(scopes)}` : '';
        location.assign(apiUrl('auth_start.php') + suffix);
    });
    $('btn-logout').addEventListener('click', logout);
    $('banner-close').addEventListener('click', hideBanner);

    $('album-select').addEventListener('change', (event) => {
        const value = event.target.value;
        ctx.albumId = value === '' ? null : Number(value);
        saveCtx(ctx);
    });
    $('photo-select').addEventListener('change', (event) => {
        const value = event.target.value;
        ctx.photoId = value === '' ? null : Number(value);
        const photo = ctx.photos.find((p) => p.id === ctx.photoId);
        if (photo && typeof photo.ownerId === 'number') {
            ctx.ownerId = photo.ownerId;
        }
        saveCtx(ctx);
        $('ctx-owner').textContent = ctx.ownerId === null ? '—' : String(ctx.ownerId);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            hideBanner();
        }
        if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
            event.preventDefault();
            manualCall();
        }
    });
}

async function init() {
    renderCtx(ctx);
    updateTokenState();
    wireEvents();
    try {
        await refreshStatus();
    } catch (error) {
        showBanner(`API недоступен: ${error.message}. Проверьте .env и миграцию.`);
        return;
    }
    const params = new URLSearchParams(location.search);
    if (params.get('auth') === 'ok') {
        try {
            await fetchTransient();
        } catch (error) {
            if (error.code === 'TOKEN_ALREADY_FETCHED') {
                toast('Токен уже был выдан этой сессии.', 'warn');
            } else {
                showBanner(`Выдача токена: ${error.message} [${error.code}]`);
            }
        }
        cleanUrlParam('auth');
    }
    const authError = params.get('auth_error');
    if (authError) {
        showBanner(`Ошибка авторизации: ${authError}`);
        cleanUrlParam('auth_error');
    }
    setInterval(tick, 1000);
}

init();
