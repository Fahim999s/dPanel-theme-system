<script setup>
// What a standby copy is and how to get the first one.
import { useI18n } from 'vue-i18n';
import ServerPair from './ServerPair.vue';

const props = defineProps({ linked: { type: Boolean, default: false } });
const { t } = useI18n();
const steps = ['link', 'choose', 'takeOver'];
const isDone = (step) => step === 'link' && props.linked;
</script>

<template>
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="px-6 py-8 sm:px-10">
            <div class="mx-auto max-w-2xl">
                <ServerPair main-name="dPanel" link="live" />
                <h2 class="mt-7 text-center text-lg font-semibold text-slate-900 dark:text-slate-100">{{ t('standby.noCopies') }}</h2>
                <p class="mt-2 text-center text-sm leading-6 text-slate-600 dark:text-slate-300">{{ t('standby.intro') }}</p>
            </div>
        </div>
        <ol class="grid gap-px border-t border-slate-200 bg-slate-200 md:grid-cols-3 dark:border-slate-800 dark:bg-slate-800">
            <li v-for="(step, index) in steps" :key="step" class="flex gap-3 bg-slate-50 px-6 py-5 dark:bg-slate-900">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-xs font-semibold" :class="isDone(step) ? 'bg-emerald-600 text-white' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300'"><i v-if="isDone(step)" class="bi bi-check-lg"></i><template v-else>{{ index + 1 }}</template></span>
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t(`standby.steps.${step}.title`) }}</h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ t(`standby.steps.${step}.text`) }}</p>
                </div>
            </li>
        </ol>
    </section>
</template>
