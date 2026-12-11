import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { DataTable } from '@/components/data/DataTable';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { StatusBadge } from '@/components/ui/Badge';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { applyServerErrors } from '@/lib/forms';
import { toast } from '@/stores/toast';
import { type Register, useRegisters, useSaveRegister } from './api';
import { CashGate, CashTabs } from './CashLayout';

export default function RegistersPage() {
    return (
        <CashGate title="Mesin kasir">
            {(branch) => <Registers branchId={branch.id} />}
        </CashGate>
    );
}

function Registers({ branchId }: { branchId: number }) {
    const query = useRegisters(branchId);
    const [editing, setEditing] = useState<Register | null>(null);

    return (
        <>
            <PageHeader title="Mesin kasir" />
            <CashTabs />
            {/* Keyed so that choosing another row refills the fields. */}
            <RegisterForm
                key={editing?.id ?? 'new'}
                branchId={branchId}
                register={editing}
                onDone={() => setEditing(null)}
            />
            <DataTable
                rows={query.data}
                rowKey={(r) => r.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada mesin kasir">
                        Satu mesin untuk setiap laci uang, misalnya Kasir depan.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Mesin',
                        cell: (r) => (
                            <>
                                <div className="font-medium">{r.name}</div>
                                {r.in_use_by && (
                                    <div className="text-sm">
                                        Dipakai {r.in_use_by}
                                    </div>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Status',
                        cell: (r) => <StatusBadge active={r.is_active} />,
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right',
                        cell: (r) => (
                            <button
                                type="button"
                                className="btn btn-ghost btn-sm"
                                onClick={() => setEditing(r)}
                            >
                                Ubah
                            </button>
                        ),
                    },
                ]}
            />
        </>
    );
}

const schema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.').max(60),
    is_active: z.boolean(),
});

function RegisterForm({
    branchId,
    register: existing,
    onDone,
}: {
    branchId: number;
    register: Register | null;
    onDone: () => void;
}) {
    const save = useSaveRegister(branchId);
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: existing?.name ?? '',
            is_active: existing?.is_active ?? true,
        },
    });

    const submit = handleSubmit((values) => {
        save.mutate(
            { ...values, id: existing?.id },
            {
                onSuccess: () => {
                    toast.success('Mesin kasir disimpan.');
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
                    label={existing ? 'Ubah nama' : 'Mesin kasir baru'}
                    error={errors.name?.message}
                    {...register('name')}
                />
            </div>
            {existing && (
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
                    {existing ? 'Simpan' : 'Tambah'}
                </SubmitButton>
                {existing && (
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
