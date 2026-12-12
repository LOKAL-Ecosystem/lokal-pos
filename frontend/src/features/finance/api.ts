import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import type { PaymentMethod } from '@/features/pos/api';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';
import { toast } from '@/stores/toast';

export type Income = {
    id: number;
    income_date: string;
    amount: string;
    description: string;
    payer: string | null;
    created_by: string;
    created_at: string;
};

export type CashFlow = {
    date_from: string;
    date_to: string;
    inflows: {
        sales: string;
        payment_methods: { method: PaymentMethod; amount: string }[];
        other_income: string;
        total: string;
    };
    outflows: {
        refunds: string;
        supplier_payments: string;
        expenses: string;
        total: string;
    };
    net: string;
    daily: { date: string; inflow: string; outflow: string; net: string }[];
    branches: { name: string; inflow: string; outflow: string; net: string }[];
};

export type ProfitLoss = {
    date_from: string;
    date_to: string;
    net_sales: string;
    cogs: string;
    gross_profit: string;
    gross_margin: string | null;
    service_charge: string;
    other_income: string;
    inventory_losses: {
        waste: string;
        expired: string;
        adjustments: string;
        opname: string;
        transfers: string;
        total: string;
    };
    expenses: { total: string; categories: { name: string; amount: string }[] };
    operating_profit: string;
    branches: {
        name: string;
        net_sales: string;
        gross_profit: string;
        operating_profit: string;
    }[];
};

const branch = (id: number) => `/branches/${id}`;

/** Income feeds the cash flow, so a change refreshes both. */
function useIncomeMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            Promise.all(
                ['incomes', 'cash-flow'].map((key) =>
                    client.invalidateQueries({ queryKey: [key] }),
                ),
            ),
        onError: (error: Error) => toast.error(error.message),
    });
}

export function useIncomes(branchId: number, page: number) {
    return useQuery({
        queryKey: ['incomes', branchId, page],
        queryFn: () =>
            api<Paginated<Income>>(
                'GET',
                `${branch(branchId)}/incomes${queryString({ page })}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useSaveIncome(branchId: number) {
    return useIncomeMutation(
        (input: { id?: number; key: string; body: unknown }) =>
            input.id
                ? api(
                      'PUT',
                      `${branch(branchId)}/incomes/${input.id}`,
                      input.body,
                  )
                : api('POST', `${branch(branchId)}/incomes`, input.body, {
                      'Idempotency-Key': input.key,
                  }),
    );
}

export function useDeleteIncome(branchId: number) {
    return useIncomeMutation((id: number) =>
        api('DELETE', `${branch(branchId)}/incomes/${id}`),
    );
}

export function useCashFlow(
    branchId: number | null,
    range: { from: string; to: string },
) {
    return useQuery({
        queryKey: ['cash-flow', branchId, range],
        queryFn: async () => {
            const params = new URLSearchParams({
                date_from: range.from,
                date_to: range.to,
            });

            if (branchId !== null) {
                params.append('branch_ids[]', String(branchId));
            }

            return (
                await api<{ data: CashFlow }>(
                    'GET',
                    `/reports/cash-flow?${params}`,
                )
            ).data;
        },
        enabled: range.from !== '' && range.to >= range.from,
        placeholderData: keepPreviousData,
    });
}

export function useProfitLoss(
    branchId: number | null,
    range: { from: string; to: string },
) {
    return useQuery({
        queryKey: ['profit-loss', branchId, range],
        queryFn: async () => {
            const params = new URLSearchParams({
                date_from: range.from,
                date_to: range.to,
            });

            if (branchId !== null) {
                params.append('branch_ids[]', String(branchId));
            }

            return (
                await api<{ data: ProfitLoss }>(
                    'GET',
                    `/reports/profit-loss?${params}`,
                )
            ).data;
        },
        enabled: range.from !== '' && range.to >= range.from,
        placeholderData: keepPreviousData,
    });
}
