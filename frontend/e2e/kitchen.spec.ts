import { randomUUID } from 'node:crypto';
import { expect, type Page, test } from '@playwright/test';
import {
    callApi,
    expectNoSidewaysScroll,
    openPage,
    phone,
    resetDatabase,
    signIn,
    watchSessions,
} from './support';

// The kitchen display: the queue, the steps, the rush flag and live updates.
test.describe.configure({ mode: 'serial' });
watchSessions();

let cashier: Page;
let kitchen: Page;
let branch: number;
let variant: number;

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });
const column = (page: Page, name: string) =>
    page.getByRole('region', { name, exact: true });

/** An unpaid dine-in bill, which reaches the kitchen as soon as it is saved. */
async function order(name: string, notes?: string) {
    await callApi(
        cashier,
        'POST',
        `/branches/${branch}/orders`,
        {
            uuid: randomUUID(),
            type: 'dine_in',
            customer_name: name,
            notes,
            items: [{ variant_id: variant, quantity: 2 }],
            expected_total: '48400',
        },
        { 'Idempotency-Key': randomUUID() },
    );
}

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    const owner = await openPage(browser);
    await signIn(owner);
    const branches = await callApi<{ data: { id: number; code: string }[] }>(
        owner,
        'GET',
        '/branches',
    );
    branch = branches.data.find((b) => b.code === 'JKT01')!.id;
    await callApi(owner, 'PATCH', `/branches/${branch}`, {
        tax_rate: '10',
        allow_open_bill: true,
    });
    const category = await callApi(owner, 'POST', '/categories', {
        name: 'Kopi',
    });
    const product = await callApi<{
        data: { variants: { id: number }[] };
    }>(owner, 'POST', '/products', {
        category_id: category.data.id,
        name: 'Es kopi susu',
        needs_preparation: true,
        is_active: true,
        modifier_group_ids: [],
        variants: [
            {
                name: 'Reguler',
                price: '22000',
                is_default: true,
                is_active: true,
            },
        ],
    });
    variant = product.data.variants[0]!.id;

    cashier = await openPage(browser);
    await signIn(cashier, 'kiki@lokalpos.test');
    kitchen = await openPage(browser, { width: 1280, height: 800 });
    await signIn(kitchen, 'mira@lokalpos.test');
});

test('an empty kitchen says so', async () => {
    await kitchen.goto('/kitchen');
    await expect(kitchen.getByText('Tidak ada pesanan')).toBeVisible();
});

test('a new order shows up on its own', async () => {
    await order('Andi', 'Kurangi es');
    // The screen asks again every few seconds; nobody reloads it.
    await expect(column(kitchen, 'Baru')).toContainText('Andi', {
        timeout: 15_000,
    });
    await expect(column(kitchen, 'Baru')).toContainText('2× Es kopi susu');
    await expect(column(kitchen, 'Baru')).toContainText('Belum dibayar');
});

test('an order goes through the steps and leaves', async () => {
    await button(kitchen, 'Mulai').click();
    await expect(column(kitchen, 'Dibuat')).toContainText('Andi');
    await button(kitchen, 'Siap').click();
    await expect(column(kitchen, 'Siap diantar')).toContainText('Andi');

    // A slip is corrected one step back.
    await button(kitchen, 'Kembalikan').click();
    await expect(column(kitchen, 'Dibuat')).toContainText('Andi');
    await button(kitchen, 'Siap').click();
    await button(kitchen, 'Sudah diantar').click();
    await expect(kitchen.getByText('Tidak ada pesanan')).toBeVisible();
});

test('a rush order goes to the top, and a cancelled one disappears', async () => {
    await order('Budi');
    await expect(column(kitchen, 'Baru')).toContainText('Budi', {
        timeout: 15_000,
    });
    await order('Citra');
    await expect(column(kitchen, 'Baru')).toContainText('Citra', {
        timeout: 15_000,
    });
    const names = column(kitchen, 'Baru').getByRole('article');
    await expect(names.first()).toContainText('Budi');

    await names
        .filter({ hasText: 'Citra' })
        .getByRole('button', { name: 'Jadikan prioritas' })
        .click();
    await expect(names.first()).toContainText('Citra');
    await expect(names.first()).toContainText('Prioritas');

    // Cancelled at the counter, gone from the kitchen.
    const orders = await callApi<{
        data: { id: number; customer_name: string }[];
    }>(cashier, 'GET', `/branches/${branch}/orders?state=open`);
    const budi = orders.data.find((o) => o.customer_name === 'Budi')!;
    const manager = await callApi(
        kitchen,
        'POST',
        `/branches/${branch}/orders/${budi.id}/cancel`,
        { reason: 'Tamu pergi', wasted: false },
        { 'Idempotency-Key': randomUUID() },
    );
    expect(manager).not.toBeNull();
    await expect(kitchen.getByText('Budi')).toHaveCount(0, { timeout: 15_000 });
});

test('the queue fits a phone', async () => {
    await kitchen.setViewportSize(phone);
    await kitchen.goto('/kitchen');
    await expect(column(kitchen, 'Baru')).toContainText('Citra');
    await expect(button(kitchen, 'Mulai')).toBeVisible();
    await expectNoSidewaysScroll(kitchen);
});
