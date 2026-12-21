# Jupiter Modern v2.0 — Full-Panel dPanel Theme

A WHMCS / cPanel Jupiter-inspired **full-panel** theme covering **Admin**, **Reseller**, **User**, **Login/Auth**, and **Legal** sectors plus full-panel styling across all 132+ pages.

## Features

- **Full-Panel Skin (`theme.css`)**: Customizes `--dp-surface`, `--dp-slate-*`, `--dp-indigo-*`, `--dp-cyan-*`, `--dp-emerald-*`, `--dp-radius-*`, `--dp-shadow-*`, tables, and form inputs across every page (Light & Dark).
- **3 Sector Layouts + Login & Legal**:
  - `AdminLayout.vue` (Indigo + Cyan Admin Console)
  - `ResellerLayout.vue` (Violet + Amber Reseller Hub)
  - `UserLayout.vue` (Emerald + Cyan Client Portal)
  - `GuestLayout.vue` (Split Hosting Login)
  - `LegalLayout.vue` (Privacy Policy & Terms)
- **WHMCS-Style Page Overrides (`src/pages/**`)**: Auto-discovered via `window.DPanel.helpers.collectPages()`. Includes `Auth/Login.vue`, `Dashboard/Dashboard.vue`, `Reseller/ResellerPanel.vue`, `Users/IndividualUserPanel.vue`, and `Settings/Branding/Index.vue` — drop any other `<Folder>/<Page>.vue` from `docs/theme-pages.md` to redesign it from scratch. Un-overridden or broken pages automatically fall back to `default`.

## How to Use (Unified `dpanel/themes/` Folder)

Everything — source code (`src/`) and built assets (`dist/`) — lives right here in `dpanel/themes/jupiter-modern/`.
dPanel automatically discovers it when you open **Settings → Appearance** (and `ThemeAssetController` strictly serves only `dist/*` and `screenshot.jpg`, never `src/`, `package.json`, or `node_modules/`).

### Rebuild after editing `src/`

```bash
cd dpanel/themes/jupiter-modern
npm install
npm run build      # Rebuilds dist/theme.css & dist/theme.js in place
```

Reload **Settings → Appearance** — dPanel automatically updates the `{version}-{checksum8}` release tag.

### Export a Distributable `.zip`

```bash
cd dpanel/themes/jupiter-modern
npm run pack       # Outputs release/jupiter-modern-2.0.0.zip
```

Upload `release/jupiter-modern-2.0.0.zip` to any other dPanel server under **Settings → Appearance**.
