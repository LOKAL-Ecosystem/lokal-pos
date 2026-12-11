import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { z } from 'zod';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { applyServerErrors } from '@/lib/forms';
import { amountMessage, amountPattern } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import {
    type Register,
    useCurrentSession,
    useOpenSession,
    useRegisters,
} from './api';
import { CashGate, CashTabs } from './CashLayout';
import { SessionView } from './SessionView';

export default function CashPage() {
    return (
        <CashGate title="Kas">
            {(branch) => <Mine branchId={branch.id} />}
        </CashGate>
    );
}

function Mine({ branchId }: { branchId: number }) {
    const current = useCurrentSession(branchId);
    const registers = useRegisters(branchId);
    const error = current.error ?? registers.error;

    return (
        <>
            <PageHeader title="Kas" />
            <CashTabs />
            {error ? (
                <ErrorState
                    error={error}
                    onRetry={() => {
                        void current.refetch();
                        void registers.refetch();
                    }}
                />
            ) : current.data === undefined || !registers.data ? (
                <FormSkeleton />
            ) : current.data ? (
                <SessionView branchId={branchId} session={current.data} />
            ) : (
                <OpenForm branchId={branchId} registers={registers.data} />
            )}
        </>
    );
}

const schema = z.object({
    cash_register_id: z.string().min(1, 'Pilih mesin kasir.'),
    opening_float: z.string().trim().regex(amountPattern, amountMessage),
});

function OpenForm({
    branchId,
    registers,
}: {
    branchId: number;
    registers: Register[];
}) {
    const can = useCan();
    const open = useOpenSession(branchId);
    const active = registers.filter((r) => r.is_active);
    const free = active.filter((r) => r.in_use_by === null);
    const {
        register,
        handleSubmit,
        setError,
        formState: { errors },
    } = useForm<z.infer<typeof schema>>({
        resolver: zodResolver(schema),
        defaultValues: {
            cash_register_id: free.length === 1 ? String(free[0]?.id) : '',
            opening_float: '',
        },
    });

    if (active.length === 0) {
        return (
            <EmptyState
                title="Belum ada mesin kasir"
                action={
                    can('cash.manage') && (
                        <Link to="/cash/registers" className="btn btn-primary">
                            Tambah mesin kasir
                        </Link>
                    )
                }
            >
                {can('cash.manage')
                    ? 'Tambahkan satu sebelum membuka kas.'
                    : 'Minta manajer menambahkannya sebelum membuka kas.'}
            </EmptyState>
        );
    }

    // Awaited rather than passed as callbacks: opening removes this form.
    const submit = handleSubmit(async (values) => {
        try {
            await open.mutateAsync({
                cash_register_id: Number(values.cash_register_id),
                opening_float: values.opening_float,
            });
            toast.success('Kas dibuka.');
        } catch (error) {
            applyServerErrors(error, setError);
        }
    });

    return (
        <form onSubmit={submit} noValidate className="flex max-w-sm flex-col gap-4">
            <p className="text-sm">
                Kas Anda belum dibuka. Hitung uang kembalian di laci, lalu buka
                sesi.
            </p>
            <SelectField
                label="Mesin kasir"
                error={errors.cash_register_id?.message}
                {...register('cash_register_id')}
            >
                <option value="">Pilih mesin kasir</option>
                {active.map((r) => (
                    <option
                        key={r.id}
                        value={r.id}
                        disabled={r.in_use_by !== null}
                    >
                        {r.name}
                        {r.in_use_by && ` (dipakai ${r.in_use_by})`}
                    </option>
                ))}
            </SelectField>
            <Field
                label="Modal awal"
                inputMode="decimal"
                error={errors.opening_float?.message}
                {...register('opening_float')}
            />
            <div>
                <SubmitButton pending={open.isPending}>Buka kas</SubmitButton>
            </div>
        </form>
    );
}
