import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Calls `refresh` again and again while the page is open and visible. One call
 * at a time: the next wait starts when the last call has ended. `delay` is in
 * milliseconds, or a function that returns it.
 */
export function useAutoRefresh(refresh, delay) {
    let timer = null;
    let stopped = false;

    const next = () => {
        if (stopped) return;
        timer = window.setTimeout(async () => {
            try {
                if (!document.hidden) await refresh();
            } catch {
                // The next round tries again.
            }
            next();
        }, typeof delay === 'function' ? delay() : delay);
    };

    onMounted(next);
    onBeforeUnmount(() => {
        stopped = true;
        window.clearTimeout(timer);
    });
}
