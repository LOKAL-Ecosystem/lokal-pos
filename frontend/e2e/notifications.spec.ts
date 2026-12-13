import { expect, type Page, test } from '@playwright/test';
import {
    callApi,
    expectNoSidewaysScroll,
    openPage,
    phone,
    resetDatabase,
    sees,
    signIn,
    swal,
    watchSessions,
} from './support';

// Notifications: what waits for someone reaches them, and they can follow it.
test.describe.configure({ mode: 'serial' });
watchSessions();

let manager: Page;
let owner: Page;
let cashier: Page;

const bell = (page: Page) =>
    page.getByRole('button', { name: /^Notifikasi/ }).first();

const inbox = (page: Page) =>
    page.getByRole('list', { name: 'Daftar notifikasi' });

/** Records an expense as the given person; it then waits for approval. */
async function spend(page: Page, branchId: number, description: string) {
    const category = await callApi<{ data: { id: number }[] }>(
        page,
        'GET',
        '/expense-categories',
    );

    return callApi(
        page,
        'POST',
        `/branches/${branchId}/expenses`,
        {
            expense_category_id: category.data[0]?.id,
            expense_date: new Date().toISOString().slice(0, 10),
            amount: '150000',
            description,
            payee: null,
        },
        { 'Idempotency-Key': crypto.randomUUID() },
    );
}

let menteng = 0;

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');

    owner = await openPage(browser, { width: 1024, height: 768 });
    await signIn(owner);
    await callApi(owner, 'POST', '/expense-categories', {
        name: 'Operasional',
        is_active: true,
    });
    const branches = await callApi<{ data: { id: number; name: string }[] }>(
        owner,
        'GET',
        '/branches',
    );
    menteng = branches.data.find((b) => b.name === 'Cabang Menteng')?.id ?? 0;

    manager = await openPage(browser, { width: 1024, height: 768 });
    await signIn(manager, 'mira@lokalpos.test');
    cashier = await openPage(browser, phone);
    await signIn(cashier, 'kiki@lokalpos.test');
});

test('an empty inbox says so', async () => {
    await expect(bell(owner)).toHaveAccessibleName('Notifikasi');
    await bell(owner).click();
    await sees(owner, 'Belum ada notifikasi.');
    await owner.keyboard.press('Escape');
});

test('a pending expense reaches the owner, who follows it to the right branch', async () => {
    const expense = await spend(manager, menteng, 'Gas elpiji');

    await owner.reload();
    await expect(bell(owner)).toHaveAccessibleName(
        'Notifikasi, 1 belum dibaca',
    );
    // The one who recorded it is not told about it.
    await manager.reload();
    await expect(bell(manager)).toHaveAccessibleName('Notifikasi');

    await bell(owner).click();
    await inbox(owner)
        .getByRole('button', { name: /Pengeluaran menunggu persetujuan/ })
        .click();

    await expect(owner).toHaveURL(`/expenses/${expense.data.id}`);
    await sees(owner, 'Gas elpiji');
    await expect(owner.getByLabel('Pilih cabang')).toHaveValue(String(menteng));
    await expect(bell(owner)).toHaveAccessibleName('Notifikasi');
});

test('the decision goes back to whoever asked', async () => {
    await owner.getByRole('button', { name: 'Tolak', exact: true }).click();
    const dialog = swal(owner);
    await dialog
        .getByRole('textbox', { name: 'Alasan penolakan' })
        .fill('Pakai kas kecil');
    await dialog.getByRole('button', { name: 'Tolak' }).click();
    await sees(owner, 'Pengeluaran ditolak.');

    await manager.reload();
    await expect(bell(manager)).toHaveAccessibleName(
        'Notifikasi, 1 belum dibaca',
    );
    await bell(manager).click();
    await expect(inbox(manager)).toContainText('Pengeluaran ditolak');
    await expect(inbox(manager)).toContainText('Pakai kas kecil');

    await manager.getByRole('button', { name: 'Tandai semua dibaca' }).click();
    await expect(bell(manager)).toHaveAccessibleName('Notifikasi');
    await expect(inbox(manager)).toContainText('Pengeluaran ditolak');
});

test('the bell fits a phone', async () => {
    await cashier.goto('/pos');
    await bell(cashier).click();
    await sees(cashier, 'Belum ada notifikasi.');
    await expectNoSidewaysScroll(cashier);
});
