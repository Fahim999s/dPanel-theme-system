<script setup>
// One card with a few figures side by side: [{ label, value, hint, tone }].
defineProps({ items: { type: Array, required: true } });
const tones = { good: 'text-emerald-600 dark:text-emerald-400', warn: 'text-amber-600 dark:text-amber-400', bad: 'text-red-600 dark:text-red-400' };
</script>

<template>
    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 shadow-sm lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-800">
        <div v-for="item in items" :key="item.label" class="min-w-0 bg-white px-5 py-4 dark:bg-slate-900">
            <dt class="truncate text-xs font-medium text-slate-500 dark:text-slate-400">{{ item.label }}</dt>
            <dd class="mt-1 text-base font-semibold sm:text-xl tabular-nums" :class="tones[item.tone] ?? 'text-slate-900 dark:text-slate-100'" :title="String(item.value)">{{ item.value }}</dd>
            <dd v-if="item.hint" class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" :title="item.hint">{{ item.hint }}</dd>
        </div>
    </dl>
</template>
