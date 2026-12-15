<script setup>
// The takeover, confirmed by typing the domain.
import axios from 'axios';
import { reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from '@/Components/Modal.vue';
import { usePanelApi } from '@/composables/usePanelApi';

const props = defineProps({
    // Modal only opens when this changes, so the dialog stays mounted.
    show: { type: Boolean, default: false },
    copy: { type: Object, required: true },
    connected: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'done']);
const { t } = useI18n();
const { panelRoute, errorMessage } = usePanelApi(t);

const form = reactive({ confirmation: '', fence: true, force: false });
const busy = ref(false);
const error = ref('');
watch(() => props.show, (show) => {
    if (show) Object.assign(form, { confirmation: '', fence: true, force: false });
    error.value = '';
});

const submit = async () => {
    busy.value = true;
    error.value = '';
    try {
        await axios.post(panelRoute('standby.promote', { copy: props.copy.id }), form);
        emit('done');
    } catch (e) {
        error.value = errorMessage(e, t('standby.failed'));
    } finally {
        busy.value = false;
    }
};
</script>

<template>
    <Modal :show="show" max-width="lg" @close="emit('close')">
        <form class="space-y-3 p-5 text-sm text-slate-700 dark:text-slate-200" @submit.prevent="submit">
            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ t('standby.takeOverTitle', { domain: copy.domain }) }}</h2>
            <p>{{ connected ? t('standby.takeOverConnected') : t('standby.takeOverDown') }}</p>
            <p>{{ t('standby.takeOverDns') }}</p>
            <label class="flex items-start gap-2"><input v-model="form.fence" type="checkbox" class="mt-0.5 rounded border-slate-300" /><span>{{ t('standby.fence') }}</span></label>
            <label v-if="connected" class="flex items-start gap-2"><input v-model="form.force" type="checkbox" class="mt-0.5 rounded border-slate-300" /><span>{{ t('standby.force') }}</span></label>
            <label class="block">{{ t('standby.typeDomain', { domain: copy.domain }) }}
                <input v-model.trim="form.confirmation" type="text" autocomplete="off" class="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800" />
            </label>
            <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ error }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="rounded-xl border border-slate-200 px-4 py-2 font-semibold dark:border-slate-700" @click="emit('close')">{{ t('common.cancel') }}</button>
                <button type="submit" :disabled="busy || form.confirmation !== copy.domain" class="rounded-xl bg-red-600 px-4 py-2 font-semibold text-white hover:bg-red-700 disabled:opacity-50">{{ t('standby.takeOver') }}</button>
            </div>
        </form>
    </Modal>
</template>
