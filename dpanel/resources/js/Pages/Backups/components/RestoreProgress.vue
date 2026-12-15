<script setup>
// How far a running restore is, step by step.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RESTORE_STEPS, restoreStepLabel } from './restoreSteps';

const props = defineProps({ restore: { type: Object, required: true } });
defineEmits(['dismiss']);
const { t } = useI18n();

const stage = computed(() => props.restore.stage);
const ended = computed(() => ['completed', 'failed'].includes(stage.value));
const percent = computed(() => (stage.value === 'completed' ? 100 : props.restore.percent || 0));
const current = computed(() => {
    if (stage.value === 'completed') return RESTORE_STEPS.length;
    return Math.max(0, RESTORE_STEPS.indexOf(stage.value === 'failed' ? props.restore.failed_step : props.restore.step));
});
const stepState = (index) => {
    if (index < current.value) return 'done';
    if (index === current.value) return stage.value === 'failed' ? 'failed' : 'current';
    return 'pending';
};
const stepStyle = {
    done: ['bi-check-circle-fill', 'text-emerald-600 dark:text-emerald-400'],
    current: ['bi-arrow-repeat animate-spin', 'font-semibold text-indigo-600 dark:text-indigo-400'],
    failed: ['bi-x-circle-fill', 'font-semibold text-red-600 dark:text-red-400'],
    pending: ['bi-circle', 'text-slate-400 dark:text-slate-500'],
};
const badge = computed(() => ({
    completed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300',
    failed: 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-300',
}[stage.value] ?? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300'));
const bar = computed(() => ({ completed: 'bg-emerald-500', failed: 'bg-red-500' }[stage.value] ?? 'bg-indigo-500'));
const stageLabel = computed(() => (['queued', 'running', 'completed', 'failed'].includes(stage.value) ? t(`backups.index.stage.${stage.value}`) : stage.value));
</script>

<template>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="truncate font-semibold text-slate-900 dark:text-slate-100">{{ t('backups.index.restoring', { name: restore.label || restore.file }) }}</h2>
                <p class="truncate font-mono text-xs text-slate-400">{{ restore.run }} / {{ restore.file }}</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium capitalize" :class="badge">{{ stageLabel }}</span>
                <span class="text-sm font-semibold tabular-nums">{{ percent }}%</span>
                <button v-if="ended" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" :aria-label="t('backups.index.dismiss')" @click="$emit('dismiss')"><i class="bi bi-x-lg"></i></button>
            </div>
        </div>
        <div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
            <div class="h-full rounded-full transition-all duration-500" :class="bar" :style="{ width: `${Math.max(2, percent)}%` }"></div>
        </div>
        <ol class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-xs">
            <li v-for="(key, index) in RESTORE_STEPS" :key="key" class="flex items-center gap-1.5" :class="stepStyle[stepState(index)][1]">
                <i class="bi" :class="stepStyle[stepState(index)][0]" aria-hidden="true"></i>{{ restoreStepLabel(t, key) }}
            </li>
        </ol>
        <p v-if="restore.message" class="mt-3 whitespace-pre-line break-words text-xs" :class="stage === 'failed' ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'">{{ restore.message }}</p>
    </section>
</template>
