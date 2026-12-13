import { expect, type Page, test } from '@playwright/test';
import {
    callApi,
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

// Variant and modifier recipes with their theoretical cost.
test.describe.configure({ mode: 'serial' });
watchSessions();

let owner: Page;
let product: number;
let group: number;
const ingredients: Record<string, number> = {};

test.beforeAll(async ({ browser }) => {
    resetDatabase('staffed');
    owner = await openPage(browser);
    await signIn(owner);

    const me = await callApi<{
        data: { branches: { id: number; name: string }[] };
    }>(owner, 'GET', '/me');
    const branch = me.data.branches.find(
        (b) => b.name === 'Cabang Menteng',
    )?.id;
    const create = async (path: string, body: unknown) =>
        (await callApi(owner, 'POST', path, body)).data.id;

    for (const [name, unit] of [
        ['Biji kopi', 'g'],
        ['Susu segar', 'ml'],
        ['Susu oat', 'ml'],
        ['Gelas', 'pcs'],
    ] as const) {
        ingredients[name] = await create('/ingredients', {
            name,
            unit,
            is_active: true,
        });
    }

    // 150 per g, 20 and 40 per ml. Cups have never been bought.
    await callApi(
        owner,
        'POST',
        `/branches/${branch}/stock-entries`,
        {
            type: 'manual_in',
            items: [
                ['Biji kopi', 'g', '150000'],
                ['Susu segar', 'ml', '20000'],
                ['Susu oat', 'ml', '40000'],
            ].map(([name, unit, total_cost]) => ({
                ingredient_id: ingredients[name as string],
                quantity: '1000',
                unit,
                total_cost,
            })),
        },
        { 'Idempotency-Key': 'recipes-spec' },
    );

    const category = await create('/categories', { name: 'Coffee' });
    group = await create('/modifier-groups', {
        name: 'Tambahan',
        min_select: 0,
        max_select: 2,
        modifiers: [
            { name: 'Extra shot', price: '5000', is_active: true },
            { name: 'Oat milk', price: '8000', is_active: true },
        ],
    });
    product = await create('/products', {
        category_id: category,
        name: 'Es Kopi Susu',
        needs_preparation: true,
        is_active: true,
        modifier_group_ids: [group],
        variants: [
            {
                name: 'Reguler',
                price: '22000',
                is_default: true,
                is_active: true,
            },
            {
                name: 'Besar',
                price: '27000',
                manual_cost: '9000',
                is_default: false,
                is_active: true,
            },
        ],
    });
});

const form = (name: string) =>
    owner.getByRole('form', { name: `Resep ${name}` });

test('the recipe opens from the product once changes are saved', async () => {
    await owner.goto(`/products/${product}`);
    const open = owner.getByRole('link', { name: 'Atur resep' });
    await expect(open).toBeVisible();
    await field(owner, 'Deskripsi').fill('x');
    await sees(owner, 'Simpan perubahan produk sebelum membuka resep.');
    await field(owner, 'Deskripsi').fill('');
    await open.click();
    await expect(
        owner.getByRole('heading', { name: 'Resep Es Kopi Susu' }),
    ).toBeVisible();
    await sees(owner, 'Modal (diisi manual)');
});

test('a variant recipe gives cost and margin', async () => {
    const regular = form('Reguler');
    const add = regular.getByRole('button', { name: 'Tambah bahan' });
    const save = regular.getByRole('button', { name: 'Simpan resep' });

    await add.click();
    await save.click();
    await sees(owner, 'Pilih bahan.');
    await field(owner, 'Bahan, Reguler baris 1').selectOption({
        label: 'Biji kopi',
    });
    await field(owner, 'Jumlah, Reguler baris 1').fill('18');
    await add.click();
    await field(owner, 'Bahan, Reguler baris 2').selectOption({
        label: 'Susu segar',
    });
    await field(owner, 'Jumlah, Reguler baris 2').fill('0,15');
    await field(owner, 'Satuan, Reguler baris 2').selectOption('l');
    await save.click();

    await sees(owner, 'Resep disimpan.');
    await sees(owner, /Rp\s?5\.700/);
    await sees(owner, /Rp\s?16\.300 \(74,1%\)/);
});

test('an ingredient without a purchase price is named', async () => {
    await owner.reload();
    await expect(field(owner, 'Jumlah, Reguler baris 2')).toHaveValue('150');
    await form('Reguler').getByRole('button', { name: 'Tambah bahan' }).click();
    await field(owner, 'Bahan, Reguler baris 3').selectOption({
        label: 'Gelas',
    });
    await field(owner, 'Jumlah, Reguler baris 3').fill('1');
    await form('Reguler').getByRole('button', { name: 'Simpan resep' }).click();
    await sees(owner, 'Belum ada harga beli untuk Gelas');
});

test('modifiers add an ingredient or replace one', async () => {
    await owner.goto(`/modifiers/${group}`);
    await owner.getByRole('link', { name: 'Atur resep' }).click();

    const extra = form('Extra shot');
    await extra.getByRole('button', { name: 'Tambah bahan' }).click();
    await field(owner, 'Bahan, Extra shot baris 1').selectOption({
        label: 'Biji kopi',
    });
    await field(owner, 'Jumlah, Extra shot baris 1').fill('9');
    await extra.getByRole('button', { name: 'Simpan resep' }).click();
    await sees(owner, 'Resep disimpan.');

    const oat = form('Oat milk');
    await oat.getByRole('button', { name: 'Ganti bahan' }).click();
    await field(owner, 'Bahan yang diganti, Oat milk baris 1').selectOption({
        label: 'Susu segar',
    });
    const replacement = field(owner, 'Pengganti, Oat milk baris 1');
    // Only other ingredients measured the same way.
    await expect(replacement.locator('option')).toHaveText([
        'Pilih pengganti',
        'Susu oat',
    ]);
    await replacement.selectOption({ label: 'Susu oat' });
    const save = oat.getByRole('button', { name: 'Simpan resep' });
    await save.click();
    await expect(save).toBeDisabled();

    await owner.reload();
    await expect(replacement).toHaveValue(String(ingredients['Susu oat']));
});

test('the product shows what each modifier costs', async () => {
    await owner.goto(`/products/${product}/recipe`);
    await sees(owner, /Extra shot: harga \+Rp\s?5\.000, modal \+Rp\s?1\.350/);
    await sees(owner, /Oat milk: harga \+Rp\s?8\.000, modal \+Rp\s?3\.000/);
});

test('an ingredient used by a recipe is protected', async () => {
    await owner.goto('/stock/ingredients');
    await row(owner, 'Gelas').getByRole('button', { name: 'Hapus' }).click();
    await owner
        .getByRole('dialog')
        .getByRole('button', { name: 'Hapus' })
        .click();
    await sees(owner, 'Bahan masih dipakai di resep');
});

test('recipe screens fit a phone', async () => {
    await owner.setViewportSize(phone);

    for (const path of [
        `/products/${product}/recipe`,
        `/modifiers/${group}/recipe`,
    ]) {
        await owner.goto(path);
        await expect(
            owner.getByRole('button', { name: 'Simpan resep' }).first(),
        ).toBeVisible();
        await expectNoSidewaysScroll(owner);
    }
});
