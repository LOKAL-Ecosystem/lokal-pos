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

/** The request never produced an answer: offline, server off, or blocked in the browser. */
export const isUnreachable = (error: unknown): error is ApiError =>
    error instanceof ApiError &&
    (error.code === 'network' ||
        error.code === 'bad_response' ||
        error.code === 'headers_too_large');

const COOKIE_MESSAGE =
    'Peramban mengirim cookie yang terlalu besar, biasanya karena cookie proyek lain di alamat localhost. Hapus cookie untuk localhost di pengaturan situs peramban, lalu muat ulang.';

const NETWORK_MESSAGE =
    'Permintaan tidak sampai ke server. Periksa koneksi internet. Kalau memakai pemblokir iklan atau Brave Shields, matikan untuk situs ini.';

/** fetch only rejects when nothing came back, so that is a failure of the way, not of the request. */
async function reach(call: () => Promise<Response>): Promise<Response> {
    try {
        return await call();
    } catch {
        throw new ApiError(0, NETWORK_MESSAGE, 'network');
    }
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

function readCookie(name: string): string | undefined {
    const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));

    return match?.[1] === undefined ? undefined : decodeURIComponent(match[1]);
}

async function refreshCsrfCookie(): Promise<void> {
    await reach(() =>
        fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }),
    );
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

    let response = await reach(() => send(method, url, body, headers));

    // An expired CSRF token is recoverable: fetch a new one and retry once.
    if (response.status === 419) {
        await refreshCsrfCookie();
        response = await reach(() => send(method, url, body, headers));
    }

    const payload =
        response.status === 204
            ? undefined
            : await response.json().catch(() => undefined);

    // A body cut off or not JSON is a failure, even with a success status.
    // Usually a proxy or web server answering in the API's place.
    if (payload === undefined && response.status !== 204) {
        // A web server refuses an oversized Cookie header with a bare HTML 400 (or 431).
        if (response.status === 400 || response.status === 431) {
            throw new ApiError(
                response.status,
                COOKIE_MESSAGE,
                'headers_too_large',
            );
        }

        throw new ApiError(
            response.status,
            `Server tidak menjawab dengan benar (kode ${response.status}). Coba lagi sebentar lagi.`,
            'bad_response',
        );
    }

    if (!response.ok) {
        throw new ApiError(
            response.status,
            payload?.message ??
                `Server menjawab dengan kode ${response.status}.`,
            payload?.code ?? 'server_error',
            payload?.errors,
        );
    }

    return payload as T;
}
