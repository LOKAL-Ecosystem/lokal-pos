import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { DataTable } from '@/components/data/DataTable';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { applyServerErrors } from '@/lib/forms';
import { toast } from '@/stores/toast';
import {
    type ExpenseCategory,
    useDeleteExpenseCategory,
    useExpenseCategories,
    useSaveExpenseCategory,
} from './api';
import { ExpenseTabs } from './ExpensesLayout';

const schema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.').max(100),
});

export default function ExpenseCategoriesPage() {
    const query = useExpenseCategories();
    const remove = useDeleteExpenseCategory();
    const [editing, setEditing] = useState<ExpenseCategory | null>(null);
    const [deleting, setDeleting] = useState<ExpenseCategory | null>(null);

    return (
        <>
            <PageHeader title="Kategori pengeluaran" />
            <ExpenseTabs />
            {/* Keyed so that choosing another row refills the field. */}
            <CategoryForm
                key={editing?.id ?? 'new'}
                category={editing}
                onDone={() => setEditing(null)}
            />
            <DataTable
                rows={query.data}
                rowKey={(c) => c.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada kategori">
                        Misalnya Listrik, Sewa, Perawatan, atau Kebersihan.
                        Pembelian bahan tidak termasuk: itu masuk lewat menu
                        Pembelian.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Kategori',
                        cell: (c) => (
                            <>
                                <span className="font-medium">{c.name}</span>
                                {!c.is_active && (
                                    <span className="badge badge-soft badge-neutral ml-2">
                                        Nonaktif
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right whitespace-nowrap',
                        cell: (c) => (
                            <>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    onClick={() => setEditing(c)}
                                >
                                    Ubah
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error"
                                    onClick={() => setDeleting(c)}
                                >
                                    Hapus
                                </button>
                            </>
                        ),
                    },
                ]}
            />
            <ConfirmDialog
                open={deleting !== null}
                title="Hapus kategori?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => {
                            toast.success('Kategori dihapus.');

                            if (editing?.id === deleting.id) {
                                setEditing(null);
                            }
                        },
                        onSettled: () => setDeleting(null),
                    })
                }
            >
                Kategori {deleting?.name} tidak akan ditawarkan lagi.
                Pengeluaran lama tetap memakainya.
            </ConfirmDialog>
        </>
    );
}

function CategoryForm({
    category,
    onDone,
}: {
    category: ExpenseCategory | null;
    onDone: () => void;
}) {
    const save = useSaveExpenseCategory();
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: { name: category?.name ?? '' },
    });

    const submit = handleSubmit((values) => {
        save.mutate(
            { id: category?.id, name: values.name, is_active: true },
            {
                onSuccess: () => {
                    toast.success('Kategori disimpan.');
                    reset({ name: '' });
                    onDone();
                },
                onError: (error) => applyServerErrors(error, setError),
            },
        );
    });

    return (
        <form
            onSubmit={submit}
            noValidate
            className="mb-4 flex flex-wrap items-start gap-3"
        >
            <div className="w-full sm:w-72">
                <Field
                    label={category ? 'Ubah nama' : 'Kategori baru'}
                    error={errors.name?.message}
                    {...register('name')}
                />
            </div>
            <div className="mt-6 flex gap-2">
                <SubmitButton pending={save.isPending}>
                    {category ? 'Simpan' : 'Tambah'}
                </SubmitButton>
                {category && (
                    <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={onDone}
                    >
                        Batal
                    </button>
                )}
            </div>
        </form>
    );
}
