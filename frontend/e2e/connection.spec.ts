import { expect, test } from '@playwright/test';
import { resetDatabase } from './support';

// When the API cannot be reached the app says why, keeps asking, and carries on by itself.
test.setTimeout(90_000);

test.beforeAll(() => resetDatabase('staffed'));

test('a blocked request is explained, and the app recovers once it can reach the server', async ({
    page,
}) => {
    await page.route('**/api/v1/me', (route) => route.abort('failed'));
    await page.goto('/');

    await expect(
        page.getByRole('heading', { name: 'Tidak bisa terhubung ke server' }),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText(/pemblokir iklan/)).toBeVisible();
    await expect(page.getByRole('status')).toContainText('otomatis');

    // The connection comes back: nobody presses anything.
    await page.unroute('**/api/v1/me');
    await expect(page.getByRole('heading', { name: 'Masuk' })).toBeVisible({
        timeout: 15_000,
    });
});

test('a proxy answering instead of the API is called a server problem', async ({
    page,
}) => {
    await page.route('**/api/v1/me', (route) =>
        route.fulfill({
            status: 502,
            contentType: 'text/html',
            body: '<h1>Bad gateway</h1>',
        }),
    );
    await page.goto('/');

    await expect(
        page.getByRole('heading', { name: 'Server sedang bermasalah' }),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText('kode 502')).toBeVisible();

    await page.getByRole('button', { name: 'Coba lagi sekarang' }).click();
    await expect(
        page.getByRole('heading', { name: 'Server sedang bermasalah' }),
    ).toBeVisible();
});

test('an oversized cookie is named as the cause', async ({ page }) => {
    await page.route('**/api/v1/me', (route) =>
        route.fulfill({
            status: 400,
            contentType: 'text/html',
            body: '<h1>400 Bad Request</h1>Request Header Or Cookie Too Large',
        }),
    );
    await page.goto('/');

    await expect(
        page.getByRole('heading', { name: 'Cookie peramban terlalu besar' }),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText(/cookie untuk localhost/)).toBeVisible();
});
