import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { RoleName } from '@/features/auth/api';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';

export type Account = {
    id: number;
    name: string;
    email: string;
    role: RoleName | null;
    is_active: boolean;
    employee_id: number | null;
};

export type Role = {
    name: RoleName;
    label: string;
    assignable: boolean;
    permissions: string[];
};

export function useAccounts(params: {
    search: string;
    page: number;
    branch_id: number | null;
}) {
    return useQuery({
        queryKey: ['users', params],
        queryFn: () =>
            api<Paginated<Account>>('GET', `/users${queryString(params)}`),
        placeholderData: keepPreviousData,
    });
}

export function useRoles(enabled: boolean) {
    return useQuery({
        queryKey: ['roles'],
        queryFn: async () =>
            (await api<{ data: Role[] }>('GET', '/roles')).data,
        enabled,
    });
}
