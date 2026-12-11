import { useParams } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { useIngredients } from '@/features/inventory/api';
import { useGroupRecipes } from './api';
import { RecipeEditor } from './RecipeEditor';

export default function ModifierRecipePage() {
    const id = Number(useParams().id);
    const recipes = useGroupRecipes(id);
    const ingredients = useIngredients();
    const back = { to: `/modifiers/${id}`, label: 'Grup tambahan' };
    const failed = [recipes, ingredients].find((q) => q.error);

    if (!recipes.data || !ingredients.data) {
        return (
            <>
                <PageHeader title="Resep tambahan" back={back} />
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
                <strong>Tambah bahan</strong> memakai bahan ekstra, misalnya
                extra shot. <strong>Ganti bahan</strong> menukar bahan di resep
                produk dengan jumlah yang sama, misalnya susu segar menjadi susu
                oat.
            </p>
            {recipes.data.modifiers.map((modifier) => (
                <section
                    key={modifier.id}
                    className="border-base-300 rounded-box bg-base-100 mb-4 max-w-3xl border p-4"
                >
                    <h2 className="mb-2 font-semibold">{modifier.name}</h2>
                    <RecipeEditor
                        // Refilled when the saved recipe changes.
                        key={JSON.stringify(modifier.items)}
                        owner="modifiers"
                        id={modifier.id}
                        label={modifier.name}
                        items={modifier.items}
                        ingredients={ingredients.data}
                    />
                </section>
            ))}
        </>
    );
}
