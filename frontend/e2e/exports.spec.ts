import { expect, type Page, test } from '@playwright/test';
import {
    expectNoSidewaysScroll,
    openPage,
    phone,
    resetDatabase,
    sees,
    signIn,
    watchSessions,
} from './support';

// Reports leave the screen as files: CSV, XLSX and PDF, for the range shown.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let cashier: Page;

/** Chooses a format in the open export menu and returns what was downloaded. */
async function exportAs(page: Page, label: string | RegExp) {
    // Wait out a file still being prepared, which holds the button.
    await expect(page.getByRole('button', { name: 'Ekspor' })).toBeEnabled();
    const open = page.getByRole('button', { name: 'PDF' }).first();

    if (!(await open.isVisible())) {
        await page.getByRole('button', { name: 'Ekspor' }).click();
    }

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', { name: label }).first().click(),
    ]);
    const stream = await download.createReadStream();
    const chunks: Buffer[] = [];

    for await (const chunk of stream) {
        chunks.push(chunk as Buffer);
    }

    // A browser holds back downloads that follow one another at once.
    await page.waitForTimeout(1500);

    return { name: download.suggestedFilename(), body: Buffer.concat(chunks) };
}

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    manager = await openPage(browser, { width: 1024, height: 768 });
    await signIn(manager, 'mira@lokalpos.test');

    cashier = await openPage(browser, { width: 1024, height: 768 });
    await signIn(cashier, 'kiki@lokalpos.test');
});

test('a cashier has no reports to export', async () => {
    await cashier.goto('/finance');
    await sees(cashier, 'Anda tidak punya akses');
    await expect(cashier.getByRole('button', { name: 'Ekspor' })).toHaveCount(
        0,
    );
});

test('the cash flow downloads as a spreadsheet, CSV and PDF', async () => {
    await manager.goto('/finance');
    await sees(manager, 'Arus kas bersih');

    const xlsx = await exportAs(manager, 'Excel (XLSX)');
    expect(xlsx.name).toMatch(
        /^laporan-arus-kas_\d{4}-\d{2}-\d{2}_\d{4}-\d{2}-\d{2}\.xlsx$/,
    );
    // A workbook is a zip file.
    expect(xlsx.body.subarray(0, 2).toString()).toBe('PK');

    const csv = await exportAs(manager, 'CSV');
    expect(csv.name).toMatch(/\.csv$/);
    expect(csv.body.toString('utf8')).toContain('Arus kas');
    expect(csv.body.toString('utf8')).toContain('Uang masuk');

    const pdf = await exportAs(manager, 'PDF');
    expect(pdf.name).toMatch(/\.pdf$/);
    expect(pdf.body.subarray(0, 5).toString()).toBe('%PDF-');
});

test('the profit and loss comes with the same menu', async () => {
    await manager.goto('/finance/profit');
    await sees(manager, 'Laba operasional');
    const csv = await exportAs(manager, 'CSV');

    expect(csv.name).toMatch(/^laporan-laba-rugi_/);
    expect(csv.body.toString('utf8')).toContain('Laba operasional');
});

test('the dashboard offers both sales reports', async () => {
    await manager.goto('/');
    await sees(manager, 'Penjualan bersih');
    await manager.getByRole('button', { name: 'Ekspor' }).click();
    await expect(
        manager.getByText('Ringkasan penjualan').first(),
    ).toBeVisible();
    await expect(manager.getByText('Penjualan per hari').first()).toBeVisible();

    const csv = await exportAs(manager, 'CSV');
    expect(csv.name).toMatch(/^laporan-ringkasan-penjualan_/);
});

test('a refused export says why instead of saving an error page', async () => {
    await manager.goto('/finance');
    await sees(manager, 'Arus kas bersih');
    // A range longer than a year is refused by the server.
    await manager
        .getByLabel('Dari tanggal', { exact: true })
        .fill('2020-01-01');
    await manager.getByRole('button', { name: 'Ekspor' }).click();
    await manager.getByRole('button', { name: 'CSV' }).first().click();
    await sees(manager, /setahun/);
});

test('the export menu fits a phone', async ({ browser }) => {
    const small = await openPage(browser, phone);
    await signIn(small, 'mira@lokalpos.test');
    await small.goto('/finance');
    await sees(small, 'Arus kas bersih');
    await small.getByRole('button', { name: 'Ekspor' }).click();
    await expect(small.getByRole('button', { name: 'PDF' })).toBeVisible();
    await expectNoSidewaysScroll(small);
});
