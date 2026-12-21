import './theme.css';
import AuthenticatedLayout from './layouts/AuthenticatedLayout.vue';
import GuestLayout from './layouts/GuestLayout.vue';
import Dashboard from './pages/Dashboard.vue';

window.DPanel.registerTheme({
    id: 'jupiter-modern',
    api: 1,
    layouts: {
        authenticated: AuthenticatedLayout,
        guest: GuestLayout,
    },
    pages: {
        dashboard: Dashboard,
    },
});
