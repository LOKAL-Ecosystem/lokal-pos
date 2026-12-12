import { expect, type Page, test } from '@playwright/test';
import {
    expectNoSidewaysScroll,
    openPage,
    phone,
    resetDatabase,
    row,
    sees,
    signIn,
    watchSessions,
} from './support';

// A manager plans a shift, the cashier clocks in and out, the manager corrects the record.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let cashier: Page;

const button = (page: Page, name: string) =>
    page.getByRole('button', { name, exact: true });

const today = () => {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
};

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    manager = await openPage(browser, { width: 1024, height: 768 });
    await signIn(manager, 'mira@lokalpos.test');
    cashier = await openPage(browser, { width: 1024, height: 768 });
    await signIn(cashier, 'kiki@lokalpos.test');
});

test('a cashier sees the clock but not the planning tabs', async () => {
    await cashier.goto('/schedule');
    await sees(cashier, 'Anda belum absen masuk');
    await sees(cashier, 'Belum ada shift untuk 7 hari ke depan.');
    await expect(
        cashier.getByRole('link', { name: 'Jadwal shift' }),
    ).toHaveCount(0);
    await expect(
        cashier.getByRole('link', { name: 'Rekap absensi' }),
    ).toHaveCount(0);
});

test('a manager plans a shift and cannot double-book', async () => {
    await manager.goto('/schedule/shifts');
    await sees(manager, 'Belum ada shift minggu ini');

    const add = async () => {
        await manager.getByRole('button', { name: 'Tambah shift' }).click();
        const dialog = manager.locator('dialog[open]');
        await dialog
            .getByLabel('Karyawan')
            .selectOption({ label: 'Kiki Kasir' });
        await dialog.getByLabel('Tanggal').fill(today());
        await dialog.getByLabel('Jam mulai').fill('00:00');
        await dialog.getByLabel('Jam selesai').fill('23:59');

        return dialog;
    };

    let dialog = await add();
    await dialog.getByRole('button', { name: 'Simpan shift' }).click();
    await sees(manager, 'Shift disimpan.');
    await expect(
        manager.getByRole('listitem').filter({ hasText: 'Kiki Kasir' }),
    ).toContainText('00:00–23:59');

    dialog = await add();
    await dialog.getByRole('button', { name: 'Simpan shift' }).click();
    await sees(manager, 'sudah punya shift di jam itu');
    await manager.keyboard.press('Escape');
});

test('the cashier clocks in and out against the plan', async () => {
    await cashier.goto('/schedule');
    await sees(cashier, '00:00–23:59');

    await button(cashier, 'Absen masuk').click();
    await sees(cashier, 'Absen masuk tercatat.');
    await sees(cashier, 'Anda sedang bekerja');
    await expect(button(cashier, 'Absen masuk')).toHaveCount(0);

    await button(cashier, 'Absen pulang').click();
    await sees(cashier, 'Absen pulang tercatat.');
    await sees(cashier, 'Anda belum absen masuk');
});

test('the manager reviews the day and corrects a record with a reason', async () => {
    await manager.goto('/schedule/attendance');
    await expect(row(manager, 'Kiki Kasir')).toBeVisible();

    await row(manager, 'Kiki Kasir')
        .getByRole('button', { name: 'Koreksi' })
        .click();
    const dialog = manager.locator('dialog[open]');
    await dialog.getByRole('button', { name: 'Simpan koreksi' }).click();
    await sees(manager, 'Alasan koreksi wajib diisi.');

    await dialog.getByLabel('Jam masuk').fill(`${today()}T08:00`);
    await dialog.getByLabel('Jam pulang').fill(`${today()}T17:00`);
    await dialog.getByLabel('Alasan koreksi').fill('Salah tekan tombol');
    await dialog.getByRole('button', { name: 'Simpan koreksi' }).click();
    await sees(manager, 'Absensi dikoreksi.');
    await expect(row(manager, 'Kiki Kasir')).toContainText('Dikoreksi');
});

test('schedule screens fit a phone', async () => {
    await manager.setViewportSize(phone);

    for (const path of [
        '/schedule',
        '/schedule/shifts',
        '/schedule/attendance',
    ]) {
        await manager.goto(path);
        await expectNoSidewaysScroll(manager);
    }
});
