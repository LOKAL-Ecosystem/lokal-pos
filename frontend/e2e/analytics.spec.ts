import { randomUUID } from 'node:crypto';
import { expect, type Page, test } from '@playwright/test';
import {
    callApi,
    expectNoSidewaysScroll,
    field,
    openPage,
    phone,
    resetDatabase,
    row,
    sees,
    signIn,
    watchSessions,
} from './support';

// What sold, what it earned and how the branches compare.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let cashier: Page;

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });
const tab = (page: Page, name: string) =>
    page
        .getByRole('navigation', { name: 'Analitik' })
        .getByRole('link', { name, exact: true });

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    const owner = await openPage(browser);
    await signIn(owner);
    manager = await openPage(browser);
    await signIn(manager, 'mira@lokalpos.test');
    cashier = await openPage(browser, phone);
    await signIn(cashier, 'kiki@lokalpos.test');

    const branches = await callApi<{ data: { id: number; code: string }[] }>(
        owner,
        'GET',
        '/branches',
    );
    const branch = branches.data.find((b) => b.code === 'JKT01')!.id;
    await callApi(owner, 'PATCH', `/branches/${branch}`, { tax_rate: '10' });

    // Coffee costs 8,000 to make and sells for 22,000; tea costs 3,000 and sells for 12,000.
    const variants: number[] = [];

    for (const [category, name, price, cost] of [
        ['Kopi', 'Es kopi susu', '22000', '8000'],
        ['Non kopi', 'Teh tarik', '12000', '3000'],
    ] as const) {
        const made = await callApi(owner, 'POST', '/categories', {
            name: category,
        });
        const product = await callApi<{
            data: { variants: { id: number }[] };
        }>(owner, 'POST', '/products', {
            category_id: made.data.id,
            name,
            needs_preparation: true,
            is_active: true,
            modifier_group_ids: [],
            variants: [
                {
                    name: 'Reguler',
                    price,
                    manual_cost: cost,
                    is_default: true,
                    is_active: true,
                },
            ],
        });
        variants.push(product.data.variants[0]!.id);
    }

    await manager.goto('/cash/registers');
    await field(manager, 'Mesin kasir baru').fill('Kasir depan');
    await button(manager, 'Tambah').click();
    await expect(row(manager, 'Kasir depan')).toBeVisible();

    await cashier.goto('/cash');
    await field(cashier, 'Mesin kasir').selectOption({ label: 'Kasir depan' });
    await field(cashier, 'Modal awal').fill('100000');
    await button(cashier, 'Buka kas').click();
    await sees(cashier, 'Kas dibuka.');

    for (const [variant, quantity, total] of [
        [variants[0], 2, '48400'],
        [variants[1], 1, '13200'],
    ] as const) {
        await callApi(
            cashier,
            'POST',
            `/branches/${branch}/orders`,
            {
                uuid: randomUUID(),
                type: 'takeaway',
                items: [{ variant_id: variant, quantity }],
                expected_total: total,
                payments: [{ method: 'cash', tendered: '50000' }],
            },
            { 'Idempotency-Key': randomUUID() },
        );
    }
});

test('a cashier has no analytics', async () => {
    await cashier.goto('/');
    await expect(cashier.getByRole('link', { name: 'Analitik' })).toHaveCount(
        0,
    );
});

test('products show what they sold for, cost and earned', async () => {
    await manager.goto('/analytics');
    await sees(manager, 'Laba kotor per produk');

    const coffee = row(manager, 'Es kopi susu');
    await expect(coffee).toContainText('Kopi');
    await expect(coffee).toContainText('44.000');
    await expect(coffee).toContainText('16.000');
    await expect(coffee).toContainText('28.000');
    await expect(coffee).toContainText('63,6%');

    await expect(row(manager, 'Teh tarik')).toContainText('75,0%');
});

test('categories show their share of the sales', async () => {
    await tab(manager, 'Kategori').click();
    await sees(manager, 'Penjualan per kategori');

    await expect(row(manager, 'Kopi')).toContainText('78,6%');
    await expect(row(manager, 'Non kopi')).toContainText('21,4%');
});

test('branches are compared, with growth against the period before', async () => {
    await tab(manager, 'Cabang').click();
    await sees(manager, 'Penjualan bersih per cabang');

    const branch = row(manager, 'Cabang Menteng');
    await expect(branch).toContainText('56.000');
    await expect(branch).toContainText('37.000');
    // Nothing was sold in the month before, so there is nothing to grow from.
    await expect(
        branch.getByTitle('Periode sebelumnya tidak ada penjualan'),
    ).toBeVisible();
});

test('each tab can be exported', async () => {
    await manager.goto('/analytics');
    await sees(manager, 'Laba kotor per produk');
    await manager.getByRole('button', { name: 'Ekspor' }).click();

    const [download] = await Promise.all([
        manager.waitForEvent('download'),
        manager.getByRole('button', { name: 'CSV' }).first().click(),
    ]);
    expect(download.suggestedFilename()).toMatch(
        /^laporan-margin-per-produk_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.csv$/,
    );
});

test('analytics fit a phone', async ({ browser }) => {
    const phoneManager = await openPage(browser, phone);
    await signIn(phoneManager, 'mira@lokalpos.test');

    for (const path of [
        '/analytics',
        '/analytics/categories',
        '/analytics/branches',
    ]) {
        await phoneManager.goto(path);
        await expect(
            phoneManager.getByRole('heading', { name: 'Analitik' }),
        ).toBeVisible();
        await expect(phoneManager.getByRole('table')).toBeVisible();
        await expectNoSidewaysScroll(phoneManager);
    }
});
