import { QueryCache, QueryClient, MutationCache } from '@tanstack/react-query';
import { ApiError, isUnreachable } from '@/lib/api';

// A 401 from anywhere means the session ended: drop back to the login screen.
function handleError(error: unknown): void {
    if (error instanceof ApiError && error.status === 401) {
        queryClient.setQueryData(['me'], null);
    }
}

export const queryClient: QueryClient = new QueryClient({
    queryCache: new QueryCache({ onError: handleError }),
    mutationCache: new MutationCache({ onError: handleError }),
    defaultOptions: {
        queries: {
            staleTime: 30_000,
            // Answers like 403 or 422 will not change; no answer or a 5xx might.
            retry: (failures, error) =>
                (isUnreachable(error) ||
                    !(error instanceof ApiError && error.status < 500)) &&
                failures < 3,
        },
    },
});
