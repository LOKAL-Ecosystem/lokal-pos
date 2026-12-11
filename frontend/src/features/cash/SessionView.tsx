import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { useNavigate } from 'react-router';
import { z } from 'zod';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { idempotencyKey } from '@/lib/api';
import { dateTime } from '@/lib/date';
import { applyServerErrors } from '@/lib/forms';
import { amountMessage, amountPattern, rupiah } from '@/lib/money';
import { toast } from '@/stores/toast';
import {
    type SessionDetail,
    useCloseSession,
    useRecordMovement,
} from './api';
import { Difference } from './CashLayout';

const amount = z.string().trim().regex(amountPattern, amountMessage);

type Props = { branchId: number; session: SessionDetail };

/** One drawer session: its figures, and while open, what can be done. */
export function SessionView({ branchId, session }: Props) {
    return (
        <div className="flex max-w-3xl flex-col gap-8">
            <Summary session={session} />
            {session.is_open && (
                <>
                    <MovementForm branchId={branchId} session={session} />
                    <CloseForm branchId={branchId} session={session} />
                </>
            )}
            <Movements session={session} />
        </div>
    );
}

function Summary({ session }: { session: SessionDetail }) {
    const figures = [
        ['Modal awal', session.opening_float],
        ['Penjualan tunai', session.cash_sales],
        ['Refund tunai', session.cash_refunds],
        ['Kas masuk', session.pay_in],
        ['Kas keluar', session.pay_out],
        ['Seharusnya di laci', session.expected_cash],
    ] as const;

    return (
        <section aria-label="Ringkasan sesi">
            <p className="mb-3 text-sm">
                {session.register} · {session.cashier} · dibuka{' '}
                {dateTime(session.opened_at)}
                {session.closed_at &&
                    ` · ditutup ${dateTime(session.closed_at)} oleh ${session.closed_by}`}
            </p>
            <dl className="border-base-300 rounded-box grid grid-cols-2 gap-4 border p-4 sm:grid-cols-3">
                {figures.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-sm">{label}</dt>
                        <dd className="text-lg font-semibold tabular-nums">
                            {rupiah(value)}
                        </dd>
                    </div>
                ))}
                {session.counted_cash !== null && (
                    <>
                        <div>
                            <dt className="text-sm">Dihitung</dt>
                            <dd className="text-lg font-semibold tabular-nums">
                                {rupiah(session.counted_cash)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-sm">Selisih</dt>
                            <dd className="mt-1">
                                <Difference
                                    amount={session.difference ?? '0'}
                                />
                            </dd>
                        </div>
                    </>
                )}
            </dl>
            {session.closing_note && (
                <p className="mt-3 text-sm">Catatan: {session.closing_note}</p>
            )}
        </section>
    );
}

const movementSchema = z.object({
    type: z.string(),
    amount: amount.refine((value) => Number(value) > 0, 'Harus lebih dari 0.'),
    reason: z.string().trim().min(1, 'Tulis alasannya.').max(255),
});

function MovementForm({ branchId, session }: Props) {
    const record = useRecordMovement(branchId, session.id);
    // One key per movement, kept across retries so it is recorded once.
    const [key, setKey] = useState(idempotencyKey);
    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors },
    } = useForm<z.infer<typeof movementSchema>>({
        resolver: zodResolver(movementSchema),
        defaultValues: { type: 'pay_out', amount: '', reason: '' },
    });

    const submit = handleSubmit((values) => {
        record.mutate(
            { key, body: values },
            {
                onSuccess: () => {
                    toast.success('Kas dicatat.');
                    setKey(idempotencyKey());
                    reset();
                },
                onError: (error) => applyServerErrors(error, setError),
            },
        );
    });

    return (
        <form onSubmit={submit} noValidate>
            <h2 className="mb-1 font-semibold">Kas masuk atau keluar</h2>
            <p className="mb-3 text-sm">
                Uang yang masuk atau keluar laci di luar penjualan.
            </p>
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                <div className="sm:w-36">
                    <SelectField label="Jenis" {...register('type')}>
                        <option value="pay_out">Kas keluar</option>
                        <option value="pay_in">Kas masuk</option>
                    </SelectField>
                </div>
                <div className="sm:w-40">
                    <Field
                        label="Jumlah"
                        inputMode="decimal"
                        error={errors.amount?.message}
                        {...register('amount')}
                    />
                </div>
                <div className="sm:flex-1">
                    <Field
                        label="Keperluan"
                        error={errors.reason?.message}
                        {...register('reason')}
                    />
                </div>
                <div className="sm:mt-6">
                    <SubmitButton pending={record.isPending}>Catat</SubmitButton>
                </div>
            </div>
        </form>
    );
}

const closeSchema = z.object({
    counted_cash: amount,
    closing_note: z.string().trim().max(255, 'Maksimal 255 karakter.'),
});

/** Cents, so that the preview never meets floating-point leftovers. */
const cents = (value: string) => Math.round(Number(value) * 100);

function CloseForm({ branchId, session }: Props) {
    const close = useCloseSession(branchId, session.id);
    const navigate = useNavigate();
    const [confirming, setConfirming] = useState<z.infer<
        typeof closeSchema
    > | null>(null);
    const {
        register,
        handleSubmit,
        setError,
        control,
        formState: { errors },
    } = useForm<z.infer<typeof closeSchema>>({
        resolver: zodResolver(closeSchema),
        defaultValues: { counted_cash: '', closing_note: '' },
    });

    const counted = useWatch({ control, name: 'counted_cash' }).trim();
    const difference = amountPattern.test(counted)
        ? String((cents(counted) - cents(session.expected_cash)) / 100)
        : null;

    const submit = handleSubmit(setConfirming);

    // Awaited rather than passed as callbacks: closing removes this form.
    const finish = async (values: z.infer<typeof closeSchema>) => {
        try {
            await close.mutateAsync({
                counted_cash: values.counted_cash,
                closing_note: values.closing_note || null,
            });
            toast.success('Kas ditutup.');
            navigate(`/cash/sessions/${session.id}`);
        } catch (error) {
            applyServerErrors(error, setError);
        } finally {
            setConfirming(null);
        }
    };

    return (
        <form
            onSubmit={submit}
            noValidate
            className="border-base-300 border-t pt-8"
        >
            <h2 className="mb-1 font-semibold">Tutup kas</h2>
            <p className="mb-3 text-sm">
                Hitung uang di laci. Setelah ditutup, sesi tidak bisa diubah.
                {!session.is_own &&
                    ` Sesi ini milik ${session.cashier}, jadi catatan wajib diisi.`}
            </p>
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                <div className="sm:w-48">
                    <Field
                        label="Uang di laci"
                        inputMode="decimal"
                        error={errors.counted_cash?.message}
                        {...register('counted_cash')}
                    />
                    {difference !== null && (
                        <p className="mt-2" aria-live="polite">
                            <Difference amount={difference} />
                        </p>
                    )}
                </div>
                <div className="sm:flex-1">
                    <Field
                        label="Catatan"
                        hint="Wajib bila ada selisih."
                        error={errors.closing_note?.message}
                        {...register('closing_note')}
                    />
                </div>
                <div className="sm:mt-6">
                    <SubmitButton pending={close.isPending}>
                        Tutup kas
                    </SubmitButton>
                </div>
            </div>
            <ConfirmDialog
                open={confirming !== null}
                title="Tutup sesi kas?"
                confirmLabel="Tutup sesi"
                pending={close.isPending}
                onClose={() => setConfirming(null)}
                onConfirm={() => confirming && void finish(confirming)}
            >
                Uang di laci {rupiah(confirming?.counted_cash ?? '0')},
                seharusnya {rupiah(session.expected_cash)}.
            </ConfirmDialog>
        </form>
    );
}

function Movements({ session }: { session: SessionDetail }) {
    if (session.movements.length === 0) {
        return null;
    }

    return (
        <section>
            <h2 className="mb-2 font-semibold">Riwayat kas masuk dan keluar</h2>
            <ul className="border-base-300 divide-base-300 rounded-box divide-y border">
                {session.movements.map((movement) => (
                    <li
                        key={movement.id}
                        className="flex justify-between gap-4 p-3"
                    >
                        <div>
                            <p className="font-medium">{movement.reason}</p>
                            <p className="text-sm">
                                {dateTime(movement.occurred_at)} ·{' '}
                                {movement.user}
                            </p>
                        </div>
                        <p className="font-semibold whitespace-nowrap tabular-nums">
                            {movement.type === 'pay_in' ? '+' : '−'}
                            {rupiah(movement.amount)}
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
