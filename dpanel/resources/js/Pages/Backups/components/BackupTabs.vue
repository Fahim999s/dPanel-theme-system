<script setup>
// The tabs over every page of the Backups area. Leaves out what this server
// or this user does not have, like the side menu does.
import { computed, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { isClosedRoute } from '@/navigation/panelMenu';
import { usePanelApi } from '@/composables/usePanelApi';

const props = defineProps({ active: { type: String, required: true } });
const { t } = useI18n();
const { panelRoute } = usePanelApi(t);
const page = usePage();

const isAdmin = computed(() => (page.props.auth?.roles ?? page.props.auth?.user?.roles ?? []).some((role) => (role?.name ?? role) === 'admin'));
const tabs = computed(() => [
    { id: 'full', route: 'backups.index', icon: 'bi-archive', label: t('incrementalBackups.fullBackups') },
    { id: 'incremental', route: 'backups.incremental', icon: 'bi-clock-history', label: t('incrementalBackups.title') },
    { id: 'standby', route: 'standby.index', icon: 'bi-hdd-network', label: t('standby.title'), admin: true },
    { id: 'storage', route: 'backups.storage.index', icon: 'bi-cloud-arrow-up', label: t('backups.storage.index.title'), admin: true },
].filter((tab) => tab.id === props.active || ((!tab.admin || isAdmin.value) && !isClosedRoute(tab.route, page.props.platform?.closedRoutes ?? []))));

// On a phone the open tab may start outside the row.
const nav = ref(null);
onMounted(() => {
    const tab = nav.value?.querySelector('[aria-current]');
    if (tab) nav.value.scrollLeft = tab.offsetLeft - (nav.value.clientWidth - tab.offsetWidth) / 2;
});
</script>

<template>
    <nav ref="nav" class="relative -mx-1 overflow-x-auto px-1" :aria-label="t('backups.index.title')">
        <div class="flex min-w-max gap-6 border-b border-slate-200 dark:border-slate-800">
            <Link
                v-for="tab in tabs"
                :key="tab.id"
                :href="panelRoute(tab.route)"
                :aria-current="tab.id === active ? 'page' : undefined"
                class="-mb-px flex items-center gap-2 border-b-2 px-1 pb-3 pt-1 text-sm font-medium transition-colors"
                :class="tab.id === active
                    ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300'
                    : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800 dark:text-slate-400 dark:hover:border-slate-600 dark:hover:text-slate-200'"
            >
                <i class="bi" :class="tab.icon" aria-hidden="true"></i>{{ tab.label }}
            </Link>
        </div>
    </nav>
</template>
