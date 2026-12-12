import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';
import type { OrderType } from './cart';

export type Quote = {
    items: { line_total: string; gross_amount: string }[];
    gross_amount: string;
    item_discount: string;
    order_discount: string;
    service_charge: string;
    tax_amount: string;
    tax_inclusive: boolean;
    total: string;
    cash_total: string;
    cash_rounding: number;
    allow_open_bill: boolean;
    shortages: string[];
    loyalty: {
        customer: { id: number; name: string };
        level: string;
        balance: number;
        points_redeemed: number;
        discount: string;
        max_redeemable: number;
        points_to_earn: number;
    } | null;
};

export type PaymentMethod =
    'cash' | 'qris' | 'bank_transfer' | 'card' | 'ewallet';

export const methodNames: Record<PaymentMethod, string> = {
    cash: 'Tunai',
    qris: 'QRIS',
    bank_transfer: 'Transfer bank',
    card: 'Kartu',
    ewallet: 'E-wallet',
};

export type PaymentInput = {
    method: PaymentMethod;
    amount?: string;
    tendered?: string;
    reference?: string | null;
};

export type PaymentStatus =
    'unpaid' | 'paid' | 'partially_refunded' | 'refunded' | 'voided';

export type Reversal = {
    id: number;
    type: 'void' | 'refund';
    status: 'pending' | 'approved' | 'rejected';
    amount: string;
    method: PaymentMethod | null;
    reason: string;
    decision_note: string | null;
    items: { id: number; order_item_id: number; quantity: number }[];
};

export type PendingReversal = Reversal & {
    order_id: number;
    receipt_number: string;
    requested_by: string;
};

export type Order = {
    id: number;
    order_number: string;
    receipt_number: string | null;
    type: OrderType;
    table: string | null;
    status: 'confirmed' | 'preparing' | 'ready' | 'completed' | 'cancelled';
    payment_status: PaymentStatus;
    can_void: boolean;
    refunds: Reversal[];
    customer_name: string | null;
    customer_id: number | null;
    loyalty: {
        points_earned: number;
        points_redeemed: number;
        discount: string;
    } | null;
    notes: string | null;
    cashier: string;
    gross_amount: string;
    item_discount: string;
    order_discount: string;
    service_charge: string;
    tax_amount: string;
    tax_inclusive: boolean;
    rounding: string;
    total: string;
    cash_rounding: number;
    created_at: string;
    paid_at: string | null;
    items: {
        id: number;
        product_name: string;
        variant_name: string;
        quantity: number;
        unit_price: string;
        gross_amount: string;
        discount: string;
        line_total: string;
        notes: string | null;
        refunded_quantity: number;
        modifiers: { name: string; price: string }[];
    }[];
    payments: {
        method: PaymentMethod;
        amount: string;
        tendered: string | null;
        change: string | null;
        reference: string | null;
    }[];
};

export type OrderSummary = {
    id: number;
    order_number: string;
    receipt_number: string | null;
    type: OrderType;
    table: string | null;
    customer_name: string | null;
    cashier: string;
    quantity: number;
    total: string;
    status: Order['status'];
    payment_status: PaymentStatus;
    created_at: string;
    paid_at: string | null;
};

export type DiningTable = {
    id: number;
    name: string;
    is_active: boolean;
    open_bills: number;
};

export type ReceiptData = {
    copy: boolean;
    business: string;
    branch: { name: string; address: string | null; phone: string | null };
    header: string | null;
    footer: string | null;
    paper_width: 58 | 80;
    order: Order;
};

type One<T> = { data: T };

const url = (branchId: number) => `/branches/${branchId}`;

/** A sale moves orders, tables, the drawer and stock at once. */
function usePosMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();
    const refresh = () =>
        Promise.all(
            ['pos', 'cash', 'inventory', 'catalog', 'reports'].map((key) =>
                client.invalidateQueries({ queryKey: [key] }),
            ),
        );

    // A refusal usually means the screen is out of date, so refresh either way.
    return useMutation({ mutationFn, onSettled: refresh });
}

export function useQuote(branchId: number, body: object | null) {
    return useQuery({
        queryKey: ['pos', branchId, 'quote', body],
        queryFn: async () =>
            (
                await api<One<Quote>>(
                    'POST',
                    `${url(branchId)}/orders/quote`,
                    body,
                )
            ).data,
        enabled: body !== null,
        placeholderData: keepPreviousData,
        retry: false,
    });
}

export function useTables(branchId: number) {
    return useQuery({
        queryKey: ['pos', branchId, 'tables'],
        queryFn: async () =>
            (await api<One<DiningTable[]>>('GET', `${url(branchId)}/tables`))
                .data,
    });
}

export function useOpenBills(branchId: number) {
    return useQuery({
        queryKey: ['pos', branchId, 'orders', 'open'],
        queryFn: () =>
            api<Paginated<OrderSummary>>(
                'GET',
                `${url(branchId)}/orders?state=open&per_page=100`,
            ),
    });
}

export type HistoryFilter = {
    state: 'all' | 'paid' | 'refunded' | 'voided' | 'cancelled';
    date_from: string;
    date_to: string;
    search: string;
    page: number;
};

export function useHistory(branchId: number, filter: HistoryFilter) {
    return useQuery({
        queryKey: ['pos', branchId, 'history', filter],
        queryFn: () =>
            api<Paginated<OrderSummary>>(
                'GET',
                `${url(branchId)}/orders${queryString(filter)}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function usePendingReversals(branchId: number, enabled: boolean) {
    return useQuery({
        queryKey: ['pos', branchId, 'reversals'],
        queryFn: async () =>
            (
                await api<One<PendingReversal[]>>(
                    'GET',
                    `${url(branchId)}/refunds`,
                )
            ).data,
        enabled,
    });
}

export function useCancelOrder(branchId: number, orderId: number) {
    return usePosMutation(
        (input: { key: string; reason: string; wasted: boolean }) => {
            const { key, ...body } = input;

            return api(
                'POST',
                `${url(branchId)}/orders/${orderId}/cancel`,
                body,
                { 'Idempotency-Key': key },
            );
        },
    );
}

export function useReverse(branchId: number, orderId: number) {
    return usePosMutation(async (input: { key: string; body: object }) => {
        const response = await api<One<Reversal>>(
            'POST',
            `${url(branchId)}/orders/${orderId}/refunds`,
            input.body,
            { 'Idempotency-Key': input.key },
        );

        return response.data;
    });
}

export function useDecide(branchId: number, reversalId: number) {
    return usePosMutation(
        (input: { action: 'approve' | 'reject'; body: object }) =>
            api(
                'POST',
                `${url(branchId)}/refunds/${reversalId}/${input.action}`,
                input.body,
            ),
    );
}

export function useOrder(branchId: number, id: number | null) {
    return useQuery({
        queryKey: ['pos', branchId, 'order', id],
        queryFn: async () =>
            (await api<One<Order>>('GET', `${url(branchId)}/orders/${id}`))
                .data,
        enabled: id !== null,
    });
}

export function usePlaceOrder(branchId: number) {
    return usePosMutation(async (input: { key: string; body: object }) => {
        const response = await api<One<Order>>(
            'POST',
            `${url(branchId)}/orders`,
            input.body,
            { 'Idempotency-Key': input.key },
        );

        return response.data;
    });
}

export function usePayOrder(branchId: number, orderId: number) {
    return usePosMutation(
        async (input: {
            key: string;
            payments: PaymentInput[];
            expected_total: string;
        }) => {
            const { key, ...body } = input;
            const response = await api<One<Order>>(
                'POST',
                `${url(branchId)}/orders/${orderId}/payments`,
                body,
                { 'Idempotency-Key': key },
            );

            return response.data;
        },
    );
}

export function useAddItems(branchId: number, orderId: number) {
    return usePosMutation((input: { key: string; items: object[] }) =>
        api(
            'POST',
            `${url(branchId)}/orders/${orderId}/items`,
            { items: input.items },
            { 'Idempotency-Key': input.key },
        ),
    );
}

export function useRemoveItem(branchId: number, orderId: number) {
    return usePosMutation(
        (input: {
            key: string;
            itemId: number;
            quantity: number;
            reason: string;
            wasted: boolean;
        }) => {
            const { key, itemId, ...body } = input;

            return api(
                'POST',
                `${url(branchId)}/orders/${orderId}/items/${itemId}/remove`,
                body,
                { 'Idempotency-Key': key },
            );
        },
    );
}

export function useSaveTable(branchId: number) {
    return usePosMutation(
        ({ id, ...body }: { id?: number; name: string; is_active: boolean }) =>
            id
                ? api('PUT', `${url(branchId)}/tables/${id}`, body)
                : api('POST', `${url(branchId)}/tables`, body),
    );
}

/** Not a query: each call is one print, and the server logs it. */
export function useReceipt(branchId: number) {
    return useMutation({
        mutationFn: async (orderId: number) =>
            (
                await api<One<ReceiptData>>(
                    'POST',
                    `${url(branchId)}/orders/${orderId}/receipt`,
                )
            ).data,
    });
}
