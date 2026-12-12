import {
    keepPreviousData,
    useMutation,
    useQuery,
    useQueryClient,
} from '@tanstack/react-query';
import { api } from '@/lib/api';
import { type Paginated, queryString } from '@/lib/query';
import { toast } from '@/stores/toast';

export type ExpenseCategory = {
    id: number;
    name: string;
    is_active: boolean;
};

export type ExpenseStatus = 'pending' | 'approved' | 'rejected';

export type Expense = {
    id: number;
    expense_date: string;
    category_id: number;
    category: string;
    amount: string;
    description: string;
    payee: string | null;
    status: ExpenseStatus;
    created_by: string;
    created_at: string;
    decided_by: string | null;
    decided_at: string | null;
    decision_note: string | null;
    attachments: { id: number; name: string; mime: string; size: number }[];
    can: { edit: boolean; approve: boolean; reject: boolean };
};

const branch = (id: number) => `/branches/${id}`;

/** Spending is read in lists and details; any change refreshes them all. */
function useExpenseMutation<TInput, TResult>(
    mutationFn: (input: TInput) => Promise<TResult>,
) {
    const client = useQueryClient();

    return useMutation({
        mutationFn,
        onSuccess: () =>
            Promise.all(
                ['expenses', 'expense', 'expense-categories'].map((key) =>
                    client.invalidateQueries({ queryKey: [key] }),
                ),
            ),
        onError: (error: Error) => toast.error(error.message),
    });
}

export function useExpenseCategories() {
    return useQuery({
        queryKey: ['expense-categories'],
        queryFn: async () =>
            (
                await api<{ data: ExpenseCategory[] }>(
                    'GET',
                    '/expense-categories',
                )
            ).data,
    });
}

export function useSaveExpenseCategory() {
    return useExpenseMutation(
        ({ id, ...body }: Omit<ExpenseCategory, 'id'> & { id?: number }) =>
            id
                ? api('PUT', `/expense-categories/${id}`, body)
                : api('POST', '/expense-categories', body),
    );
}

export function useDeleteExpenseCategory() {
    return useExpenseMutation((id: number) =>
        api('DELETE', `/expense-categories/${id}`),
    );
}

export function useExpenses(
    branchId: number,
    params: { page: number; status: string },
) {
    return useQuery({
        queryKey: ['expenses', branchId, params],
        queryFn: () =>
            api<Paginated<Expense>>(
                'GET',
                `${branch(branchId)}/expenses${queryString(params)}`,
            ),
        placeholderData: keepPreviousData,
    });
}

export function useExpense(branchId: number, id: number) {
    return useQuery({
        queryKey: ['expense', branchId, id],
        enabled: id > 0,
        queryFn: async () =>
            (
                await api<{ data: Expense }>(
                    'GET',
                    `${branch(branchId)}/expenses/${id}`,
                )
            ).data,
    });
}

export function useSaveExpense(branchId: number) {
    return useExpenseMutation(
        (input: { id?: number; key: string; body: unknown }) =>
            input.id
                ? api<{ data: Expense }>(
                      'PUT',
                      `${branch(branchId)}/expenses/${input.id}`,
                      input.body,
                  )
                : api<{ data: Expense }>(
                      'POST',
                      `${branch(branchId)}/expenses`,
                      input.body,
                      { 'Idempotency-Key': input.key },
                  ),
    );
}

export function useExpenseStep(branchId: number, id: number) {
    return useExpenseMutation(
        (input: { step: 'approve' | 'reject'; note?: string }) =>
            api(
                'POST',
                `${branch(branchId)}/expenses/${id}/${input.step}`,
                input.step === 'reject' ? { note: input.note } : undefined,
            ),
    );
}

export function useDeleteExpense(branchId: number) {
    return useExpenseMutation((id: number) =>
        api('DELETE', `${branch(branchId)}/expenses/${id}`),
    );
}

export function useAttachFile(branchId: number) {
    return useExpenseMutation((input: { id: number; file: File }) => {
        const body = new FormData();
        body.set('file', input.file);

        return api(
            'POST',
            `${branch(branchId)}/expenses/${input.id}/attachments`,
            body,
        );
    });
}

export function useDetachFile(branchId: number, id: number) {
    return useExpenseMutation((fileId: number) =>
        api(
            'DELETE',
            `${branch(branchId)}/expenses/${id}/attachments/${fileId}`,
        ),
    );
}

export const fileUrl = (branchId: number, id: number, fileId: number) =>
    `/api/v1${branch(branchId)}/expenses/${id}/attachments/${fileId}`;
