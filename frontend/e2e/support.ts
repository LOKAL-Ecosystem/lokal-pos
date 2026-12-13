import { execSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import {
    type Browser,
    type BrowserContext,
    expect,
    type Page,
    test,
} from '@playwright/test';
import { apiEnv } from './env';

export const projectPath = (path: string) =>
    fileURLToPath(new URL(`../../${path}`, import.meta.url));

export function resetDatabase(scenario: '' | 'staffed' = '') {
    const php = process.env.PHP_BINARY ?? 'php';

    execSync(`${php} "${projectPath('tests/e2e/reset.php')}" ${scenario}`, {
        env: apiEnv,
        stdio: 'inherit',
    });
}

const problems: string[] = [];

const opened: BrowserContext[] = [];

/**
 * Any script error or server error fails the test that caused it. Sessions
 * are closed after each file, as the browser outlives them.
 */
export function watchSessions() {
    test.afterEach(() => {
        expect(problems.splice(0)).toEqual([]);
    });
    test.afterAll(async () => {
        await Promise.all(opened.splice(0).map((context) => context.close()));
    });
}

export const phone = { width: 390, height: 844 };

/** A separate session, as another person at another machine would have. */
export async function openPage(browser: Browser, viewport?: typeof phone) {
    const context = await browser.newContext(viewport ? { viewport } : {});
    opened.push(context);
    const page = await context.newPage();

    page.on('pageerror', (error) => problems.push(error.message));
    page.on('console', (message) => {
        // Refusals the tests provoke on purpose appear as failed resources.
        if (
            message.type() === 'error' &&
            !message.text().startsWith('Failed to load resource')
        ) {
            problems.push(message.text());
        }
    });
    page.on('response', (response) => {
        if (response.status() >= 500) {
            problems.push(`${response.status()} ${response.url()}`);
        }
    });

    return page;
}

export async function signIn(
    page: Page,
    email = 'owner@lokalpos.test',
    password = 'password',
) {
    await page.goto('/login');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk' }).click();
    await expect(
        page.getByRole('heading', { name: /Selamat datang/ }),
    ).toBeVisible();
}

export const sees = (page: Page, text: string | RegExp) =>
    expect(page.getByText(text).first()).toBeVisible();

export const field = (page: Page, name: string) =>
    page.getByLabel(name, { exact: true });

/** The SweetAlert2 dialog, for confirmations and reasons (not the DaisyUI forms). */
export const swal = (page: Page) =>
    page.locator('.swal2-popup:not(.swal2-toast)');

export const row = (page: Page, text: string) =>
    page.getByRole('row', { name: new RegExp(text) });

export async function expectNoSidewaysScroll(page: Page) {
    const { overflow, wide } = await page.evaluate(() => {
        const width = window.innerWidth;
        const wide = [...document.querySelectorAll('body *')]
            .filter((el) => el.getBoundingClientRect().right > width + 1)
            .slice(0, 3)
            .map(
                (el) =>
                    `${el.tagName.toLowerCase()}.${String(el.className).slice(0, 60)}`,
            );
        return {
            overflow: document.documentElement.scrollWidth - width,
            wide,
        };
    });
    expect(
        overflow,
        `page scrolls sideways (wide: ${wide.join(' | ')})`,
    ).toBeLessThanOrEqual(0);
}

/** Calls the API with the page's own session, to set up data quickly. */
export function callApi<T = { data: { id: number } }>(
    page: Page,
    method: string,
    path: string,
    body?: unknown,
    headers: Record<string, string> = {},
): Promise<T> {
    return page.evaluate(
        async ([method, path, body, headers]) => {
            const token = /XSRF-TOKEN=([^;]*)/.exec(document.cookie)?.[1] ?? '';
            const response = await fetch(`/api/v1${path}`, {
                method,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                    ...headers,
                },
                body: body === undefined ? undefined : JSON.stringify(body),
            });

            if (!response.ok) {
                throw new Error(
                    `${method} ${path}: ${response.status} ${await response.text()}`,
                );
            }

            return response.status === 204 ? null : response.json();
        },
        [method, path, body, headers] as const,
    ) as Promise<T>;
}
