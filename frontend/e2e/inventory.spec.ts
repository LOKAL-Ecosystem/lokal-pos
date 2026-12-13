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

// Ingredients, stock entries, adjustments, opname and the ledger.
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

const stockOf = (page: Page, name: string, amount: string) =>
    expect(row(page, name).getByText(amount)).toBeVisible();

test('ingredients are central, stock needs a branch', async () => {
    await owner.goto('/stock');
    await sees(owner, 'Pilih satu cabang');

    await owner.goto('/stock/ingredients');
    await sees(owner, 'Belum ada bahan baku');

    for (const [name, unit] of [
        ['Biji kopi', 'g'],
        ['Susu segar', 'ml'],
        ['Gelas', 'pcs'],
    ] as const) {
        await owner.getByLabel('Bahan baru').fill(name);
        await owner.getByLabel('Satuan').selectOption(unit);
        await owner
            .getByRole('button', { name: 'Tambah', exact: true })
            .click();
        await expect(owner.getByRole('cell', { name })).toBeVisible();
    }

    await owner
        .getByLabel('Pilih cabang')
        .selectOption({ label: 'Cabang Menteng' });
});

test('stock comes in with its price', async () => {
    await owner.goto('/stock/entry');
    await field(owner, 'Bahan').selectOption({ label: 'Biji kopi' });
    const save = owner.getByRole('button', { name: 'Simpan' });

    // Ambiguous between 1250 and 1.25: refused rather than guessed.
    await field(owner, 'Jumlah').fill('1.250');
    await save.click();
    await sees(owner, 'tanpa titik ribuan');

    await field(owner, 'Jumlah').fill('2,5');
    await field(owner, 'Satuan').selectOption('kg');
    await owner.getByLabel('Total harga beli').fill('375000');
    await owner.getByRole('button', { name: 'Tambah bahan' }).click();
    await field(owner, 'Bahan').nth(1).selectOption({ label: 'Susu segar' });
    await field(owner, 'Jumlah').nth(1).fill('3000');
    await save.click();

    await sees(owner, 'Stok dicatat.');
    await stockOf(owner, 'Biji kopi', '2.500 g');
    await sees(owner, /Rp\s?375\.000/);
});

test('taking out more than there is is refused on the line', async () => {
    await owner.goto('/stock/entry');
    await owner.getByLabel('Jenis pencatatan').selectOption('waste');
    await field(owner, 'Bahan').selectOption({ label: 'Susu segar' });
    await field(owner, 'Jumlah').fill('5000');
    const save = owner.getByRole('button', { name: 'Simpan' });
    await save.click();
    await sees(owner, 'Tulis alasannya.');

    await field(owner, 'Catatan').fill('Basi');
    await save.click();
    await sees(owner, 'Stok Susu segar tidak cukup. Tersedia 3.000 ml.');

    await field(owner, 'Jumlah').fill('500');
    await save.click();
    await stockOf(owner, 'Susu segar', '2.500 ml');
});

test('a minimum flags low stock', async () => {
    const minimum = owner.getByLabel('Stok minimum Susu segar (ml)');
    await minimum.fill('3000');
    await minimum.press('Enter');
    await stockOf(owner, 'Susu segar', 'Menipis');

    await owner.getByLabel('Hanya yang menipis').check();
    await expect(row(owner, 'Biji kopi')).toHaveCount(0);
    await owner.getByLabel('Hanya yang menipis').uncheck();
});

test('an adjustment needs a second person', async () => {
    await manager.goto('/stock/adjustments/new');
    await manager.getByLabel('Alasan penyesuaian').fill('Biji tumpah');
    await field(manager, 'Bahan').selectOption({ label: 'Biji kopi' });
    await field(manager, 'Jumlah').fill('100');
    await expectNoSidewaysScroll(manager);
    await manager.getByRole('button', { name: 'Kirim pengajuan' }).click();
    await manager.getByRole('link', { name: 'Biji tumpah' }).click();
    await sees(manager, '-100 g');
    const approve = { name: 'Setujui dan ubah stok' };
    await expect(manager.getByRole('button', approve)).toHaveCount(0);

    await owner.goto('/stock/adjustments');
    await owner.getByRole('link', { name: 'Biji tumpah' }).click();
    await owner.getByRole('button', approve).click();
    await sees(owner, 'Stok disesuaikan.');
    await owner.goto('/stock');
    await stockOf(owner, 'Biji kopi', '2.400 g');
});

test('an opname is counted by one and approved by another', async () => {
    await manager.goto('/stock/opnames');
    await manager.getByRole('button', { name: 'Mulai opname' }).first().click();
    await manager.getByLabel('Jumlah fisik Biji kopi').fill('2,35');
    await manager.getByLabel('Satuan Biji kopi').selectOption('kg');
    await manager.getByLabel('Jumlah fisik Gelas').fill('40');
    await sees(manager, '-50 g');
    await manager.getByRole('button', { name: 'Simpan', exact: true }).click();
    await sees(manager, 'Hitungan disimpan.');

    await manager.reload();
    await expect(manager.getByLabel('Jumlah fisik Biji kopi')).toHaveValue(
        '2350',
    );
    await expectNoSidewaysScroll(manager);
    await manager.getByRole('button', { name: 'Ajukan' }).click();
    await sees(manager, 'Opname diajukan.');
    await expect(manager.getByRole('button', { name: 'Setujui' })).toHaveCount(
        0,
    );

    await owner.goto('/stock/opnames');
    await owner.getByRole('row').nth(1).getByRole('link').click();
    await owner.getByRole('button', { name: 'Setujui' }).click();
    await owner
        .getByRole('dialog')
        .getByRole('button', { name: 'Setujui' })
        .click();
    await sees(owner, 'Stok diperbarui.');

    await owner.goto('/stock');
    await stockOf(owner, 'Biji kopi', '2.350 g');
    await stockOf(owner, 'Gelas', '40 pcs');
    // Not counted, so unchanged.
    await stockOf(owner, 'Susu segar', '2.500 ml');
});

test('the ledger lists and filters every movement', async () => {
    await owner.goto('/stock/movements');
    await expect(row(owner, 'Penyesuaian').first()).toBeVisible();
    await owner.getByLabel('Saring jenis').selectOption('waste');
    await expect(row(owner, 'Basi')).toBeVisible();
    await expect(owner.locator('tbody tr')).toHaveCount(1);

    await manager.goto('/stock/movements');
    await expect(row(manager, 'Biji kopi').first()).toBeVisible();
    await expectNoSidewaysScroll(manager);
    await expect(manager.getByRole('link', { name: 'Bahan baku' })).toHaveCount(
        0,
    );
});

test('stock stays with its branch, and a stocked ingredient stays', async () => {
    await owner
        .getByLabel('Pilih cabang')
        .selectOption({ label: 'Cabang Dago' });
    await owner.goto('/stock');
    await stockOf(owner, 'Biji kopi', '0 g');

    await owner.goto('/stock/ingredients');
    await row(owner, 'Biji kopi')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await owner
        .getByRole('dialog')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await sees(owner, 'Bahan masih punya stok');
});
