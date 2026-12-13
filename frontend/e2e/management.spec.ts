import { readFileSync } from 'node:fs';
import { expect, type Page, test } from '@playwright/test';
import {
    expectNoSidewaysScroll,
    watchSessions,
    openPage,
    phone,
    projectPath,
    resetDatabase,
    sees,
    signIn,
} from './support';

// Branches, employees, accounts, profile and the dashboard shell.
test.describe.configure({ mode: 'serial' });
watchSessions();

let owner: Page;
let maya: Page;

test.beforeAll(async ({ browser }) => {
    resetDatabase();
    owner = await openPage(browser);
    maya = await openPage(browser);
    await signIn(owner);
});

const heading = (page: Page, name: string) =>
    expect(page.getByRole('heading', { name })).toBeVisible();

test('the owner creates branches and their settings are kept', async () => {
    for (const [code, name] of [
        ['JKT01', 'Cabang Menteng'],
        ['BDG01', 'Cabang Dago'],
    ] as const) {
        await owner.goto('/branches/new');
        await owner.getByLabel('Kode').fill(code);
        await owner.getByLabel('Nama cabang').fill(name);
        await owner.getByLabel('Pajak (%)').fill('10');
        await owner.getByLabel('Senin, jam buka').fill('08:00');
        await owner.getByLabel('Senin, jam tutup').fill('22:00');
        await owner.getByRole('button', { name: 'Simpan cabang' }).click();
        await heading(owner, name);
    }

    await owner.reload();
    await expect(owner.getByLabel('Pajak (%)')).toHaveValue('10');
    await expect(owner.getByLabel('Senin, jam buka')).toHaveValue('08:00');
});

test('server validation reaches the field', async () => {
    await owner.goto('/branches/new');
    await owner.getByLabel('Kode').fill('JKT01');
    await owner.getByLabel('Nama cabang').fill('Duplikat');
    await owner.getByRole('button', { name: 'Simpan cabang' }).click();
    await sees(owner, /kode sudah digunakan/i);
});

test('employees get accounts, and the branch selector filters them', async () => {
    for (const [name, branch, email, role] of [
        ['Maya Lestari', 'Cabang Menteng', 'maya@lokalpos.test', 'manager'],
        ['Budi Santoso', 'Cabang Dago', 'budi@lokalpos.test', 'cashier'],
    ] as const) {
        await owner.goto('/employees/new');
        await owner.getByLabel('Nama lengkap').fill(name);
        await owner.getByLabel(branch).check();
        await owner.getByRole('button', { name: 'Simpan karyawan' }).click();
        await heading(owner, name);
        await owner.getByLabel('Email').fill(email);
        await owner.getByLabel('Peran').selectOption(role);
        await owner.getByRole('button', { name: 'Buat akun' }).click();
        // Hashing the placeholder password is slow when the machine is busy.
        await expect(
            owner.getByRole('button', { name: 'Nonaktifkan akun' }),
        ).toBeVisible({ timeout: 20_000 });
    }

    await owner.goto('/employees');
    const mayaLink = owner.getByRole('link', { name: 'Maya Lestari' });
    await expect(mayaLink).toBeVisible();
    await owner
        .getByLabel('Pilih cabang')
        .selectOption({ label: 'Cabang Dago' });
    await expect(mayaLink).toHaveCount(0);
    await expect(
        owner.getByRole('link', { name: 'Budi Santoso' }),
    ).toBeVisible();
    await owner.getByLabel('Pilih cabang').selectOption('');
    await expect(mayaLink).toBeVisible();
});

test('a branch manager can be set', async () => {
    await owner.goto('/branches');
    await owner.getByRole('link', { name: 'Cabang Menteng' }).click();
    const manager = owner.getByLabel('Manajer cabang');
    await manager.selectOption({ label: 'Maya Lestari' });
    await owner.getByRole('button', { name: 'Simpan cabang' }).click();
    await sees(owner, 'Cabang disimpan.');
    await owner.reload();
    await expect(manager.locator('option:checked')).toHaveText('Maya Lestari');
});

test('an invited manager sets a password and sees only their branch', async () => {
    const log = readFileSync(projectPath('storage/logs/laravel.log'), 'utf8');
    const token = [
        ...log.matchAll(
            /reset-password\?token=([a-f0-9]+)&(?:amp;)?email=maya/g,
        ),
    ].at(-1)?.[1];
    expect(token, 'password link in the mail log').toBeTruthy();

    await maya.goto(
        `/reset-password?token=${token}&email=maya%40lokalpos.test`,
    );
    await maya
        .getByLabel('Kata sandi baru', { exact: true })
        .fill('sandi-maya-123');
    await maya.getByLabel('Ulangi kata sandi baru').fill('sandi-maya-123');
    await maya.getByRole('button', { name: 'Simpan' }).click();
    await expect(maya.getByRole('status')).toBeVisible();

    await signIn(maya, 'maya@lokalpos.test', 'sandi-maya-123');
    await expect(maya.getByLabel('Pilih cabang')).toHaveCount(0);
    await expect(maya.getByText('Cabang Dago')).toHaveCount(0);

    await maya.goto('/branches');
    await maya.getByRole('link', { name: 'Cabang Menteng' }).click();
    await expect(maya.getByLabel('Nama cabang')).toBeDisabled();
    await expect(
        maya.getByRole('button', { name: 'Simpan cabang' }),
    ).toHaveCount(0);

    // The other branch exists, but not for this manager.
    await maya.goto('/branches/2');
    await sees(maya, 'Data tidak ditemukan');
    await maya.goto('/employees');
    await expect(
        maya.getByRole('link', { name: 'Maya Lestari' }),
    ).toBeVisible();
    await expect(maya.getByText('Budi Santoso')).toHaveCount(0);
});

test('a profile change is saved', async () => {
    await maya.goto('/profile');
    await maya.getByLabel('Nama', { exact: true }).fill('Maya L.');
    await maya.getByRole('button', { name: 'Simpan profil' }).click();
    await sees(maya, 'Profil disimpan.');
    await sees(maya, 'Maya L.');
});

test('deactivating an account signs that person out', async () => {
    await owner.goto('/employees');
    // The profile change renamed the employee too.
    await owner.getByRole('link', { name: 'Maya L.' }).click();
    await owner.getByRole('button', { name: 'Nonaktifkan akun' }).click();
    await owner
        .getByRole('button', { name: 'Nonaktifkan', exact: true })
        .click();
    await expect(
        owner.getByRole('button', { name: 'Aktifkan akun' }),
    ).toBeVisible();

    await maya.goto('/employees');
    await heading(maya, 'Masuk');
});

test('the menu works as a drawer on a phone', async ({ browser }) => {
    const page = await openPage(browser, phone);
    await signIn(page);
    await page.goto('/employees');
    await expect(
        page.getByRole('link', { name: 'Budi Santoso' }),
    ).toBeVisible();
    await expectNoSidewaysScroll(page);

    await page.getByRole('button', { name: 'Buka menu' }).click();
    await page.getByRole('link', { name: 'Cabang', exact: true }).click();
    await heading(page, 'Cabang');
    await expect(page.getByRole('button', { name: 'Tutup menu' })).toHaveCount(
        0,
    );
    await page.context().close();
});

test('the sidebar collapses and the owner can sign out', async () => {
    await owner.goto('/');
    await owner.getByRole('button', { name: 'Ciutkan menu' }).click();
    await expect(
        owner.getByRole('button', { name: 'Lebarkan menu' }),
    ).toBeVisible();
    await owner.getByRole('button', { name: 'Menu akun' }).click();
    await owner.getByRole('button', { name: 'Keluar' }).click();
    await heading(owner, 'Masuk');
});
