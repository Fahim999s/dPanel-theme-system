import './theme.css';
import AuthenticatedLayout from './layouts/AuthenticatedLayout.vue';
import GuestLayout from './layouts/GuestLayout.vue';

// WHMCS-style page auto-discovery: drop any `<Folder>/<Page>.vue` inside
// `src/pages/` and it automatically overrides that exact dPanel Inertia page.
// See docs/theme-pages.md for all 137 overridable pages and their backend props.
const pages = window.DPanel.helpers.collectPages(
    import.meta.glob('./pages/**/*.vue', { eager: true }),
);

window.DPanel.registerTheme({
    id: 'starter-theme',
    api: 1,
    layouts: {
        authenticated: AuthenticatedLayout,
        // Optional sector-specific layouts:
        // admin: AdminLayout,
        // reseller: ResellerLayout,
        // user: UserLayout,
        guest: GuestLayout,
        // legal: LegalLayout,
    },
    pages,
});
