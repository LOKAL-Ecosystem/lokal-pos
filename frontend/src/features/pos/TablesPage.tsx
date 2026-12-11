import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { DataTable } from '@/components/data/DataTable';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { StatusBadge } from '@/components/ui/Badge';
import { EmptyState } from '@/components/ui/States';
import { applyServerErrors } from '@/lib/forms';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import { type DiningTable, useSaveTable, useTables } from './api';
import { PosGate } from './PosGate';

export default function TablesPage() {
    return <PosGate>{(branch) => <Tables branchId={branch.id} />}</PosGate>;
}

function Tables({ branchId }: { branchId: number }) {
    const query = useTables(branchId);
    const manage = useCan()('sales.manage');
    const [editing, setEditing] = useState<DiningTable | null>(null);

    return (
        <div className="flex-1 overflow-y-auto p-4 md:p-8">
            <h1 className="mb-4 text-2xl font-semibold">Meja</h1>
            {manage && (
                // Keyed so that choosing another row refills the fields.
                <TableForm
                    key={editing?.id ?? 'new'}
                    branchId={branchId}
                    table={editing}
                    onDone={() => setEditing(null)}
                />
            )}
            <DataTable
                rows={query.data}
                rowKey={(t) => t.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada meja">
                        Meja opsional; tanpa meja, tagihan dikenali dari nama
                        pelanggan.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Meja',
                        cell: (t) => (
                            <>
                                <div className="font-medium">{t.name}</div>
                                {t.open_bills > 0 && (
                                    <div className="text-sm">
                                        {t.open_bills} tagihan terbuka
                                    </div>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Status',
                        cell: (t) => <StatusBadge active={t.is_active} />,
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right',
                        cell: (t) =>
                            manage && (
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    onClick={() => setEditing(t)}
                                >
                                    Ubah
                                </button>
                            ),
                    },
                ]}
            />
        </div>
    );
}

const schema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.').max(40),
    is_active: z.boolean(),
});

function TableForm({
    branchId,
    table,
    onDone,
}: {
    branchId: number;
    table: DiningTable | null;
    onDone: () => void;
}) {
    const save = useSaveTable(branchId);
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: table?.name ?? '',
            is_active: table?.is_active ?? true,
        },
    });

    const submit = handleSubmit(async (values) => {
        try {
            await save.mutateAsync({ ...values, id: table?.id });
            toast.success('Meja disimpan.');
            reset();
            onDone();
        } catch (error) {
            applyServerErrors(error, setError);
            toast.error((error as Error).message);
        }
    });

    return (
        <form
            onSubmit={submit}
            noValidate
            className="mb-4 flex flex-wrap items-start gap-3"
        >
            <div className="w-full sm:w-64">
                <Field
                    label={table ? 'Ubah nama' : 'Meja baru'}
                    error={errors.name?.message}
                    {...register('name')}
                />
            </div>
            {table && (
                <label className="flex min-h-10 cursor-pointer items-center gap-2 text-sm sm:mt-6">
                    <input
                        type="checkbox"
                        className="checkbox checkbox-primary checkbox-sm"
                        {...register('is_active')}
                    />
                    Aktif
                </label>
            )}
            <div className="flex gap-2 sm:mt-6">
                <SubmitButton pending={save.isPending}>
                    {table ? 'Simpan' : 'Tambah'}
                </SubmitButton>
                {table && (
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
