import { zodResolver } from '@hookform/resolvers/zod';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link, useParams } from 'react-router';
import { z } from 'zod';
import { Field, ToggleField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { Dialog } from '@/components/ui/Dialog';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { useCurrentSession } from '@/features/cash/api';
import { ApiError, idempotencyKey } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import {
    type Order,
    type PaymentInput,
    useOrder,
    usePayOrder,
    useRemoveItem,
} from './api';
import { orderTypes } from './cart';
import { PaidDialog } from './PaidDialog';
import { PaymentForm } from './PaymentForm';
import { PosGate } from './PosGate';
import { CancelForm, Reversals, ReverseButtons } from './Reversals';
import { orderState } from './status';
import { usePrintReceipt } from './Receipt';
import { Totals } from './Totals';

type Item = Order['items'][number];

export default function BillPage() {
    const id = Number(useParams().id) || 0;

    return (
        <PosGate>
            {(branch) => <Bill key={id} branchId={branch.id} id={id} />}
        </PosGate>
    );
}

function Bill({ branchId, id }: { branchId: number; id: number }) {
    const query = useOrder(branchId, id);
    const session = useCurrentSession(branchId);
    const pay = usePayOrder(branchId, id);
    const receipt = usePrintReceipt(branchId);
    const can = useCan();
    const [paying, setPaying] = useState(false);
    const [paid, setPaid] = useState<Order | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [removing, setRemoving] = useState<Item | null>(null);
    const [cancelling, setCancelling] = useState(false);
    // Kept for retries: the server records one payment per bill.
    const [key] = useState(idempotencyKey);

    if (query.error) {
        return (
            <ErrorState error={query.error} onRetry={() => query.refetch()} />
        );
    }

    const order = query.data;

    if (!order) {
        return (
            <div className="p-4">
                <FormSkeleton />
            </div>
        );
    }

    const open =
        order.payment_status === 'unpaid' && order.status !== 'cancelled';

    const submit = async (payments: PaymentInput[]) => {
        setFailure(null);

        try {
            const result = await pay.mutateAsync({
                key,
                payments,
                expected_total: order.total,
            });
            setPaying(false);
            setPaid(result);
        } catch (error) {
            setFailure(
                error instanceof ApiError
                    ? (Object.values(error.errors)[0]?.[0] ?? error.message)
                    : (error as Error).message,
            );
        }
    };

    return (
        <div className="flex-1 overflow-y-auto p-4 md:p-8">
            <div className="mx-auto flex max-w-2xl flex-col gap-4">
                <Link
                    to={open ? '/pos/bills' : '/pos/receipts'}
                    className="link link-hover flex w-fit items-center gap-1 text-sm"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    {open ? 'Tagihan terbuka' : 'Riwayat'}
                </Link>
                <header>
                    <h1 className="text-2xl font-semibold">
                        {[order.table, order.customer_name]
                            .filter(Boolean)
                            .join(' · ') || order.order_number}
                    </h1>
                    <p className="text-sm">
                        {order.receipt_number ?? order.order_number} ·{' '}
                        {orderTypes.find(([t]) => t === order.type)?.[1]} ·{' '}
                        {order.cashier} · {orderState(order)}
                    </p>
                </header>

                <ul aria-label="Item pesanan">
                    {order.items.map((item) => (
                        <li
                            key={item.id}
                            className="border-base-300 flex items-start gap-3 border-b py-3"
                        >
                            <span className="w-8 font-semibold tabular-nums">
                                {item.quantity}×
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">
                                    {item.product_name}
                                </p>
                                <p className="text-sm">
                                    {[
                                        item.variant_name,
                                        ...item.modifiers.map((m) => m.name),
                                    ].join(', ')}
                                </p>
                                {item.notes && (
                                    <p className="text-sm italic">
                                        {item.notes}
                                    </p>
                                )}
                                {item.refunded_quantity > 0 && (
                                    <p className="text-sm">
                                        {item.refunded_quantity} dikembalikan
                                    </p>
                                )}
                                {open && can('sales.manage') && (
                                    <button
                                        type="button"
                                        className="btn btn-ghost btn-sm -ml-3"
                                        onClick={() => setRemoving(item)}
                                    >
                                        Kurangi
                                    </button>
                                )}
                            </div>
                            <span className="whitespace-nowrap tabular-nums">
                                {rupiah(item.gross_amount)}
                            </span>
                        </li>
                    ))}
                </ul>

                <Totals amounts={order} />

                <Reversals branchId={branchId} order={order} />

                {open && session.data === null && (
                    <p role="alert" className="alert alert-warning">
                        <span>
                            Kas belum dibuka.{' '}
                            <Link to="/cash" className="link font-semibold">
                                Buka kas
                            </Link>{' '}
                            untuk menerima pembayaran.
                        </span>
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    {open && can('sales.manage') && (
                        <button
                            type="button"
                            className="btn btn-ghost text-error min-h-11"
                            onClick={() => setCancelling(true)}
                        >
                            Batalkan pesanan
                        </button>
                    )}
                    <ReverseButtons branchId={branchId} order={order} />
                    <button
                        type="button"
                        className="btn min-h-11"
                        disabled={
                            receipt.pending ||
                            (order.status === 'cancelled' &&
                                order.paid_at === null)
                        }
                        onClick={() => receipt.print(order.id)}
                    >
                        <Printer className="size-4" aria-hidden />
                        {open ? 'Cetak tagihan' : 'Cetak struk'}
                    </button>
                    {open && (
                        <>
                            <Link
                                to={`/pos?bill=${order.id}`}
                                className="btn min-h-11"
                            >
                                Tambah item
                            </Link>
                            <button
                                type="button"
                                className="btn btn-primary min-h-11 flex-1"
                                disabled={!session.data}
                                onClick={() => {
                                    setFailure(null);
                                    setPaying(true);
                                }}
                            >
                                Bayar {rupiah(order.total)}
                            </button>
                        </>
                    )}
                </div>
            </div>

            <Dialog
                open={paying}
                title="Pembayaran"
                onClose={() => setPaying(false)}
            >
                <PaymentForm
                    total={order.total}
                    rounding={order.cash_rounding}
                    pending={pay.isPending}
                    error={failure}
                    onPay={submit}
                />
            </Dialog>

            <Dialog
                open={removing !== null}
                title={`Kurangi ${removing?.product_name ?? ''}`}
                onClose={() => setRemoving(null)}
            >
                {removing && (
                    <RemoveForm
                        branchId={branchId}
                        orderId={order.id}
                        item={removing}
                        onDone={() => setRemoving(null)}
                    />
                )}
            </Dialog>

            <Dialog
                open={cancelling}
                title="Batalkan pesanan"
                onClose={() => setCancelling(false)}
            >
                <CancelForm
                    branchId={branchId}
                    orderId={order.id}
                    onDone={() => setCancelling(false)}
                />
            </Dialog>

            <PaidDialog
                order={paid}
                printing={receipt.pending}
                onPrint={receipt.print}
                onClose={() => setPaid(null)}
            />
            {receipt.paper}
        </div>
    );
}

const schema = (max: number) =>
    z.object({
        quantity: z
            .string()
            .refine(
                (v) => /^\d+$/.test(v) && Number(v) >= 1 && Number(v) <= max,
                `Isi 1 sampai ${max}.`,
            ),
        reason: z.string().trim().min(1, 'Alasan wajib diisi.').max(255),
        wasted: z.boolean(),
    });

function RemoveForm({
    branchId,
    orderId,
    item,
    onDone,
}: {
    branchId: number;
    orderId: number;
    item: Item;
    onDone: () => void;
}) {
    const remove = useRemoveItem(branchId, orderId);
    const [key] = useState(idempotencyKey);
    const {
        register,
        handleSubmit,
        setError,
        formState: { errors },
    } = useForm<z.infer<ReturnType<typeof schema>>>({
        resolver: zodResolver(schema(item.quantity)),
        defaultValues: { quantity: '1', reason: '', wasted: false },
    });

    const submit = handleSubmit(async (values) => {
        try {
            await remove.mutateAsync({
                key,
                itemId: item.id,
                quantity: Number(values.quantity),
                reason: values.reason,
                wasted: values.wasted,
            });
            toast.success('Pesanan dikurangi.');
            onDone();
        } catch (error) {
            applyServerErrors(error, setError);
            toast.error((error as Error).message);
        }
    });

    return (
        <form onSubmit={submit} noValidate className="flex flex-col gap-4">
            <Field
                label="Jumlah dikurangi"
                inputMode="numeric"
                error={errors.quantity?.message}
                {...register('quantity')}
            />
            <Field
                label="Alasan"
                error={errors.reason?.message}
                {...register('reason')}
            />
            <ToggleField
                label="Sudah terlanjur dibuat"
                hint="Bahannya dicatat sebagai terbuang."
                {...register('wasted')}
            />
            <SubmitButton pending={remove.isPending}>
                Kurangi pesanan
            </SubmitButton>
        </form>
    );
}
