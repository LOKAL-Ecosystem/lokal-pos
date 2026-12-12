import { expect, type Page, test } from '@playwright/test';
import {
    callApi,
    expectNoSidewaysScroll,
    openPage,
    phone,
    resetDatabase,
    row,
    sees,
    signIn,
    watchSessions,
} from './support';

// Other income is recorded, and the cash flow follows it and approved spending.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let owner: Page;
let cashier: Page;

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    owner = await openPage(browser, { width: 1024, height: 768 });
    await signIn(owner);
    await callApi(owner, 'POST', '/expense-categories', {
        name: 'Listrik',
        is_active: true,
    });

    manager = await openPage(browser, { width: 1024, height: 768 });
    await signIn(manager, 'mira@lokalpos.test');
    cashier = await openPage(browser, { width: 1024, height: 768 });
    await signIn(cashier, 'kiki@lokalpos.test');
});

test('a cashier has no finance', async () => {
    await expect(cashier.getByRole('link', { name: 'Keuangan' })).toHaveCount(
        0,
    );
});

test('the cash flow starts empty', async () => {
    await manager.goto('/finance');
    await sees(manager, 'Arus kas bersih');
    await sees(manager, 'Tidak ada uang bergerak');
});

test('a manager records other income', async () => {
    await manager.goto('/finance/income');
    await sees(manager, 'Belum ada pemasukan lain');
    await manager
        .getByRole('button', { name: 'Catat pemasukan' })
        .first()
        .click();

    const dialog = manager.locator('dialog[open]');
    await dialog.getByRole('button', { name: 'Simpan' }).click();
    await sees(manager, 'Keterangan wajib diisi.');

    await dialog.getByLabel('Jumlah').fill('150000');
    await dialog.getByLabel('Keterangan').fill('Sewa tempat bazar');
    await dialog.getByLabel('Dari').fill('Panitia bazar');
    await dialog.getByRole('button', { name: 'Simpan' }).click();

    await sees(manager, 'Pemasukan disimpan.');
    await expect(row(manager, 'Sewa tempat bazar')).toContainText('150.000');
});

test('the cash flow shows the income and the approved spending only', async () => {
    // The owner's spending is approved at once; the manager's waits.
    const me = await callApi<{
        data: { branches: { id: number; name: string }[] };
    }>(owner, 'GET', '/me');
    const menteng = me.data.branches.find(
        (b) => b.name === 'Cabang Menteng',
    )!.id;
    const categories = await callApi<{ data: { id: number }[] }>(
        owner,
        'GET',
        '/expense-categories',
    );
    const today = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
    }).format(new Date());
    const spend = (key: string, amount: string) =>
        callApi(
            owner,
            'POST',
            `/branches/${menteng}/expenses`,
            {
                expense_category_id: categories.data[0]!.id,
                expense_date: today,
                amount,
                description: 'Listrik',
            },
            { 'Idempotency-Key': key },
        );
    await spend('finance-1', '40000');

    await manager.goto('/finance');
    await sees(manager, 'Pengeluaran disetujui');
    await expect(manager.getByLabel('Ringkasan arus kas')).toContainText(
        '150.000',
    );
    await expect(manager.getByLabel('Ringkasan arus kas')).toContainText(
        '40.000',
    );
    // 150.000 in, 40.000 out.
    await expect(manager.getByLabel('Ringkasan arus kas')).toContainText(
        '110.000',
    );
});

test('the profit report adds the income and takes off the spending', async () => {
    await manager.goto('/finance');
    await manager.getByRole('link', { name: 'Laba rugi' }).click();
    await sees(manager, 'Laporan laba rugi');

    // No sales yet: 150.000 of income less 40.000 of spending.
    const summary = manager.getByLabel('Ringkasan laba rugi');
    await expect(summary).toContainText('110.000');
    await sees(manager, 'Listrik');
    await sees(manager, 'Hilang di perjalanan transfer');
    await expect(cashier.getByRole('link', { name: 'Keuangan' })).toHaveCount(
        0,
    );
});

test('income can be changed and withdrawn', async () => {
    await manager.goto('/finance/income');
    await row(manager, 'Sewa tempat bazar')
        .getByRole('button', { name: 'Ubah' })
        .click();
    const dialog = manager.locator('dialog[open]');
    await dialog.getByLabel('Jumlah').fill('175000');
    await dialog.getByRole('button', { name: 'Simpan' }).click();
    await sees(manager, 'Pemasukan disimpan.');
    await expect(row(manager, 'Sewa tempat bazar')).toContainText('175.000');

    await row(manager, 'Sewa tempat bazar')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await manager
        .locator('dialog[open]')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await sees(manager, 'Pemasukan dihapus.');
    await sees(manager, 'Belum ada pemasukan lain');
});

test('finance screens fit a phone', async () => {
    await manager.setViewportSize(phone);

    for (const path of ['/finance', '/finance/profit', '/finance/income']) {
        await manager.goto(path);
        await expectNoSidewaysScroll(manager);
    }
});
