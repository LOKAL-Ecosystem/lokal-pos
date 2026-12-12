import { expect, type Locator, type Page, test } from '@playwright/test';
import {
    callApi,
    expectNoSidewaysScroll,
    openPage,
    phone,
    resetDatabase,
    sees,
    signIn,
    watchSessions,
} from './support';

// Customers: registered at the till or by a manager, points earned and spent.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let cashier: Page;
let owner: Page;

type Scope = Page | Locator;

const button = (scope: Scope, name: string | RegExp) =>
    scope.getByRole('button', { name, exact: true });
const field = (scope: Scope, name: string) =>
    scope.getByLabel(name, { exact: true });
const dialog = (page: Page) => page.locator('dialog[open]');
const cart = (page: Page) =>
    page.getByRole('complementary', { name: 'Keranjang' });

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    owner = await openPage(browser, { width: 1024, height: 768 });
    await signIn(owner);
    const branches = await callApi<{ data: { id: number; code: string }[] }>(
        owner,
        'GET',
        '/branches',
    );
    const branch = branches.data.find((b) => b.code === 'JKT01')!.id;
    const category = await callApi(owner, 'POST', '/categories', {
        name: 'Kopi',
    });
    await callApi(owner, 'POST', '/products', {
        category_id: category.data.id,
        needs_preparation: false,
        is_active: true,
        name: 'Kopi tubruk',
        modifier_group_ids: [],
        variants: [
            {
                name: 'Reguler',
                price: '15000',
                is_default: true,
                is_active: true,
            },
        ],
    });

    manager = await openPage(browser, { width: 1024, height: 768 });
    await signIn(manager, 'mira@lokalpos.test');
    await callApi(manager, 'POST', `/branches/${branch}/cash-registers`, {
        name: 'Kasir depan',
        is_active: true,
    });

    cashier = await openPage(browser, { width: 1024, height: 768 });
    await signIn(cashier, 'kiki@lokalpos.test');
    await cashier.goto('/cash');
    await field(cashier, 'Mesin kasir').selectOption({ label: 'Kasir depan' });
    await field(cashier, 'Modal awal').fill('100000');
    await button(cashier, 'Buka kas').click();
    await sees(cashier, 'Kas dibuka.');
});

test('a manager registers a customer and finds them by phone', async () => {
    await manager.goto('/customers');
    await sees(manager, 'Belum ada pelanggan');
    await manager
        .getByRole('button', { name: 'Tambah pelanggan' })
        .first()
        .click();
    await field(dialog(manager), 'Nama').fill('Budi Santoso');
    await field(dialog(manager), 'Telepon').fill('0812 3456 7890');
    await button(dialog(manager), 'Simpan').click();
    await sees(manager, 'Pelanggan disimpan.');

    await field(manager, 'Cari nama atau telepon').fill('08123456');
    await expect(
        manager.getByRole('link', { name: /Budi Santoso/ }),
    ).toBeVisible();
    await field(manager, 'Cari nama atau telepon').fill('zzz');
    await sees(manager, 'Tidak ada yang cocok');
});

test('the same phone number cannot be registered twice', async () => {
    await manager.goto('/customers');
    await manager
        .getByRole('button', { name: 'Tambah pelanggan' })
        .first()
        .click();
    await field(dialog(manager), 'Nama').fill('Budi Dua');
    await field(dialog(manager), 'Telepon').fill('081234567890');
    await button(dialog(manager), 'Simpan').click();
    await expect(dialog(manager)).toContainText(/sudah/i);
});

test('a manager gives points with a reason', async () => {
    await manager.goto('/customers');
    await manager.getByRole('link', { name: /Budi Santoso/ }).click();
    await button(manager, 'Sesuaikan poin').click();
    await field(dialog(manager), 'Tambah atau kurangi poin').fill('100');
    await button(dialog(manager), 'Simpan').click();
    await expect(dialog(manager)).toContainText('Alasan wajib diisi.');
    await field(dialog(manager), 'Alasan').fill('Hadiah pembukaan');
    await button(dialog(manager), 'Simpan').click();
    await sees(manager, 'Poin disesuaikan.');
    await expect(
        manager
            .getByRole('list', { name: /Ringkasan/ })
            .or(manager.getByLabel('Ringkasan pelanggan')),
    ).toContainText('100');
    await sees(manager, 'Hadiah pembukaan');
});

test('a cashier attaches the customer and pays part with points', async () => {
    await cashier.goto('/pos');
    await cashier
        .getByRole('button', { name: /^Kopi tubruk/ })
        .first()
        .click();
    await expect(cart(cashier)).toContainText(/Rp\s?15\.000/);

    await button(cashier, 'Pilih pelanggan').click();
    await field(dialog(cashier), 'Cari pelanggan').fill('Budi');
    await dialog(cashier)
        .getByRole('button', { name: /Budi Santoso/ })
        .click();
    await expect(cart(cashier)).toContainText('Budi Santoso');

    await button(cashier, 'Bayar').click();
    await sees(cashier, /Saldo 100 poin/);
    // Half of 15,000 at Rp100 a point.
    await sees(cashier, /maksimal 75/);
    await field(dialog(cashier), 'Tukar poin (maksimal 75)').fill('400');
    await expect(
        field(dialog(cashier), 'Tukar poin (maksimal 75)'),
    ).toHaveValue('75');
    await field(dialog(cashier), 'Tukar poin (maksimal 75)').fill('40');
    await sees(cashier, /Potongan poin Rp\s?4\.000/);
    await dialog(cashier)
        .getByLabel(/Uang diterima/)
        .fill('20000');
    await expect(dialog(cashier)).toContainText(/Rp\s?9\.000/);
    await button(cashier, 'Terima pembayaran').click();

    await expect(dialog(cashier)).toContainText('Poin dipakai 40');
    await expect(dialog(cashier)).toContainText('Poin didapat 1');
    await button(cashier, 'Selesai').click();
});

test('the balance and history follow the sale', async () => {
    await manager.goto('/customers');
    await manager.getByRole('link', { name: /Budi Santoso/ }).click();
    await expect(manager.getByLabel('Ringkasan pelanggan')).toContainText('61');
    await sees(manager, 'Hadiah pembukaan');
    await expectNoSidewaysScroll(manager);
});

test('a cashier registers a new customer at the till', async () => {
    await cashier.goto('/pos');
    await cashier
        .getByRole('button', { name: /^Kopi tubruk/ })
        .first()
        .click();
    await button(cashier, 'Pilih pelanggan').click();
    await field(dialog(cashier), 'Cari pelanggan').fill('Sari');
    await button(dialog(cashier), 'Daftarkan pelanggan baru').click();
    await expect(field(dialog(cashier), 'Nama')).toHaveValue('Sari');
    await button(dialog(cashier), 'Simpan').click();
    await expect(cart(cashier)).toContainText('Sari');
    await button(cashier, 'Bayar').click();
    await sees(cashier, 'Belum ada poin yang bisa ditukar.');
    await cashier.keyboard.press('Escape');
});

test('a cashier cannot edit customers or see the levels', async () => {
    await cashier.goto('/customers');
    await expect(cashier.getByRole('link', { name: 'Tingkat' })).toHaveCount(0);
    await cashier.getByRole('link', { name: /Budi Santoso/ }).click();
    await expect(button(cashier, 'Sesuaikan poin')).toHaveCount(0);
    await expect(button(cashier, 'Hapus')).toHaveCount(0);
});

test('the owner reshapes a level', async () => {
    await owner.goto('/customers/levels');
    await sees(owner, 'Silver');
    await owner
        .locator('li', { hasText: 'Silver' })
        .getByRole('button', { name: 'Ubah' })
        .click();
    await field(dialog(owner), 'Nama').fill('Perak');
    await field(dialog(owner), 'Total belanja minimal (Rp)').fill('1500000');
    await button(dialog(owner), 'Simpan').click();
    await sees(owner, 'Tingkat disimpan.');
    await sees(owner, 'Perak');
});

test('on a phone the customer list does not scroll sideways', async ({
    browser,
}) => {
    const small = await openPage(browser, phone);
    await signIn(small, 'mira@lokalpos.test');
    await small.goto('/customers');
    await sees(small, 'Budi Santoso');
    await expectNoSidewaysScroll(small);
});
