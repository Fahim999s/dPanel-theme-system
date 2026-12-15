<script setup>
// Every backup run as a row that opens to its archives.
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePanelApi } from '@/composables/usePanelApi';
import { bytesToLabel, downloadToken } from './backupFormat';

const props = defineProps({
    runs: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    deleting: { type: String, default: '' },
    restoring: { type: String, default: '' },
});
defineEmits(['create', 'delete', 'restore']);
const { t } = useI18n();
const { panelRoute } = usePanelApi(t);

// The newest run starts open; after that the user decides.
const open = ref(new Set());
let touched = false;
watch(() => props.runs[0]?.name, (name) => { if (name && !touched) open.value = new Set([name]); }, { immediate: true });
const toggle = (name) => {
    touched = true;
    const next = new Set(open.value);
    if (!next.delete(name)) next.add(name);
    open.value = next;
};
const when = (value) => (value ? new Date(value.replace(' ', 'T')).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '—');
</script>

<template>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div v-if="!runs.length" class="px-6 py-14 text-center">
            <template v-if="loading">
                <i class="bi bi-arrow-repeat inline-block animate-spin text-2xl text-slate-400"></i>
                <p class="mt-2 text-sm text-slate-500">{{ t('backups.index.loading') }}</p>
            </template>
            <template v-else>
                <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-indigo-50 text-2xl text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-300"><i class="bi bi-archive"></i></span>
                <h2 class="mt-4 font-semibold text-slate-900 dark:text-slate-100">{{ t('backups.index.empty') }}</h2>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500 dark:text-slate-400">{{ t('backups.index.emptyHelp') }}</p>
                <button type="button" class="mt-5 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700" @click="$emit('create')"><i class="bi bi-plus-lg mr-1.5"></i>{{ t('backups.index.new') }}</button>
            </template>
        </div>

        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
            <li v-for="run in runs" :key="run.name">
                <div class="flex items-center gap-3 px-4 py-3 sm:px-5">
                    <button type="button" class="flex min-w-0 flex-1 items-center gap-4 text-left" :aria-expanded="open.has(run.name)" @click="toggle(run.name)">
                        <i class="bi bi-chevron-right text-xs text-slate-400 transition-transform" :class="open.has(run.name) && 'rotate-90'" aria-hidden="true"></i>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ when(run.created_at) }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ t('backups.index.fileCount', { n: run.file_count || 0 }) }} · <span class="font-mono">{{ run.name }}</span></span>
                        </span>
                        <span class="shrink-0 text-sm font-medium tabular-nums text-slate-700 dark:text-slate-300">{{ bytesToLabel(run.total_size_bytes) }}</span>
                    </button>
                    <button type="button" :disabled="deleting !== ''" class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-50 dark:hover:bg-red-500/10 dark:hover:text-red-400" :title="t('backups.index.deleteRun')" :aria-label="t('backups.index.deleteRun')" @click="$emit('delete', run.name)">
                        <i class="bi" :class="deleting === run.name ? 'bi-arrow-repeat animate-spin' : 'bi-trash3'"></i>
                    </button>
                </div>
                <ul v-if="open.has(run.name)" class="divide-y divide-slate-200/70 border-t border-slate-100 bg-slate-50/70 dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-950/40">
                    <li v-for="file in run.files || []" :key="file.name" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5 pl-11 pr-4 sm:pl-12 sm:pr-5">
                        <i class="bi text-slate-400" :class="file.restorable ? 'bi-globe2' : 'bi-file-earmark-zip'" aria-hidden="true"></i>
                        <div class="min-w-0 flex-1 basis-48">
                            <p class="truncate text-sm font-medium text-slate-800 dark:text-slate-200">{{ file.label || file.name }}</p>
                            <p v-if="file.label && file.label !== file.name" class="truncate font-mono text-xs text-slate-400" :title="file.name">{{ file.name }}</p>
                        </div>
                        <span class="text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ bytesToLabel(file.size_bytes) }}</span>
                        <div class="flex gap-2">
                            <button v-if="file.restorable" type="button" :disabled="restoring !== ''" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-indigo-300 hover:text-indigo-700 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-indigo-500 dark:hover:text-indigo-300" @click="$emit('restore', run.name, file)">
                                <i class="bi bi-arrow-counterclockwise mr-1"></i>{{ restoring === `${run.name}:${file.name}` ? t('backups.index.restoringShort') : t('backups.index.restore') }}
                            </button>
                            <a :href="panelRoute('backups.download', { run: run.name, encoded: downloadToken(file.name) })" download class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-indigo-300 hover:text-indigo-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-indigo-500 dark:hover:text-indigo-300"><i class="bi bi-download mr-1"></i>{{ t('backups.index.download') }}</a>
                        </div>
                    </li>
                </ul>
            </li>
        </ul>
    </section>
</template>
