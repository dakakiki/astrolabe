import { defineStore } from 'pinia';
import { ref } from 'vue';

let nextId = 1;

// After a refusal from the plan, how long the page's own "Something went wrong" for the same
// request is held back: the refusal already said what happened and what to do.
const REFUSAL_QUIET_MS = 1500;

export const useToastStore = defineStore('toast', () => {
    const toasts = ref([]);
    let quietUntil = 0;

    /** `action` is an optional route the toast offers as a button (Plan & billing). */
    function push(message, kind = 'info', timeout = 3200, action = null) {
        const id = nextId++;
        toasts.value.push({ id, message, kind, action });
        setTimeout(() => dismiss(id), timeout);
    }

    function dismiss(id) {
        toasts.value = toasts.value.filter((toast) => toast.id !== id);
    }

    function error(message) {
        if (Date.now() < quietUntil) return;
        push(message, 'error', 5000);
    }

    /**
     * The plan said no (B1: read-only, a trial limit, a feature of another plan): the server's
     * words, with the way to Plan & billing when the person can choose a plan. The same words
     * already on screen are not shown twice.
     */
    function refusal(message, action = null) {
        quietUntil = Date.now() + REFUSAL_QUIET_MS;
        if (toasts.value.some((toast) => toast.kind === 'error' && toast.message === message)) return;
        push(message, 'error', action ? 8000 : 5000, action);
    }

    return {
        toasts,
        dismiss,
        success: (message) => push(message, 'success'),
        error,
        refusal,
    };
});
