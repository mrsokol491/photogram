const TOKEN_KEY = 'photogram.probe.token.v1';
const CTX_KEY = 'photogram.probe.ctx.v1';

export function basePath() {
    const meta = document.querySelector('meta[name="app-base"]');
    const value = meta ? meta.getAttribute('content') || '' : '';
    return value.replace(/\/+$/, '');
}

export function appUrl(path) {
    return `${basePath()}/${String(path).replace(/^\/+/, '')}`;
}

export function apiUrl(endpoint) {
    return appUrl(`api/${endpoint}`);
}

async function requestJson(url, options) {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    let payload = null;
    try {
        payload = await response.json();
    } catch {
        payload = null;
    }
    if (!response.ok || !payload || payload.ok !== true) {
        const message = payload && payload.error ? payload.error : `HTTP ${response.status}`;
        const error = new Error(message);
        error.code = payload && payload.code ? payload.code : 'HTTP_ERROR';
        error.status = response.status;
        throw error;
    }
    return payload.data;
}

export function apiGet(endpoint) {
    return requestJson(apiUrl(endpoint), { method: 'GET' });
}

export function apiPost(endpoint, body) {
    return requestJson(apiUrl(endpoint), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    });
}

export function callVk(method, params, accessToken, csrfToken) {
    return apiPost('vk_call.php', {
        method,
        params,
        access_token: accessToken,
        csrf_token: csrfToken,
    });
}

export function saveToken(bundle) {
    sessionStorage.setItem(TOKEN_KEY, JSON.stringify(bundle));
}

export function loadToken() {
    try {
        const raw = sessionStorage.getItem(TOKEN_KEY);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

export function clearToken() {
    sessionStorage.removeItem(TOKEN_KEY);
}

export function saveCtx(ctx) {
    sessionStorage.setItem(CTX_KEY, JSON.stringify(ctx));
}

export function loadCtx() {
    try {
        const raw = sessionStorage.getItem(CTX_KEY);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

export function clearCtx() {
    sessionStorage.removeItem(CTX_KEY);
}
