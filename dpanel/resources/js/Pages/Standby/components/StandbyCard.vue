<script setup>
// One copy kept here: how far it follows, and its takeover.
import axios from 'axios';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePanelApi } from '@/composables/usePanelApi';
import ServerPair from './ServerPair.vue';
import TakeOverDialog from './TakeOverDialog.vue';

const props = defineProps({
    copy: { type: Object, required: true },
    connection: { type: Object, default: null },
});
const emit = defineEmits(['changed']);
const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);

const busy = ref(false);
const error = ref('');
const takingOver = ref(false);
const health = computed(() => props.copy.health || {});

const state = computed(() => {
    const { status } = props.copy;
    if (status === 'failed') return 'failed';
    if (status === 'promoting' || status === 'promoted') return status;
    if (status === 'setting_up' || health.value.phase === 'seeding') return health.value.error ? 'broken' : 'copying';
    if (health.value.phase === 'unknown') return 'unknown';
    if (health.value.error || health.value.database?.broken) return 'broken';
    return health.value.connected ? 'following' : 'disconnected';
});
const tone = computed(() => ({
    following: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300',
    promoted: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300',
    failed: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-300',
    broken: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-300',
    disconnected: 'bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300',
    unknown: 'bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300',
}[state.value] ?? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300'));

const link = computed(() => ({ following: 'live', copying: 'copying', promoting: 'copying', promoted: 'ended', failed: 'broken', broken: 'broken' }[state.value] ?? 'paused'));
const following = computed(() => ['following', 'disconnected', 'broken'].includes(state.value) && props.copy.status === 'running');
const canTakeOver = computed(() => props.copy.status === 'running' && Boolean(health.value.complete));
const databaseText = computed(() => {
    const database = health.value.database;
    if (!database) return t('standby.noDatabase');
    if (!database.running) return t('standby.databaseStopped');
    return database.lag_seconds ? t('standby.databaseBehind', { count: database.lag_seconds }) : t('standby.databaseCurrent');
});
const figures = computed(() => [
    { label: t('standby.database'), value: databaseText.value, warn: Boolean(health.value.database && (!health.value.database.running || health.value.database.lag_seconds)) },
    { label: t('standby.filesAt'), value: when(health.value.files_at) },
    { label: t('standby.filesEvery'), value: props.copy.files_every < 60 ? t('standby.seconds', { count: props.copy.files_every }) : t('standby.minutes', { count: Math.round(props.copy.files_every / 60) }) },
    ...(props.copy.main_down_since ? [{ label: t('standby.downSince'), value: when(props.copy.main_down_since), warn: true }] : []),
]);
const problems = computed(() => [...new Set([health.value.error, health.value.connection_error, health.value.database?.error, health.value.files_warning, props.copy.message].filter(Boolean))]);
const when = (iso) => (iso ? new Date(iso).toLocaleString([], { dateStyle: 'medium', timeStyle: 'medium' }) : '—');

const run = async (call) => {
    busy.value = true;
    error.value = '';
    try {
        await call();
        emit('changed');
    } catch (e) {
        error.value = errorMessage(e, t('standby.failed'));
    } finally {
        busy.value = false;
    }
};
const rebuild = () => {
    if (window.confirm(t('standby.rebuildConfirm', { domain: props.copy.domain }))) run(() => axios.post(panelRoute('standby.rebuild', { copy: props.copy.id })));
};
const allowBinlog = () => {
    if (window.confirm(t('standby.binlogConfirm'))) run(() => axios.post(panelRoute('standby.rebuild', { copy: props.copy.id }), { enable_binlog: true }));
};
const remove = () => {
    if (window.confirm(t('standby.removeConfirm', { domain: props.copy.domain }))) run(() => axios.delete(panelRoute('standby.destroy', { copy: props.copy.id })));
};
const onTakeOver = () => { takingOver.value = false; emit('changed'); };
const secondary = 'rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-200/60 hover:text-slate-900 disabled:opacity-50 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white';
</script>

<template>
    <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="space-y-5 p-5">
            <div class="flex flex-wrap items-center gap-3">
                <h3 class="min-w-0 flex-1 truncate text-base font-semibold text-slate-900 dark:text-slate-100">{{ copy.domain }}</h3>
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="tone">{{ t(`standby.state.${state}`) }}</span>
            </div>

            <ServerPair :main-name="connection?.name" :link="link" :active="copy.status === 'promoted' ? 'here' : 'main'" />

            <div v-if="copy.status === 'promoted'" class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200">
                <p>{{ t('standby.afterTakeOver', { when: when(copy.promoted_at) }) }}</p>
                <p v-if="copy.fence_pending" class="mt-1 font-semibold">{{ t('standby.fencePending') }}</p>
            </div>
            <div v-if="problems.length" class="space-y-1 rounded-xl px-4 py-3 text-sm" :class="['failed', 'broken'].includes(state) ? 'bg-red-50 text-red-800 dark:bg-red-500/10 dark:text-red-200' : 'bg-slate-50 text-slate-700 dark:bg-slate-800/60 dark:text-slate-300'">
                <p v-for="problem in problems" :key="problem" class="break-words">{{ problem }}</p>
            </div>
            <p v-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>
        </div>

        <dl v-if="following" class="grid grid-cols-2 gap-x-6 gap-y-4 border-t border-slate-100 px-5 py-4 lg:flex lg:gap-x-12 dark:border-slate-800">
            <div v-for="item in figures" :key="item.label" class="min-w-0">
                <dt class="text-xs text-slate-500 dark:text-slate-400">{{ item.label }}</dt>
                <dd class="mt-0.5 text-sm font-medium" :class="item.warn ? 'text-amber-700 dark:text-amber-300' : 'text-slate-900 dark:text-slate-100'">{{ item.value }}</dd>
            </div>
        </dl>

        <footer v-if="copy.status !== 'promoting'" class="flex flex-wrap items-center gap-1 border-t border-slate-100 bg-slate-50/70 px-3 py-2.5 dark:border-slate-800 dark:bg-slate-950/40">
            <button v-if="['running', 'failed'].includes(copy.status)" type="button" :disabled="busy" :class="secondary" @click="rebuild"><i class="bi bi-arrow-repeat mr-1.5"></i>{{ copy.status === 'failed' ? t('standby.tryAgain') : t('standby.rebuild') }}</button>
            <button v-if="copy.status === 'failed'" type="button" :disabled="busy" :class="secondary" @click="allowBinlog"><i class="bi bi-journal-check mr-1.5"></i>{{ t('standby.allowBinlog') }}</button>
            <button type="button" :disabled="busy" :class="secondary" @click="remove"><i class="bi bi-trash3 mr-1.5"></i>{{ t('standby.remove') }}</button>
            <button v-if="canTakeOver" type="button" :disabled="busy" class="ml-auto rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50" @click="takingOver = true"><i class="bi bi-arrow-left-right mr-1.5"></i>{{ t('standby.takeOver') }}</button>
        </footer>
        <TakeOverDialog :show="takingOver" :copy="copy" :connected="Boolean(health.connected)" @close="takingOver = false" @done="onTakeOver" />
    </article>
</template>
