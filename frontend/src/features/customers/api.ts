import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';

export type Customer = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    notes: string | null;
    is_active: boolean;
    points: number;
    level: string;
    /** Only on a single customer. */
    lifetime_spend?: string;
    multiplier?: string;
    next_level?: { name: string; min_spend: string; remaining: string } | null;
};

export type CustomerOrder = {
    id: number;
    branch: string;
    receipt_number: string | null;
    payment_status: string;
    total: string;
    points_earned: number;
    points_redeemed: number;
    paid_at: string | null;
};

export type LoyaltyRow = {
    id: number;
    type: 'earn' | 'redeem' | 'reverse' | 'restore' | 'adjust';
    label: string;
    points: number;
    balance_after: number;
    receipt_number: string | null;
    reason: string | null;
    by: string;
    created_at: string;
};

export type Level = {
    id: number;
    position: number;
    name: string;
    min_spend: string;
    points_multiplier: string;
};

export type LoyaltyRules = {
    earn_per: number;
    point_value: number;
    max_share: number;
};

export type CustomerInput = {
    name: string;
    phone: string | null;
    email: string | null;
    notes: string | null;
    is_active?: boolean;
};

export function useCustomers(search: string, page: number, inactive = false) {
    return useQuery({
        queryKey: ['customers', 'list', search, page, inactive],
        queryFn: () =>
            api<Paginated<Customer>>(
                'GET',
                `/customers${queryString({
                    search,
                    page,
                    inactive: inactive ? 1 : null,
                })}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useCustomer(id: number) {
    return useQuery({
        queryKey: ['customers', 'one', id],
        queryFn: async () =>
            (await api<{ data: Customer }>('GET', `/customers/${id}`)).data,
    });
}

export function useSaveCustomer() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: async (input: { id?: number; body: CustomerInput }) =>
            (
                await (input.id
                    ? api<{ data: Customer }>(
                          'PUT',
                          `/customers/${input.id}`,
                          input.body,
                      )
                    : api<{ data: Customer }>('POST', '/customers', input.body))
            ).data,
        onSuccess: () => client.invalidateQueries({ queryKey: ['customers'] }),
    });
}

export function useDeleteCustomer() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (id: number) => api('DELETE', `/customers/${id}`),
        onSuccess: () => client.invalidateQueries({ queryKey: ['customers'] }),
    });
}

export function useCustomerOrders(id: number, page: number) {
    return useQuery({
        queryKey: ['customers', 'orders', id, page],
        queryFn: () =>
            api<Paginated<CustomerOrder>>(
                'GET',
                `/customers/${id}/orders${queryString({ page })}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useCustomerLoyalty(id: number, page: number) {
    return useQuery({
        queryKey: ['customers', 'loyalty', id, page],
        queryFn: () =>
            api<Paginated<LoyaltyRow>>(
                'GET',
                `/customers/${id}/loyalty${queryString({ page })}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useAdjustPoints(id: number) {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (input: { key: string; points: number; reason: string }) =>
            api(
                'POST',
                `/customers/${id}/loyalty-adjustments`,
                { points: input.points, reason: input.reason },
                { 'Idempotency-Key': input.key },
            ),
        onSuccess: () => client.invalidateQueries({ queryKey: ['customers'] }),
    });
}

export function useLevels() {
    return useQuery({
        queryKey: ['membership-levels'],
        queryFn: async () =>
            (
                await api<{ data: { levels: Level[]; rules: LoyaltyRules } }>(
                    'GET',
                    '/membership-levels',
                )
            ).data,
    });
}

export function useSaveLevel() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (input: {
            id: number;
            body: {
                name: string;
                min_spend: string;
                points_multiplier: string;
            };
        }) => api('PUT', `/membership-levels/${input.id}`, input.body),
        onSuccess: () =>
            Promise.all(
                ['membership-levels', 'customers'].map((key) =>
                    client.invalidateQueries({ queryKey: [key] }),
                ),
            ),
    });
}
