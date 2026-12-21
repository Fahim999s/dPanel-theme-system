# Jupiter Modern — dPanel Custom Theme

A cPanel Jupiter-inspired modern hosting theme built strictly with dPanel Theme API v1 (`docs/theme-development.md`).

## Features

- **Skin (`theme.css`)**: Indigo + Cyan + Emerald palette mapped onto dPanel's `--dp-*` tokens for both **Light** and **Dark** modes.
- **Authenticated Layout**: Slim collapsible left sidebar, sticky topbar with gradient brand bar, `Ctrl+K` / `⌘K` Quick Jump palette, live notifications dropdown, language switch, and profile menu.
- **Guest Layout**: Split hosting login shell with ambient Indigo/Cyan/Emerald hero and Light/Dark support.
- **Dashboard Override (`pages.dashboard`)**: cPanel Jupiter 2-column layout with collapsible icon-grid tool categories, instant tool filter, General Information card, Account Statistics progress bars, and Admin Server Load & Services panel.

## Build & Pack `.zip`

```bash
cd dpanel/theme-kit/themes/jupiter-modern
npm install
npm run pack
```

Upload `release/jupiter-modern-1.0.0.zip` in dPanel under **System → Appearance** (Admin account).
