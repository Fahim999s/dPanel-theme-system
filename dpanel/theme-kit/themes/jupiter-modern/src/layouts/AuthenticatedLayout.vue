<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();
const {
    ApplicationLogo,
    ColorModeToggle,
    ImpersonationBanner,
    LanguageSwitch,
    Modal,
    SidebarNav,
    TopbarProfileMenu,
} = window.DPanel.components;

const {
    useBranding,
    useColorMode,
    usePanelAuth,
    usePanelMenu,
    usePanelNotifications,
    usePanelRoute,
} = window.DPanel.composables;

const { appName, appVersion, brandColor } = useBranding();
const { colorMode, canToggle, toggle } = useColorMode();
const { user, roles, impersonation } = usePanelAuth();
const { visibleMenu, sectionLabel, resolveItemRouteName } = usePanelMenu();
const { panelRoute } = usePanelRoute();
const {
    notifications,
    unreadCount,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    clearNotifications,
    startPolling,
} = usePanelNotifications();

const mobileOpen = ref(false);
const collapsed = ref(false);

// Quick Jump command palette (Ctrl+K / Cmd+K) over all permitted menu tools
const searchOpen = ref(false);
const searchQuery = ref('');
const searchIndex = ref(0);
const searchInputRef = ref(null);

// Notifications dropdown
const notifOpen = ref(false);
const notifRef = ref(null);

const flatTools = computed(() => {
    const out = [];
    for (const item of visibleMenu.value) {
        const group = sectionLabel(item.section || 'General');
        if (item.children?.length) {
            for (const child of item.children) {
                if (!child.routeName) continue;
                out.push({
                    label: child.label,
                    hint: child.hint || group,
                    group,
                    iconClass: child.iconClass || item.iconClass || 'bi bi-grid',
                    href: panelRoute(child.routeName, child.routeParams || {}),
                });
            }
        } else {
            const routeName = resolveItemRouteName(item);
            if (!routeName) continue;
            out.push({
                label: item.label,
                hint: item.hint || group,
                group,
                iconClass: item.iconClass || 'bi bi-grid',
                href: panelRoute(routeName, item.routeParams || {}),
            });
        }
    }
    return out;
});

const filteredTools = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return flatTools.value.slice(0, 12);
    return flatTools.value
        .filter((item) => `${item.label} ${item.hint} ${item.group}`.toLowerCase().includes(q))
        .slice(0, 12);
});

const openSearch = async () => {
    searchOpen.value = true;
    searchIndex.value = 0;
    await nextTick();
    searchInputRef.value?.focus?.();
    searchInputRef.value?.select?.();
};

const closeSearch = () => {
    searchOpen.value = false;
    searchQuery.value = '';
};

const jumpToTool = (item) => {
    if (!item?.href) return;
    closeSearch();
    router.visit(item.href);
};

const onKeydown = (e) => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openSearch();
        return;
    }
    if (!searchOpen.value) return;
    const list = filteredTools.value;
    if (!list.length) return;
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        searchIndex.value = Math.min(list.length - 1, searchIndex.value + 1);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        searchIndex.value = Math.max(0, searchIndex.value - 1);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        jumpToTool(list[searchIndex.value]);
    }
};

const toggleNotifications = () => {
    notifOpen.value = !notifOpen.value;
    if (notifOpen.value) fetchNotifications();
};

const onOutsideClick = (e) => {
    if (!e.isTrusted) return;
    if (notifRef.value && !e.composedPath().includes(notifRef.value)) {
        notifOpen.value = false;
    }
};

const notifIcon = (status) => {
    if (status === 'completed') return 'bi-check-circle-fill text-emerald-500';
    if (status === 'failed' || status === 'blocked') return 'bi-x-circle-fill text-red-500';
    if (status === 'warning' || status === 'processing') return 'bi-exclamation-triangle-fill text-amber-500';
    return 'bi-info-circle-fill text-cyan-500';
};

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('click', onOutsideClick);
    startPolling();
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('click', onOutsideClick);
});
</script>

<template>
    <div class="min-h-screen bg-slate-100 text-slate-900 transition-colors dark:bg-slate-950 dark:text-slate-100">
        <!-- Mobile backdrop -->
        <div
            v-if="mobileOpen"
            class="fixed inset-0 z-40 bg-slate-950/70 backdrop-blur-sm md:hidden"
            @click="mobileOpen = false"
        />

        <!-- Slim Jupiter Sidebar -->
        <aside
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
                collapsed ? 'md:w-[76px]' : 'md:w-[264px]',
            ]"
            class="fixed inset-y-0 left-0 z-50 flex w-[264px] flex-col border-r border-slate-200/80 bg-white transition-all duration-200 dark:border-slate-800/90 dark:bg-slate-900"
        >
            <div class="jm-brand-bar h-0.5 w-full shrink-0" :style="brandColor ? { background: brandColor } : undefined"></div>

            <!-- Brand logo -->
            <div :class="collapsed ? 'justify-center px-2' : 'justify-between px-4'" class="flex h-16 items-center border-b border-slate-200/80 dark:border-slate-800/90">
                <Link :href="panelRoute('dashboard')" class="flex items-center gap-2.5 overflow-hidden">
                    <ApplicationLogo
                        :sizeClass="collapsed ? 'w-[36px]' : 'w-[156px]'"
                        :src="collapsed ? '/sm_logo.png' : '/dpanel_logo.png'"
                        class="shrink-0"
                    />
                </Link>
                <button
                    type="button"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 md:hidden dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    @click="mobileOpen = false"
                >
                    <i class="bi bi-x-lg text-sm"></i>
                </button>
            </div>

            <!-- Navigation -->
            <SidebarNav :collapsed="collapsed" class="mt-2.5 flex-1" />

            <!-- Sidebar status footer -->
            <div class="border-t border-slate-200/80 px-3.5 py-3 dark:border-slate-800/90">
                <div :class="collapsed ? 'justify-center' : 'justify-between'" class="flex items-center gap-2">
                    <div v-if="!collapsed" class="min-w-0">
                        <div class="flex items-center gap-1.5 text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            <span class="truncate">{{ appName }}</span>
                        </div>
                        <p class="text-[10px] text-slate-400 dark:text-slate-500">v{{ appVersion }}</p>
                    </div>
                    <ColorModeToggle />
                </div>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div :class="collapsed ? 'md:pl-[76px]' : 'md:pl-[264px]'" class="flex min-h-screen flex-col transition-all duration-200">
            <!-- Topbar -->
            <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur-xl dark:border-slate-800/90 dark:bg-slate-900/85">
                <div class="jm-brand-bar h-0.5 w-full" :style="brandColor ? { background: brandColor } : undefined"></div>
                <div class="flex h-[62px] items-center justify-between gap-3 px-4 sm:px-6">
                    <!-- Left controls -->
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 md:hidden dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-300"
                            :aria-label="t('layout.openSidebar')"
                            @click="mobileOpen = true"
                        >
                            <i class="bi bi-list text-base"></i>
                        </button>
                        <button
                            type="button"
                            class="hidden h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition-colors hover:border-indigo-300 hover:text-indigo-600 md:inline-flex dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-300 dark:hover:border-cyan-500/60 dark:hover:text-cyan-300"
                            :aria-label="collapsed ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                            :title="collapsed ? t('layout.expandSidebar') : t('layout.collapseSidebar')"
                            @click="collapsed = !collapsed"
                        >
                            <i :class="['bi text-sm', collapsed ? 'bi-text-indent-left' : 'bi-text-indent-right']"></i>
                        </button>
                    </div>

                    <!-- Center Quick Jump -->
                    <div class="hidden max-w-lg flex-1 md:block">
                        <button
                            type="button"
                            class="flex h-9 w-full items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-xs text-slate-500 transition-all hover:border-indigo-300 hover:bg-white hover:text-slate-700 dark:border-slate-700/90 dark:bg-slate-950/60 dark:text-slate-400 dark:hover:border-cyan-500/50 dark:hover:bg-slate-900 dark:hover:text-slate-200"
                            @click="openSearch"
                        >
                            <i class="bi bi-search text-xs text-indigo-500 dark:text-cyan-400"></i>
                            <span class="truncate">{{ t('layout.searchButton') }}</span>
                            <kbd class="ml-auto rounded-md border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">⌘K</kbd>
                        </button>
                    </div>

                    <!-- Right actions -->
                    <div class="flex items-center gap-1.5 sm:gap-2">
                        <button
                            type="button"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 md:hidden dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-300"
                            :aria-label="t('layout.openSearch')"
                            @click="openSearch"
                        >
                            <i class="bi bi-search text-xs"></i>
                        </button>

                        <LanguageSwitch />

                        <!-- Notifications -->
                        <div ref="notifRef" class="relative">
                            <button
                                type="button"
                                class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition-colors hover:border-indigo-300 hover:text-indigo-600 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-300 dark:hover:border-cyan-500/50 dark:hover:text-cyan-300"
                                :aria-label="t('layout.notifications')"
                                :title="t('layout.notifications')"
                                @click.stop="toggleNotifications"
                            >
                                <i class="bi bi-bell text-xs"></i>
                                <span
                                    v-if="unreadCount > 0"
                                    class="absolute -right-1 -top-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white ring-2 ring-white dark:bg-cyan-500 dark:text-slate-950 dark:ring-slate-900"
                                >
                                    {{ unreadCount > 9 ? '9+' : unreadCount }}
                                </span>
                            </button>

                            <div
                                v-if="notifOpen"
                                class="fixed inset-x-3 top-16 z-50 w-auto overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80"
                            >
                                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                                        {{ t('layout.notifications') }}
                                    </h3>
                                    <div class="flex items-center gap-2 text-xs">
                                        <button v-if="unreadCount > 0" type="button" class="text-indigo-600 hover:underline dark:text-cyan-400" @click="markAllAsRead">
                                            {{ t('layout.markAllRead') }}
                                        </button>
                                        <button v-if="notifications.length" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" @click="clearNotifications">
                                            {{ t('layout.clearAll') }}
                                        </button>
                                    </div>
                                </div>

                                <div class="max-h-72 overflow-y-auto">
                                    <template v-if="notifications.length">
                                        <div
                                            v-for="item in notifications"
                                            :key="item.id"
                                            class="flex cursor-pointer items-start gap-2.5 border-b border-slate-100 px-4 py-3 text-xs transition-colors hover:bg-slate-50 dark:border-slate-800/80 dark:hover:bg-slate-800/50"
                                            :class="{ 'bg-indigo-50/40 dark:bg-indigo-950/20': !item.read }"
                                            @click="markAsRead(item.id)"
                                        >
                                            <i :class="['bi mt-0.5 text-sm', notifIcon(item.status)]"></i>
                                            <div class="min-w-0 flex-1">
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ item.title }}</p>
                                                <p v-if="item.message" class="mt-0.5 text-slate-500 dark:text-slate-400">{{ item.message }}</p>
                                                <p v-if="item.time" class="mt-1 text-[10px] text-slate-400">{{ item.time }}</p>
                                            </div>
                                        </div>
                                    </template>
                                    <div v-else class="px-4 py-8 text-center text-xs text-slate-400">
                                        <i class="bi bi-bell-slash block text-2xl opacity-60"></i>
                                        <p class="mt-2">{{ t('layout.noNotifications') }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <dengr-apps />

                        <TopbarProfileMenu
                            :user="user || {}"
                            :roles="roles"
                            :impersonation="impersonation"
                            :theme="colorMode"
                            :show-theme-toggle="canToggle"
                            :app-name="appName"
                            :app-version="appVersion"
                            :panel-route="panelRoute"
                            @toggle-theme="toggle"
                        />
                    </div>
                </div>
            </header>

            <!-- Page body -->
            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <ImpersonationBanner />

                <div v-if="$slots.header" class="mb-6">
                    <slot name="header" />
                </div>

                <slot />
            </main>

            <!-- Footer -->
            <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 px-4 py-4 text-xs text-slate-500 dark:border-slate-800/80 dark:text-slate-400 sm:px-6 lg:px-8">
                <span>{{ appName }} v{{ appVersion }} · {{ t('layout.footerTagline') }}</span>
                <span class="flex items-center gap-3">
                    <a href="/privacy-policy" target="_blank" class="hover:text-indigo-600 dark:hover:text-cyan-400">{{ t('layout.privacyPolicy') }}</a>
                    <a href="/terms-and-conditions" target="_blank" class="hover:text-indigo-600 dark:hover:text-cyan-400">{{ t('layout.terms') }}</a>
                </span>
            </footer>
        </div>

        <!-- Quick Jump Command Palette -->
        <Modal :show="searchOpen" maxWidth="xl" @close="closeSearch">
            <div class="border-b border-slate-200 p-4 dark:border-slate-800">
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 dark:border-slate-700 dark:bg-slate-950/60">
                    <i class="bi bi-search text-indigo-500 dark:text-cyan-400"></i>
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="text"
                        :placeholder="t('layout.searchPlaceholder')"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 outline-none focus:ring-0 dark:text-slate-100"
                    />
                    <kbd class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 dark:border-slate-700 dark:bg-slate-800">ESC</kbd>
                </div>
            </div>
            <div class="max-h-[55vh] overflow-y-auto p-3">
                <template v-if="filteredTools.length">
                    <button
                        v-for="(item, idx) in filteredTools"
                        :key="`${item.group}-${item.label}-${item.href}`"
                        type="button"
                        class="flex w-full items-center gap-3 rounded-xl border px-3.5 py-2.5 text-left transition-colors"
                        :class="idx === searchIndex
                            ? 'border-indigo-400 bg-indigo-50/80 dark:border-cyan-500/60 dark:bg-cyan-950/30'
                            : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-800/60'"
                        @mouseenter="searchIndex = idx"
                        @click="jumpToTool(item)"
                    >
                        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600 dark:bg-indigo-950/80 dark:text-cyan-300">
                            <i :class="['text-sm', item.iconClass]"></i>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ item.label }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
                        </span>
                        <span class="shrink-0 rounded-md border border-slate-200 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-700 dark:text-slate-400">
                            {{ item.group }}
                        </span>
                    </button>
                </template>
                <div v-else class="py-10 text-center text-sm text-slate-400">
                    {{ t('layout.noResults') }}
                </div>
            </div>
        </Modal>
    </div>
</template>
