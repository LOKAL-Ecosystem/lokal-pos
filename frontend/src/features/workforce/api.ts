import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { queryString } from '@/lib/query';
import { toast } from '@/stores/toast';

export type Shift = {
    id: number;
    employee_id: number;
    employee: string;
    date: string;
    start_time: string;
    end_time: string;
    ends_next_day: boolean;
    starts_at: string;
    ends_at: string;
    note: string | null;
};

export type Attendance = {
    id: number;
    employee_id: number;
    employee: string;
    date: string;
    clock_in: string;
    clock_out: string | null;
    clock_in_local: string;
    clock_out_local: string | null;
    clock_in_at: string;
    worked_minutes: number | null;
    late_minutes: number;
    overtime_minutes: number;
    shift: { start_time: string; end_time: string } | null;
    corrected: boolean;
    correction_reason: string | null;
};

export type MyAttendance = {
    now: string;
    open: (Attendance & { here: boolean }) | null;
    shifts: Shift[];
};

const branch = (id: number) => `/branches/${id}`;

/** Clocking and planning change what every workforce screen shows. */
function useWorkforceMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            Promise.all(
                ['shifts', 'attendance', 'my-attendance'].map((key) =>
                    client.invalidateQueries({ queryKey: [key] }),
                ),
            ),
        onError: (error: Error) => toast.error(error.message),
    });
}

export function useShifts(branchId: number, from: string, to: string) {
    return useQuery({
        queryKey: ['shifts', branchId, from, to],
        queryFn: async () =>
            (
                await api<{ data: Shift[] }>(
                    'GET',
                    `${branch(branchId)}/shifts${queryString({ from, to })}`,
                )
            ).data,
    });
}

export function useStaff(branchId: number, enabled: boolean) {
    return useQuery({
        queryKey: ['shifts', branchId, 'staff'],
        enabled,
        queryFn: async () =>
            (
                await api<{ data: { id: number; name: string }[] }>(
                    'GET',
                    `${branch(branchId)}/shifts/staff`,
                )
            ).data,
    });
}

export function useSaveShift(branchId: number) {
    return useWorkforceMutation((input: { id?: number; body: unknown }) =>
        input.id
            ? api('PUT', `${branch(branchId)}/shifts/${input.id}`, input.body)
            : api('POST', `${branch(branchId)}/shifts`, input.body),
    );
}

export function useDeleteShift(branchId: number) {
    return useWorkforceMutation((id: number) =>
        api('DELETE', `${branch(branchId)}/shifts/${id}`),
    );
}

export function useAttendance(
    branchId: number,
    params: { from: string; to: string; employee_id: string },
) {
    return useQuery({
        queryKey: ['attendance', branchId, params],
        queryFn: async () =>
            (
                await api<{ data: Attendance[] }>(
                    'GET',
                    `${branch(branchId)}/attendance${queryString(params)}`,
                )
            ).data,
    });
}

export function useMyAttendance(branchId: number) {
    return useQuery({
        queryKey: ['my-attendance', branchId],
        queryFn: () =>
            api<MyAttendance>('GET', `${branch(branchId)}/attendance/mine`),
        // A person who forgot to close yesterday should see it, not a stale card.
        refetchOnWindowFocus: true,
    });
}

export function useClock(branchId: number) {
    return useWorkforceMutation((step: 'clock-in' | 'clock-out') =>
        api('POST', `${branch(branchId)}/attendance/${step}`),
    );
}

export function useCorrectAttendance(branchId: number) {
    return useWorkforceMutation((input: { id: number; body: unknown }) =>
        api('PUT', `${branch(branchId)}/attendance/${input.id}`, input.body),
    );
}

/** "8 j 32 m", for lengths that come as whole minutes. */
export function duration(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return hours > 0 ? `${hours} j ${rest} m` : `${rest} m`;
}
