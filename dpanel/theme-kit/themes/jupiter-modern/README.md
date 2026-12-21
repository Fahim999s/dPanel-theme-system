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
- **WHMCS-Style Page Overrides (`src/pages/**`)**: Auto-discovered via `window.DPanel.helpers.collectPages()`. Includes `Dashboard/Dashboard.vue`, `Reseller/ResellerPanel.vue`, and `Users/IndividualUserPanel.vue` — drop any other `<Folder>/<Page>.vue` from `docs/theme-pages.md` to redesign it from scratch.

## Install Method 1 — Upload `.zip` (Settings → Appearance)

```bash
cd dpanel/theme-kit/themes/jupiter-modern
npm install
npm run pack
```

Upload `release/jupiter-modern-2.0.0.zip` in **System → Appearance**.

## Install Method 2 — WHMCS-Style Direct Folder Drop

Build and copy the folder into `dpanel/storage/app/themes/jupiter-modern/`, then open **System → Appearance** — dPanel auto-discovers it immediately!

```bash
cd dpanel/theme-kit/themes/jupiter-modern
npm install && npm run build
mkdir -p ../../../storage/app/themes/jupiter-modern
cp -r theme.json screenshot.jpg dist ../../../storage/app/themes/jupiter-modern/
```
