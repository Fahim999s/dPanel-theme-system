# dPanel Theme Development Guide (Theme API v1)

dPanel includes an uploadable `.zip` theme system under **Settings → Appearance**. Administrators can upload, update, enable/disable, set a server-wide default, and delete themes, while every signed-in user can choose their own preferred theme (or follow the server default). The built-in `default` theme is always preserved as an automatic fallback.

---

## 1. How Themes Work (Three Levels)

A single theme package can use any combination of three optional layers (at least one of `entry.css` or `entry.js` is required):

| Layer | Provided by | What it changes |
|---|---|---|
| **Skin (CSS)** | `entry.css` (`dist/theme.css`) | Overrides dPanel's `--dp-*` Tailwind colour/font tokens and adds custom CSS to re-skin all 400+ panel pages without editing page templates. |
| **Layouts (Vue)** | `entry.js` (`layouts.authenticated`, `layouts.guest`) | Replaces the authenticated shell (sidebar, topbar, footer) and/or the public login/auth shell (`GuestLayout`). |
| **Page Overrides (Vue)** | `entry.js` (`pages.dashboard`, `pages.*`) | Replaces specific Inertia pages (for example, a cPanel-style icon-grid dashboard via `pages.dashboard`) while keeping all other panel pages untouched. |

---

## 2. Quick Start with the Starter Kit

A ready-to-build starter kit lives in `dpanel/theme-kit/`.

```bash
cp -r dpanel/theme-kit my-theme
cd my-theme/starter
npm install
npm run pack
```

What this does:
1. `npm run build` compiles `src/index.js` + `src/theme.css` with Vite (IIFE library mode) into `dist/theme.js` and `dist/theme.css`, sharing dPanel's Vue, Inertia, and `vue-i18n` runtimes via `window.DPanel`.
2. `scripts/pack.mjs` validates `theme.json`, checks for forbidden files, and builds `release/<id>-<version>.zip` using Node's built-in `zlib` (no external `zip` binary needed; works on Linux, macOS, Windows, and Termux).
3. Sign in to dPanel as an **Admin**, open **System → Appearance**, upload the `.zip`, and click **Use this theme**.

---

## 3. Package Structure & `theme.json`

### Archive layout

`theme.json` must live either at the archive root or inside a single top-level wrapper folder (e.g. `my-theme-1.0.0/theme.json`).

```text
aurora-1.0.0.zip
├── theme.json            # Required manifest (<= 64 KB)
├── screenshot.png        # Optional preview card image (<= 1 MB, recommended 1200x750)
├── dist/
│   ├── theme.css         # Optional stylesheet (Skin)
│   ├── theme.js          # Optional pre-built IIFE JS bundle (Layouts / Pages)
│   └── assets/           # Optional fonts, images, icons referenced via relative URLs
├── README.md             # Optional
└── LICENSE               # Optional
```

### `theme.json` schema (strict — unknown keys are rejected)

```json
{
  "id": "aurora-glass",
  "name": "Aurora Glass",
  "version": "1.0.0",
  "api": 1,
  "panel": ">=0.7.0",
  "description": "A calm glass-style theme with an icon-grid dashboard.",
  "author": "Your Name",
  "homepage": "https://example.com",
  "license": "MIT",
  "screenshot": "screenshot.png",
  "color_modes": ["light", "dark"],
  "entry": {
    "css": "dist/theme.css",
    "js": "dist/theme.js"
  },
  "provides": [
    "skin",
    "layouts.authenticated",
    "layouts.guest",
    "pages.dashboard"
  ]
}
```

| Field | Required | Rules |
|---|---|---|
| `id` | Yes | 2–63 chars matching `^[a-z0-9][a-z0-9-]{1,62}$`. Cannot be reserved (`default`, `staging`, `assets`, `api`, `system`, `themes`, `admin`). Re-uploading the same `id` updates the installed theme in place. |
| `name` | Yes | Display name, 1–80 chars, cannot contain `<` or `>`. |
| `version` | Yes | SemVer (`1.0.0`, `1.2.0-beta.1`), max 32 chars. |
| `api` | Yes | Integer matching the panel's supported Theme API version (currently `1`). |
| `panel` | No | Version constraint matched against dPanel's `config('app.version')` (currently `0.7`), e.g. `">=0.7.0"` or `">=0.7 <2.0"`. Omit to allow any dPanel version supporting the same `api`. |
| `description` | No | Up to 500 chars. |
| `author` | No | Up to 100 chars. |
| `homepage` | No | Valid `https://` or `http://` URL (max 255 chars). |
| `license` | No | License string (e.g. `MIT`), max 64 chars. |
| `screenshot` | No | Safe relative path to a `png`, `jpg`, `jpeg`, `webp`, `gif`, or `avif` image (<= 1 MB). |
| `color_modes` | No | Non-empty list of `"light"` and/or `"dark"`. Defaults to `["light", "dark"]`. |
| `entry` | Yes | Object with optional `css` (`.css`) and/or `js` (`.js`/`.mjs`) relative paths. At least one must be provided and must exist in the `.zip`. |
| `provides` | No | Capabilities shown as badges on the Appearance page: `"skin"`, `"layouts.authenticated"`, `"layouts.guest"`, `"pages.dashboard"`, or `"pages.<ComponentName>"`. |

---

## 4. Design Tokens & Styling (`theme.css`)

dPanel maps all 16 Tailwind colour families used across the panel to CSS custom properties defined in `dpanel/resources/css/theme-tokens.css`.

### Colour token format (RGB channels)

Every colour variable stores **space-separated RGB channels** (`R G B`) so Tailwind opacity modifiers such as `bg-slate-900/60` and `border-indigo-500/40` continue to work automatically.

Supported palettes (shades `50`, `100`, `200`, `300`, `400`, `500`, `600`, `700`, `800`, `900`, `950`):

- Neutrals: `slate`, `gray`
- Accents & status: `blue`, `indigo`, `violet`, `purple`, `sky`, `cyan`, `teal`, `emerald`, `green`, `amber`, `orange`, `red`, `rose`, `pink`

Typography & branding variables:

- `--dp-font-sans` — primary sans-serif font family (default: `'Figtree'`).
- `--brand-color` — set by **Settings → Branding** on `<html>` (read-only signal you can respect for scrollbars or accent bars).

### Example `src/theme.css`

```css
@tailwind components;
@tailwind utilities;

:root {
    --dp-font-sans: 'Inter';
    --dp-slate-50: 250 250 252;
    --dp-slate-100: 244 244 248;
    --dp-indigo-600: 14 165 233;
}

.dark {
    --dp-slate-900: 11 16 30;
    --dp-slate-950: 5 8 18;
}
```

### Important Tailwind rules

1. **Always use `dpanel/theme-kit/tailwind-preset.js`** in your theme's `tailwind.config.js`. It configures `darkMode: 'class'`, shares the exact `--dp-*` colour mapping, and sets **`corePlugins: { preflight: false }`** so your theme CSS never resets dPanel's built-in base styles or form controls.
2. **Never include `@tailwind base;`** in `theme.css` — only `@tailwind components;` and `@tailwind utilities;`.
3. **Single color-mode themes:** If `theme.json` sets `"color_modes": ["dark"]` (or `["light"]`), dPanel temporarily locks `<html class="dark">` while your theme is active and hides the light/dark toggle — **without overwriting `localStorage['dpanel-theme']`**. When the user switches back to `default`, their personal light/dark choice is preserved.

---

## 5. `window.DPanel` Theme SDK (API v1)

dPanel exposes a frozen global SDK on `window.DPanel` before your `theme.js` script executes. TypeScript declarations are provided in `dpanel/theme-kit/types/dpanel-theme.d.ts`.

### 5.1 Vite build configuration (IIFE + externals)

Your theme **must not** bundle a second copy of Vue, Inertia, or `vue-i18n`. Configure Vite in library mode with `formats: ['iife']` and map those modules to `window.DPanel` globals:

```js
build: {
    lib: {
        entry: resolve(__dirname, 'src/index.js'),
        name: 'DPanelThemeBundle',
        formats: ['iife'],
        fileName: () => 'theme.js',
    },
    rollupOptions: {
        external: ['vue', '@inertiajs/vue3', 'vue-i18n'],
        output: {
            globals: {
                vue: 'DPanel.Vue',
                '@inertiajs/vue3': 'DPanel.inertia',
                'vue-i18n': 'DPanel.i18n',
            },
        },
    },
}
```

With this configuration, your Vue SFCs can use normal ES imports (`import { ref, computed } from 'vue'`, `import { Link, Head } from '@inertiajs/vue3'`, `import { useI18n } from 'vue-i18n'`).

### 5.2 `DPanel.registerTheme(definition)`

Every `entry.js` bundle must synchronously call `window.DPanel.registerTheme(...)` when evaluated (within 5 seconds):

```js
window.DPanel.registerTheme({
    id: 'aurora-glass',        // Must match theme.json "id"
    api: 1,                    // Must match window.DPanel.apiVersion
    layouts: {
        authenticated: MyAppLayout,   // Optional: replaces AuthenticatedLayout
        guest: MyGuestLayout,         // Optional: replaces GuestLayout (Login/Auth)
    },
    pages: {
        dashboard: MyDashboardPage,   // Optional: alias for 'Dashboard/Dashboard'
        // 'Websites/Index': MySites, // Any Inertia page component name works too
    },
    setup({ app, pinia }) {           // Optional: runs once before Vue mounts
        // app.component('MyBadge', MyBadge);
    },
});
```

Built-in page aliases:
- `dashboard` → `Dashboard/Dashboard`
- `login` → `Auth/Login`

### 5.3 Reusable `DPanel.components`

Access via `const { SidebarNav, TopbarProfileMenu, ... } = window.DPanel.components;`:

| Component | Purpose |
|---|---|
| `ApplicationLogo` | Renders server/reseller branding logo (respects Settings → Branding) |
| `SidebarNav` | Ready-made collapsible navigation tree (`:collapsed="boolean"`) |
| `TopbarProfileMenu` | Account dropdown with 2FA status, profile/security/appearance links, dark-mode toggle (`:show-theme-toggle`), and logout |
| `ImpersonationBanner` | Admin-impersonation warning banner with "Back to Admin" action |
| `ColorModeToggle` | Light/dark toggle button (auto-hides on single color-mode themes) |
| `LanguageSwitch` | Panel language picker (`en`, `bn`, `hi`, `ar`, `zh`) |
| `Dropdown` / `DropdownLink` | Accessible dropdown menu primitives |
| `Modal` | Accessible modal dialog (`:show`, `maxWidth`, `@close`) |
| `FloatingTaskQueue` | Background server-task progress widget |

### 5.4 Reusable `DPanel.composables`

Access via `const { usePanelMenu, usePanelRoute, ... } = window.DPanel.composables;`:

| Composable | Returned API |
|---|---|
| `usePanelRoute()` | `{ panelRoute(name, params?), panelToken, isRouteActive(routeName) }` — automatically prepends the active `/dpt{token}` prefix! Always use `panelRoute()` instead of hardcoding `/dashboard` or `/websites`. |
| `usePanelMenu()` | `{ menuItems, visibleMenu, sectionLabel, resolveItemRouteName, isItemActive }` — filtered by the user's roles, permissions, installed features (e.g. Docker), and OS capabilities. |
| `useBranding()` | `{ appName, appVersion, brandColor, logoUrl }` |
| `useColorMode()` | `{ colorMode, isDark, canToggle, forcedMode, toggle, setMode }` |
| `usePanelAuth()` | `{ user, roles, permissions, impersonation, hasRole, hasPermission }` |
| `usePanelNotifications(pollMs?)` | `{ notifications, unreadCount, fetchNotifications, markAsRead, markAllAsRead, clearNotifications, startPolling, stopPolling }` |

### 5.5 Layout slot requirements

- **`layouts.authenticated`** must render `<slot name="header" />` (optional fallback heading when absent) and the default `<slot />` (where every panel page renders). Also include `<ImpersonationBanner />` so admins viewing as a customer can return cleanly.
- **`layouts.guest`** must render `<slot />` (where `Login`, `Register`, `ForgotPassword`, `TwoFactorChallenge`, etc. render).

---

## 6. Asset URLs, Caching & Reload Behavior

- Theme files are stored outside `public/` in `storage/app/themes/{slug}/` and served publicly via `ThemeAssetController` at:
  `/themes/{slug}/{version}-{checksum8}/{path}`
  (where `checksum8` is the first 8 hex characters of the uploaded `.zip` SHA-256).
- Because the release tag includes both `version` and `checksum8`:
  - Current release assets are served with `Cache-Control: public, max-age=31536000, immutable`.
  - Re-uploading even the same `version` with modified CSS/JS generates a new URL and busts browser/proxy caches immediately.
  - Relative URLs inside `theme.css` (e.g. `url('./assets/font.woff2')`) automatically resolve under the same `{version}-{checksum8}` prefix.
- `public/sw.js` (Service Worker) explicitly bypasses `/themes/` so uploaded theme assets are never pinned in the SW cache.
- Switching themes in **Settings → Appearance** performs a full `window.location.reload()` so the previous theme's CSS and JS are cleanly evicted from memory.

---

## 7. Security & Package Inspection Rules

Every uploaded `.zip` is scanned by `App\Services\Themes\ThemePackageInspector` before any file is installed:

- **Admin-only uploads:** Only users with `role:admin` can upload, update, enable/disable, delete, or change the server default theme.
- **Size & zip-bomb limits** (configurable in `config/dpanel.php`):
  - Archive size ≤ 20 MB
  - Total extracted size ≤ 100 MB (enforced during streaming, not trusting ZIP headers alone)
  - File count ≤ 2,000
  - Compression ratio ≤ 100:1 for entries > 1 MB
  - Screenshot ≤ 1 MB
- **Path traversal & symlink blocks:** Entries containing `..`, leading `/` or `\`, drive letters (`C:`), control/NUL bytes, or Unix symlinks (`S_IFLNK`) are rejected. Post-extraction `realpath()` checks guarantee containment.
- **Strict extension allowlist:**
  `json`, `css`, `js`, `mjs`, `map`, `png`, `jpg`, `jpeg`, `webp`, `gif`, `avif`, `svg`, `ico`, `woff`, `woff2`, `ttf`, `otf`, `txt`, `md` (plus extensionless `LICENSE`, `README`, `NOTICE`, `CHANGELOG`).
- **Blocked files & double extensions:** `.php*`, `.phtml`, `.phar`, `.sh`, `.bash`, `.py`, `.pl`, `.rb`, `.cgi`, `.exe`, `.htaccess`, `.user.ini`, `.env` — checked across **all dot-separated filename segments** (so `shell.php.png` is rejected). macOS `__MACOSX/` and `.DS_Store` entries are safely ignored.
- **Content inspection:** Rejects `<?php`, `<?=`, `#!` shebangs, and active SVG payloads (`<script`, `<foreignObject`, `on*=`, `javascript:`, `vbscript:`). SVG files are also served with `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox`.
- **Same-origin JS trust:** Because `theme.js` executes inside the panel's browser origin with the signed-in user's permissions, only install themes from trusted authors and verify the SHA-256 checksum displayed during packing.

---

## 8. Error Handling, Automatic Fallback & Debugging

dPanel protects users from broken themes at four layers:

1. **Server-side (`ThemeResolver`):** Disabled, deleted, API-mismatched, panel-version-mismatched, or missing-file themes automatically resolve to the server default → built-in `default`.
2. **Script/CSS load guard (`loader.js`):** If `theme.css` or `theme.js` fails to load, throws during evaluation, registers the wrong `id`/`api`, or does not call `registerTheme()` within 5 seconds, dPanel removes the theme `<link>`/`<script>` and falls back to `default`.
3. **Runtime error boundary (`ThemeBoundary.vue`):** Any Vue render/setup/lifecycle exception inside a theme layout or page override is caught by `onErrorCaptured`, switches immediately to the built-in default layout/page, marks `<slug>@<release>` broken in `sessionStorage` for the current tab, and reports the error to `POST /dpt{token}/settings/appearance/themes/{slug}/report` so Admins see it under **Last reported error** in **Settings → Appearance**.
4. **Emergency Safe Mode:** Append `?theme=default` to any panel URL (e.g. `/dpt<token>/settings/appearance?theme=default` or `/login?theme=default`) to force the built-in default theme unconditionally.

---

## 9. Versioning & Updating Themes

- Keep the same `id` in `theme.json`, bump `version` (e.g. `1.0.0` → `1.1.0`), run `npm run pack`, and upload the new `.zip` in **Settings → Appearance**.
- dPanel atomically swaps the new files into `storage/app/themes/{slug}/` (rolling back to the previous version if anything fails), clears `last_error`, and generates a fresh `{version}-{checksum8}` release tag.
- All users who had selected that theme immediately receive the updated version on their next page load.

---

## 10. Pre-Release QA Checklist

Before shipping or sharing a theme `.zip`:

- [ ] `npm run pack` completes cleanly with zero forbidden-file warnings.
- [ ] Uploads and installs as Admin; re-uploading updates in place without errors.
- [ ] Tested on **Login** (`GuestLayout`), **Dashboard** (`pages.dashboard` if overridden), **Websites**, **Settings → Appearance**, and **Profile** pages.
- [ ] Tested in both **Light** and **Dark** color modes (or verified single-mode lock does not overwrite `localStorage['dpanel-theme']` after switching back to `default`).
- [ ] Tested on mobile viewport (`375px` width) — sidebar drawer opens/closes cleanly.
- [ ] Tested with multiple languages (`en`, `bn`, and RTL `ar`) — all text uses `t(...)` or panel props, no overflow.
- [ ] Tested as a non-admin user (only permitted menu items appear via `usePanelMenu()`).
- [ ] Verified `?theme=default` safe mode works cleanly.
- [ ] Verified deleting the theme resets affected users cleanly back to `default`.
