// Dengrweb shared UI as custom elements. No build step and no dependencies.
//
//   <dengr-apps>      grid button that opens the list of services
//   <dengr-services>  the same list, placed directly on the page
//   <dengr-signin>    "Sign in with Dengrweb Accounts" button
//
// Each element keeps its styles in a shadow root, so it looks the same on every site.

/** The services shown everywhere. Edit this list to add or change a service. */
export const services = [
    { key: 'search', name: 'Search', description: 'Find what matters', url: 'https://dengrweb.com', logo: 'https://dengrweb.com/pwa/icon-192.png', color: '#0c6650' },
    { key: 'accounts', name: 'Accounts', description: 'Your profile and sign-in', url: 'https://accounts.dengrweb.com', icon: 'accounts', color: '#059669' },
    { key: 'webmaster', name: 'Webmaster', description: 'Get your site indexed', url: 'https://webmaster.dengrweb.com', icon: 'chart', color: '#0d9488' },
    { key: 'ads', name: 'Ads', description: 'Advertise or earn', url: 'https://ads.dengrweb.com', icon: 'ads', color: '#d97706' },
    { key: 'panel', name: 'dPanel', description: 'Hosting control panel', url: 'https://dpanel.dengrweb.com', icon: 'panel', color: '#2563eb' },
    { key: 'lazytime', name: 'LazyTime', description: 'Watch and share videos', url: 'https://lazytime.dengrweb.com', icon: 'video', color: '#dc2626' },
    { key: 'about', name: 'About', description: 'Software solutions', url: 'https://about.dengrweb.com', icon: 'code', color: '#7c3aed' },
];

// 24x24 stroke icons (lucide style). Each value is the inner SVG markup.
export const icons = {
    ads: '<path d="M11 6a13 13 0 0 0 8.4-2.8A1 1 0 0 1 21 4v12a1 1 0 0 1-1.6.8A13 13 0 0 0 11 14H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z"/><path d="M6 14a12 12 0 0 0 2.4 7.2 2 2 0 0 0 3.2-2.4A8 8 0 0 1 10 14M8 6v8"/>',
    accounts: '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
    panel: '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12Z"/>',
    cloud: '<path d="M17.5 19a4.5 4.5 0 0 0 0-9 6 6 0 0 0-11.7 1.5A4 4 0 0 0 6 19Z"/>',
    shop: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>',
    docs: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
    chart: '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
    code: '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
    video: '<rect x="2" y="5" width="20" height="14" rx="3"/><path d="m10 9.5 4.5 2.5-4.5 2.5Z"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    grid: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    close: '<path d="M18 6 6 18M6 6l12 12"/>',
};

const CSS = `
:host { display: inline-block; font-family: inherit; --line: #e2e8f0; --soft: #f8fafc; --hover: #f1f5f9; --ink: #0f172a; --name: #334155; --muted: #64748b; --panel: #fff; --current: rgb(236 253 245 / .7); --current-line: #a7f3d0; --tile-mix: 12%; --tile-ink: 100%; }
:host([hidden]) { display: none; }
:host(dengr-services), :host([block]) { display: block; }
.dark { --line: #334155; --soft: rgb(30 41 59 / .6); --hover: #1e293b; --ink: #f1f5f9; --name: #e2e8f0; --muted: #94a3b8; --panel: #0b1220; --current: rgb(2 44 34 / .35); --current-line: rgb(6 78 59 / .7); --tile-mix: 22%; --tile-ink: 55%; }
* { box-sizing: border-box; }
button { font: inherit; cursor: pointer; }
:focus-visible { outline: 2px solid #10b981; outline-offset: 2px; }
svg { fill: none; stroke: currentColor; stroke-width: 1.75; stroke-linecap: round; stroke-linejoin: round; }

.trigger { display: inline-flex; width: 2.25rem; height: 2.25rem; align-items: center; justify-content: center; padding: 0; border: 1px solid var(--line); border-radius: 99px; background: transparent; color: var(--muted); transition: background-color .15s, color .15s; }
.trigger:hover, .trigger[aria-expanded=true] { background: var(--hover); color: var(--name); }
.trigger svg { width: 15px; height: 15px; fill: currentColor; stroke: none; }

dialog { position: fixed; inset: 0 0 0 auto; width: min(100%, 24rem); max-width: none; height: 100%; max-height: none; margin: 0; padding: 0; border: 0; background: var(--panel); color: var(--ink); box-shadow: -20px 0 50px rgb(15 23 42 / .18); }
dialog[open] { display: flex; flex-direction: column; animation: slide .3s cubic-bezier(.32, .72, 0, 1); }
dialog:focus { outline: none; }
dialog::backdrop { background: rgb(15 23 42 / .45); backdrop-filter: blur(2px); animation: fade .25s; }
@keyframes slide { from { transform: translateX(100%); } }
@keyframes fade { from { opacity: 0; } }
header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; border-bottom: 1px solid var(--line); padding: 1.25rem 1.5rem; }
h2 { margin: 0; font-size: 1rem; font-weight: 600; line-height: 1.5rem; }
.close { display: inline-flex; width: 2rem; height: 2rem; flex-shrink: 0; align-items: center; justify-content: center; padding: 0; border: 0; border-radius: .5rem; background: transparent; color: var(--muted); }
.close:hover { background: var(--hover); color: var(--ink); }
.close svg { width: 16px; height: 16px; stroke-width: 2; }
.body { flex: 1; overflow-y: auto; padding: 1rem; }

ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(6.5rem, 1fr)); gap: .5rem; margin: 0; padding: 0; list-style: none; }
.tile { display: flex; height: 100%; flex-direction: column; align-items: center; gap: .5rem; border: 1px solid transparent; border-radius: .75rem; padding: 1rem .5rem; text-align: center; text-decoration: none; color: inherit; transition: background-color .15s, border-color .15s; }
.tile:hover { border-color: var(--line); background: var(--soft); }
.tile[aria-current] { border-color: var(--current-line); background: var(--current); }
.icon { display: inline-flex; width: 2.75rem; height: 2.75rem; align-items: center; justify-content: center; overflow: hidden; border-radius: .75rem; background: color-mix(in srgb, var(--tile) var(--tile-mix), transparent); color: color-mix(in srgb, var(--tile) var(--tile-ink), white); font-size: .875rem; font-weight: 700; transition: transform .15s; }
.tile:hover .icon { transform: scale(1.05); }
.icon svg { width: 22px; height: 22px; }
.icon img { width: 100%; height: 100%; object-fit: cover; }
.name { font-size: .75rem; font-weight: 600; color: var(--name); }
.desc { font-size: .6875rem; line-height: 1.35; color: var(--muted); }
.empty { margin: 0; padding: 2rem 0; text-align: center; font-size: .875rem; color: var(--muted); }

.signin { display: inline-flex; min-height: 2.75rem; align-items: center; justify-content: center; gap: .625rem; border-radius: .75rem; background: linear-gradient(90deg, #34d399, #22d3ee); padding: 0 1.25rem; font-size: .875rem; font-weight: 600; color: #022c22; text-decoration: none; box-shadow: 0 10px 25px -10px rgb(16 185 129 / .6); transition: filter .15s; }
:host([block]) .signin { display: flex; }
.signin:hover { filter: brightness(1.06); }
.mark { display: inline-flex; width: 1.5rem; height: 1.5rem; align-items: center; justify-content: center; border-radius: 99px; background: rgb(255 255 255 / .55); }
.mark svg { width: 14px; height: 14px; stroke-width: 2; }
@media (prefers-reduced-motion: reduce) { *, dialog[open], dialog::backdrop { animation: none; transition: none; } }
`;

/** Creates an element. Text is always set as text, never as HTML. */
const el = (tag, attributes = {}, ...children) => {
    const node = document.createElement(tag);
    for (const [name, value] of Object.entries(attributes)) if (value != null) node.setAttribute(name, value);
    node.append(...children.filter((child) => child != null));
    return node;
};
const svg = (name) => {
    const holder = document.createElement('template');
    holder.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icons[name]}</svg>`;
    return holder.content.firstChild;
};
/** An http(s) URL, or null. Keeps javascript: links out of lists loaded from elsewhere. */
const webUrl = (value) => {
    try {
        const url = new URL(value, location.href);
        return /^https?:$/.test(url.protocol) ? url : null;
    } catch {
        return null;
    }
};
const initials = (name) => name.split(/\s+/).map((word) => word[0] ?? '').join('').slice(0, 2).toUpperCase();

const tile = (service) => {
    const url = webUrl(service.url);
    if (!url || !service.name) return null;
    const logo = service.logo && webUrl(service.logo);
    const icon = el('span', { class: 'icon' }, logo ? el('img', { src: logo.href, alt: '' }) : Object.hasOwn(icons, service.icon ?? '') ? svg(service.icon) : initials(service.name));
    icon.style.setProperty('--tile', service.color || '#64748b');
    return el('li', {}, el('a', { class: 'tile', href: url.href, 'aria-current': url.origin === location.origin ? 'page' : null },
        icon, el('span', { class: 'name' }, service.name), service.description ? el('span', { class: 'desc' }, service.description) : null));
};

// Lists loaded with src="" are fetched once per page, however many elements use them.
const loaded = new Map();
const load = (src) => {
    if (!loaded.has(src)) {
        loaded.set(src, fetch(src, { credentials: 'omit' }).then((response) => (response.ok ? response.json() : null)).then((list) => (Array.isArray(list) ? list : null)).catch(() => null));
    }
    return loaded.get(src);
};

// On a server there is no HTMLElement. Importing this file there must still work.
class DengrElement extends (globalThis.HTMLElement ?? class {}) {
    #root;
    #watcher;

    connectedCallback() {
        if (!this.#root) {
            // A property set before this file loaded would hide the setter below.
            if (Object.hasOwn(this, 'services')) {
                const value = this.services;
                delete this.services;
                this.services = value;
            }
            this.#root = el('div');
            this.attachShadow({ mode: 'open' }).append(el('style', {}, CSS), this.#root);
        }
        this.#watcher = new MutationObserver(() => this.#theme());
        this.#watcher.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });
        this.update();
    }

    disconnectedCallback() {
        this.#watcher?.disconnect();
    }

    attributeChangedCallback() {
        if (this.#root && this.isConnected) this.update();
    }

    /** theme="light|dark|system", or follow the page: class="dark" or data-theme="dark" on <html>. */
    #theme() {
        const page = document.documentElement;
        const theme = this.getAttribute('theme');
        const dark = theme === 'system' ? matchMedia('(prefers-color-scheme: dark)').matches : theme ? theme === 'dark' : page.classList.contains('dark') || page.dataset.theme === 'dark';
        this.#root.classList.toggle('dark', dark);
    }

    update() {
        this.#theme();
        this.#root.replaceChildren(...this.render());
    }
}

class ServiceList extends DengrElement {
    #own = null;
    #fetched = null;

    /** Set a list from JavaScript. null goes back to src="" or the built-in list. */
    set services(list) {
        this.#own = Array.isArray(list) ? list : null;
        this.fill();
    }

    get services() {
        return this.#own ?? this.#fetched ?? services;
    }

    update() {
        super.update();
        const src = this.getAttribute('src');
        this.#fetched = null;
        this.fill();
        // Until the list arrives, or if it cannot be loaded, the built-in list is shown.
        if (src) load(src).then((list) => {
            if (this.getAttribute('src') !== src) return;
            this.#fetched = list;
            this.fill();
        });
    }

    fill() {
        const tiles = this.services.map(tile).filter(Boolean);
        this.shadowRoot?.querySelector('.list')?.replaceChildren(tiles.length ? el('ul', {}, ...tiles) : el('p', { class: 'empty' }, 'No services yet.'));
    }
}

class DengrServices extends ServiceList {
    static observedAttributes = ['src', 'theme'];

    render() {
        return [el('div', { class: 'list' })];
    }
}

class DengrApps extends ServiceList {
    static observedAttributes = ['src', 'theme', 'heading', 'label'];
    #overflow = '';

    render() {
        const heading = this.getAttribute('heading') ?? 'Services';
        const trigger = el('button', { type: 'button', class: 'trigger', part: 'trigger', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', 'aria-label': this.getAttribute('label') ?? 'Open services' }, svg('grid'));
        const close = el('button', { type: 'button', class: 'close', 'aria-label': 'Close' }, svg('close'));
        const dialog = el('dialog', { 'aria-label': heading, tabindex: '-1' },
            el('header', {}, el('h2', {}, heading), close), el('div', { class: 'body list' }));
        trigger.addEventListener('click', () => this.open());
        close.addEventListener('click', () => dialog.close());
        // A click on the backdrop reports the dialog itself as its target.
        dialog.addEventListener('click', (event) => event.target === dialog && dialog.close());
        dialog.addEventListener('close', () => this.#closed());
        this.#release();
        return [trigger, dialog];
    }

    open() {
        const dialog = this.shadowRoot?.querySelector('dialog');
        if (!dialog || dialog.open) return;
        // Still locked when reopened before the last close event arrived.
        if (!this.#locked) this.#overflow = document.documentElement.style.overflow;
        this.#locked = true;
        document.documentElement.style.overflow = 'hidden';
        this.shadowRoot.querySelector('.trigger').setAttribute('aria-expanded', 'true');
        dialog.showModal();
        dialog.focus();
    }

    close() {
        this.shadowRoot?.querySelector('dialog')?.close();
    }

    disconnectedCallback() {
        super.disconnectedCallback();
        this.#release();
    }

    #locked = false;
    #release() {
        if (this.#locked) document.documentElement.style.overflow = this.#overflow;
        this.#locked = false;
    }

    #closed() {
        // The event comes a moment after closing. By then the panel may be open again.
        if (this.shadowRoot.querySelector('dialog').open) return;
        this.#release();
        this.shadowRoot.querySelector('.trigger').setAttribute('aria-expanded', 'false');
    }
}

class DengrSignin extends DengrElement {
    static observedAttributes = ['href', 'label', 'theme'];

    render() {
        // /auth/dauth/redirect is the route the dengrweb/dauth Laravel package adds.
        const url = webUrl(this.getAttribute('href') ?? '/auth/dauth/redirect');
        return [el('a', { class: 'signin', part: 'button', href: url?.href }, el('span', { class: 'mark' }, svg('accounts')), el('span', {}, this.getAttribute('label') ?? 'Sign in with Dengrweb Accounts'))];
    }
}

if (globalThis.customElements) {
    for (const [name, element] of [['dengr-apps', DengrApps], ['dengr-services', DengrServices], ['dengr-signin', DengrSignin]]) {
        if (!customElements.get(name)) customElements.define(name, element);
    }
}
