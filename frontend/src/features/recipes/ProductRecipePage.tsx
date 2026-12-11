import { Link, useParams } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { useIngredients } from '@/features/inventory/api';
import { rupiah } from '@/lib/money';
import { useSelectedBranch } from '@/stores/branch';
import { useProductRecipes, type VariantRecipe } from './api';
import { RecipeEditor } from './RecipeEditor';

export default function ProductRecipePage() {
    const id = Number(useParams().id);
    const branch = useSelectedBranch();
    const recipes = useProductRecipes(id, branch?.id ?? null);
    const ingredients = useIngredients();
    const back = { to: `/products/${id}`, label: 'Produk' };
    const failed = [recipes, ingredients].find((q) => q.error);

    if (!recipes.data || !ingredients.data) {
        return (
            <>
                <PageHeader title="Resep" back={back} />
                {failed?.error ? (
                    <ErrorState
                        error={failed.error}
                        onRetry={() => failed.refetch()}
                    />
                ) : (
                    <FormSkeleton />
                )}
            </>
        );
    }

    return (
        <>
            <PageHeader title={`Resep ${recipes.data.name}`} back={back} />
            <p className="mb-6 max-w-prose text-sm">
                Perkiraan modal memakai harga rata-rata bahan{' '}
                {branch ? `di ${branch.name}` : 'di semua cabang'}.
            </p>
            {ingredients.data.length === 0 ? (
                <EmptyState
                    title="Belum ada bahan baku"
                    action={
                        <Link
                            to="/stock/ingredients"
                            className="btn btn-primary"
                        >
                            Tambah bahan baku
                        </Link>
                    }
                >
                    Resep disusun dari bahan baku.
                </EmptyState>
            ) : (
                recipes.data.variants.map((variant) => (
                    <section
                        key={variant.id}
                        className="border-base-300 rounded-box bg-base-100 mb-4 max-w-3xl border p-4"
                    >
                        <h2 className="mb-2 font-semibold">{variant.name}</h2>
                        <Figures variant={variant} />
                        <RecipeEditor
                            // Refilled when the saved recipe changes.
                            key={JSON.stringify(variant.items)}
                            owner="variants"
                            id={variant.id}
                            label={variant.name}
                            items={variant.items}
                            ingredients={ingredients.data}
                        />
                        <ModifierCosts variant={variant} />
                    </section>
                ))
            )}
        </>
    );
}

function Figures({ variant }: { variant: VariantRecipe }) {
    const figures = [
        ['Harga jual', rupiah(variant.price)],
        [
            variant.cost_source === 'manual' ? 'Modal (diisi manual)' : 'Modal',
            variant.cost === null ? '—' : rupiah(variant.cost),
        ],
        [
            'Margin',
            variant.margin === null
                ? '—'
                : `${rupiah(variant.margin)}${variant.margin_percent === null ? '' : ` (${variant.margin_percent.replace('.', ',')}%)`}`,
        ],
    ] as const;

    return (
        <>
            <dl className="mb-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                {figures.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-sm">{label}</dt>
                        <dd className="font-semibold tabular-nums">{value}</dd>
                    </div>
                ))}
            </dl>
            {variant.missing_cost.length > 0 && (
                <p role="status" className="alert alert-warning alert-soft text-base-content mb-3">
                    Belum ada harga beli untuk{' '}
                    {variant.missing_cost.join(', ')}, jadi modal di atas lebih
                    rendah dari sebenarnya.
                </p>
            )}
        </>
    );
}

function ModifierCosts({ variant }: { variant: VariantRecipe }) {
    const known = variant.modifiers.filter((m) => m.added_cost !== null);

    if (known.length === 0) {
        return null;
    }

    return (
        <div className="border-base-300 mt-4 border-t pt-3">
            <h3 className="mb-1 text-sm font-medium">Dengan tambahan</h3>
            <ul className="text-sm">
                {known.map((m) => (
                    <li key={m.id} className="tabular-nums">
                        {m.name}: harga +{rupiah(m.price)}, modal{' '}
                        {Number(m.added_cost) >= 0 && '+'}
                        {rupiah(m.added_cost ?? '0')}
                    </li>
                ))}
            </ul>
        </div>
    );
}
