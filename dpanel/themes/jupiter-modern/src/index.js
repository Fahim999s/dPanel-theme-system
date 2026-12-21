import './theme.css';
import AdminLayout from './layouts/AdminLayout.vue';
import ResellerLayout from './layouts/ResellerLayout.vue';
import UserLayout from './layouts/UserLayout.vue';
import JupiterShell from './layouts/JupiterShell.vue';
import GuestLayout from './layouts/GuestLayout.vue';
import LegalLayout from './layouts/LegalLayout.vue';

// WHMCS-style auto-discovery: drop ANY `<Folder>/<Page>.vue` inside `src/pages/`
// and it immediately overrides that exact dPanel page with full backend props.
const pages = window.DPanel.helpers.collectPages(
    import.meta.glob('./pages/**/*.vue', { eager: true }),
);

window.DPanel.registerTheme({
    id: 'jupiter-modern',
    api: 1,
    layouts: {
        admin: AdminLayout,
        reseller: ResellerLayout,
        user: UserLayout,
        authenticated: JupiterShell,
        guest: GuestLayout,
        legal: LegalLayout,
    },
    pages,
});
