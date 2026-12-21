# dPanel Theme Starter Kit

A minimal, ready-to-build starter template for creating dPanel themes (folder-based under `dpanel/themes/<slug>/` or uploadable `.zip`).

## Quick Start

```bash
cp -r dpanel/themes/_kit/starter dpanel/themes/my-theme
cd dpanel/themes/my-theme
```

Update `tailwind.config.js` (`../_kit/tailwind-preset.js`), `package.json` (`node ../_kit/pack.mjs`), and `theme.json` (`"id": "my-theme"`), then build:

```bash
npm install
npm run build      # Immediately activates in Settings → Appearance!
npm run pack       # Also creates release/my-theme-1.0.0.zip for upload/distribution
```

This builds `dist/theme.css` + `dist/theme.js` (IIFE, sharing dPanel's Vue, Inertia and vue-i18n via `window.DPanel`) and optionally packs a validated archive at `release/<id>-<version>.zip`.

For the full specification, design tokens (`--dp-*`), `window.DPanel` SDK API, security checks, and QA checklist, see [docs/theme-development.md](../../../../docs/theme-development.md).
