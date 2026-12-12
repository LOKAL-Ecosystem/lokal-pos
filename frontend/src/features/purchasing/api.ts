import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';
import { toast } from '@/stores/toast';

export type Supplier = {
    id: number;
    name: string;
    contact_name: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    notes: string | null;
    is_active: boolean;
};

export type PurchaseStatus =
    'draft' | 'ordered' | 'partially_received' | 'received' | 'cancelled';

export type PurchaseOrder = {
    id: number;
    number: string;
    status: PurchaseStatus;
    payment_status: 'unpaid' | 'partial' | 'paid';
    supplier_id: number;
    supplier: string;
    note: string | null;
    expected_date: string | null;
    total: string;
    paid_amount: string;
    balance: string;
    created_by: string;
    created_at: string;
    ordered_at: string | null;
    items: {
        ingredient_id: number;
        name: string;
        unit: string;
        ordered: string;
        received: string;
        unit_cost: string;
        line_total: string;
    }[];
    receipts?: {
        number: string;
        received_by: string;
        received_at: string;
        note: string | null;
    }[];
    payments?: {
        amount: string;
        method: string;
        reference: string | null;
        note: string | null;
        paid_by: string;
        paid_at: string;
    }[];
    can: {
        edit: boolean;
        submit: boolean;
        cancel: boolean;
        receive: boolean;
        pay: boolean;
    };
};

const branch = (id: number) => `/branches/${id}`;

/** A purchase touches orders, stock and ledger: refresh them together. */
function usePurchaseMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            Promise.all(
                [
                    'suppliers',
                    'purchases',
                    'purchase',
                    'inventory',
                    'movements',
                    'ingredients',
                ].map((key) => client.invalidateQueries({ queryKey: [key] })),
            ),
        onError: (error: Error) => toast.error(error.message),
    });
}

export function useSuppliers() {
    return useQuery({
        queryKey: ['suppliers'],
        queryFn: async () =>
            (await api<{ data: Supplier[] }>('GET', '/suppliers')).data,
    });
}

export function useSaveSupplier() {
    return usePurchaseMutation(
        ({ id, ...body }: Omit<Supplier, 'id'> & { id?: number }) =>
            id
                ? api('PUT', `/suppliers/${id}`, body)
                : api('POST', '/suppliers', body),
    );
}

export function useDeleteSupplier() {
    return usePurchaseMutation((id: number) =>
        api('DELETE', `/suppliers/${id}`),
    );
}

export function usePurchases(
    branchId: number,
    params: { page: number; status: string },
) {
    return useQuery({
        queryKey: ['purchases', branchId, params],
        queryFn: () =>
            api<Paginated<PurchaseOrder>>(
                'GET',
                `${branch(branchId)}/purchase-orders${queryString(params)}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function usePurchase(branchId: number, id: number) {
    return useQuery({
        queryKey: ['purchase', branchId, id],
        enabled: id > 0,
        queryFn: async () =>
            (
                await api<{ data: PurchaseOrder }>(
                    'GET',
                    `${branch(branchId)}/purchase-orders/${id}`,
                )
            ).data,
    });
}

export function useSavePurchase(branchId: number) {
    return usePurchaseMutation((input: { id?: number; body: unknown }) =>
        input.id
            ? api<{ data: PurchaseOrder }>(
                  'PUT',
                  `${branch(branchId)}/purchase-orders/${input.id}`,
                  input.body,
              )
            : api<{ data: PurchaseOrder }>(
                  'POST',
                  `${branch(branchId)}/purchase-orders`,
                  input.body,
              ),
    );
}

export function usePurchaseStep(branchId: number, id: number) {
    return usePurchaseMutation(
        (input: {
            step: 'submit' | 'cancel' | 'receipts' | 'payments';
            body?: unknown;
            key?: string;
        }) =>
            api(
                'POST',
                `${branch(branchId)}/purchase-orders/${id}/${input.step}`,
                input.body,
                input.key ? { 'Idempotency-Key': input.key } : undefined,
            ),
    );
}
