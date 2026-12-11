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

function send(method: Method, url: string, body?: unknown): Promise<Response> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    const token = readCookie('XSRF-TOKEN');

    if (token) {
        headers['X-XSRF-TOKEN'] = token;
    }

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    return fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
    });
}

export async function api<T>(
    method: Method,
    path: string,
    body?: unknown,
): Promise<T> {
    const url = `/api/v1${path}`;

    if (method !== 'GET' && !readCookie('XSRF-TOKEN')) {
        await refreshCsrfCookie();
    }

    let response = await send(method, url, body);

    // An expired CSRF token is recoverable: fetch a new one and retry once.
    if (response.status === 419) {
        await refreshCsrfCookie();
        response = await send(method, url, body);
    }

    const payload =
        response.status === 204
            ? undefined
            : await response.json().catch(() => undefined);

    if (!response.ok) {
        throw new ApiError(
            response.status,
            payload?.message ?? 'Server tidak dapat dihubungi.',
            payload?.code ?? 'server_error',
            payload?.errors,
        );
    }

    return payload as T;
}
