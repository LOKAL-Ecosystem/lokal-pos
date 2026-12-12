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

// Buying: a supplier, an order, goods arriving in two parts, paying in two parts.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let cashier: Page;

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    const owner = await openPage(browser);
    await signIn(owner);
    await callApi(owner, 'POST', '/ingredients', {
        name: 'Biji kopi',
        unit: 'g',
        is_active: true,
    });

    manager = await openPage(browser, { width: 1024, height: 768 });
    await signIn(manager, 'mira@lokalpos.test');
    cashier = await openPage(browser, { width: 1024, height: 768 });
    await signIn(cashier, 'kiki@lokalpos.test');
});

test('a cashier has no purchasing', async () => {
    await expect(cashier.getByRole('link', { name: 'Pembelian' })).toHaveCount(
        0,
    );
});

test('a manager adds a supplier', async () => {
    await manager.goto('/purchasing/suppliers');
    await sees(manager, 'Belum ada pemasok');

    await button(manager, 'Tambah').click();
    await sees(manager, 'Nama wajib diisi.');

    await field(manager, 'Pemasok baru').fill('CV Kopi Nusantara');
    await field(manager, 'Telepon').fill('0812345678');
    await button(manager, 'Tambah').click();

    await sees(manager, 'Pemasok disimpan.');
    await expect(row(manager, 'CV Kopi Nusantara')).toContainText('0812345678');
});

test('an order is drafted, sent, and cannot be edited afterwards', async () => {
    await manager.goto('/purchasing');
    await sees(manager, 'Belum ada pesanan pembelian');
    await manager.getByRole('link', { name: 'Pesanan baru' }).first().click();

    await button(manager, 'Simpan draf').click();
    await sees(manager, 'Pilih pemasok.');
    await sees(manager, 'Pilih bahan.');

    await field(manager, 'Pemasok').selectOption({
        label: 'CV Kopi Nusantara',
    });
    await field(manager, 'Bahan').selectOption({ label: 'Biji kopi' });
    await field(manager, 'Jumlah').fill('10');
    await field(manager, 'Satuan').selectOption('kg');
    await field(manager, 'Harga per kg').fill('150000');
    await expect(manager.getByText('Perkiraan total')).toContainText(
        '1.500.000',
    );
    await button(manager, 'Simpan draf').click();

    await sees(manager, 'Pesanan disimpan sebagai draf.');
    await expect(manager.getByText('Draf', { exact: true })).toBeVisible();
    await button(manager, 'Tandai sudah dipesan').click();
    await sees(manager, 'Pesanan ditandai sudah dipesan.');
    await expect(manager.getByRole('link', { name: 'Ubah draf' })).toHaveCount(
        0,
    );
});

test('goods arrive in two parts and stock follows', async () => {
    await manager.goto('/purchasing');
    await manager.getByRole('link', { name: /PO-JKT01/ }).click();

    await button(manager, 'Terima barang').click();
    const dialog = manager.locator('dialog[open]');
    await dialog.getByLabel('Biji kopi (g)').fill('12000');
    await dialog.getByRole('button', { name: 'Konfirmasi penerimaan' }).click();
    await sees(manager, 'Paling banyak 10.000 g.');

    await dialog.getByLabel('Biji kopi (g)').fill('4000');
    await dialog.getByRole('button', { name: 'Konfirmasi penerimaan' }).click();
    await sees(manager, 'Barang diterima. Stok bertambah.');
    await sees(manager, 'Diterima sebagian');

    await manager.goto('/stock');
    await expect(row(manager, 'Biji kopi')).toContainText('4.000');

    await manager.goto('/purchasing');
    await manager.getByRole('link', { name: /PO-JKT01/ }).click();
    await button(manager, 'Terima barang').click();
    await manager
        .locator('dialog[open]')
        .getByRole('button', { name: 'Konfirmasi penerimaan' })
        .click();
    await sees(manager, 'Barang diterima. Stok bertambah.');
    await expect(button(manager, 'Terima barang')).toHaveCount(0);

    await manager.goto('/stock');
    await expect(row(manager, 'Biji kopi')).toContainText('10.000');
});

test('the bill is paid in two instalments', async () => {
    await manager.goto('/purchasing');
    await manager.getByRole('link', { name: /PO-JKT01/ }).click();

    await button(manager, 'Catat pembayaran').click();
    const dialog = manager.locator('dialog[open]');
    await dialog.getByLabel('Jumlah dibayar').fill('2000000');
    await dialog.getByRole('button', { name: 'Catat pembayaran' }).click();
    await sees(manager, 'Paling banyak');

    await dialog.getByLabel('Jumlah dibayar').fill('500000');
    await dialog.getByLabel('Referensi').fill('TRX-1');
    await dialog.getByRole('button', { name: 'Catat pembayaran' }).click();
    await sees(manager, 'Pembayaran dicatat.');
    await sees(manager, 'Dibayar sebagian');

    await button(manager, 'Catat pembayaran').click();
    // The form offers what is still owed.
    await expect(
        manager.locator('dialog[open]').getByLabel('Jumlah dibayar'),
    ).toHaveValue('1000000');
    await manager
        .locator('dialog[open]')
        .getByRole('button', { name: 'Catat pembayaran' })
        .click();
    await sees(manager, 'Lunas');
    await expect(button(manager, 'Catat pembayaran')).toHaveCount(0);
});

test('purchasing screens fit a phone', async () => {
    await manager.setViewportSize(phone);
    for (const path of [
        '/purchasing',
        '/purchasing/new',
        '/purchasing/suppliers',
    ]) {
        await manager.goto(path);
        await expectNoSidewaysScroll(manager);
    }
});
