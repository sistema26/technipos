import { router } from '@inertiajs/react';

/**
 * Typed JSON API client for TechNiPos (`/api/*` & web JSON endpoints).
 * Automatically attaches Laravel CSRF / XSRF headers and optional Idempotency-Key.
 */

export class ApiError extends Error {
    public readonly status: number;
    public readonly errors?: Record<string, string[]>;
    public readonly data?: unknown;

    constructor(
        message: string,
        status: number,
        errors?: Record<string, string[]>,
        data?: unknown,
    ) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
        this.data = data;
    }

    /** Return the first validation error message for a given field, if present. */
    fieldError(field: string): string | undefined {
        return this.errors?.[field]?.[0];
    }
}

/**
 * Generate a UUID v4 idempotency key for transactional POST operations
 * (sales confirmation, purchase reception, stock adjustments, cash movements).
 */
export function generateIdempotencyKey(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    // Fallback RFC4122-like v4 generator
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const rand = Math.trunc(Math.random() * 16);
        const val = char === 'x' ? rand : (rand & 0x3) | 0x8;
        return val.toString(16);
    });
}

function getCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const prefix = `${name}=`;
    const parts = document.cookie.split(';');
    for (const part of parts) {
        const trimmed = part.trim();
        if (trimmed.startsWith(prefix)) {
            return decodeURIComponent(trimmed.slice(prefix.length));
        }
    }
    return null;
}

function getCsrfMetaToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
    return meta?.content ?? null;
}

export interface ApiRequestOptions extends Omit<RequestInit, 'body' | 'headers'> {
    body?: unknown;
    headers?: Record<string, string>;
    params?: Record<string, string | number | boolean | null | undefined>;
    /** Supply an explicit idempotency key, or set `withIdempotency: true` to auto-generate one. */
    idempotencyKey?: string;
    withIdempotency?: boolean;
}

function buildUrl(
    url: string,
    params?: Record<string, string | number | boolean | null | undefined>,
): string {
    if (!params) {
        return url;
    }
    const search = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== null && value !== '') {
            search.set(key, String(value));
        }
    }
    const query = search.toString();
    if (!query) {
        return url;
    }
    return url.includes('?') ? `${url}&${query}` : `${url}?${query}`;
}

export async function apiRequest<T = unknown>(
    url: string,
    options: ApiRequestOptions = {},
): Promise<T> {
    const {
        body,
        headers: customHeaders = {},
        params,
        idempotencyKey,
        withIdempotency = false,
        method = 'GET',
        ...rest
    } = options;

    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...customHeaders,
    };

    const xsrf = getCookie('XSRF-TOKEN');
    if (xsrf) {
        headers['X-XSRF-TOKEN'] = xsrf;
    } else {
        const csrfMeta = getCsrfMetaToken();
        if (csrfMeta) {
            headers['X-CSRF-TOKEN'] = csrfMeta;
        }
    }

    if (idempotencyKey) {
        headers['Idempotency-Key'] = idempotencyKey;
    } else if (withIdempotency) {
        headers['Idempotency-Key'] = generateIdempotencyKey();
    }

    let serializedBody: BodyInit | undefined;
    if (body instanceof FormData) {
        serializedBody = body;
    } else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        serializedBody = JSON.stringify(body);
    }

    const response = await fetch(buildUrl(url, params), {
        method,
        credentials: 'same-origin',
        headers,
        body: serializedBody,
        ...rest,
    });

    const contentType = response.headers.get('content-type') ?? '';
    const isJson = contentType.includes('application/json');
    const payload =
        response.status === 204
            ? undefined
            : isJson
              ? await response.json().catch(() => undefined)
              : await response.text().catch(() => undefined);

    if (!response.ok) {
        const record =
            payload && typeof payload === 'object'
                ? (payload as Record<string, unknown>)
                : undefined;
        const message =
            typeof record?.message === 'string' && record.message.trim() !== ''
                ? record.message
                : `Error de servidor (${response.status})`;
        const errors =
            record?.errors && typeof record.errors === 'object'
                ? (record.errors as Record<string, string[]>)
                : undefined;

        throw new ApiError(message, response.status, errors, payload);
    }

    if (method.toUpperCase() !== 'GET') {
        router.flushAll();
    }

    return payload as T;
}

export const api = {
    get: <T = unknown>(url: string, options?: Omit<ApiRequestOptions, 'method' | 'body'>) =>
        apiRequest<T>(url, { ...options, method: 'GET' }),

    post: <T = unknown>(
        url: string,
        body?: unknown,
        options?: Omit<ApiRequestOptions, 'method' | 'body'>,
    ) => apiRequest<T>(url, { ...options, method: 'POST', body }),

    put: <T = unknown>(
        url: string,
        body?: unknown,
        options?: Omit<ApiRequestOptions, 'method' | 'body'>,
    ) => apiRequest<T>(url, { ...options, method: 'PUT', body }),

    patch: <T = unknown>(
        url: string,
        body?: unknown,
        options?: Omit<ApiRequestOptions, 'method' | 'body'>,
    ) => apiRequest<T>(url, { ...options, method: 'PATCH', body }),

    delete: <T = unknown>(url: string, options?: Omit<ApiRequestOptions, 'method'>) =>
        apiRequest<T>(url, { ...options, method: 'DELETE' }),
};
