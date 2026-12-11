import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { DataTable } from '@/components/data/DataTable';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { StatusBadge } from '@/components/ui/Badge';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { applyServerErrors } from '@/lib/forms';
import { toast } from '@/stores/toast';
import {
    type Ingredient,
    useDeleteIngredient,
    useIngredients,
    useSaveIngredient,
} from './api';
import { StockTabs } from './StockLayout';

const units: Record<string, string> = {
    g: 'Gram (g, kg)',
    ml: 'Mililiter (ml, l)',
    pcs: 'Buah (pcs)',
};

const schema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.').max(150),
    sku: z.string().trim().max(40, 'Maksimal 40 karakter.'),
    unit: z.string(),
    is_active: z.boolean(),
});

export default function IngredientsPage() {
    const query = useIngredients();
    const remove = useDeleteIngredient();
    const [editing, setEditing] = useState<Ingredient | null>(null);
    const [deleting, setDeleting] = useState<Ingredient | null>(null);

    return (
        <>
            <PageHeader title="Bahan baku" />
            <StockTabs />
            {/* Keyed so that choosing another row refills the fields. */}
            <IngredientForm
                key={editing?.id ?? 'new'}
                ingredient={editing}
                onDone={() => setEditing(null)}
            />
            <DataTable
                rows={query.data}
                rowKey={(i) => i.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada bahan baku">
                        Misalnya biji kopi, susu segar, gula aren, atau gelas.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Bahan',
                        cell: (i) => (
                            <>
                                <div className="font-medium">{i.name}</div>
                                <div className="text-sm">{i.sku}</div>
                            </>
                        ),
                    },
                    { header: 'Satuan', cell: (i) => i.unit },
                    {
                        header: 'Status',
                        className: 'hidden sm:table-cell',
                        cell: (i) => <StatusBadge active={i.is_active} />,
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right whitespace-nowrap',
                        cell: (i) => (
                            <>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    onClick={() => {
                                        setEditing(i);
                                        window.scrollTo({ top: 0 });
                                    }}
                                >
                                    Ubah
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error"
                                    onClick={() => setDeleting(i)}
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
                title="Hapus bahan?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => {
                            toast.success('Bahan dihapus.');

                            if (editing?.id === deleting.id) {
                                setEditing(null);
                            }
                        },
                        onSettled: () => setDeleting(null),
                    })
                }
            >
                {deleting?.name} akan dihapus. Riwayat stoknya tetap tersimpan.
            </ConfirmDialog>
        </>
    );
}

function IngredientForm({
    ingredient,
    onDone,
}: {
    ingredient: Ingredient | null;
    onDone: () => void;
}) {
    const save = useSaveIngredient();
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: ingredient?.name ?? '',
            sku: ingredient?.sku ?? '',
            unit: ingredient?.unit ?? 'g',
            is_active: ingredient?.is_active ?? true,
        },
    });

    const submit = handleSubmit((values) => {
        save.mutate(
            { ...values, id: ingredient?.id, sku: values.sku || null },
            {
                onSuccess: () => {
                    toast.success('Bahan disimpan.');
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
            <div className="w-full sm:w-56">
                <Field
                    label={ingredient ? 'Ubah nama' : 'Bahan baru'}
                    error={errors.name?.message}
                    {...register('name')}
                />
            </div>
            <div className="w-full sm:w-32">
                <Field
                    label="SKU"
                    error={errors.sku?.message}
                    {...register('sku')}
                />
            </div>
            <div className="w-full sm:w-48">
                <SelectField
                    label="Satuan"
                    error={errors.unit?.message}
                    {...register('unit')}
                >
                    {Object.entries(units).map(([code, label]) => (
                        <option key={code} value={code}>
                            {label}
                        </option>
                    ))}
                </SelectField>
            </div>
            {ingredient && (
                <label className="flex min-h-10 cursor-pointer items-center gap-2 text-sm sm:mt-6">
                    <input
                        type="checkbox"
                        className="checkbox checkbox-primary checkbox-sm"
                        {...register('is_active')}
                    />
                    Aktif
                </label>
            )}
            {/* Aligned with the inputs, below the labels. */}
            <div className="flex gap-2 sm:mt-6">
                <SubmitButton pending={save.isPending}>
                    {ingredient ? 'Simpan' : 'Tambah'}
                </SubmitButton>
                {ingredient && (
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
