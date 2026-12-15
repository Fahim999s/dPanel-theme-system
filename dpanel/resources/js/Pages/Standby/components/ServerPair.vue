<script setup>
// Main server → this server, with the link between them in the copy's state:
// live (moving), paused, broken or ended. `active` is where the website runs.
import { useI18n } from 'vue-i18n';

defineProps({
    mainName: { type: String, default: '' },
    link: { type: String, default: 'live' },
    active: { type: String, default: 'main' }, // main | here
});
const { t } = useI18n();
const line = {
    live: 'text-emerald-500',
    copying: 'text-indigo-500',
    paused: 'text-amber-500',
    broken: 'text-red-500',
    ended: 'text-slate-300 dark:text-slate-600',
};
const node = (on) => (on
    ? 'bg-indigo-600 text-white'
    : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400');
</script>

<template>
    <div class="flex items-start gap-3 sm:items-center sm:gap-4">
        <div class="flex w-24 min-w-0 flex-col items-center gap-2 text-center sm:w-auto sm:flex-row sm:gap-3 sm:text-left">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-lg" :class="node(active === 'main')"><i class="bi bi-hdd-rack" aria-hidden="true"></i></span>
            <div class="min-w-0 max-w-full">
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ t('standby.mainServer') }}</p>
                <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100" :title="mainName">{{ mainName || '—' }}</p>
            </div>
        </div>
        <div class="relative h-11 min-w-10 flex-1 sm:h-4" :class="line[link]" aria-hidden="true">
            <span class="pair-line absolute inset-x-0 top-1/2 h-0.5 -translate-y-1/2" :class="['live', 'copying'].includes(link) && 'pair-line-moving'"></span>
            <i v-if="link === 'broken' || link === 'paused'" class="bi absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 bg-white px-1.5 dark:bg-slate-900" :class="link === 'broken' ? 'bi-x-circle-fill' : 'bi-pause-circle-fill'"></i>
        </div>
        <div class="flex w-24 min-w-0 flex-col items-center gap-2 text-center sm:w-auto sm:flex-row sm:gap-3 sm:text-left">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-lg" :class="node(active === 'here')"><i class="bi bi-hdd-network" aria-hidden="true"></i></span>
            <div class="min-w-0 max-w-full">
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ t('standby.standbyServer') }}</p>
                <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t('standby.thisServer') }}</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pair-line { background-image: linear-gradient(90deg, currentColor 60%, transparent 0); background-size: 12px 2px; }
.pair-line-moving { animation: pair-move 0.9s linear infinite; }
[dir='rtl'] .pair-line-moving { animation-direction: reverse; }
@keyframes pair-move { to { background-position-x: 12px; } }
@media (prefers-reduced-motion: reduce) { .pair-line-moving { animation: none; } }
</style>
