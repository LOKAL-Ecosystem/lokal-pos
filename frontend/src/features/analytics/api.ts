import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';

type Margin = {
    quantity: number;
    revenue: string;
    cost: string;
    profit: string;
    /** Percent of revenue; null when nothing was earned. */
    margin: string | null;
};

export type ProductMargin = Margin & {
    product: string;
    variant: string;
    category: string;
};

export type CategoryMargin = Margin & {
    category: string;
    /** Percent of all revenue in the range. */
    share: string | null;
};

export type BranchComparison = {
    name: string;
    orders: number;
    net_sales: string;
    average_order: string;
    cogs: string;
    gross_profit: string;
    gross_margin: string | null;
    previous_net_sales: string;
    /** Percent against the period before, which is as long; null when that had no sales. */
    growth: string | null;
};

type Range = { from: string; to: string };

function useAnalytics<T>(
    path: 'products' | 'categories' | 'branches',
    branchId: number | null,
    range: Range,
) {
    return useQuery({
        queryKey: ['analytics', path, branchId, range],
        queryFn: async () => {
            const params = new URLSearchParams({
                date_from: range.from,
                date_to: range.to,
            });

            if (branchId !== null) {
                params.append('branch_ids[]', String(branchId));
            }

            return (
                await api<{ data: T }>('GET', `/analytics/${path}?${params}`)
            ).data;
        },
        enabled: range.from !== '' && range.to >= range.from,
        placeholderData: keepPreviousData,
    });
}

export const useProductMargins = (b: number | null, r: Range) =>
    useAnalytics<{ products: ProductMargin[] }>('products', b, r);

export const useCategoryMargins = (b: number | null, r: Range) =>
    useAnalytics<{ total_revenue: string; categories: CategoryMargin[] }>(
        'categories',
        b,
        r,
    );

export const useBranchComparison = (b: number | null, r: Range) =>
    useAnalytics<{ branches: BranchComparison[] }>('branches', b, r);
