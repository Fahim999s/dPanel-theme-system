<script setup>
// What to back up, and the start of that backup.
import axios from 'axios';
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import Offcanvas from '@/Components/Offcanvas.vue';
import { usePanelApi } from '@/composables/usePanelApi';

defineProps({
    show: { type: Boolean, default: false },
    websites: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'started']);
const { t } = useI18n();
const { panelRoute } = usePanelApi(t);

const form = useForm({ filter: 'all', content: 'all', website_id: '' });
const scopes = computed(() => [
    { value: 'all', icon: 'bi-hdd-stack', label: t('backups.index.allWebsites'), hint: t('backups.index.allWebsitesHint') },
    { value: 'website', icon: 'bi-globe2', label: t('backups.index.websiteWise'), hint: t('backups.index.websiteWiseHint') },
]);
const contents = computed(() => [
    { value: 'all', icon: 'bi-archive', label: t('backups.index.content.all'), hint: t('backups.index.content.allHint') },
    { value: 'files', icon: 'bi-folder2-open', label: t('backups.index.content.files'), hint: t('backups.index.content.filesHint') },
    { value: 'database', icon: 'bi-database', label: t('backups.index.content.database'), hint: t('backups.index.content.databaseHint') },
]);
const pickScope = (value) => {
    form.filter = value;
    if (value === 'all') form.website_id = '';
};

const submit = async () => {
    form.processing = true;
    form.clearErrors();
    try {
        const { data } = await axios.post(panelRoute('backups.run'), form.data(), { headers: { Accept: 'application/json' } });
        emit('started', data);
    } catch (error) {
        const data = error.response?.data;
        Object.entries(data?.errors || {}).forEach(([field, messages]) => form.setError(field, [messages].flat()[0]));
        if (!data?.errors) form.setError('request', data?.message || t('backups.index.runFailed'));
    } finally {
        form.processing = false;
    }
};
const choice = (selected) => ['relative flex rounded-xl border p-4 text-left transition', selected
    ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-500 dark:bg-indigo-500/10'
    : 'border-slate-200 hover:border-slate-300 dark:border-slate-700 dark:hover:border-slate-600'];
</script>

<template>
    <Offcanvas :show="show" max-width="34rem" :title="t('backups.index.createTitle')" :subtitle="t('backups.index.createAHelp')" @close="emit('close')">
        <form class="space-y-7" @submit.prevent="submit">
            <fieldset>
                <legend class="text-sm font-semibold">{{ t('backups.index.filter') }}</legend>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <button v-for="item in scopes" :key="item.value" type="button" :aria-pressed="form.filter === item.value" :class="[choice(form.filter === item.value), 'items-center gap-3']" @click="pickScope(item.value)">
                        <i class="bi text-xl" :class="[item.icon, form.filter === item.value ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-400']"></i>
                        <span><span class="block text-sm font-semibold">{{ item.label }}</span><span class="block text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span></span>
                    </button>
                </div>
                <label v-if="form.filter === 'website'" class="mt-4 block text-sm font-medium">{{ t('backups.index.selectDomain') }}
                    <select v-model="form.website_id" required :disabled="!websites.length" class="mt-1.5 w-full rounded-xl border-slate-200 text-sm font-normal focus:border-indigo-500 focus:ring-indigo-500 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800">
                        <option value="" disabled>{{ websites.length ? t('backups.index.chooseWebsite') : t('backups.index.noDomain') }}</option>
                        <option v-for="website in websites" :key="website.id" :value="website.id">{{ website.domain }}</option>
                    </select>
                    <span class="mt-1.5 block text-xs font-normal text-slate-500 dark:text-slate-400">{{ t('backups.index.aliasNote') }}</span>
                </label>
            </fieldset>

            <fieldset>
                <legend class="text-sm font-semibold">{{ t('backups.index.content.title') }}</legend>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <button v-for="item in contents" :key="item.value" type="button" :aria-pressed="form.content === item.value" :class="[choice(form.content === item.value), 'flex-col']" @click="form.content = item.value">
                        <i class="bi text-xl" :class="[item.icon, form.content === item.value ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-400']"></i>
                        <span class="mt-2 text-sm font-semibold">{{ item.label }}</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
                    </button>
                </div>
            </fieldset>

            <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">
                <i18n-t keypath="backups.index.fullNote" scope="global"><template #file><span class="font-mono">backup-*.tar.gz</span></template></i18n-t>
            </p>
            <p v-for="message in form.errors" :key="message" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ message }}</p>
            <button type="submit" :disabled="form.processing || (form.filter === 'website' && !form.website_id)" class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                {{ form.processing ? t('backups.index.running') : t('backups.index.runNow') }}
            </button>
        </form>
    </Offcanvas>
</template>
