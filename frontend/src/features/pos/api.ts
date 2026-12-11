import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { Paginated } from '@/lib/query';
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

export type Order = {
    id: number;
    order_number: string;
    receipt_number: string | null;
    type: OrderType;
    table: string | null;
    payment_status: 'unpaid' | 'paid';
    customer_name: string | null;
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
            ['pos', 'cash', 'inventory', 'catalog'].map((key) =>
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

export function useOrders(
    branchId: number,
    status: 'unpaid' | 'paid',
    page = 1,
) {
    return useQuery({
        queryKey: ['pos', branchId, 'orders', status, page],
        queryFn: () =>
            api<Paginated<OrderSummary>>(
                'GET',
                `${url(branchId)}/orders?payment_status=${status}&page=${page}&per_page=${status === 'unpaid' ? 100 : 20}`,
            ),
        placeholderData: keepPreviousData,
    });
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
