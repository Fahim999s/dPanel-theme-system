<script setup>
// Picks a website of a linked panel and starts its standby copy here.
import axios from 'axios';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import Offcanvas from '@/Components/Offcanvas.vue';
import { usePanelApi } from '@/composables/usePanelApi';

const props = defineProps({
    show: { type: Boolean, default: false },
    // Only the linked panels whose token may be used for this.
    connections: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'created']);
const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);

const busy = ref(false);
const loading = ref(false);
const error = ref('');
const websites = ref([]);
const form = reactive({ connection_id: null, domain: '', files_every: 60, ssh_host: '', ssh_port: null, enable_binlog: false, replace_existing: false });

const site = computed(() => websites.value.find((item) => item.domain === form.domain) ?? null);

const loadWebsites = async () => {
    websites.value = [];
    form.domain = '';
    if (!form.connection_id) return;
    loading.value = true;
    error.value = '';
    const wanted = form.connection_id;
    try {
        const { data } = await axios.get(panelRoute('standby.websites', { connection: wanted }));
        if (wanted === form.connection_id) websites.value = data.websites;
    } catch (e) {
        error.value = errorMessage(e, t('standby.failed'));
    } finally {
        loading.value = false;
    }
};
watch(() => form.connection_id, loadWebsites);
watch(() => form.domain, () => { form.replace_existing = false; });

// Opened again: the list may have changed (a copy was added or removed).
watch(() => props.show, (show) => {
    if (!show) return;
    error.value = '';
    if (form.connection_id) loadWebsites();
    else form.connection_id = props.connections[0]?.id ?? null;
});

const submit = async () => {
    busy.value = true;
    error.value = '';
    try {
        await axios.post(panelRoute('standby.store'), { ...form, ssh_host: form.ssh_host || null, ssh_port: form.ssh_port || null });
        form.domain = '';
        emit('created');
    } catch (e) {
        error.value = errorMessage(e, t('standby.failed'));
    } finally {
        busy.value = false;
    }
};

const label = 'block text-sm font-medium text-slate-700 dark:text-slate-200';
const field = 'mt-1.5 w-full rounded-xl border-slate-200 text-sm font-normal text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100';
</script>

<template>
    <Offcanvas :show="show" max-width="32rem" :title="t('standby.add')" :subtitle="t('standby.subtitle')" @close="emit('close')">
        <form class="space-y-5" @submit.prevent="submit">
            <label :class="label">{{ t('standby.mainServer') }}
                <select v-model="form.connection_id" :class="field">
                    <option v-for="connection in connections" :key="connection.id" :value="connection.id">{{ connection.name }}</option>
                </select>
            </label>
            <label :class="label">{{ t('standby.website') }}
                <select v-model="form.domain" required :disabled="loading" :class="field">
                    <option value="" disabled>{{ loading ? t('common.loading') : t('standby.pickWebsite') }}</option>
                    <option v-for="item in websites" :key="item.domain" :value="item.domain" :disabled="item.has_copy">{{ item.domain }}{{ item.has_copy ? ` (${t('standby.hasCopy')})` : '' }}</option>
                </select>
            </label>
            <label v-if="site?.exists_here" class="flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-500/10 dark:text-red-200">
                <input v-model="form.replace_existing" type="checkbox" class="mt-0.5 rounded border-red-300 text-red-600 focus:ring-red-500" /><span>{{ t('standby.replaceExisting', { domain: site.domain }) }}</span>
            </label>

            <fieldset>
                <legend :class="label">{{ t('standby.filesEvery') }}</legend>
                <div class="mt-1.5 grid grid-cols-5 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                    <label v-for="seconds in [15, 30, 60, 300, 900]" :key="seconds" class="cursor-pointer border-l border-slate-200 px-1 py-2 text-center text-xs font-medium first:border-l-0 focus-within:ring-2 focus-within:ring-inset focus-within:ring-indigo-500 dark:border-slate-700" :class="form.files_every === seconds ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'">
                        <input v-model="form.files_every" type="radio" :value="seconds" class="sr-only" />{{ seconds < 60 ? t('standby.seconds', { count: seconds }) : t('standby.minutes', { count: seconds / 60 }) }}
                    </label>
                </div>
            </fieldset>

            <div class="grid grid-cols-[minmax(0,1fr)_6.5rem] gap-3">
                <label :class="label">{{ t('standby.sshHost') }}<input v-model.trim="form.ssh_host" type="text" autocomplete="off" :placeholder="t('standby.sshHostAuto')" :class="field" /></label>
                <label :class="label">{{ t('standby.sshPort') }}<input v-model.number="form.ssh_port" type="number" min="1" max="65535" :placeholder="t('standby.auto')" :class="field" /></label>
            </div>
            <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300">
                <input v-model="form.enable_binlog" type="checkbox" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" /><span>{{ t('standby.enableBinlog') }}</span>
            </label>

            <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>
            <button type="submit" :disabled="busy || !form.domain || (site?.exists_here && !form.replace_existing)" class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">{{ t('standby.start') }}</button>
        </form>
    </Offcanvas>
</template>
