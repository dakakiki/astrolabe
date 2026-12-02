import axios from 'axios';

import { REFUSAL_CODES } from './subscription';

// First-party SPA auth goes through Sanctum's cookie session (doc 03):
// credentials travel as cookies and tokens are never kept in localStorage.
const http = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

/** Fetch the CSRF cookie; needed before the first state-changing request of a visit. */
export function ensureCsrfCookie() {
    return axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

let onUnauthenticated = () => {};
let onPracticeClosed = () => {};
let onLegalPending = () => {};
let onSubscriptionRefusal = () => {};

/** Called when the API reports the session has ended (401), e.g. to show the sign-in screen. */
export function setUnauthenticatedHandler(handler) {
    onUnauthenticated = handler;
}

/** Called when the practice turns out to be scheduled for deletion (403 with that code, Phase 8b). */
export function setPracticeClosedHandler(handler) {
    onPracticeClosed = handler;
}

/** Called when new terms must be accepted before the practice opens (403 with that code, Phase 8c). */
export function setLegalPendingHandler(handler) {
    onLegalPending = handler;
}

/**
 * Called with `(code, data)` when the plan refuses a request (B1): a read-only practice, a
 * trial limit or a feature the plan does not include (403 with a code from REFUSAL_CODES).
 * The error is marked `subscriptionRefusal` so the page does not explain it a second time.
 */
export function setSubscriptionRefusalHandler(handler) {
    onSubscriptionRefusal = handler;
}

http.interceptors.response.use(
    (response) => response,
    async (error) => {
        const status = error.response?.status;
        const config = error.config ?? {};

        // An expired CSRF token: fetch a fresh one and repeat the request once.
        if (status === 419 && !config._retriedAfterCsrf) {
            config._retriedAfterCsrf = true;
            await ensureCsrfCookie();
            return http(config);
        }

        if (status === 401 && !config.skipAuthRedirect) {
            onUnauthenticated();
        }

        if (status === 403 && error.response?.data?.code === 'practice_pending_deletion') {
            onPracticeClosed();
        }

        if (status === 403 && error.response?.data?.code === 'legal_acceptance_required') {
            onLegalPending();
        }

        if (status === 403 && REFUSAL_CODES.includes(error.response?.data?.code)) {
            error.subscriptionRefusal = error.response.data.code;
            onSubscriptionRefusal(error.response.data.code, error.response.data);
        }

        return Promise.reject(error);
    },
);

/** Laravel's 422 payload as { field: 'first message' }, or null for other errors. */
export function validationErrors(error) {
    if (error.response?.status !== 422) {
        return null;
    }

    return Object.fromEntries(
        Object.entries(error.response.data.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
    );
}

/**
 * A fresh Idempotency-Key for one creating request (docs/spec/10). Built from
 * getRandomValues, which — unlike randomUUID — also works on plain HTTP hosts.
 */
export function idempotencyKey(prefix = 'request') {
    const bytes = crypto.getRandomValues(new Uint8Array(16));

    return `${prefix}-${Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')}`;
}

export default http;
