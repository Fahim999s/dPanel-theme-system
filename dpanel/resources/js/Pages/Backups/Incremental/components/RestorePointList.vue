<script setup>
// Each website with its newest restore point; opens to all of them.
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { usePanelApi } from '@/composables/usePanelApi';
import { bytesToLabel } from '../../components/backupFormat';

defineProps({
    websites: { type: Array, default: () => [] },
    configured: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
});
defineEmits(['run']);
const { t } = useI18n();
const { panelRoute } = usePanelApi(t);
const open = ref(null);
const bytes = (value) => (value === null || value === undefined ? '—' : bytesToLabel(value));
const when = (value) => (value ? new Date(value).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '—');
</script>

<template>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <header class="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t('incrementalBackups.restorePoints') }}</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ t('incrementalBackups.restorePointsHelp') }}</p>
        </header>
        <p v-if="!configured" class="flex flex-col items-center gap-3 px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
            <span class="grid h-14 w-14 place-items-center rounded-2xl bg-indigo-50 text-2xl text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-300"><i class="bi bi-clock-history"></i></span>{{ t('incrementalBackups.notConfiguredUser') }}
        </p>
        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
            <li v-for="website in websites" :key="website.id">
                <div class="flex items-center gap-3 px-5 py-3">
                    <button type="button" :disabled="!website.restore_points.length" class="flex min-w-0 flex-1 items-center gap-4 text-left" :aria-expanded="open === website.id" @click="open = open === website.id ? null : website.id">
                        <i class="bi bi-chevron-right text-xs text-slate-400 transition-transform" :class="[open === website.id && 'rotate-90', !website.restore_points.length && 'opacity-0']" aria-hidden="true"></i>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ website.domain }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ website.restore_points.length ? when(website.restore_points[0].taken_at) : t('incrementalBackups.noPoints') }}</span>
                        </span>
                        <span v-if="website.restore_points.length" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ website.restore_points.length }}</span>
                    </button>
                    <button type="button" :disabled="busy" class="shrink-0 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-indigo-300 hover:text-indigo-700 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:border-indigo-500 dark:hover:text-indigo-300" @click="$emit('run', website.id)">{{ t('incrementalBackups.backUpNow') }}</button>
                </div>
                <div v-if="open === website.id" class="overflow-x-auto border-t border-slate-100 bg-slate-50/70 px-5 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                    <table class="w-full min-w-[32rem] text-left text-sm">
                        <thead class="text-xs text-slate-500 dark:text-slate-400">
                            <tr><th class="py-2 font-medium">{{ t('incrementalBackups.taken') }}</th><th class="py-2 font-medium">{{ t('incrementalBackups.added') }}</th><th class="py-2 font-medium">{{ t('incrementalBackups.size') }}</th><th class="py-2 font-medium">ID</th><th></th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            <tr v-for="point in website.restore_points" :key="point.id">
                                <td class="py-2">{{ when(point.taken_at) }} <i v-if="point.warning" class="bi bi-exclamation-triangle text-amber-500" :title="point.warning"></i></td>
                                <td class="py-2 tabular-nums">{{ bytes(point.data_added) }}</td>
                                <td class="py-2 tabular-nums">{{ bytes(point.total_bytes) }}</td>
                                <td class="py-2 font-mono text-xs text-slate-500">{{ point.short_id }}</td>
                                <td class="py-2 text-right"><Link :href="panelRoute('backups.incremental.point', { website: website.id, snapshot: point.id })" class="text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ t('incrementalBackups.restore') }}</Link></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </li>
        </ul>
    </section>
</template>
