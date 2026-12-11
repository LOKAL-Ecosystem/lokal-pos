import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';
import { toast } from '@/stores/toast';

export type Ingredient = {
    id: number;
    name: string;
    sku: string | null;
    unit: string;
    is_active: boolean;
};

export type StockRow = {
    ingredient_id: number;
    name: string;
    sku: string | null;
    unit: string;
    quantity: string;
    minimum_quantity: string;
    average_cost: string;
    value: string;
    is_low: boolean;
};

export type Inventory = {
    data: StockRow[];
    meta: { total_value: string; low_count: number };
};

export type Movement = {
    id: number;
    occurred_at: string;
    ingredient: { id: number; name: string; unit: string };
    type: string;
    type_label: string;
    quantity: string;
    balance_after: string;
    reason: string | null;
    user: string;
};

export type Adjustment = {
    id: number;
    status: 'pending' | 'approved' | 'rejected';
    reason: string;
    requested_by: string;
    created_at: string;
    decided_by: string | null;
    decided_at: string | null;
    decision_note: string | null;
    items: {
        ingredient_id: number;
        name: string;
        unit: string;
        quantity: string;
    }[];
};

export type Opname = {
    id: number;
    status: 'counting' | 'submitted' | 'approved' | 'cancelled';
    note: string | null;
    started_by: string;
    created_at: string;
    approved_by: string | null;
    approved_at: string | null;
    items_count?: number;
    items?: {
        ingredient_id: number;
        name: string;
        unit: string;
        system_quantity: string;
        counted_quantity: string | null;
    }[];
};

export type AdjustmentDetail = {
    data: Adjustment;
    can: { approve: boolean; reject: boolean };
};

export type OpnameDetail = {
    data: Opname & { items: NonNullable<Opname['items']> };
    can: { count: boolean; cancel: boolean; approve: boolean };
};

/** One movement touches balances, ledger and documents: refresh them all. */
function useStockMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            Promise.all(
                [
                    'ingredients',
                    'inventory',
                    'movements',
                    'adjustments',
                    'adjustment',
                    'opnames',
                    'opname',
                    'recipes',
                ].map((key) => client.invalidateQueries({ queryKey: [key] })),
            ),
        onError: (error: Error) => toast.error(error.message),
    });
}

const branch = (id: number) => `/branches/${id}`;

export function useIngredients() {
    return useQuery({
        queryKey: ['ingredients'],
        queryFn: async () =>
            (await api<{ data: Ingredient[] }>('GET', '/ingredients')).data,
    });
}

export function useSaveIngredient() {
    return useStockMutation(
        ({ id, ...body }: Omit<Ingredient, 'id'> & { id?: number }) =>
            id
                ? api('PUT', `/ingredients/${id}`, body)
                : api('POST', '/ingredients', body),
    );
}

export function useDeleteIngredient() {
    return useStockMutation((id: number) =>
        api('DELETE', `/ingredients/${id}`),
    );
}

export function useInventory(branchId: number) {
    return useQuery({
        queryKey: ['inventory', branchId],
        queryFn: () =>
            api<Inventory>('GET', `${branch(branchId)}/inventory`),
    });
}

export function useSetMinimum(branchId: number) {
    return useStockMutation((input: { id: number; minimum: string }) =>
        api('PUT', `${branch(branchId)}/inventory/${input.id}`, {
            minimum_quantity: input.minimum,
        }),
    );
}

export function useMovements(
    branchId: number,
    params: { page: number; ingredient_id: number | null; type: string },
) {
    return useQuery({
        queryKey: ['movements', branchId, params],
        queryFn: () =>
            api<Paginated<Movement>>(
                'GET',
                `${branch(branchId)}/stock-movements${queryString(params)}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useRecordEntry(branchId: number) {
    return useStockMutation((input: { key: string; body: unknown }) =>
        api('POST', `${branch(branchId)}/stock-entries`, input.body, {
            'Idempotency-Key': input.key,
        }),
    );
}

export function useAdjustments(branchId: number, page: number) {
    return useQuery({
        queryKey: ['adjustments', branchId, page],
        queryFn: () =>
            api<Paginated<Adjustment>>(
                'GET',
                `${branch(branchId)}/stock-adjustments?page=${page}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useAdjustment(branchId: number, id: number) {
    return useQuery({
        queryKey: ['adjustment', branchId, id],
        queryFn: () =>
            api<AdjustmentDetail>(
                'GET',
                `${branch(branchId)}/stock-adjustments/${id}`,
            ),
    });
}

export function useRequestAdjustment(branchId: number) {
    return useStockMutation((body: unknown) =>
        api('POST', `${branch(branchId)}/stock-adjustments`, body),
    );
}

export function useDecideAdjustment(branchId: number, id: number) {
    return useStockMutation((input: { step: 'approve' | 'reject'; note?: string }) =>
        api(
            'POST',
            `${branch(branchId)}/stock-adjustments/${id}/${input.step}`,
            input.step === 'reject' ? { note: input.note } : undefined,
        ),
    );
}

export function useOpnames(branchId: number, page: number) {
    return useQuery({
        queryKey: ['opnames', branchId, page],
        queryFn: () =>
            api<Paginated<Opname>>(
                'GET',
                `${branch(branchId)}/stock-opnames?page=${page}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useOpname(branchId: number, id: number) {
    return useQuery({
        queryKey: ['opname', branchId, id],
        queryFn: () =>
            api<OpnameDetail>('GET', `${branch(branchId)}/stock-opnames/${id}`),
    });
}

export function useStartOpname(branchId: number) {
    return useStockMutation(() =>
        api<{ data: Opname }>('POST', `${branch(branchId)}/stock-opnames`, {}),
    );
}

type Count = { ingredient_id: number; quantity: string | null; unit: string };

/** Saving and then submitting in one go keeps typed counts from being lost. */
export function useOpnameStep(branchId: number, id: number) {
    const url = `${branch(branchId)}/stock-opnames/${id}`;

    return useStockMutation(
        async (input: {
            step: 'save' | 'submit' | 'approve' | 'cancel';
            items?: Count[];
        }) => {
            if (input.items?.length) {
                await api('PUT', `${url}/items`, { items: input.items });
            }

            if (input.step !== 'save') {
                await api('POST', `${url}/${input.step}`);
            }
        },
    );
}
