<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useAutoRefresh } from '@/composables/useAutoRefresh';
import BackupTabs from './components/BackupTabs.vue';
import CreateBackupDrawer from './components/CreateBackupDrawer.vue';
import RestoreProgress from './components/RestoreProgress.vue';
import RunList from './components/RunList.vue';
import StatStrip from './components/StatStrip.vue';
import { bytesToLabel, downloadToken } from './components/backupFormat';
import { restoreStepLabel } from './components/restoreSteps';

const { t } = useI18n();

const props = defineProps({
    // Server-wide storage/SCP/schedule settings are shown to admins only.
    isAdmin: { type: Boolean, default: false },
    backupRoot: { type: String, default: '' },
    retentionDays: { type: Number, default: 7 },
    backupSchedule: { type: Object, default: () => ({ enabled: true, time: '02:30' }) },
    storageDriver: { type: String, default: 'local' },
    remoteUpload: { type: Object, default: () => ({ enabled: false, host: '', path: '', user: '', port: '22' }) },
    scpStatus: { type: Object, default: () => ({ status: 'never', updated_at: null }) },
    websites: { type: Array, default: () => [] },
    runs: { type: Array, default: () => [] },
    // W6: a new restic key that the admin has not confirmed saving.
    resticKeyAtRisk: { type: Boolean, default: false },
});

const creating = ref(false);
const runs = ref([...props.runs]);
const responseMessage = ref('');
const responseOk = ref(true);
const deletingRun = ref('');
const restoringFile = ref('');
const runsLoading = ref(false);
const batch = ref(null);
let batchPoll = null;
const backupRuns = computed(() => runs.value.filter((run) => /^\d{8}_\d{6}$/.test(String(run?.name ?? ''))));
const when = (value) => new Date(value.replace(' ', 'T')).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
const stats = computed(() => {
    const latest = backupRuns.value[0];
    const files = backupRuns.value.reduce((sum, run) => sum + Number(run.file_count ?? 0), 0);
    return [
        { label: t('backups.index.lastBackup'), value: latest?.created_at ? when(latest.created_at) : t('backups.index.never'), tone: latest ? undefined : 'warn' },
        { label: t('backups.index.totalRuns'), value: backupRuns.value.length, hint: t('backups.index.fileCount', { n: files }) },
        { label: t('backups.index.totalSize'), value: bytesToLabel(backupRuns.value.reduce((sum, run) => sum + Number(run.total_size_bytes ?? 0), 0)) },
        {
            label: t('backups.scp.schedule'),
            value: props.backupSchedule.enabled ? t('backups.index.dailyAt', { time: props.backupSchedule.time }) : t('backups.scp.disabled'),
            hint: t('backups.index.keptFor', { n: props.retentionDays }),
        },
    ];
});

const showError = (error, fallback) => {
    responseOk.value = false;
    responseMessage.value = error.response?.data?.message || fallback;
};

const onStarted = (data) => {
    runs.value = data.runs || runs.value;
    responseOk.value = true;
    responseMessage.value = data.message;
    creating.value = false;
    if (data.queued) startBatchPolling();
};

const deleteRun = async (runName) => {
    if (!confirm(t('backups.index.deleteConfirm', { name: runName }))) return;
    deletingRun.value = runName;
    try {
        const { data } = await axios.delete(route('backups.destroy', runName), { headers: { Accept: 'application/json' } });
        runs.value = data.runs || [];
        responseOk.value = true;
        responseMessage.value = data.message;
    } catch (error) {
        showError(error, t('backups.index.deleteFailed'));
    } finally {
        deletingRun.value = '';
    }
};

// Restore runs on the heavy queue; RestoreProgress shows the steps dRust
// reports, so a failure names the step it died in instead of just "500".
const RESTORE_STORAGE_KEY = 'dpanel.backups.activeRestore';
const restore = ref(null);
let restorePoll = null;

const rememberRestore = (value) => {
    try {
        if (value) window.localStorage.setItem(RESTORE_STORAGE_KEY, JSON.stringify(value));
        else window.localStorage.removeItem(RESTORE_STORAGE_KEY);
    } catch {
        // storage unavailable — progress still shows for this page view
    }
};

const stopRestorePolling = () => {
    if (restorePoll) window.clearInterval(restorePoll);
    restorePoll = null;
};

const pollRestore = async () => {
    const id = restore.value?.id;
    if (!id) return;
    try {
        const { data } = await axios.get(route('backups.restore.status', { restoreId: id }), { headers: { Accept: 'application/json' } });
        restore.value = { ...restore.value, ...data, id };
    } catch (error) {
        if (error.response?.status === 404) {
            restore.value = { ...restore.value, stage: 'failed', message: t('backups.index.statusExpired') };
        }
        return;
    }
    if (['completed', 'failed'].includes(restore.value.stage)) {
        stopRestorePolling();
        restoringFile.value = '';
        rememberRestore(null);
        responseOk.value = restore.value.stage === 'completed';
        responseMessage.value = restore.value.stage === 'completed'
            ? restore.value.message
            : t('backups.index.restoreFailedAt', { step: restoreStepLabel(t, restore.value.failed_step), message: restore.value.message });
    }
};

const startRestorePolling = () => {
    stopRestorePolling();
    pollRestore();
    restorePoll = window.setInterval(pollRestore, 3000);
};

const restoreBackup = async (runName, file) => {
    if (!confirm(t('backups.index.restoreConfirm', { name: file.label || file.name }))) return;
    restoringFile.value = `${runName}:${file.name}`;
    responseMessage.value = '';
    try {
        const { data } = await axios.post(route('backups.restore', { run: runName, encoded: downloadToken(file.name) }), {}, { headers: { Accept: 'application/json' } });
        restore.value = { id: data.restore_id, run: runName, file: file.name, label: file.label || file.name, stage: 'queued', step: 'queued', percent: 0, message: data.message };
        rememberRestore({ id: data.restore_id, run: runName, file: file.name, label: file.label || file.name });
        startRestorePolling();
    } catch (error) {
        restoringFile.value = '';
        showError(error, t('backups.index.restoreStartFailed'));
    }
};

const loadRuns = async () => {
    // Later loads replace the list in place, without the loading row.
    runsLoading.value = runs.value.length === 0;
    try {
        const { data } = await axios.get(route('backups.data'), { headers: { Accept: 'application/json' } });
        runs.value = data.runs || [];
        batch.value = data.batch || null;
        if (batch.value?.message) {
            responseOk.value = batch.value.stage !== 'failed';
            responseMessage.value = batch.value.message;
        }
        if (['completed', 'failed'].includes(batch.value?.stage)) stopBatchPolling();
    } catch (error) {
        showError(error, t('backups.index.listFailed'));
    } finally {
        runsLoading.value = false;
    }
};

const startBatchPolling = () => {
    stopBatchPolling();
    batchPoll = window.setInterval(loadRuns, 4000);
};
const stopBatchPolling = () => {
    if (batchPoll) window.clearInterval(batchPoll);
    batchPoll = null;
};

// Backups that the schedule or another tab makes. Leaves the message on the
// page alone; a batch that is running is followed by the faster poll above.
useAutoRefresh(async () => {
    if (batchPoll || deletingRun.value) return;
    const { data } = await axios.get(route('backups.data'), { headers: { Accept: 'application/json' } });
    if (batchPoll || deletingRun.value) return;
    runs.value = data.runs || [];
    if (['queued', 'running'].includes(data.batch?.stage)) {
        batch.value = data.batch;
        startBatchPolling();
    }
}, 20000);

onMounted(async () => {
    await loadRuns();
    if (['queued', 'running'].includes(batch.value?.stage)) startBatchPolling();
    try {
        const saved = JSON.parse(window.localStorage.getItem(RESTORE_STORAGE_KEY) || 'null');
        if (saved?.id) {
            restore.value = { ...saved, stage: 'queued', percent: 0 };
            restoringFile.value = `${saved.run}:${saved.file}`;
            startRestorePolling();
        }
    } catch {
        // ignore unreadable saved state
    }
});
onBeforeUnmount(() => {
    stopBatchPolling();
    stopRestorePolling();
});
</script>

<template>
    <Head :title="t('backups.index.title')" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ t('backups.index.title') }}</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ t('backups.index.subtitle') }}</p>
                </div>
                <button type="button" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700" @click="creating = true"><i class="bi bi-plus-lg mr-1.5"></i>{{ t('backups.index.new') }}</button>
            </div>
        </template>

        <div class="space-y-5">
            <BackupTabs active="full" />

            <Link v-if="resticKeyAtRisk" :href="route('backups.incremental')" class="flex items-center gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
                <i class="bi bi-key-fill text-lg"></i><span><strong>{{ t('backups.index.keyTitle') }}</strong> {{ t('backups.index.keyHelp') }}</span>
            </Link>
            <div v-if="responseMessage" role="status" class="flex items-start gap-3 whitespace-pre-line rounded-2xl border px-4 py-3 text-sm" :class="responseOk ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200' : 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-500/10 dark:text-red-200'">
                <span class="min-w-0 flex-1 break-words">{{ responseMessage }}<strong v-if="batch && ['queued', 'running'].includes(batch.stage)" class="ml-2 tabular-nums">{{ batch.completed || 0 }}/{{ batch.total || 0 }}</strong></span>
                <button type="button" class="opacity-60 hover:opacity-100" :aria-label="t('backups.index.dismiss')" @click="responseMessage = ''"><i class="bi bi-x-lg"></i></button>
            </div>

            <StatStrip :items="stats" />
            <RestoreProgress v-if="restore" :restore="restore" @dismiss="restore = null" />
            <RunList :runs="backupRuns" :loading="runsLoading" :deleting="deletingRun" :restoring="restoringFile" @create="creating = true" @delete="deleteRun" @restore="restoreBackup" />
        </div>

        <CreateBackupDrawer :show="creating" :websites="websites" @close="creating = false" @started="onStarted" />
    </AuthenticatedLayout>
</template>
