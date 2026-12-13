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
    swal,
    watchSessions,
} from './support';

// Spending: a manager records it with a receipt, the owner decides.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let owner: Page;
let cashier: Page;

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });

// A real 1x1 image, as the server checks what a file really is.
const receipt = {
    name: 'nota.png',
    mimeType: 'image/png',
    buffer: Buffer.from(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
        'base64',
    ),
};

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

test('a cashier has no expenses', async () => {
    await expect(
        cashier.getByRole('link', { name: 'Pengeluaran' }),
    ).toHaveCount(0);
});

test('a manager records an expense with a receipt and waits for approval', async () => {
    await manager.goto('/expenses');
    await sees(manager, 'Belum ada pengeluaran');
    await expect(manager.getByRole('link', { name: 'Kategori' })).toHaveCount(
        0,
    );
    await manager
        .getByRole('link', { name: 'Catat pengeluaran' })
        .first()
        .click();

    await button(manager, 'Catat pengeluaran').click();
    await sees(manager, 'Pilih kategori.');
    await sees(manager, 'Keterangan wajib diisi.');

    await field(manager, 'Kategori').selectOption({ label: 'Listrik' });
    await field(manager, 'Jumlah').fill('250000');
    await field(manager, 'Keterangan').fill('Tagihan listrik Desember');
    await field(manager, 'Dibayarkan kepada').fill('PLN');
    await manager.getByLabel('Berkas nota').setInputFiles(receipt);
    await button(manager, 'Catat pengeluaran').click();

    await sees(manager, 'Pengeluaran dicatat.');
    await sees(manager, 'Tagihan listrik Desember');
    await sees(manager, 'Menunggu');
    await expect(manager.getByRole('link', { name: 'nota.png' })).toBeVisible();
    // The author cannot decide their own expense.
    await expect(button(manager, 'Setujui')).toHaveCount(0);
    await sees(manager, 'Anda tidak bisa menyetujui yang ini');
});

test('the owner approves it and it can no longer be changed', async () => {
    await owner.goto('/expenses');
    await owner
        .getByLabel('Pilih cabang')
        .selectOption({ label: 'Cabang Menteng' });
    await owner.getByRole('link', { name: 'Tagihan listrik Desember' }).click();

    await button(owner, 'Setujui').click();
    await sees(owner, 'Pengeluaran disetujui.');
    await sees(owner, 'Disetujui oleh');
    await expect(button(owner, 'Setujui')).toHaveCount(0);

    await manager.goto('/expenses');
    await expect(row(manager, 'Tagihan listrik Desember')).toContainText(
        'Disetujui',
    );
    await manager
        .getByRole('link', { name: 'Tagihan listrik Desember' })
        .click();
    await expect(manager.getByRole('link', { name: 'Ubah' })).toHaveCount(0);
    await expect(button(manager, 'Hapus')).toHaveCount(0);
});

test('a rejection carries its reason', async () => {
    await manager.goto('/expenses/new');
    await field(manager, 'Kategori').selectOption({ label: 'Listrik' });
    await field(manager, 'Jumlah').fill('99000');
    await field(manager, 'Keterangan').fill('Pulsa token');
    await button(manager, 'Catat pengeluaran').click();
    await sees(manager, 'Pengeluaran dicatat.');

    await owner.goto('/expenses');
    await owner.getByRole('link', { name: 'Pulsa token' }).click();
    await button(owner, 'Tolak').click();
    const dialog = swal(owner);
    await dialog
        .getByRole('textbox', { name: 'Alasan penolakan' })
        .fill('Tanpa nota');
    await dialog.getByRole('button', { name: 'Tolak' }).click();
    await sees(owner, 'Pengeluaran ditolak.');

    await manager.reload();
    await sees(manager, 'Ditolak oleh');
    await sees(manager, 'Tanpa nota');
});

test('the owner keeps the categories', async () => {
    await owner.goto('/expenses/categories');
    await field(owner, 'Kategori baru').fill('Sewa');
    await button(owner, 'Tambah').click();
    await sees(owner, 'Kategori disimpan.');
    await expect(row(owner, 'Sewa')).toBeVisible();
});

test('expense screens fit a phone', async () => {
    await manager.setViewportSize(phone);

    for (const path of ['/expenses', '/expenses/new']) {
        await manager.goto(path);
        await expectNoSidewaysScroll(manager);
    }
});
