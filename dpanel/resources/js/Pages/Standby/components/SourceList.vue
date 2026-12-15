<script setup>
// This panel's websites that another dPanel keeps a standby copy of.
import axios from 'axios';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePanelApi } from '@/composables/usePanelApi';

defineProps({ sources: { type: Array, default: () => [] } });
const emit = defineEmits(['changed']);
const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);

const busy = ref(null);
const error = ref('');

const run = async (source, question, call) => {
    if (!window.confirm(question)) return;
    busy.value = source.id;
    error.value = '';
    try {
        await call();
        emit('changed');
    } catch (e) {
        error.value = errorMessage(e, t('standby.failed'));
    } finally {
        busy.value = null;
    }
};
const reopen = (source) => run(source, t('standby.reopenConfirm', { domain: source.domain }), () => axios.post(panelRoute('standby.sources.reopen', { source: source.id })));
const close = (source) => run(source, t('standby.closeConfirm', { domain: source.domain }), () => axios.delete(panelRoute('standby.sources.close', { source: source.id })));
const button = 'rounded-lg border border-slate-200 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800';
</script>

<template>
    <section>
        <h2 class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ t('standby.copiedElsewhere') }}</h2>
        <p v-if="error" class="mb-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>
        <ul class="divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            <li v-for="source in sources" :key="source.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5 text-sm">
                <i class="bi text-lg" :class="source.fenced_at ? 'bi-lock-fill text-amber-500' : 'bi-broadcast text-emerald-500'" aria-hidden="true"></i>
                <div class="min-w-0 flex-1 basis-48">
                    <p class="truncate font-semibold text-slate-900 dark:text-slate-100">{{ source.domain }}</p>
                    <p :class="source.fenced_at ? 'text-amber-700 dark:text-amber-300' : 'text-slate-500 dark:text-slate-400'">{{ source.fenced_at ? t('standby.sourceFenced', { name: source.standby_name || '—' }) : t('standby.sourceCopied', { name: source.standby_name || '—' }) }}</p>
                </div>
                <button v-if="source.fenced_at" type="button" :disabled="busy === source.id" :class="button" @click="reopen(source)">{{ t('standby.reopen') }}</button>
                <button v-if="!source.closed_at" type="button" :disabled="busy === source.id" :class="button" @click="close(source)">{{ t('standby.close') }}</button>
            </li>
        </ul>
    </section>
</template>
