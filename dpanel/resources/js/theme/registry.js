import { markRaw, reactive } from 'vue';
import { usePanelStore } from '@/stores/panel';

export const THEME_API_VERSION = 1;

const BROKEN_STORAGE_KEY = 'dpanel-broken-themes:v1';

/**
 * Friendly aliases for common Inertia page names so theme authors can write
 * `pages: { dashboard: MyDashboard }` or `pages: { 'Dashboard/Dashboard': MyDashboard }`.
 */
export const PAGE_ALIASES = {
    dashboard: 'Dashboard/Dashboard',
    login: 'Auth/Login',
};

export const themeRegistry = reactive({
    activeSlug: 'default',
    release: null,
    status: 'idle', // 'idle' | 'loading' | 'ready' | 'fallback'
    fallbackReason: null,
    noticeDismissed: false,
    expectedSlug: null,
    layouts: {},
    pages: {},
    setupFn: null,
    rawDef: null,
});

let registeredCallbacks = [];
let reportedErrors = new Set();
let piniaInstance = null;

export function bindThemePinia(pinia) {
    piniaInstance = pinia;
}

export function normalizePageKey(key) {
    const clean = String(key || '').trim();
    if (!clean) return '';
    return PAGE_ALIASES[clean.toLowerCase()] || clean;
}

export function isMarkedBroken(slug, release) {
    if (typeof window === 'undefined' || !slug || slug === 'default') return false;
    try {
        const list = JSON.parse(window.sessionStorage.getItem(BROKEN_STORAGE_KEY) || '[]');
        return Array.isArray(list) && list.includes(`${slug}@${release || ''}`);
    } catch {
        return false;
    }
}

export function markBroken(slug, release) {
    if (typeof window === 'undefined' || !slug || slug === 'default') return;
    try {
        const key = `${slug}@${release || ''}`;
        const list = JSON.parse(window.sessionStorage.getItem(BROKEN_STORAGE_KEY) || '[]');
        const next = Array.isArray(list) ? list.filter((item) => item !== key) : [];
        next.push(key);
        window.sessionStorage.setItem(BROKEN_STORAGE_KEY, JSON.stringify(next.slice(-20)));
    } catch {
        // Ignore blocked sessionStorage.
    }
}

export function clearBrokenMark(slug) {
    if (typeof window === 'undefined' || !slug) return;
    try {
        const list = JSON.parse(window.sessionStorage.getItem(BROKEN_STORAGE_KEY) || '[]');
        if (!Array.isArray(list)) return;
        const next = list.filter((item) => !String(item).startsWith(`${slug}@`));
        window.sessionStorage.setItem(BROKEN_STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Ignore blocked sessionStorage.
    }
}

export function onThemeRegistered(callback) {
    registeredCallbacks.push(callback);
    return () => {
        registeredCallbacks = registeredCallbacks.filter((cb) => cb !== callback);
    };
}

export function registerThemeDefinition(def) {
    if (!def || typeof def !== 'object') {
        throw new Error('registerTheme() expects a theme definition object.');
    }

    const id = typeof def.id === 'string' ? def.id.trim() : '';
    const api = def.api;

    if (!id) {
        throw new Error('Theme definition is missing a valid "id".');
    }
    if (api !== THEME_API_VERSION) {
        throw new Error(`Theme "${id}" targets API v${api}, but this panel supports API v${THEME_API_VERSION}.`);
    }
    if (themeRegistry.expectedSlug && id !== themeRegistry.expectedSlug) {
        throw new Error(`Theme bundle registered "${id}", expected "${themeRegistry.expectedSlug}".`);
    }

    const layouts = {};
    if (def.layouts && typeof def.layouts === 'object') {
        if (def.layouts.authenticated) {
            layouts.authenticated = markRaw(def.layouts.authenticated);
        }
        if (def.layouts.guest) {
            layouts.guest = markRaw(def.layouts.guest);
        }
    }

    const pages = {};
    if (def.pages && typeof def.pages === 'object') {
        Object.entries(def.pages).forEach(([key, comp]) => {
            const normalized = normalizePageKey(key);
            if (normalized && comp) {
                pages[normalized] = markRaw(comp);
            }
        });
    }

    themeRegistry.activeSlug = id;
    themeRegistry.layouts = layouts;
    themeRegistry.pages = pages;
    themeRegistry.setupFn = typeof def.setup === 'function' ? def.setup : null;
    themeRegistry.rawDef = markRaw(def);
    themeRegistry.status = 'ready';
    themeRegistry.fallbackReason = null;

    registeredCallbacks.forEach((cb) => {
        try {
            cb(def);
        } catch {
            // Listener failures must not break registration.
        }
    });
}

export function getLayoutOverride(name) {
    if (themeRegistry.status !== 'ready') return null;
    return themeRegistry.layouts[name] || null;
}

export function getPageOverride(inertiaComponentName) {
    if (themeRegistry.status !== 'ready') return null;
    const normalized = normalizePageKey(inertiaComponentName);
    return themeRegistry.pages[normalized] || null;
}

function reportThemeFailure(slug, reason) {
    if (typeof window === 'undefined' || !slug || slug === 'default') return;
    const dedupeKey = `${slug}:${reason}`;
    if (reportedErrors.has(dedupeKey)) return;
    reportedErrors.add(dedupeKey);

    try {
        const ziggy = typeof Ziggy !== 'undefined' ? Ziggy : globalThis.Ziggy;
        const token = ziggy?.defaults?.token;
        if (!token || typeof route !== 'function' || !route().has('settings.appearance.themes.report')) {
            return;
        }
        const url = route('settings.appearance.themes.report', { token, theme: slug });
        window.axios?.post(url, { error: String(reason).slice(0, 500) }).catch(() => {});
    } catch {
        // Best-effort diagnostics only.
    }
}

/**
 * Immediately disarm any custom theme CSS/JS, restore the built-in default
 * layout & user's saved color mode, mark this release broken for the session,
 * and report the failure to the server.
 */
export function triggerThemeFallback(reason, { slug = null, release = null, report = true } = {}) {
    const failedSlug = slug || themeRegistry.expectedSlug || themeRegistry.activeSlug;
    const failedRelease = release || themeRegistry.release;
    const message = String(reason || 'Theme failed to load.');

    if (typeof document !== 'undefined') {
        const cssLink = document.getElementById('dpanel-theme-css');
        if (cssLink) {
            cssLink.disabled = true;
            cssLink.remove();
        }
        const jsScript = document.getElementById('dpanel-theme-js');
        if (jsScript) {
            jsScript.remove();
        }
        document.documentElement.dataset.dpTheme = 'default';
        delete document.documentElement.dataset.dpForcedMode;
    }

    if (piniaInstance) {
        try {
            usePanelStore(piniaInstance).setForcedColorMode(null);
        } catch {
            // Store may not be active yet.
        }
    }

    themeRegistry.activeSlug = 'default';
    themeRegistry.layouts = {};
    themeRegistry.pages = {};
    themeRegistry.setupFn = null;
    themeRegistry.rawDef = null;
    themeRegistry.status = 'fallback';
    themeRegistry.fallbackReason = message;
    themeRegistry.noticeDismissed = false;

    if (failedSlug && failedSlug !== 'default') {
        markBroken(failedSlug, failedRelease);
        if (report) {
            reportThemeFailure(failedSlug, message);
        }
    }
}

export function dismissFallbackNotice() {
    themeRegistry.noticeDismissed = true;
}
