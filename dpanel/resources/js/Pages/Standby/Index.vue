<script setup>
// Backups → Standby servers (admin): live copies of another dPanel's websites
// kept here, ready to take over, and this panel's websites another one copies.
// Backend: StandbyController, StandbyService; the copying itself is dRust's.
import axios from 'axios';
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useAutoRefresh } from '@/composables/useAutoRefresh';
import { usePanelApi } from '@/composables/usePanelApi';
import BackupTabs from '../Backups/components/BackupTabs.vue';
import AddStandbyDrawer from './components/AddStandbyDrawer.vue';
import SourceList from './components/SourceList.vue';
import StandbyCard from './components/StandbyCard.vue';
import StandbyIntro from './components/StandbyIntro.vue';

const props = defineProps({
    copies: { type: Array, default: () => [] },
    sources: { type: Array, default: () => [] },
    connections: { type: Array, default: () => [] },
});

const { t } = useI18n();
const { panelRoute } = usePanelApi(t);
const state = ref({ copies: props.copies, sources: props.sources, connections: props.connections });
const adding = ref(false);
const usable = computed(() => state.value.connections.filter((connection) => connection.can_push));

const refresh = async () => {
    try {
        const { data } = await axios.get(panelRoute('standby.status'));
        state.value = data;
    } catch {
        // The next poll tries again.
    }
};
onMounted(refresh);
// Often while a copy here is being followed; otherwise only now and then, for
// what another panel changes (a copy it makes of a website of this server).
const following = () => state.value.copies.some((copy) => !['promoted', 'failed'].includes(copy.status));
useAutoRefresh(refresh, () => (following() ? 6000 : 20000));

const onCreated = () => { adding.value = false; refresh(); };
</script>

<template>
    <Head :title="t('standby.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ t('standby.title') }}</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ t('standby.subtitle') }}</p>
                </div>
                <button v-if="usable.length" type="button" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700" @click="adding = true"><i class="bi bi-plus-lg mr-1.5"></i>{{ t('standby.add') }}</button>
                <Link v-else :href="panelRoute('migrations.dpanel')" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700"><i class="bi bi-link-45deg mr-1.5"></i>{{ t('standby.linkPanel') }}</Link>
            </div>
        </template>

        <div class="space-y-6">
            <BackupTabs active="standby" />

            <StandbyIntro v-if="!state.copies.length" :linked="usable.length > 0" />
            <section v-else>
                <h2 class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ t('standby.copiesHere') }}</h2>
                <div class="space-y-4">
                    <StandbyCard v-for="copy in state.copies" :key="copy.id" :copy="copy" :connection="state.connections.find((item) => item.id === copy.connection_id)" @changed="refresh" />
                </div>
            </section>

            <SourceList v-if="state.sources.length" :sources="state.sources" @changed="refresh" />

            <p class="flex items-start gap-2 text-sm text-slate-500 dark:text-slate-400"><i class="bi bi-info-circle mt-px" aria-hidden="true"></i>{{ t('standby.notABackup') }}</p>
        </div>

        <AddStandbyDrawer :show="adding" :connections="usable" @close="adding = false" @created="onCreated" />
    </AuthenticatedLayout>
</template>
