import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { Field, SelectField, ToggleField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { Dialog } from '@/components/ui/Dialog';
import { ApiError, idempotencyKey } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import {
    methodNames,
    type Order,
    type PaymentMethod,
    type Reversal,
    useCancelOrder,
    useDecide,
    useReverse,
} from './api';

const typeNames = { void: 'Void', refund: 'Refund' };

/** The server's field message says more than "data tidak valid". */
const message = (error: unknown) =>
    error instanceof ApiError
        ? (Object.values(error.errors)[0]?.[0] ?? error.message)
        : (error as Error).message;

const itemName = (order: Order, id: number) => {
    const item = order.items.find((i) => i.id === id);

    return item ? `${item.product_name} (${item.variant_name})` : '';
};

const reasonField = z.string().trim().min(1, 'Alasan wajib diisi.').max(255);

export function CancelForm({
    branchId,
    orderId,
    onDone,
}: {
    branchId: number;
    orderId: number;
    onDone: () => void;
}) {
    const cancel = useCancelOrder(branchId, orderId);
    const [key] = useState(idempotencyKey);
    const {
        register,
        handleSubmit,
        setError,
        formState: { errors },
    } = useForm({
        resolver: zodResolver(
            z.object({ reason: reasonField, wasted: z.boolean() }),
        ),
        defaultValues: { reason: '', wasted: false },
    });

    const submit = handleSubmit(async (values) => {
        try {
            await cancel.mutateAsync({ key, ...values });
            toast.success('Pesanan dibatalkan.');
            onDone();
        } catch (error) {
            applyServerErrors(error, setError);
            toast.error(message(error));
        }
    });

    return (
        <form onSubmit={submit} noValidate className="flex flex-col gap-4">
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
            <SubmitButton pending={cancel.isPending}>
                Batalkan pesanan
            </SubmitButton>
        </form>
    );
}

export function ReverseButtons({
    branchId,
    order,
}: {
    branchId: number;
    order: Order;
}) {
    const can = useCan();
    const [type, setType] = useState<'void' | 'refund' | null>(null);
    const [done, setDone] = useState<Reversal | null>(null);
    const direct = can('sales.reverse');
    const label = (t: 'void' | 'refund') =>
        direct ? typeNames[t] : `Ajukan ${typeNames[t].toLowerCase()}`;

    // Only the buttons go away; the dialog below must outlive the refresh that
    // follows a request, which may leave nothing more to ask for.
    const offer =
        (order.payment_status === 'paid' ||
            order.payment_status === 'partially_refunded') &&
        !order.refunds.some((r) => r.status === 'pending');

    return (
        <>
            {offer && order.can_void && (
                <button
                    type="button"
                    className="btn min-h-11"
                    onClick={() => setType('void')}
                >
                    {label('void')}
                </button>
            )}
            {offer && (
                <button
                    type="button"
                    className="btn min-h-11"
                    onClick={() => setType('refund')}
                >
                    {label('refund')}
                </button>
            )}

            <Dialog
                open={type !== null}
                title={type ? label(type) : ''}
                onClose={() => setType(null)}
            >
                {type && (
                    <ReverseForm
                        branchId={branchId}
                        order={order}
                        type={type}
                        onDone={(result) => {
                            setType(null);
                            setDone(result);
                        }}
                    />
                )}
            </Dialog>

            {/* What to hand over must not vanish with a toast. */}
            <Dialog
                open={done !== null}
                title={
                    done?.status === 'pending'
                        ? 'Menunggu persetujuan'
                        : `${typeNames[done?.type ?? 'refund']} tercatat`
                }
                onClose={() => setDone(null)}
            >
                {done && (
                    <div className="flex flex-col gap-4">
                        <p>
                            {done.status === 'pending'
                                ? `Pengajuan ${rupiah(done.amount)} sudah dikirim ke manajer. Jangan kembalikan uang sebelum disetujui.`
                                : `Kembalikan ${rupiah(done.amount)} ${done.method ? `lewat ${methodNames[done.method]}` : 'sesuai cara pelanggan membayar'}.`}
                        </p>
                        <button
                            type="button"
                            className="btn btn-primary"
                            onClick={() => setDone(null)}
                        >
                            Selesai
                        </button>
                    </div>
                )}
            </Dialog>
        </>
    );
}

function ReverseForm({
    branchId,
    order,
    type,
    onDone,
}: {
    branchId: number;
    order: Order;
    type: 'void' | 'refund';
    onDone: (result: Reversal) => void;
}) {
    const reverse = useReverse(branchId, order.id);
    const can = useCan();
    const [key] = useState(idempotencyKey);
    const [reason, setReason] = useState('');
    const [quantities, setQuantities] = useState<Record<number, number>>({});
    const [restock, setRestock] = useState<number[]>([]);
    const methods = [
        ...new Set<PaymentMethod>([
            'cash',
            ...order.payments.map((p) => p.method),
        ]),
    ];
    const [method, setMethod] = useState<PaymentMethod>(
        order.payments[0]?.method ?? 'cash',
    );
    const [failure, setFailure] = useState<string | null>(null);
    const left = order.items.filter((i) => i.quantity > i.refunded_quantity);
    // Whether goods go back is the approver's call.
    const decides = can('sales.reverse');
    const picked = type === 'void' || left.some((i) => quantities[i.id]);

    const submit = async () => {
        setFailure(null);

        try {
            onDone(
                await reverse.mutateAsync({
                    key,
                    body: {
                        type,
                        reason,
                        method: type === 'refund' ? method : null,
                        items: left.map((item) => ({
                            order_item_id: item.id,
                            quantity:
                                type === 'void'
                                    ? item.quantity
                                    : (quantities[item.id] ?? 0),
                            restock: restock.includes(item.id),
                        })),
                    },
                }),
            );
        } catch (error) {
            setFailure(message(error));
        }
    };

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
        >
            {type === 'void' && (
                <p className="text-sm">
                    Seluruh transaksi {rupiah(order.total)} dibatalkan dan
                    pembayarannya dihapus dari kas.
                </p>
            )}
            <ul className="divide-base-300 divide-y">
                {left.map((item) => {
                    const name = itemName(order, item.id);
                    const max = item.quantity - item.refunded_quantity;

                    return (
                        <li key={item.id} className="flex flex-col gap-2 py-2">
                            <div className="flex items-center justify-between gap-3">
                                <span className="font-medium">{name}</span>
                                {type === 'void' ? (
                                    <span className="tabular-nums">
                                        {item.quantity}×
                                    </span>
                                ) : (
                                    <select
                                        className="select w-24"
                                        aria-label={`Jumlah ${name}`}
                                        value={quantities[item.id] ?? 0}
                                        onChange={(e) =>
                                            setQuantities({
                                                ...quantities,
                                                [item.id]: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    >
                                        {Array.from(
                                            { length: max + 1 },
                                            (_, n) => (
                                                <option key={n} value={n}>
                                                    {n}
                                                </option>
                                            ),
                                        )}
                                    </select>
                                )}
                            </div>
                            {decides && (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="checkbox checkbox-sm"
                                        checked={restock.includes(item.id)}
                                        onChange={(e) =>
                                            setRestock(
                                                e.target.checked
                                                    ? [...restock, item.id]
                                                    : restock.filter(
                                                          (id) =>
                                                              id !== item.id,
                                                      ),
                                            )
                                        }
                                    />
                                    Kembalikan bahan ke stok
                                </label>
                            )}
                        </li>
                    );
                })}
            </ul>
            {type === 'refund' && (
                <SelectField
                    label="Uang dikembalikan lewat"
                    value={method}
                    onChange={(e) => setMethod(e.target.value as PaymentMethod)}
                >
                    {methods.map((m) => (
                        <option key={m} value={m}>
                            {methodNames[m]}
                        </option>
                    ))}
                </SelectField>
            )}
            <Field
                label="Alasan"
                maxLength={255}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
            />
            {failure && (
                <p role="alert" className="text-error text-sm">
                    {failure}
                </p>
            )}
            <SubmitButton
                pending={reverse.isPending}
                disabled={!picked || reason.trim() === ''}
            >
                {decides ? `Proses ${type}` : 'Kirim pengajuan'}
            </SubmitButton>
        </form>
    );
}

const statusNames = {
    pending: 'Menunggu persetujuan',
    approved: 'Disetujui',
    rejected: 'Ditolak',
};

/** Every void and refund of the order, and the decision on a waiting one. */
export function Reversals({
    branchId,
    order,
}: {
    branchId: number;
    order: Order;
}) {
    const can = useCan();

    if (order.refunds.length === 0) {
        return null;
    }

    return (
        <section aria-label="Void dan refund">
            <h2 className="mb-2 font-semibold">Void dan refund</h2>
            <ul className="flex flex-col gap-3">
                {order.refunds.map((reversal) => (
                    <li
                        key={reversal.id}
                        className="border-base-300 rounded-box border p-3"
                    >
                        <p className="flex justify-between gap-3 font-medium">
                            <span>
                                {typeNames[reversal.type]} ·{' '}
                                {statusNames[reversal.status]}
                            </span>
                            <span className="tabular-nums">
                                {rupiah(reversal.amount)}
                            </span>
                        </p>
                        <p className="text-sm">
                            {reversal.items
                                .map(
                                    (i) =>
                                        `${i.quantity}× ${itemName(order, i.order_item_id)}`,
                                )
                                .join(', ')}
                            {reversal.method &&
                                ` · ${methodNames[reversal.method]}`}
                        </p>
                        <p className="text-sm">Alasan: {reversal.reason}</p>
                        {reversal.decision_note && (
                            <p className="text-sm">
                                Ditolak karena: {reversal.decision_note}
                            </p>
                        )}
                        {reversal.status === 'pending' &&
                            can('sales.reverse') && (
                                <Decision
                                    branchId={branchId}
                                    order={order}
                                    reversal={reversal}
                                />
                            )}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Decision({
    branchId,
    order,
    reversal,
}: {
    branchId: number;
    order: Order;
    reversal: Reversal;
}) {
    const decide = useDecide(branchId, reversal.id);
    const [restock, setRestock] = useState<number[]>([]);
    const [rejecting, setRejecting] = useState(false);
    const [note, setNote] = useState('');

    const send = async (action: 'approve' | 'reject', body: object) => {
        try {
            await decide.mutateAsync({ action, body });
            toast.success(
                action === 'approve'
                    ? `Disetujui. Kembalikan ${rupiah(reversal.amount)}.`
                    : 'Pengajuan ditolak.',
            );
        } catch (error) {
            toast.error(message(error));
        }
    };

    return (
        <div className="border-base-300 mt-3 flex flex-col gap-2 border-t pt-3">
            <fieldset className="flex flex-col gap-1">
                <legend className="mb-1 text-sm font-medium">
                    Bahan yang kembali ke stok
                </legend>
                {reversal.items.map((item) => (
                    <label
                        key={item.id}
                        className="flex items-center gap-2 text-sm"
                    >
                        <input
                            type="checkbox"
                            className="checkbox checkbox-sm"
                            checked={restock.includes(item.id)}
                            onChange={(e) =>
                                setRestock(
                                    e.target.checked
                                        ? [...restock, item.id]
                                        : restock.filter(
                                              (id) => id !== item.id,
                                          ),
                                )
                            }
                        />
                        {itemName(order, item.order_item_id)}
                    </label>
                ))}
            </fieldset>
            <div className="flex gap-2">
                <button
                    type="button"
                    className="btn btn-primary min-h-11 flex-1"
                    disabled={decide.isPending}
                    onClick={() => send('approve', { restock })}
                >
                    Setujui
                </button>
                <button
                    type="button"
                    className="btn min-h-11"
                    disabled={decide.isPending}
                    onClick={() => setRejecting(true)}
                >
                    Tolak
                </button>
            </div>

            <Dialog
                open={rejecting}
                title="Tolak pengajuan"
                onClose={() => setRejecting(false)}
            >
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void send('reject', { note });
                    }}
                >
                    <Field
                        label="Alasan penolakan"
                        maxLength={255}
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <SubmitButton
                        pending={decide.isPending}
                        disabled={note.trim() === ''}
                    >
                        Tolak pengajuan
                    </SubmitButton>
                </form>
            </Dialog>
        </div>
    );
}
