import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';

export type Day = 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun';

export type Branch = {
    id: number;
    code: string;
    name: string;
    address: string | null;
    phone: string | null;
    manager: { id: number; name: string } | null;
    operating_hours: Partial<
        Record<Day, { open: string; close: string } | null>
    > | null;
    timezone: string | null;
    is_active: boolean;
    tax_rate: string;
    tax_inclusive: boolean;
    tax_on_service: boolean;
    service_charge_rate: string;
    cash_rounding: number;
    cashier_discount_limit: string;
    allow_negative_stock: boolean;
    allow_open_bill: boolean;
    receipt_settings: {
        header?: string | null;
        footer?: string | null;
        paper_width?: number | null;
    } | null;
};

export type BranchDetail = {
    data: Branch;
    can: { update: boolean; change_status: boolean };
};

export function useBranches(params: { search: string; page: number }) {
    return useQuery({
        queryKey: ['branches', params],
        queryFn: () =>
            api<Paginated<Branch>>('GET', `/branches${queryString(params)}`),
        placeholderData: keepPreviousData,
    });
}

export function useBranch(id: number | null) {
    return useQuery({
        queryKey: ['branch', id],
        queryFn: () => api<BranchDetail>('GET', `/branches/${id}`),
        enabled: id !== null,
    });
}

export function useSaveBranch(id: number | null) {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (payload: Record<string, unknown>) =>
            id === null
                ? api<{ data: Branch }>('POST', '/branches', payload)
                : api<{ data: Branch }>('PATCH', `/branches/${id}`, payload),
        // The branch list in "me" feeds the selector.
        onSuccess: () =>
            Promise.all(
                [['branches'], ['branch'], ['me']].map((queryKey) =>
                    client.invalidateQueries({ queryKey }),
                ),
            ),
    });
}
