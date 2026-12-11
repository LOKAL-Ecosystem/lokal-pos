import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { queryString } from '@/lib/query';

export type RecipeItem = {
    ingredient_id: number;
    replaces_ingredient_id: number | null;
    quantity: string | null;
};

export type VariantRecipe = {
    id: number;
    name: string;
    price: string;
    items: RecipeItem[];
    cost: string | null;
    cost_source: 'recipe' | 'manual' | null;
    margin: string | null;
    margin_percent: string | null;
    missing_cost: string[];
    modifiers: {
        id: number;
        name: string;
        price: string;
        added_cost: string | null;
    }[];
};

export type ProductRecipes = { name: string; variants: VariantRecipe[] };

export type GroupRecipes = {
    name: string;
    modifiers: { id: number; name: string; items: RecipeItem[] }[];
};

export function useProductRecipes(id: number, branchId: number | null) {
    return useQuery({
        queryKey: ['recipes', 'product', id, branchId],
        queryFn: async () =>
            (
                await api<{ data: ProductRecipes }>(
                    'GET',
                    `/products/${id}/recipes${queryString({ branch_id: branchId })}`,
                )
            ).data,
        // Switching branch only changes the cost figures.
        placeholderData: keepPreviousData,
    });
}

export function useGroupRecipes(id: number) {
    return useQuery({
        queryKey: ['recipes', 'group', id],
        queryFn: async () =>
            (
                await api<{ data: GroupRecipes }>(
                    'GET',
                    `/modifier-groups/${id}/recipes`,
                )
            ).data,
    });
}

export function useSaveRecipe(owner: 'variants' | 'modifiers', id: number) {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (items: unknown[]) =>
            api('PUT', `/${owner}/${id}/recipe`, { items }),
        onSuccess: () => client.invalidateQueries({ queryKey: ['recipes'] }),
    });
}
