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

// Stock between branches: Menteng asks, Dago approves and ships, Menteng receives.
test.describe.configure({ mode: 'serial' });
watchSessions();

let sender: Page;
let asker: Page;

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    // The owner stands in for the manager of the sending branch.
    sender = await openPage(browser);
    await signIn(sender);
    const me = await callApi<{
        data: { branches: { id: number; name: string }[] };
    }>(sender, 'GET', '/me');
    const dago = me.data.branches.find((b) => b.name === 'Cabang Dago')!.id;
    const beans = await callApi(sender, 'POST', '/ingredients', {
        name: 'Biji kopi',
        unit: 'g',
        is_active: true,
    });
    await callApi(
        sender,
        'POST',
        `/branches/${dago}/stock-entries`,
        {
            type: 'manual_in',
            items: [
                {
                    ingredient_id: beans.data.id,
                    quantity: '1000',
                    unit: 'g',
                    total_cost: '150000',
                },
            ],
        },
        { 'Idempotency-Key': 'transfers-spec' },
    );
    await sender.goto('/stock/transfers');
    await sender
        .getByLabel('Pilih cabang')
        .selectOption({ label: 'Cabang Dago' });

    asker = await openPage(browser, { width: 1024, height: 768 });
    await signIn(asker, 'mira@lokalpos.test');
});

test('a branch asks another for stock', async () => {
    await asker.goto('/stock/transfers');
    await sees(asker, 'Belum ada transfer');
    await asker.getByRole('link', { name: 'Minta stok' }).first().click();

    await button(asker, 'Kirim permintaan').click();
    await sees(asker, 'Pilih cabang pengirim.');
    await sees(asker, 'Pilih bahan.');

    await field(asker, 'Cabang pengirim').selectOption({
        label: 'Cabang Dago',
    });
    await field(asker, 'Bahan').selectOption({ label: 'Biji kopi' });
    await field(asker, 'Jumlah').fill('500');
    await button(asker, 'Kirim permintaan').click();

    await sees(asker, 'Permintaan dikirim.');
    await expect(row(asker, 'Cabang Dago → Cabang Menteng')).toContainText(
        'Masuk',
    );
});

test('the other branch approves and ships what it can spare', async () => {
    await sender.goto('/stock/transfers');
    await expect(row(sender, 'Cabang Dago → Cabang Menteng')).toContainText(
        'Keluar',
    );
    await sender
        .getByRole('link', { name: /Cabang Dago → Cabang Menteng/ })
        .click();
    await button(sender, 'Setujui').click();
    await sees(sender, 'Permintaan disetujui.');

    await button(sender, 'Kirim barang').click();
    await field(sender, 'Biji kopi (g)').fill('900');
    await button(sender, 'Kirim').click();
    await sees(sender, 'Paling banyak 500 g.');
    await field(sender, 'Biji kopi (g)').fill('400');
    await button(sender, 'Kirim').click();
    await sees(sender, 'Barang dikirim.');

    // It has left Dago and is not yet in Menteng.
    await sender.goto('/stock');
    await expect(row(sender, 'Biji kopi')).toContainText('600');
});

test('the receiver counts what arrived and explains the difference', async () => {
    await asker.goto('/stock/transfers');
    await asker
        .getByRole('link', { name: /Cabang Dago → Cabang Menteng/ })
        .click();
    await expect(button(asker, 'Setujui')).toHaveCount(0);
    await button(asker, 'Terima barang').click();

    const dialog = asker.locator('dialog[open]');
    await dialog.getByLabel('Biji kopi (g)').fill('380');
    await expect(dialog.getByLabel('Kenapa kurang?')).toBeVisible();
    await dialog.getByRole('button', { name: 'Konfirmasi penerimaan' }).click();
    await sees(asker, 'Jelaskan kenapa jumlah yang diterima kurang.');
    await dialog.getByLabel('Kenapa kurang?').fill('Kemasan bocor');
    await dialog.getByRole('button', { name: 'Konfirmasi penerimaan' }).click();

    await sees(asker, 'Barang diterima.');
    await sees(asker, 'hilang 20 g');
    await expect(button(asker, 'Terima barang')).toHaveCount(0);

    await asker.goto('/stock');
    await expect(row(asker, 'Biji kopi')).toContainText('380');
});

test('transfer screens fit a phone', async () => {
    await asker.setViewportSize(phone);
    await asker.goto('/stock/transfers/new');
    await expectNoSidewaysScroll(asker);
    await asker.goto('/stock/transfers');
    await expectNoSidewaysScroll(asker);
});
