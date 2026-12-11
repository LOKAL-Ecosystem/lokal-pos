import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { Paginated } from '@/lib/query';
import { toast } from '@/stores/toast';

export type Register = {
    id: number;
    name: string;
    is_active: boolean;
    in_use_by: string | null;
};

export type Session = {
    id: number;
    register: string;
    cashier: string;
    is_own: boolean;
    is_open: boolean;
    opening_float: string;
    opened_at: string;
    closed_at: string | null;
    closed_by: string | null;
    expected_cash: string | null;
    counted_cash: string | null;
    difference: string | null;
    closing_note: string | null;
};

export type SessionDetail = Session & {
    expected_cash: string;
    cash_sales: string;
    cash_refunds: string;
    pay_in: string;
    pay_out: string;
    movements: {
        id: number;
        type: 'pay_in' | 'pay_out';
        amount: string;
        reason: string;
        user: string;
        occurred_at: string;
    }[];
};

const url = (branchId: number) => `/branches/${branchId}`;

function useCashMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();
    const refresh = () => client.invalidateQueries({ queryKey: ['cash'] });

    return useMutation({
        mutationFn,
        onSuccess: refresh,
        // A refusal usually means the screen is out of date.
        onError: (error: Error) => {
            toast.error(error.message);

            return refresh();
        },
    });
}

export function useRegisters(branchId: number) {
    return useQuery({
        queryKey: ['cash', branchId, 'registers'],
        queryFn: async () =>
            (
                await api<{ data: Register[] }>(
                    'GET',
                    `${url(branchId)}/cash-registers`,
                )
            ).data,
    });
}

export function useCurrentSession(branchId: number) {
    return useQuery({
        queryKey: ['cash', branchId, 'current'],
        queryFn: async () =>
            (
                await api<{ data: SessionDetail | null }>(
                    'GET',
                    `${url(branchId)}/cash-sessions/current`,
                )
            ).data,
    });
}

export function useSessions(branchId: number, page: number) {
    return useQuery({
        queryKey: ['cash', branchId, 'sessions', page],
        queryFn: () =>
            api<Paginated<Session>>(
                'GET',
                `${url(branchId)}/cash-sessions?page=${page}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useSession(branchId: number, id: number) {
    return useQuery({
        queryKey: ['cash', branchId, 'session', id],
        queryFn: async () =>
            (
                await api<{ data: SessionDetail }>(
                    'GET',
                    `${url(branchId)}/cash-sessions/${id}`,
                )
            ).data,
    });
}

export function useSaveRegister(branchId: number) {
    return useCashMutation(
        ({ id, ...body }: { id?: number; name: string; is_active: boolean }) =>
            id
                ? api('PUT', `${url(branchId)}/cash-registers/${id}`, body)
                : api('POST', `${url(branchId)}/cash-registers`, body),
    );
}

export function useOpenSession(branchId: number) {
    return useCashMutation(
        (body: { cash_register_id: number; opening_float: string }) =>
            api('POST', `${url(branchId)}/cash-sessions/open`, body),
    );
}

export function useRecordMovement(branchId: number, sessionId: number) {
    return useCashMutation((input: { key: string; body: unknown }) =>
        api(
            'POST',
            `${url(branchId)}/cash-sessions/${sessionId}/movements`,
            input.body,
            { 'Idempotency-Key': input.key },
        ),
    );
}

export function useCloseSession(branchId: number, sessionId: number) {
    return useCashMutation(
        (body: { counted_cash: string; closing_note: string | null }) =>
            api(
                'POST',
                `${url(branchId)}/cash-sessions/${sessionId}/close`,
                body,
            ),
    );
}
