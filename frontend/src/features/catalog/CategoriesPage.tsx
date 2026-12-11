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
    type Category,
    useCategories,
    useDeleteCategory,
    useSaveCategory,
} from './api';
import { CatalogTabs } from './CatalogTabs';

const schema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.').max(100),
    sort_order: z.string().regex(/^\d{1,4}$/, 'Isi angka 0 sampai 9999.'),
});

export default function CategoriesPage() {
    const query = useCategories();
    const remove = useDeleteCategory();
    const [editing, setEditing] = useState<Category | null>(null);
    const [deleting, setDeleting] = useState<Category | null>(null);

    return (
        <>
            <PageHeader title="Kategori" />
            <CatalogTabs />
            {/* Keyed so that choosing another row refills the fields. */}
            <CategoryForm
                key={editing?.id ?? 'new'}
                category={editing}
                onDone={() => setEditing(null)}
            />
            <DataTable
                rows={query.data}
                rowKey={(category) => category.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada kategori">
                        Misalnya Coffee, Non-Coffee, Food, atau Dessert.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Kategori',
                        cell: (c) => (
                            <span className="font-medium">{c.name}</span>
                        ),
                    },
                    {
                        header: 'Urutan',
                        className: 'hidden sm:table-cell',
                        cell: (c) => c.sort_order,
                    },
                    { header: 'Produk', cell: (c) => c.products_count },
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
                Kategori {deleting?.name} akan dihapus.
            </ConfirmDialog>
        </>
    );
}

function CategoryForm({
    category,
    onDone,
}: {
    category: Category | null;
    onDone: () => void;
}) {
    const save = useSaveCategory();
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: category?.name ?? '',
            sort_order: String(category?.sort_order ?? 0),
        },
    });

    const submit = handleSubmit((values) => {
        save.mutate(
            {
                id: category?.id,
                name: values.name,
                sort_order: Number(values.sort_order),
            },
            {
                onSuccess: () => {
                    toast.success('Kategori disimpan.');
                    reset();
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
            <div className="w-full sm:w-64">
                <Field
                    label={category ? 'Ubah nama' : 'Kategori baru'}
                    error={errors.name?.message}
                    {...register('name')}
                />
            </div>
            <div className="w-24">
                <Field
                    label="Urutan"
                    inputMode="numeric"
                    error={errors.sort_order?.message}
                    {...register('sort_order')}
                />
            </div>
            {/* Aligned with the inputs, below the labels. */}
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
