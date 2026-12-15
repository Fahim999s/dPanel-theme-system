<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BackupTabs from '../components/BackupTabs.vue';

const { t } = useI18n();

defineProps({ activeDriver: { type: String, default: 'local' } });

const services = computed(() => [
    { id: 'local', name: t('backups.storage.index.local'), icon: 'bi-hdd', description: t('backups.storage.index.d.local') },
    { id: 'google_drive', name: 'Google Drive', icon: 'bi-google', description: t('backups.storage.index.d.google'), recommended: true },
    { id: 's3', name: 'Amazon S3', icon: 'bi-cloud', description: t('backups.storage.index.d.s3') },
    { id: 's3_compatible', name: t('backups.storage.index.s3c'), icon: 'bi-cloud-check', description: t('backups.storage.index.d.s3c') },
    { id: 'sftp', name: 'SFTP', icon: 'bi-server', description: t('backups.storage.index.d.sftp') },
    { id: 'custom', name: t('backups.storage.index.custom'), icon: 'bi-sliders', description: t('backups.storage.index.d.custom') },
]);
</script>

<template>
    <Head :title="t('backups.storage.index.title')" />
    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ t('backups.storage.index.title') }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ t('backups.storage.index.subtitle') }}</p>
        </template>
        <div class="space-y-5">
            <BackupTabs active="storage" />
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link v-for="service in services" :key="service.id" :href="route('backups.storage.configure', { driver: service.id })" class="flex items-start gap-4 rounded-2xl border bg-white p-5 shadow-sm transition-colors dark:bg-slate-900" :class="activeDriver === service.id ? 'border-indigo-500 ring-1 ring-indigo-500' : 'border-slate-200 hover:border-slate-300 dark:border-slate-800 dark:hover:border-slate-600'">
                    <i class="bi text-2xl" :class="[service.icon, activeDriver === service.id ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-400']" aria-hidden="true"></i>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold text-slate-900 dark:text-slate-100">{{ service.name }}</h2>
                            <span v-if="activeDriver === service.id" class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300">{{ t('backups.storage.index.active') }}</span>
                            <span v-else-if="service.recommended" class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ t('backups.storage.index.recommended') }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ service.description }}</p>
                    </div>
                </Link>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
