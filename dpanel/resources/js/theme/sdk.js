import * as Vue from 'vue';
import { Head, Link, router, useForm, usePage, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import FloatingTaskQueue from '@/Components/FloatingTaskQueue.vue';
import Modal from '@/Components/Modal.vue';
import LanguageSwitch from '@/Components/i18n/LanguageSwitch.vue';
import ColorModeToggle from '@/Layouts/components/ColorModeToggle.vue';
import ImpersonationBanner from '@/Layouts/components/ImpersonationBanner.vue';
import SidebarNav from '@/Layouts/components/SidebarNav.vue';
import TopbarProfileMenu from '@/Layouts/components/TopbarProfileMenu.vue';

import {
    useBranding,
    useColorMode,
    usePanelAuth,
    usePanelMenu,
    usePanelNotifications,
    usePanelRoute,
} from './composables';
import {
    THEME_API_VERSION,
    registerThemeDefinition,
    themeRegistry,
    triggerThemeFallback,
} from './registry';

/**
 * Expose `window.DPanel` SDK so pre-built IIFE theme bundles can share the
 * panel's exact Vue, Inertia, vue-i18n, reusable widgets and composables
 * without bundling a second copy of Vue or relying on hashed Vite chunks.
 */
export function installThemeSdk() {
    if (typeof window === 'undefined') return null;
    if (window.DPanel) return window.DPanel;

    const sdk = Object.freeze({
        apiVersion: THEME_API_VERSION,
        Vue,
        inertia: Object.freeze({
            Link,
            Head,
            router,
            usePage,
            useForm,
            useRemember,
        }),
        i18n: Object.freeze({
            useI18n,
        }),
        components: Object.freeze({
            ApplicationLogo,
            Dropdown,
            DropdownLink,
            FloatingTaskQueue,
            Modal,
            LanguageSwitch,
            TopbarProfileMenu,
            ImpersonationBanner,
            ColorModeToggle,
            SidebarNav,
        }),
        composables: Object.freeze({
            usePanelRoute,
            usePanelMenu,
            useBranding,
            useColorMode,
            usePanelAuth,
            usePanelNotifications,
        }),
        registerTheme(definition) {
            try {
                registerThemeDefinition(definition);
            } catch (error) {
                triggerThemeFallback(error?.message || 'Theme registration failed.', {
                    slug: definition?.id || themeRegistry.expectedSlug,
                    release: themeRegistry.release,
                });
            }
        },
    });

    Object.defineProperty(window, 'DPanel', {
        value: sdk,
        writable: false,
        configurable: false,
    });

    return sdk;
}
