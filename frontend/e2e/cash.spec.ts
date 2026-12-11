import { expect, type Page, test } from '@playwright/test';
import {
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

// Cash registers, drawer sessions and reconciliation.
test.describe.configure({ mode: 'serial' });
watchSessions();

let cashier: Page;
let manager: Page;

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');
    cashier = await openPage(browser, phone);
    manager = await openPage(browser);
    await signIn(cashier, 'kiki@lokalpos.test');
    await signIn(manager, 'mira@lokalpos.test');
});

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });

const figure = (page: Page, label: string, amount: RegExp) =>
    expect(
        page
            .getByRole('region', { name: 'Ringkasan sesi' })
            .locator('div')
            .filter({ has: page.getByText(label, { exact: true }) })
            .locator('dd'),
    ).toHaveText(amount);

async function openDrawer(float: string) {
    await cashier.goto('/cash');
    await field(cashier, 'Mesin kasir').selectOption({ label: 'Kasir depan' });
    await field(cashier, 'Modal awal').fill(float);
    await button(cashier, 'Buka kas').click();
    await sees(cashier, 'Kas dibuka.');
}

test('a manager sets up a register', async () => {
    await cashier.goto('/cash');
    await sees(cashier, 'Minta manajer menambahkannya');

    await manager.goto('/cash/registers');
    await field(manager, 'Mesin kasir baru').fill('Kasir depan');
    await button(manager, 'Tambah').click();
    await expect(row(manager, 'Kasir depan')).toBeVisible();
    await field(manager, 'Mesin kasir baru').fill('Kasir depan');
    await button(manager, 'Tambah').click();
    await sees(manager, /sudah digunakan/);
});

test('a cashier opens the drawer and takes cash out', async () => {
    await openDrawer('200000');
    await figure(cashier, 'Seharusnya di laci', /Rp\s?200\.000/);

    await field(cashier, 'Jumlah').fill('999999');
    await field(cashier, 'Keperluan').fill('Beli es batu');
    await button(cashier, 'Catat').click();
    await sees(cashier, 'Melebihi uang di laci');

    await field(cashier, 'Jumlah').fill('25000');
    await button(cashier, 'Catat').click();
    await sees(cashier, 'Kas dicatat.');
    await figure(cashier, 'Seharusnya di laci', /Rp\s?175\.000/);
    await sees(cashier, 'Beli es batu');
    await expectNoSidewaysScroll(cashier);
});

test('a register in use stays active', async () => {
    await manager.reload();
    await sees(manager, 'Dipakai Kiki Kasir');
    await button(manager, 'Ubah').click();
    await manager.getByLabel('Aktif', { exact: true }).uncheck();
    await button(manager, 'Simpan').click();
    await sees(manager, 'Tutup dulu sesi kas');
});

test('closing short needs an explanation', async () => {
    await field(cashier, 'Uang di laci').fill('170000');
    await sees(cashier, /Kurang Rp\s?5\.000/);
    await button(cashier, 'Tutup kas').click();
    await button(cashier, 'Tutup sesi').click();
    await expect(cashier.getByRole('dialog')).toBeHidden();
    await expect(field(cashier, 'Catatan')).toHaveAttribute(
        'aria-invalid',
        'true',
    );

    await field(cashier, 'Catatan').fill('Salah memberi kembalian');
    await button(cashier, 'Tutup kas').click();
    await button(cashier, 'Tutup sesi').click();
    await sees(cashier, 'Kas ditutup.');

    await figure(cashier, 'Dihitung', /Rp\s?170\.000/);
    await sees(cashier, /Kurang Rp\s?5\.000/);
    await sees(cashier, 'Salah memberi kembalian');
    await expect(button(cashier, 'Catat')).toHaveCount(0);
    await expectNoSidewaysScroll(cashier);
});

test('a manager closes a drawer left open', async () => {
    await openDrawer('100000');

    await manager.goto('/cash/sessions');
    await expect(row(manager, 'Kurang')).toBeVisible();
    await row(manager, 'Terbuka').getByRole('link').click();
    await sees(manager, 'Sesi ini milik Kiki Kasir');
    await field(manager, 'Uang di laci').fill('100000');
    await field(manager, 'Catatan').fill('Kasir pulang lebih awal');
    await button(manager, 'Tutup kas').click();
    await button(manager, 'Tutup sesi').click();
    await sees(manager, 'Kas ditutup.');
    await sees(manager, 'oleh Mira Manajer');

    await cashier.goto('/cash');
    await expect(button(cashier, 'Buka kas')).toBeVisible();
    await cashier.goto('/cash/sessions');
    await expect(cashier.locator('tbody tr')).toHaveCount(2);
    await expectNoSidewaysScroll(cashier);
});
