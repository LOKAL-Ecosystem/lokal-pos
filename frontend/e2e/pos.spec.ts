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

// The selling screen: cart, payment, open bills, tables, history, reversals
// and the day's figures.
test.describe.configure({ mode: 'serial' });
watchSessions();

let cashier: Page;
let manager: Page;
let branch: number;

const button = (page: Page, name: string | RegExp) =>
    page.getByRole('button', { name, exact: true });
const cart = (page: Page) =>
    page.getByRole('complementary', { name: 'Keranjang' });
const dialog = (page: Page) => page.locator('dialog[open]');
const paper = (page: Page) => page.locator('.print-root');
const product = (page: Page, name: string) =>
    page.getByRole('button', { name: new RegExp(`^${name}`) }).first();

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
        cash_rounding: 100,
        allow_open_bill: true,
        receipt_settings: { footer: 'Terima kasih', paper_width: 58 },
    });

    const category = await callApi(owner, 'POST', '/categories', {
        name: 'Kopi',
    });
    const group = await callApi(owner, 'POST', '/modifier-groups', {
        name: 'Tambahan',
        min_select: 0,
        max_select: 1,
        modifiers: [{ name: 'Extra shot', price: '5000', is_active: true }],
    });
    const base = {
        category_id: category.data.id,
        needs_preparation: true,
        is_active: true,
    };
    const variant = (name: string, price: string, first = true) => ({
        name,
        price,
        is_default: first,
        is_active: true,
    });
    await callApi(owner, 'POST', '/products', {
        ...base,
        name: 'Kopi tubruk',
        modifier_group_ids: [],
        variants: [variant('Reguler', '15000')],
    });
    await callApi(owner, 'POST', '/products', {
        ...base,
        name: 'Es kopi susu',
        modifier_group_ids: [group.data.id],
        variants: [
            variant('Reguler', '22000'),
            variant('Besar', '27000', false),
        ],
    });

    manager = await openPage(browser);
    await signIn(manager, 'mira@lokalpos.test');
    await callApi(manager, 'POST', `/branches/${branch}/cash-registers`, {
        name: 'Kasir depan',
        is_active: true,
    });

    cashier = await openPage(browser, { width: 1024, height: 768 });
    await cashier.addInitScript(() => {
        window.print = () => undefined;
    });
    await signIn(cashier, 'kiki@lokalpos.test');
});

test('a manager adds a table', async () => {
    await manager.goto('/pos/tables');
    await field(manager, 'Meja baru').fill('Meja 1');
    await button(manager, 'Tambah').click();
    await expect(row(manager, 'Meja 1')).toBeVisible();
});

test('payment waits for an open drawer', async () => {
    await cashier.goto('/pos');
    await sees(cashier, 'Kas belum dibuka');
    await product(cashier, 'Kopi tubruk').click();
    await expect(button(cashier, 'Bayar')).toBeDisabled();

    await cashier.goto('/cash');
    await field(cashier, 'Mesin kasir').selectOption({ label: 'Kasir depan' });
    await field(cashier, 'Modal awal').fill('100000');
    await button(cashier, 'Buka kas').click();
    await sees(cashier, 'Kas dibuka.');
});

test('a cash sale with options gives change and a receipt', async () => {
    await cashier.goto('/pos');
    // The cart survived leaving the screen.
    await expect(cart(cashier)).toContainText('Kopi tubruk');
    await button(cashier, 'Takeaway').click();

    await product(cashier, 'Es kopi susu').click();
    await dialog(cashier).getByRole('radio', { name: /Besar/ }).check();
    await dialog(cashier)
        .getByRole('checkbox', { name: /Extra shot/ })
        .check();
    await button(cashier, 'Masukkan keranjang').click();

    // 15,000 + 32,000 plus 10% tax.
    await expect(cart(cashier)).toContainText(/Rp\s?51\.700/);
    await expectNoSidewaysScroll(cashier);

    await button(cashier, 'Bayar').click();
    await dialog(cashier)
        .getByLabel(/Uang diterima/)
        .fill('50000');
    await expect(dialog(cashier)).toContainText('Uang diterima kurang.');
    await expect(button(cashier, 'Terima pembayaran')).toBeDisabled();
    await dialog(cashier)
        .getByLabel(/Uang diterima/)
        .fill('100000');
    await expect(dialog(cashier)).toContainText(/Rp\s?48\.300/);
    await button(cashier, 'Terima pembayaran').click();

    await expect(dialog(cashier)).toContainText(/Kembalian Rp\s?48\.300/);
    await button(cashier, 'Cetak struk').click();
    await expect(paper(cashier)).toContainText('Es kopi susu (Besar)');
    await expect(paper(cashier)).toContainText('+ Extra shot');
    await expect(paper(cashier)).toContainText('Terima kasih');
    await expect(paper(cashier)).not.toContainText('CETAK ULANG');
    await button(cashier, 'Selesai').click();
    await expect(cart(cashier)).toContainText('Keranjang kosong');
});

test('a payment split between QRIS and cash', async () => {
    await product(cashier, 'Kopi tubruk').click();
    await expect(cart(cashier)).toContainText(/Rp\s?16\.500/);
    await button(cashier, 'Bayar').click();
    await button(cashier, 'Bagi pembayaran').click();
    await expect(dialog(cashier)).toContainText('Isi jumlah');
    await dialog(cashier).getByLabel('Jumlah 2').fill('10000');
    await expect(dialog(cashier)).toContainText(/tagihan tunai Rp\s?6\.500/);
    await button(cashier, 'Terima pembayaran').click();
    await sees(cashier, 'Pembayaran diterima');
    await button(cashier, 'Selesai').click();
});

test('an open bill is added to, reduced by a manager, then paid', async () => {
    await button(cashier, 'Dine-in').click();
    await product(cashier, 'Kopi tubruk').click();
    await product(cashier, 'Kopi tubruk').click();
    await cashier.getByLabel('Meja').selectOption({ label: 'Meja 1' });
    await button(cashier, 'Simpan tagihan').click();
    await sees(cashier, /Tagihan .* disimpan/);

    await cashier.getByRole('link', { name: 'Tagihan', exact: true }).click();
    await cashier.getByRole('link', { name: /Meja 1/ }).click();
    await expect(button(cashier, 'Kurangi')).toHaveCount(0);
    await cashier.getByRole('link', { name: 'Tambah item' }).click();
    await product(cashier, 'Kopi tubruk').click();
    await expect(cart(cashier)).toContainText('Tambahan');
    await button(cashier, 'Tambahkan ke tagihan').click();
    await sees(cashier, 'Item ditambahkan');
    await expect(button(cashier, /Bayar Rp\s?49\.500/)).toBeVisible();

    await manager.goto('/pos/bills');
    await manager.getByRole('link', { name: /Meja 1/ }).click();
    await button(manager, 'Kurangi').first().click();
    await field(manager, 'Jumlah dikurangi').fill('1');
    await field(manager, 'Alasan').fill('Salah pesan');
    await button(manager, 'Kurangi pesanan').click();
    await sees(manager, 'Pesanan dikurangi.');
    await expect(button(manager, /Bayar Rp\s?33\.000/)).toBeVisible();

    await cashier.reload();
    await button(cashier, 'Cetak tagihan').click();
    await expect(paper(cashier)).toContainText('BELUM DIBAYAR');
    await button(cashier, /Bayar Rp\s?33\.000/).click();
    await button(cashier, 'Terima pembayaran').click();
    await sees(cashier, 'Pembayaran diterima');
    await button(cashier, 'Selesai').click();
    await sees(cashier, 'Lunas');
});

test('a receipt printed again says so', async () => {
    await cashier.goto('/pos/receipts');
    await expect(cashier.locator('tbody tr')).toHaveCount(3);
    // The oldest sale was printed once already.
    await cashier.locator('tbody tr').last().getByRole('button').click();
    await expect(paper(cashier)).toContainText('CETAK ULANG');
    await expectNoSidewaysScroll(cashier);
});

test('a cashier asks for a refund and a manager approves it', async () => {
    await cashier.goto('/pos/receipts');
    await cashier.locator('tbody tr').last().getByRole('link').click();
    await button(cashier, 'Ajukan refund').click();
    await dialog(cashier)
        .getByLabel('Jumlah Kopi tubruk (Reguler)')
        .selectOption('1');
    await field(cashier, 'Alasan').fill('Salah pesan');
    await button(cashier, 'Kirim pengajuan').click();
    await expect(dialog(cashier)).toContainText(
        /Pengajuan Rp\s?16\.500 sudah dikirim/,
    );
    await button(cashier, 'Selesai').click();
    await sees(cashier, /Refund · Menunggu persetujuan/);
    await expect(button(cashier, 'Ajukan refund')).toHaveCount(0);
    await expect(button(cashier, 'Setujui')).toHaveCount(0);

    await manager.goto('/pos/receipts');
    await manager.getByRole('link', { name: /^Periksa/ }).click();
    await button(manager, 'Setujui').click();
    await sees(manager, /Disetujui\. Kembalikan/);
    await sees(manager, /Refund · Disetujui/);
    await sees(manager, '1 dikembalikan');
});

test('a manager voids a sale straight away', async () => {
    await manager.goto('/pos/receipts');
    await manager.locator('tbody tr').nth(1).getByRole('link').click();
    await button(manager, 'Void').click();
    await dialog(manager)
        .getByRole('checkbox', { name: 'Kembalikan bahan ke stok' })
        .check();
    await field(manager, 'Alasan').fill('Dobel input');
    await button(manager, 'Proses void').click();
    await expect(dialog(manager)).toContainText('Void tercatat');
    await button(manager, 'Selesai').click();
    await sees(manager, /Void · Disetujui/);

    await manager.goto('/pos/receipts');
    await field(manager, 'Status').selectOption('voided');
    await expect(manager.locator('tbody tr')).toHaveCount(1);
});

test('an unpaid bill is cancelled by a manager', async () => {
    await cashier.goto('/pos');
    await button(cashier, 'Dine-in').click();
    await product(cashier, 'Kopi tubruk').click();
    await cashier.getByLabel('Meja').selectOption({ label: 'Meja 1' });
    await button(cashier, 'Simpan tagihan').click();
    await sees(cashier, /Tagihan .* disimpan/);

    await manager.goto('/pos/bills');
    await manager.getByRole('link', { name: /Meja 1/ }).click();
    await button(manager, 'Batalkan pesanan').click();
    await field(manager, 'Alasan').fill('Tamu pergi');
    await dialog(manager)
        .getByRole('button', { name: 'Batalkan pesanan' })
        .click();
    await sees(manager, 'Pesanan dibatalkan.');
    await sees(manager, /· Dibatalkan/);
    await expect(button(manager, /^Bayar/)).toHaveCount(0);
});

test('the dashboard shows what is left of the day', async () => {
    await manager.goto('/');
    const summary = manager.locator('dl[aria-label="Ringkasan"]');
    // Sales of 47,000 and 30,000 net, less one coffee refunded; the void is out.
    await expect(summary).toContainText(/Rp\s?62\.000/);
    await expect(summary).toContainText(/Rp\s?68\.200/);
    await expectNoSidewaysScroll(manager);

    // The hours chart marks the sales' hour, and every chart can be read as a table.
    await sees(manager, 'Jam ramai');
    const hours = manager.getByRole('region', { name: 'Jam ramai' });
    await expect(
        hours.getByRole('img', { name: /transaksi/ }).first(),
    ).toBeVisible();
    await hours.getByRole('button', { name: 'Tabel' }).click();
    await expect(hours.getByRole('row').nth(1)).toContainText('Rp');
    const methods = manager.getByRole('region', { name: 'Metode pembayaran' });
    await expect(methods.getByRole('list')).toContainText(/Rp\s?\d/);

    // Over a week the daily trend appears, and the pointer reads a day off it.
    await button(manager, '7 hari').click();
    const trend = manager.getByRole('region', {
        name: 'Penjualan bersih per hari',
    });
    await expect(trend).toBeVisible();
    await expect(trend).toContainText('Periode sebelumnya');
    const plot = trend.getByRole('img', { name: 'Penjualan bersih per hari' });
    const box = (await plot.boundingBox())!;
    await manager.mouse.move(box.x + box.width - 20, box.y + box.height / 2);
    await expect(trend.getByRole('status')).toContainText(/Rp\s?\d/);
    await expectNoSidewaysScroll(manager);

    await button(manager, 'Kemarin').click();
    await sees(manager, 'Belum ada pembayaran');

    await manager.setViewportSize(phone);
    await button(manager, 'Hari ini').click();
    await expect(summary).toContainText(/Rp\s?62\.000/);
    await expectNoSidewaysScroll(manager);

    await cashier.goto('/');
    await sees(cashier, 'Cabang terpilih');
    await expect(cashier.getByText('Penjualan bersih')).toHaveCount(0);
});

test('on a phone the cart opens as a sheet', async () => {
    await cashier.setViewportSize(phone);
    await cashier.goto('/pos');
    await expect(cart(cashier)).toBeHidden();
    await product(cashier, 'Kopi tubruk').click();
    await expectNoSidewaysScroll(cashier);
    await cashier.getByRole('button', { name: /^Keranjang \(1\)/ }).click();
    await expect(button(cashier, 'Bayar')).toBeVisible();
    await expectNoSidewaysScroll(cashier);
    await button(cashier, 'Kembali ke menu').click();
    await expect(cart(cashier)).toBeHidden();
});
