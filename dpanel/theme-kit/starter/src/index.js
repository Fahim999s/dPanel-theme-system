import './theme.css';
import AuthenticatedLayout from './layouts/AuthenticatedLayout.vue';
import GuestLayout from './layouts/GuestLayout.vue';
import Dashboard from './pages/Dashboard.vue';

window.DPanel.registerTheme({
    id: 'starter-theme',
    api: 1,
    layouts: {
        authenticated: AuthenticatedLayout,
        guest: GuestLayout,
    },
    pages: {
        // Friendly alias for Inertia's `Dashboard/Dashboard` page component.
        dashboard: Dashboard,
    },
});
