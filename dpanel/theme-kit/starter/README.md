# dPanel Theme Starter Kit

A minimal, ready-to-build starter template for creating uploadable dPanel `.zip` themes.

## Quick Start

```bash
cp -r dpanel/theme-kit my-theme
cd my-theme/starter
npm install
npm run pack
```

This builds `dist/theme.css` + `dist/theme.js` (IIFE, sharing dPanel's Vue, Inertia and vue-i18n via `window.DPanel`) and packs a validated archive at `release/starter-theme-1.0.0.zip`.

Upload the `.zip` file in dPanel under **Settings → Appearance** (Admin account).

For the full specification, design tokens (`--dp-*`), `window.DPanel` SDK API, security checks, and QA checklist, see [docs/theme-development.md](../../../docs/theme-development.md).
