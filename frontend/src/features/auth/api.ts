import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, api } from '@/lib/api';
import type {
    ForgotPasswordValues,
    LoginValues,
    ResetPasswordValues,
} from './schemas';

export type User = { id: number; name: string; email: string };

async function fetchMe(): Promise<User | null> {
    try {
        return (await api<{ data: User }>('GET', '/me')).data;
    } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
            return null;
        }

        throw error;
    }
}

export function useMe() {
    return useQuery({ queryKey: ['me'], queryFn: fetchMe });
}

export function useLogin() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: (values: LoginValues) =>
            api('POST', '/auth/login', values),
        onSuccess: () => client.invalidateQueries({ queryKey: ['me'] }),
    });
}

export function useLogout() {
    const client = useQueryClient();

    return useMutation({
        mutationFn: () => api('POST', '/auth/logout'),
        onSuccess: () => {
            // Nothing cached for this user may be visible to the next one.
            client.removeQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
            client.setQueryData(['me'], null);
        },
    });
}

export function useForgotPassword() {
    return useMutation({
        mutationFn: (values: ForgotPasswordValues) =>
            api<{ message: string }>('POST', '/auth/forgot-password', values),
    });
}

export function useResetPassword() {
    return useMutation({
        mutationFn: (
            values: ResetPasswordValues & { token: string; email: string },
        ) => api<{ message: string }>('POST', '/auth/reset-password', values),
    });
}
