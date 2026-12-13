/**
 * Shared client for the versioned /api/v1 backend. Every page — React admin or
 * Flutter — talks to the same endpoints through this one client; see the
 * "one function used by both" architecture in the build plan, Section 2.
 *
 * Session-cookie auth (React, same-origin) and bearer-token auth (Flutter,
 * or a token set manually here for dev/testing) are both handled
 * transparently: a stored bearer token takes precedence, otherwise requests
 * rely on the Sanctum session cookie.
 */

import { toast } from 'sonner';

const BASE_URL = '/api/v1';
const TOKEN_STORAGE_KEY = 'api_token';
const UNSAFE_METHODS = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);

export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly code?: string,
        public readonly details?: unknown,
        /** Laravel's default per-field validation errors, when the response is a 422. */
        public readonly validationErrors?: Record<string, string[]>,
    ) {
        super(message);
        this.name = 'ApiError';
    }

    /** First validation message for a given field, if any. */
    fieldError(field: string): string | undefined {
        return this.validationErrors?.[field]?.[0];
    }
}

export function getBearerToken(): string | null {
    return localStorage.getItem(TOKEN_STORAGE_KEY);
}

export function setBearerToken(token: string | null): void {
    if (token) {
        localStorage.setItem(TOKEN_STORAGE_KEY, token);
    } else {
        localStorage.removeItem(TOKEN_STORAGE_KEY);
    }
}

function readCookie(name: string): string | null {
    const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
    return match ? decodeURIComponent(match[1]) : null;
}

let csrfCookiePromise: Promise<void> | null = null;

/**
 * Fetches the Sanctum CSRF cookie exactly once, however many callers ask for
 * it. Only relevant for session-cookie (stateful) requests — bearer-token
 * requests never need it.
 */
function ensureCsrfCookie(): Promise<void> {
    csrfCookiePromise ??= fetch('/sanctum/csrf-cookie', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
    }).then(() => undefined);

    return csrfCookiePromise;
}

/**
 * Call once on app boot so the CSRF cookie is ready before the first
 * mutation. A no-op during SSR (Inertia's dev-mode SSR pass) — there's no
 * browser session to prime a CSRF cookie for, and a relative-URL fetch()
 * has no page origin to resolve against in Node, which throws.
 */
export function initializeApi(): void {
    if (typeof window === 'undefined') {
        return;
    }

    void ensureCsrfCookie();
}

type RequestOptions = Omit<RequestInit, 'body'> & {
    body?: unknown;
    /** Toast shown when a mutating request succeeds (falls back to the response's `message`, if any). */
    successMessage?: string;
    /** Suppress the automatic error toast — for callers that render the failure themselves. */
    silent?: boolean;
};

async function request<T>(
    path: string,
    options: RequestOptions = {},
): Promise<T> {
    const method = (options.method ?? 'GET').toUpperCase();
    const bearerToken = getBearerToken();
    const isUnsafe = UNSAFE_METHODS.has(method);

    if (!bearerToken && isUnsafe) {
        await ensureCsrfCookie();
    }

    const headers = new Headers(options.headers);
    headers.set('Accept', 'application/json');

    if (bearerToken) {
        headers.set('Authorization', `Bearer ${bearerToken}`);
    } else if (isUnsafe) {
        const xsrfToken = readCookie('XSRF-TOKEN');
        if (xsrfToken) {
            headers.set('X-XSRF-TOKEN', xsrfToken);
        }
    }

    let body: BodyInit | undefined;
    if (options.body instanceof FormData) {
        // Leave Content-Type unset so fetch adds the multipart boundary itself.
        body = options.body;
    } else if (options.body !== undefined) {
        headers.set('Content-Type', 'application/json');
        body = JSON.stringify(options.body);
    }

    const { successMessage, silent, ...fetchOptions } = options;

    const response = await fetch(`${BASE_URL}${path}`, {
        ...fetchOptions,
        method,
        headers,
        body,
        credentials: 'same-origin',
    });

    if (response.status === 204) {
        if (isUnsafe && successMessage) {
            toast.success(successMessage);
        }

        return undefined as T;
    }

    const isJson = response.headers
        .get('content-type')
        ?.includes('application/json');
    const payload = isJson ? await response.json() : await response.text();

    if (!response.ok) {
        const errorBody =
            payload && typeof payload === 'object'
                ? (payload as Record<string, unknown>)
                : {};
        const errorInfo =
            (errorBody.error as Record<string, unknown> | undefined) ??
            errorBody;

        const validationErrors = errorBody.errors as Record<string, string[]> | undefined;
        const apiError = new ApiError(
            (errorInfo.message as string | undefined) ?? response.statusText,
            response.status,
            errorInfo.code as string | undefined,
            errorInfo.details,
            validationErrors,
        );

        // A failed save must never be silent — every mutating request that
        // fails surfaces a toast, whichever page made it.
        if (isUnsafe && !silent) {
            const firstFieldError = validationErrors ? Object.values(validationErrors)[0]?.[0] : undefined;
            toast.error(firstFieldError ?? apiError.message ?? 'Something went wrong.');
        }

        throw apiError;
    }

    if (isUnsafe) {
        const message = successMessage ?? (payload && typeof payload === 'object' ? (payload as Record<string, unknown>).message : undefined);

        if (typeof message === 'string') {
            toast.success(message);
        }
    }

    return payload as T;
}

export const api = {
    get: <T>(path: string, options?: RequestOptions) =>
        request<T>(path, { ...options, method: 'GET' }),
    post: <T>(path: string, body?: unknown, options?: RequestOptions) =>
        request<T>(path, { ...options, method: 'POST', body }),
    put: <T>(path: string, body?: unknown, options?: RequestOptions) =>
        request<T>(path, { ...options, method: 'PUT', body }),
    patch: <T>(path: string, body?: unknown, options?: RequestOptions) =>
        request<T>(path, { ...options, method: 'PATCH', body }),
    delete: <T>(path: string, options?: RequestOptions) =>
        request<T>(path, { ...options, method: 'DELETE' }),
};
