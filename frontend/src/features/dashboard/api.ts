import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { PaymentMethod } from '@/features/pos/api';
import { api } from '@/lib/api';
import { addDays } from '@/lib/date';

export type Summary = {
    date_from: string;
    date_to: string;
    orders: number;
    gross_sales: string;
    discounts: string;
    refunds: string;
    refund_count: number;
    net_sales: string;
    average_order: string;
    service_charge: string;
    tax: string;
    collected: string;
    voided: number;
    cancelled: number;
    payment_methods: { method: PaymentMethod; amount: string }[];
    top_products: {
        product: string;
        variant: string;
        quantity: number;
        amount: string;
    }[];
    branches: { name: string; orders: number; collected: string }[];
};

export type TrendDay = { date: string; orders: number; net_sales: string };
export type PeakHour = { hour: number; orders: number; collected: string };

export type Range = { from: string; to: string };

/** The stretch of equal length just before this one, to compare against. */
export function previousRange(range: Range): Range {
    const days =
        Math.round(
            (Date.parse(range.to) - Date.parse(range.from)) / 86_400_000,
        ) + 1;
    const to = addDays(range.from, -1);

    return { from: addDays(to, -(days - 1)), to };
}

function useReport<T>(
    path: string,
    key: string,
    branchId: number | null,
    range: Range,
) {
    return useQuery({
        queryKey: ['reports', key, branchId, range],
        queryFn: async () => {
            const params = new URLSearchParams({
                date_from: range.from,
                date_to: range.to,
            });

            if (branchId !== null) {
                params.append('branch_ids[]', String(branchId));
            }

            return (await api<{ data: T }>('GET', `${path}?${params}`)).data;
        },
        enabled: range.from !== '' && range.to >= range.from,
        placeholderData: keepPreviousData,
    });
}

export const useSummary = (branchId: number | null, range: Range) =>
    useReport<Summary>('/dashboard/summary', 'summary', branchId, range);

export const useSalesTrend = (branchId: number | null, range: Range) =>
    useReport<{ days: TrendDay[] }>(
        '/dashboard/sales-trend',
        'trend',
        branchId,
        range,
    );

export const usePeakHours = (branchId: number | null, range: Range) =>
    useReport<{ hours: PeakHour[] }>(
        '/dashboard/peak-hours',
        'hours',
        branchId,
        range,
    );
