/** getRandomValues, unlike randomUUID, also works over plain http. */
export const idempotencyKey = () =>
    Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

export class ApiError extends Error {
    constructor(
        readonly status: number,
        message: string,
        readonly code: string,
        readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

function readCookie(name: string): string | undefined {
    const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));

    return match?.[1] === undefined ? undefined : decodeURIComponent(match[1]);
}

async function refreshCsrfCookie(): Promise<void> {
    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
}

function send(
    method: Method,
    url: string,
    body?: unknown,
    extra?: Record<string, string>,
): Promise<Response> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        ...extra,
    };
    const token = readCookie('XSRF-TOKEN');

    if (token) {
        headers['X-XSRF-TOKEN'] = token;
    }

    // For FormData the browser sets the type itself, with the boundary.
    const isForm = body instanceof FormData;

    if (body !== undefined && !isForm) {
        headers['Content-Type'] = 'application/json';
    }

    return fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: isForm || body === undefined ? body : JSON.stringify(body),
    });
}

export async function api<T>(
    method: Method,
    path: string,
    body?: unknown,
    headers?: Record<string, string>,
): Promise<T> {
    const url = `/api/v1${path}`;

    if (method !== 'GET' && !readCookie('XSRF-TOKEN')) {
        await refreshCsrfCookie();
    }

    let response = await send(method, url, body, headers);

    // An expired CSRF token is recoverable: fetch a new one and retry once.
    if (response.status === 419) {
        await refreshCsrfCookie();
        response = await send(method, url, body, headers);
    }

    const payload =
        response.status === 204
            ? undefined
            : await response.json().catch(() => undefined);

    // A body cut off or not JSON is a failure, even with a success status.
    if (!response.ok || (response.status !== 204 && payload === undefined)) {
        throw new ApiError(
            response.status,
            payload?.message ?? 'Server tidak dapat dihubungi.',
            payload?.code ?? 'server_error',
            payload?.errors,
        );
    }

    return payload as T;
}
