import { Buffer } from 'node:buffer';
import { expect, type Page, test } from '@playwright/test';
import {
    expectNoSidewaysScroll,
    watchSessions,
    field,
    openPage,
    phone,
    resetDatabase,
    row,
    sees,
    signIn,
} from './support';

// Categories, modifiers, products, images and branch pricing.
test.describe.configure({ mode: 'serial' });
watchSessions();

let owner: Page;
let manager: Page;

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');
    owner = await openPage(browser);
    manager = await openPage(browser, phone);
    await signIn(owner);
    await signIn(manager, 'mira@lokalpos.test');
});

const heading = (page: Page, name: string) =>
    expect(page.getByRole('heading', { name })).toBeVisible();

test('categories are added, kept unique and renamed', async () => {
    await owner.goto('/categories');
    await sees(owner, 'Belum ada kategori');
    const add = owner.getByRole('button', { name: 'Tambah', exact: true });

    for (const name of ['Coffee', 'Food']) {
        await owner.getByLabel('Kategori baru').fill(name);
        await add.click();
        await expect(owner.getByRole('cell', { name })).toBeVisible();
    }

    await owner.getByLabel('Kategori baru').fill('Coffee');
    await add.click();
    await sees(owner, /sudah digunakan/);

    await row(owner, 'Food').getByRole('button', { name: 'Ubah' }).click();
    await owner.getByLabel('Ubah nama').fill('Makanan');
    await owner.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(owner.getByRole('cell', { name: 'Makanan' })).toBeVisible();
});

test('a modifier group is created', async () => {
    await owner.goto('/modifiers/new');
    await owner.getByLabel('Nama grup').fill('Tambahan Kopi');
    await owner.getByLabel('Maksimal pilih').fill('2');
    await owner.getByLabel('Nama pilihan').fill('Extra shot');
    await owner.getByLabel('Harga tambahan').fill('5000');
    await owner.getByRole('button', { name: 'Tambah pilihan' }).click();
    await owner.getByLabel('Nama pilihan').nth(1).fill('Oat milk');
    await owner.getByLabel('Harga tambahan').nth(1).fill('8000');
    await owner.getByRole('button', { name: 'Simpan grup' }).click();
    await expect(
        owner.getByRole('link', { name: 'Tambahan Kopi' }),
    ).toBeVisible();
    await sees(owner, 'Opsional, maks. 2');
});

test('a product with two variants is saved, and saving again adds none', async () => {
    await owner.goto('/products/new');
    await owner.getByLabel('Nama produk').fill('Es Kopi Susu');
    await owner.getByLabel('Kategori').selectOption({ label: 'Coffee' });
    await owner.getByLabel('SKU').fill('EKS-R');
    const save = owner.getByRole('button', { name: 'Simpan produk' });

    // A thousands separator must not be read as a decimal point.
    await owner.getByLabel('Harga jual').fill('22.000');
    await save.click();
    await sees(owner, 'Isi angka tanpa pemisah ribuan');

    await owner.getByLabel('Harga jual').fill('22000');
    await owner.getByLabel('Modal').fill('8000');
    await owner.getByRole('button', { name: 'Tambah varian' }).click();
    await owner.getByLabel('Nama varian').nth(1).fill('Besar');
    await owner.getByLabel('SKU').nth(1).fill('EKS-L');
    await owner.getByLabel('Harga jual').nth(1).fill('27000');
    await owner.getByRole('checkbox', { name: /Tambahan Kopi/ }).check();
    await save.click();
    await heading(owner, 'Es Kopi Susu');

    await owner.getByLabel('Deskripsi').fill('Kopi susu gula aren.');
    await save.click();
    await expect(save).toBeDisabled();
    await owner.reload();
    await expect(owner.getByLabel('Nama varian')).toHaveCount(2);
    await expect(owner.getByLabel('Harga jual').nth(0)).toHaveValue('22000');
    await expect(
        owner.getByRole('checkbox', { name: /Tambahan Kopi/ }),
    ).toBeChecked();
});

test('a SKU in use is reported under its field', async () => {
    await owner.goto('/products/new');
    await owner.getByLabel('Nama produk').fill('Americano');
    await owner.getByLabel('Kategori').selectOption({ label: 'Coffee' });
    await owner.getByLabel('SKU').fill('EKS-R');
    await owner.getByLabel('Harga jual').fill('20000');
    await owner.getByRole('button', { name: 'Simpan produk' }).click();
    await sees(owner, /SKU sudah/);
    await owner.getByLabel('SKU').fill('AMR');
    await owner.getByRole('button', { name: 'Simpan produk' }).click();
    await heading(owner, 'Americano');
});

test('a product image is validated, shown and removed', async () => {
    const art = await owner.context().newPage();
    await art.setContent(
        '<div style="width:300px;height:300px;background:#6F4E37"></div>',
    );
    const png = await art.locator('div').screenshot();
    await art.close();

    await owner.goto('/products');
    await owner.getByRole('link', { name: 'Es Kopi Susu' }).click();
    const input = owner.getByLabel('Pilih gambar produk');

    await input.setInputFiles({
        name: 'fake.png',
        mimeType: 'image/png',
        buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"/>'),
    });
    await sees(owner, /gambar harus/i);

    await input.setInputFiles({
        name: 'kopi.png',
        mimeType: 'image/png',
        buffer: png,
    });
    // Loaded from storage, not merely referenced.
    await expect
        .poll(() =>
            owner.evaluate(() =>
                [...document.images].some(
                    (image) =>
                        image.src.includes('/storage/') &&
                        image.naturalWidth > 0,
                ),
            ),
        )
        .toBe(true);

    // Also deletes the file, so test runs leave nothing in storage.
    await owner.getByRole('button', { name: 'Hapus gambar' }).click();
    await sees(owner, 'Gambar dihapus.');
});

test('the product list searches by SKU and filters by category', async () => {
    await owner.goto('/products');
    const americano = owner.getByRole('link', { name: 'Americano' });
    await expect(americano).toBeVisible();
    await sees(owner, /Rp\s?22\.000 – Rp\s?27\.000/);

    await owner.getByLabel('Cari nama, kode, atau SKU').fill('EKS-L');
    await expect(americano).toHaveCount(0);
    await owner.getByLabel('Cari nama, kode, atau SKU').fill('');
    await owner
        .getByLabel('Saring kategori')
        .selectOption({ label: 'Makanan' });
    await sees(owner, 'Tidak ada produk yang cocok');
});

test('a category in use cannot be deleted', async () => {
    await owner.goto('/categories');
    await row(owner, 'Coffee').getByRole('button', { name: 'Hapus' }).click();
    await owner
        .getByRole('dialog')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await sees(owner, 'Kategori masih dipakai produk');
});

test('a manager prices their own branch on a phone', async () => {
    await manager.goto('/menu');
    await heading(manager, 'Menu Cabang Menteng');
    const price = field(manager, 'Harga cabang untuk Es Kopi Susu Reguler');
    await price.fill('25000');
    await price.press('Enter');
    await sees(manager, 'Harga cabang disimpan.');
    await manager.getByLabel('Americano Reguler tersedia').click();
    await sees(manager, 'Ditandai habis.');

    await manager.reload();
    await expect(price).toHaveValue('25000');
    await expect(
        manager.getByLabel('Americano Reguler tersedia'),
    ).not.toBeChecked();
    await expectNoSidewaysScroll(manager);

    await manager.goto('/products');
    await sees(manager, 'Anda tidak punya akses');
});

test('the other branch keeps the central price', async () => {
    await owner.goto('/menu');
    await sees(owner, 'Pilih satu cabang');
    await owner
        .getByLabel('Pilih cabang')
        .selectOption({ label: 'Cabang Dago' });
    await expect(
        field(owner, 'Harga cabang untuk Es Kopi Susu Reguler'),
    ).toHaveValue('');
    await expect(owner.getByLabel('Americano Reguler tersedia')).toBeChecked();
});

test('a deleted product leaves the list', async () => {
    await owner.goto('/products');
    await owner.getByRole('link', { name: 'Americano' }).click();
    await owner.getByRole('button', { name: 'Hapus produk' }).click();
    await owner
        .getByRole('dialog')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await sees(owner, 'Produk dihapus.');
    await expect(
        owner.getByRole('link', { name: 'Es Kopi Susu' }),
    ).toBeVisible();
    await expect(owner.getByRole('link', { name: 'Americano' })).toHaveCount(0);
});
