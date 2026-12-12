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
    type Supplier,
    useDeleteSupplier,
    useSaveSupplier,
    useSuppliers,
} from './api';
import { PurchasingTabs } from './PurchasingLayout';

const schema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.').max(120),
    contact_name: z.string().trim().max(120),
    phone: z.string().trim().max(30),
    email: z.union([
        z.literal(''),
        z.string().trim().email('Email tidak valid.'),
    ]),
    address: z.string().trim().max(255),
});

export default function SuppliersPage() {
    const query = useSuppliers();
    const remove = useDeleteSupplier();
    const [editing, setEditing] = useState<Supplier | null>(null);
    const [deleting, setDeleting] = useState<Supplier | null>(null);

    return (
        <>
            <PageHeader title="Pemasok" />
            <PurchasingTabs />
            {/* Keyed so that choosing another row refills the fields. */}
            <SupplierForm
                key={editing?.id ?? 'new'}
                supplier={editing}
                onDone={() => setEditing(null)}
            />
            <DataTable
                rows={query.data}
                rowKey={(s) => s.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada pemasok">
                        Catat tempat Anda membeli bahan, lalu buat pesanan
                        pembelian dari sana.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Pemasok',
                        cell: (s) => (
                            <>
                                <span className="font-medium">{s.name}</span>
                                {s.contact_name && (
                                    <span className="block text-sm">
                                        {s.contact_name}
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Kontak',
                        className: 'hidden sm:table-cell',
                        cell: (s) => s.phone ?? s.email ?? '-',
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right whitespace-nowrap',
                        cell: (s) => (
                            <>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    onClick={() => setEditing(s)}
                                >
                                    Ubah
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error"
                                    onClick={() => setDeleting(s)}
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
                title="Hapus pemasok?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => {
                            toast.success('Pemasok dihapus.');

                            if (editing?.id === deleting.id) {
                                setEditing(null);
                            }
                        },
                        onSettled: () => setDeleting(null),
                    })
                }
            >
                Pemasok {deleting?.name} akan dihapus. Pesanan lama tetap
                tercatat.
            </ConfirmDialog>
        </>
    );
}

function SupplierForm({
    supplier,
    onDone,
}: {
    supplier: Supplier | null;
    onDone: () => void;
}) {
    const save = useSaveSupplier();
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: supplier?.name ?? '',
            contact_name: supplier?.contact_name ?? '',
            phone: supplier?.phone ?? '',
            email: supplier?.email ?? '',
            address: supplier?.address ?? '',
        },
    });

    const submit = handleSubmit((values) => {
        const blank = (value: string) => value || null;

        save.mutate(
            {
                id: supplier?.id,
                name: values.name,
                contact_name: blank(values.contact_name),
                phone: blank(values.phone),
                email: blank(values.email),
                address: blank(values.address),
                notes: supplier?.notes ?? null,
                is_active: true,
            },
            {
                onSuccess: () => {
                    toast.success('Pemasok disimpan.');
                    reset({
                        name: '',
                        contact_name: '',
                        phone: '',
                        email: '',
                        address: '',
                    });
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
            className="mb-4 grid grid-cols-1 items-start gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <Field
                label={supplier ? 'Ubah nama' : 'Pemasok baru'}
                error={errors.name?.message}
                {...register('name')}
            />
            <Field
                label="Nama kontak"
                error={errors.contact_name?.message}
                {...register('contact_name')}
            />
            <Field
                label="Telepon"
                inputMode="tel"
                error={errors.phone?.message}
                {...register('phone')}
            />
            <Field
                label="Email"
                type="email"
                error={errors.email?.message}
                {...register('email')}
            />
            <div className="sm:col-span-2 lg:col-span-3">
                <Field
                    label="Alamat"
                    error={errors.address?.message}
                    {...register('address')}
                />
            </div>
            <div className="flex gap-2 sm:mt-6">
                <SubmitButton pending={save.isPending}>
                    {supplier ? 'Simpan' : 'Tambah'}
                </SubmitButton>
                {supplier && (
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
