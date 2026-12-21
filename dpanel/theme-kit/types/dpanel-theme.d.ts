import type { App, Component, ComputedRef, Ref } from 'vue';
import type * as VueRuntime from 'vue';

export interface PanelMenuItem {
    id?: string;
    section?: string;
    sectionStart?: string;
    label: string;
    hint?: string;
    icon?: string;
    iconClass?: string;
    color?: string;
    routeName?: string;
    routeParams?: Record<string, unknown>;
    activeRouteNames?: string[];
    children?: PanelMenuItem[];
}

export interface PanelNotification {
    id: string | number;
    title: string;
    message?: string;
    status?: 'completed' | 'failed' | 'blocked' | 'warning' | 'processing' | 'info' | string;
    read: boolean;
    time?: string;
    data?: Record<string, unknown>;
}

export interface DPanelThemeDefinition {
    /** Must match `id` in theme.json. */
    id: string;
    /** Must equal window.DPanel.apiVersion (currently 1). */
    api: 1;
    layouts?: {
        authenticated?: Component;
        guest?: Component;
    };
    /**
     * Optional Inertia page overrides.
     * Friendly aliases: `dashboard` -> `Dashboard/Dashboard`, `login` -> `Auth/Login`.
     * Full Inertia component names (e.g. `'Dashboard/Dashboard'`) are also supported.
     */
    pages?: Record<string, Component>;
    /** Optional hook invoked once before Vue mounts. */
    setup?: (ctx: { app: App; pinia: unknown }) => void;
}

export interface DPanelSDK {
    readonly apiVersion: 1;
    readonly Vue: typeof VueRuntime;
    readonly inertia: {
        readonly Link: Component;
        readonly Head: Component;
        readonly router: Record<string, unknown>;
        readonly usePage: () => { props: Record<string, any>; url: string; component: string };
        readonly useForm: (...args: any[]) => any;
        readonly useRemember: <T>(data: T, key?: string) => Ref<T>;
    };
    readonly i18n: {
        readonly useI18n: () => { t: (key: string, params?: Record<string, unknown>) => string; locale: Ref<string> };
    };
    readonly components: {
        readonly ApplicationLogo: Component;
        readonly Dropdown: Component;
        readonly DropdownLink: Component;
        readonly FloatingTaskQueue: Component;
        readonly Modal: Component;
        readonly LanguageSwitch: Component;
        readonly TopbarProfileMenu: Component;
        readonly ImpersonationBanner: Component;
        readonly ColorModeToggle: Component;
        readonly SidebarNav: Component;
    };
    readonly composables: {
        readonly usePanelRoute: () => {
            panelRoute: (name: string, params?: Record<string, unknown>) => string;
            panelToken: ComputedRef<string>;
            isRouteActive: (routeName?: string) => boolean;
        };
        readonly usePanelMenu: () => {
            menuItems: ComputedRef<PanelMenuItem[]>;
            visibleMenu: ComputedRef<PanelMenuItem[]>;
            sectionLabel: (section: string) => string;
            resolveItemRouteName: (item: PanelMenuItem) => string | null;
            isItemActive: (item: PanelMenuItem) => boolean;
        };
        readonly useBranding: () => {
            appName: ComputedRef<string>;
            appVersion: ComputedRef<string>;
            brandColor: ComputedRef<string>;
            logoUrl: ComputedRef<string | null>;
        };
        readonly useColorMode: () => {
            colorMode: ComputedRef<'light' | 'dark'>;
            isDark: ComputedRef<boolean>;
            canToggle: ComputedRef<boolean>;
            forcedMode: ComputedRef<'light' | 'dark' | null>;
            toggle: () => void;
            setMode: (mode: 'light' | 'dark') => void;
        };
        readonly usePanelAuth: () => {
            user: ComputedRef<Record<string, any> | null>;
            roles: ComputedRef<string[]>;
            permissions: ComputedRef<string[]>;
            impersonation: ComputedRef<{ active: boolean; admin_name?: string } | null>;
            hasRole: (role: string) => boolean;
            hasPermission: (permission: string) => boolean;
        };
        readonly usePanelNotifications: (pollIntervalMs?: number) => {
            notifications: Ref<PanelNotification[]>;
            unreadCount: Ref<number>;
            fetchNotifications: () => Promise<void>;
            markAsRead: (id: string | number) => Promise<void>;
            markAllAsRead: () => Promise<void>;
            clearNotifications: () => Promise<void>;
            startPolling: () => void;
            stopPolling: () => void;
        };
    };
    registerTheme(definition: DPanelThemeDefinition): void;
}

declare global {
    interface Window {
        DPanel: DPanelSDK;
    }
}

export {};
