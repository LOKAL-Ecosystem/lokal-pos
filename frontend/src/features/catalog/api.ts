import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';
import { toast } from '@/stores/toast';

export type Category = {
    id: number;
    name: string;
    sort_order: number;
    products_count: number;
};

export type Variant = {
    id: number;
    name: string;
    sku: string | null;
    price: string;
    manual_cost: string | null;
    is_default: boolean;
    is_active: boolean;
};

export type Product = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    image_url: string | null;
    needs_preparation: boolean;
    is_active: boolean;
    category: { id: number; name: string };
    variants: Variant[];
    modifier_group_ids: number[];
};

export type ModifierGroup = {
    id: number;
    name: string;
    min_select: number;
    max_select: number;
    products_count: number;
    modifiers: {
        id: number;
        name: string;
        price: string;
        is_active: boolean;
    }[];
};

export type MenuVariant = {
    id: number;
    name: string;
    price: string;
    central_price: string;
    branch_price: string | null;
    is_available: boolean;
};

export type BranchMenu = {
    categories: { id: number; name: string }[];
    products: {
        id: number;
        category_id: number;
        name: string;
        image_url: string | null;
        variants: MenuVariant[];
        modifier_groups: {
            id: number;
            name: string;
            min_select: number;
            max_select: number;
            modifiers: { id: number; name: string; price: string }[];
        }[];
    }[];
};

type One<T> = { data: T };

const catalogKeys = [
    'categories',
    'products',
    'product',
    'modifier-groups',
    'catalog',
    'recipes',
];

/**
 * Catalog data feeds several screens; any write refreshes all of them. After a
 * delete, "drop" names the caches that still hold the deleted record: they are
 * discarded, so it is neither shown nor requested again.
 */
function useCatalogMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
    drop: string[] = [],
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () => {
            drop.forEach((key) => client.removeQueries({ queryKey: [key] }));
            const refresh = Promise.all(
                catalogKeys
                    .filter((key) => !drop.includes(key))
                    .map((key) =>
                        client.invalidateQueries({ queryKey: [key] }),
                    ),
            );

            // A delete leaves the page at once rather than waiting.
            return drop.length > 0 ? undefined : refresh;
        },
        onError: (error: Error) => toast.error(error.message),
    });
}

export function useCategories() {
    return useQuery({
        queryKey: ['categories'],
        queryFn: async () =>
            (await api<One<Category[]>>('GET', '/categories')).data,
    });
}

export function useSaveCategory() {
    return useCatalogMutation(
        ({ id, ...body }: { id?: number; name: string; sort_order: number }) =>
            id
                ? api('PUT', `/categories/${id}`, body)
                : api('POST', '/categories', body),
    );
}

export function useDeleteCategory() {
    return useCatalogMutation((id: number) =>
        api('DELETE', `/categories/${id}`),
    );
}

export function useProducts(params: {
    search: string;
    page: number;
    category_id: number | null;
}) {
    return useQuery({
        queryKey: ['products', params],
        queryFn: () =>
            api<Paginated<Product>>('GET', `/products${queryString(params)}`),
        placeholderData: keepPreviousData,
    });
}

export function useProduct(id: number | null) {
    return useQuery({
        queryKey: ['product', id],
        queryFn: async () =>
            (await api<One<Product>>('GET', `/products/${id}`)).data,
        enabled: id !== null,
    });
}

export function useSaveProduct(id: number | null) {
    return useCatalogMutation((payload: Record<string, unknown>) =>
        id === null
            ? api<One<Product>>('POST', '/products', payload)
            : api<One<Product>>('PUT', `/products/${id}`, payload),
    );
}

export function useDeleteProduct() {
    return useCatalogMutation(
        (id: number) => api('DELETE', `/products/${id}`),
        ['product', 'products'],
    );
}

/** A file uploads the image; null removes it. */
export function useProductImage(id: number) {
    return useCatalogMutation((file: File | null) => {
        if (file === null) {
            return api('DELETE', `/products/${id}/image`);
        }

        const body = new FormData();
        body.append('image', file);

        return api('POST', `/products/${id}/image`, body);
    });
}

export function useModifierGroups() {
    return useQuery({
        queryKey: ['modifier-groups'],
        queryFn: async () =>
            (await api<One<ModifierGroup[]>>('GET', '/modifier-groups')).data,
    });
}

export function useSaveModifierGroup(id: number | null) {
    return useCatalogMutation((payload: Record<string, unknown>) =>
        id === null
            ? api<One<ModifierGroup>>('POST', '/modifier-groups', payload)
            : api<One<ModifierGroup>>('PUT', `/modifier-groups/${id}`, payload),
    );
}

export function useDeleteModifierGroup() {
    return useCatalogMutation(
        (id: number) => api('DELETE', `/modifier-groups/${id}`),
        ['modifier-groups'],
    );
}

export function useBranchMenu(branchId: number | null) {
    return useQuery({
        queryKey: ['catalog', branchId],
        queryFn: async () =>
            (
                await api<One<BranchMenu>>(
                    'GET',
                    `/branches/${branchId}/catalog`,
                )
            ).data,
        enabled: branchId !== null,
    });
}

export function useSetBranchVariant(branchId: number) {
    return useCatalogMutation(
        (input: {
            variantId: number;
            price: string | null;
            is_available: boolean;
        }) =>
            api('PUT', `/branches/${branchId}/catalog/${input.variantId}`, {
                price: input.price,
                is_available: input.is_available,
            }),
    );
}
