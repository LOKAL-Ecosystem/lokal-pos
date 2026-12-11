import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { OrderType } from '@/features/pos/cart';

export type KitchenStatus = 'confirmed' | 'preparing' | 'ready' | 'completed';

export type KitchenOrder = {
    id: number;
    order_number: string;
    type: OrderType;
    table: string | null;
    customer_name: string | null;
    notes: string | null;
    status: KitchenStatus;
    priority: boolean;
    paid: boolean;
    created_at: string;
    preparing_at: string | null;
    ready_at: string | null;
    items: {
        id: number;
        product_name: string;
        variant_name: string;
        quantity: number;
        notes: string | null;
        modifiers: string[];
    }[];
};

export const pollSeconds = 5;

/** The queue, read again every few seconds while the screen is in view. */
export function useKitchenQueue(branchId: number) {
    return useQuery({
        queryKey: ['kitchen', branchId],
        queryFn: () =>
            api<{ now: string; data: KitchenOrder[] }>(
                'GET',
                `/branches/${branchId}/kitchen/orders`,
            ),
        refetchInterval: pollSeconds * 1000,
        refetchIntervalInBackground: false,
        placeholderData: keepPreviousData,
    });
}

export function useMoveOrder(branchId: number) {
    const client = useQueryClient();

    // A refusal means the screen was behind, so look again either way.
    return useMutation({
        mutationFn: (input: {
            id: number;
            from: KitchenStatus;
            status: KitchenStatus;
        }) =>
            api(
                'PATCH',
                `/branches/${branchId}/kitchen/orders/${input.id}/status`,
                {
                    from: input.from,
                    status: input.status,
                },
            ),
        onSettled: () =>
            Promise.all([
                client.invalidateQueries({ queryKey: ['kitchen'] }),
                client.invalidateQueries({ queryKey: ['pos'] }),
            ]),
    });
}

export function usePriority(branchId: number) {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (input: { id: number; priority: boolean }) =>
            api(
                'PATCH',
                `/branches/${branchId}/kitchen/orders/${input.id}/priority`,
                { priority: input.priority },
            ),
        onSettled: () => client.invalidateQueries({ queryKey: ['kitchen'] }),
    });
}
