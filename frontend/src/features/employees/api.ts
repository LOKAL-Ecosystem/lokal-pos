import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import type { RoleName } from '@/features/auth/api';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';

export type Employee = {
    id: number;
    code: string | null;
    name: string;
    phone: string | null;
    hired_at: string | null;
    branches: { id: number; code: string; name: string }[];
    account: {
        id: number;
        email: string;
        role: RoleName | null;
        is_active: boolean;
    } | null;
};

export type EmployeeDetail = {
    data: Employee;
    can: { update: boolean; delete: boolean; manage_account: boolean };
};

export function useEmployees(params: {
    search: string;
    page: number;
    branch_id: number | null;
}) {
    return useQuery({
        queryKey: ['employees', params],
        queryFn: () =>
            api<Paginated<Employee>>('GET', `/employees${queryString(params)}`),
        placeholderData: keepPreviousData,
    });
}

export function useEmployee(id: number | null) {
    return useQuery({
        queryKey: ['employee', id],
        queryFn: () => api<EmployeeDetail>('GET', `/employees/${id}`),
        enabled: id !== null,
    });
}

/** Any change to people can affect the lists, the details and "me". */
export function useStaffMutation<Input, Output = unknown>(
    mutationFn: (input: Input) => Promise<Output>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            Promise.all(
                [
                    ['employees'],
                    ['employee'],
                    ['users'],
                    ['branches'],
                    ['branch'],
                    ['me'],
                ].map((queryKey) => client.invalidateQueries({ queryKey })),
            ),
    });
}
