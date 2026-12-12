import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api';
import type { Paginated } from '@/lib/query';
import { toast } from '@/stores/toast';

export type AppNotification = {
    id: string;
    kind: string;
    title: string;
    body: string;
    /** Path in this app that deals with it. */
    link: string | null;
    branch_id: number | null;
    branch_name: string | null;
    read_at: string | null;
    created_at: string;
};

type Inbox = Paginated<AppNotification> & {
    meta: Paginated<AppNotification>['meta'] & { unread_count: number };
};

/** How often the bell looks for something new while the app is open. */
const POLL_MS = 30_000;

export function useNotifications() {
    return useQuery({
        queryKey: ['notifications'],
        queryFn: () => api<Inbox>('GET', '/notifications?per_page=15'),
        refetchInterval: POLL_MS,
        refetchOnWindowFocus: true,
    });
}

function useInboxMutation<TInput>(
    mutationFn: (input: TInput) => Promise<unknown>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            client.invalidateQueries({ queryKey: ['notifications'] }),
        onError: (error: Error) => toast.error(error.message),
    });
}

export function useMarkRead() {
    return useInboxMutation((id: string) =>
        api('POST', `/notifications/${id}/read`),
    );
}

export function useMarkAllRead() {
    return useInboxMutation(() => api('POST', '/notifications/read-all'));
}
