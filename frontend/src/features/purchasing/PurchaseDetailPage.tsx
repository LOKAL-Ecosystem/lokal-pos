import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError, idempotencyKey } from '@/lib/api';
import { dateTime } from '@/lib/date';
import { amountMessage, amountPattern, rupiah } from '@/lib/money';
import {
    parseQuantity,
    quantity,
    quantityInput,
    quantityMessage,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import { type PurchaseOrder, usePurchase, usePurchaseStep } from './api';
import {
    BranchGate,
    methodLabels,
    PaymentBadge,
    PurchaseStatusBadge,
} from './PurchasingLayout';

const back = { to: '/purchasing', label: 'Pembelian' };

export default function PurchaseDetailPage() {
    const id = Number(useParams().id);

    return (
        <BranchGate title="Pesanan pembelian">
            {(branch) => <Loader branchId={branch.id} id={id} />}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number }) {
    const query = usePurchase(branchId, id);

    return (
        <>
            <PageHeader title="Pesanan pembelian" back={back} />
            {query.data ? (
                <Detail branchId={branchId} order={query.data} />
            ) : query.error ? (
                <ErrorState
                    error={query.error}
                    onRetry={() => query.refetch()}
                />
            ) : (
                <FormSkeleton />
            )}
        </>
    );
}

function Detail({
    branchId,
    order,
}: {
    branchId: number;
    order: PurchaseOrder;
}) {
    const step = usePurchaseStep(branchId, order.id);
    const [dialog, setDialog] = useState<'receive' | 'pay' | null>(null);
    const [cancelling, setCancelling] = useState(false);
    const [reason, setReason] = useState('');
    const { can } = order;
    const live = order.status !== 'draft' && order.status !== 'cancelled';

    return (
        <div className="max-w-3xl">
            <div className="mb-2 flex flex-wrap items-center gap-3">
                <h2 className="text-lg font-semibold">{order.number}</h2>
                <PurchaseStatusBadge status={order.status} />
                {live && <PaymentBadge status={order.payment_status} />}
            </div>
            <p className="text-sm">
                {order.supplier} · dibuat {order.created_by},{' '}
                {dateTime(order.created_at)}
                {order.expected_date &&
                    ` · tiba sekitar ${order.expected_date}`}
                {order.note && ` · ${order.note}`}
            </p>

            <div className="border-base-300 rounded-box my-4 overflow-x-auto border">
                <table className="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th className="text-right">Dipesan</th>
                            {live && <th className="text-right">Diterima</th>}
                            <th className="text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        {order.items.map((item) => (
                            <tr key={item.ingredient_id}>
                                <td>{item.name}</td>
                                <td className="text-right whitespace-nowrap tabular-nums">
                                    {quantity(item.ordered, item.unit)}
                                </td>
                                {live && (
                                    <td className="text-right whitespace-nowrap tabular-nums">
                                        {quantity(item.received, item.unit)}
                                    </td>
                                )}
                                <td className="text-right whitespace-nowrap tabular-nums">
                                    {rupiah(item.line_total)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colSpan={live ? 3 : 2}>Total</th>
                            <th className="text-right tabular-nums">
                                {rupiah(order.total)}
                            </th>
                        </tr>
                        {live && (
                            <tr>
                                <td colSpan={live ? 3 : 2}>
                                    Dibayar {rupiah(order.paid_amount)}
                                </td>
                                <td className="text-right tabular-nums">
                                    Sisa {rupiah(order.balance)}
                                </td>
                            </tr>
                        )}
                    </tfoot>
                </table>
            </div>

            <div className="mb-6 flex flex-wrap gap-2">
                {can.edit && (
                    <Link
                        to={`/purchasing/${order.id}/edit`}
                        className="btn btn-outline"
                    >
                        Ubah draf
                    </Link>
                )}
                {can.submit && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        disabled={step.isPending}
                        onClick={() =>
                            step.mutate(
                                { step: 'submit' },
                                {
                                    onSuccess: () =>
                                        toast.success(
                                            'Pesanan ditandai sudah dipesan.',
                                        ),
                                },
                            )
                        }
                    >
                        Tandai sudah dipesan
                    </button>
                )}
                {can.receive && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => setDialog('receive')}
                    >
                        Terima barang
                    </button>
                )}
                {can.pay && (
                    <button
                        type="button"
                        className="btn btn-outline"
                        onClick={() => setDialog('pay')}
                    >
                        Catat pembayaran
                    </button>
                )}
                {can.cancel && (
                    <button
                        type="button"
                        className="btn btn-ghost text-error"
                        onClick={() => setCancelling(true)}
                    >
                        Batalkan
                    </button>
                )}
            </div>

            {order.receipts && order.receipts.length > 0 && (
                <section className="mb-6">
                    <h3 className="mb-2 font-semibold">Penerimaan barang</h3>
                    <ul className="flex flex-col gap-1 text-sm">
                        {order.receipts.map((receipt) => (
                            <li key={receipt.number}>
                                {receipt.number} · {receipt.received_by},{' '}
                                {dateTime(receipt.received_at)}
                                {receipt.note && ` · ${receipt.note}`}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {order.payments && order.payments.length > 0 && (
                <section className="mb-6">
                    <h3 className="mb-2 font-semibold">Pembayaran</h3>
                    <ul className="flex flex-col gap-1 text-sm">
                        {order.payments.map((payment, index) => (
                            <li key={index}>
                                {rupiah(payment.amount)} ·{' '}
                                {methodLabels[payment.method] ?? payment.method}
                                {payment.reference &&
                                    ` (${payment.reference})`}{' '}
                                · {payment.paid_by}, {dateTime(payment.paid_at)}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <Dialog
                open={dialog === 'receive'}
                title="Terima barang"
                onClose={() => setDialog(null)}
            >
                {dialog === 'receive' && (
                    <ReceiveForm
                        order={order}
                        pending={step.isPending}
                        onSubmit={(body, key) =>
                            step
                                .mutateAsync({ step: 'receipts', body, key })
                                .then(() => {
                                    toast.success(
                                        'Barang diterima. Stok bertambah.',
                                    );
                                    setDialog(null);
                                })
                        }
                    />
                )}
            </Dialog>
            <Dialog
                open={dialog === 'pay'}
                title="Catat pembayaran"
                onClose={() => setDialog(null)}
            >
                {dialog === 'pay' && (
                    <PayForm
                        order={order}
                        pending={step.isPending}
                        onSubmit={(body, key) =>
                            step
                                .mutateAsync({ step: 'payments', body, key })
                                .then(() => {
                                    toast.success('Pembayaran dicatat.');
                                    setDialog(null);
                                })
                        }
                    />
                )}
            </Dialog>
            <ConfirmDialog
                open={cancelling}
                title="Batalkan pesanan?"
                confirmLabel="Batalkan pesanan"
                pending={step.isPending}
                onClose={() => setCancelling(false)}
                onConfirm={() =>
                    step.mutate(
                        { step: 'cancel', body: { reason: reason.trim() } },
                        {
                            onSuccess: () => {
                                toast.success('Pesanan dibatalkan.');
                                setCancelling(false);
                            },
                        },
                    )
                }
            >
                <Field
                    label="Alasan"
                    maxLength={255}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                />
            </ConfirmDialog>
        </div>
    );
}

/** One key per open dialog; a changed request gets a fresh one, a retry keeps it. */
function useKey() {
    const [key, setKey] = useState(idempotencyKey);

    return [key, () => setKey(idempotencyKey())] as const;
}

function ReceiveForm({
    order,
    pending,
    onSubmit,
}: {
    order: PurchaseOrder;
    pending: boolean;
    onSubmit: (body: unknown, key: string) => Promise<unknown>;
}) {
    const rows = order.items.filter(
        (i) => Number(i.ordered) - Number(i.received) > 0,
    );
    const left = (i: PurchaseOrder['items'][number]) =>
        Number(i.ordered) - Number(i.received);
    const [values, setValues] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            rows.map((i) => [i.ingredient_id, quantityInput(String(left(i)))]),
        ),
    );
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [key, renewKey] = useKey();

    const submit = async () => {
        const found: Record<string, string> = {};

        for (const item of rows) {
            const amount = parseQuantity(values[item.ingredient_id] ?? '');

            if (amount === null) {
                found[item.ingredient_id] = quantityMessage;
            } else if (Number(amount) > left(item)) {
                found[item.ingredient_id] =
                    `Paling banyak ${quantity(left(item), item.unit)}.`;
            }
        }

        if (
            Object.keys(found).length === 0 &&
            rows.every(
                (i) =>
                    Number(parseQuantity(values[i.ingredient_id] ?? '')) === 0,
            )
        ) {
            found.form = 'Isi jumlah barang yang datang.';
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        try {
            await onSubmit(
                {
                    items: rows.map((item) => ({
                        ingredient_id: item.ingredient_id,
                        quantity: parseQuantity(
                            values[item.ingredient_id] ?? '',
                        ),
                        unit: item.unit,
                    })),
                    note: note.trim() || null,
                },
                key,
            );
        } catch (error) {
            if (error instanceof ApiError) {
                // The server answered, so this request did not take effect; a dropped connection keeps the key.
                renewKey();
                setErrors({
                    form: Object.values(error.errors)[0]?.[0] ?? error.message,
                });
            }
        }
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
        >
            {rows.map((item) => (
                <Field
                    key={item.ingredient_id}
                    label={`${item.name} (${item.unit})`}
                    inputMode="decimal"
                    hint={`Belum diterima ${quantity(left(item), item.unit)}`}
                    error={errors[item.ingredient_id]}
                    value={values[item.ingredient_id] ?? ''}
                    onChange={(e) =>
                        setValues({
                            ...values,
                            [item.ingredient_id]: e.target.value,
                        })
                    }
                />
            ))}
            <Field
                label="Catatan"
                hint="Opsional, mis. nomor surat jalan."
                maxLength={255}
                value={note}
                onChange={(e) => setNote(e.target.value)}
            />
            {errors.form && (
                <p role="alert" className="text-error text-sm">
                    {errors.form}
                </p>
            )}
            <SubmitButton pending={pending}>Konfirmasi penerimaan</SubmitButton>
        </form>
    );
}

function PayForm({
    order,
    pending,
    onSubmit,
}: {
    order: PurchaseOrder;
    pending: boolean;
    onSubmit: (body: unknown, key: string) => Promise<unknown>;
}) {
    const [amount, setAmount] = useState(String(Number(order.balance)));
    const [method, setMethod] = useState('bank_transfer');
    const [reference, setReference] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [key, renewKey] = useKey();

    const submit = async () => {
        const found: Record<string, string> = {};

        if (!amountPattern.test(amount) || Number(amount) <= 0) {
            found.amount = amountMessage;
        } else if (Number(amount) > Number(order.balance)) {
            found.amount = `Paling banyak ${rupiah(order.balance)}.`;
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        try {
            await onSubmit(
                { amount, method, reference: reference.trim() || null },
                key,
            );
        } catch (error) {
            if (error instanceof ApiError) {
                // The server answered, so this request did not take effect; a dropped connection keeps the key.
                renewKey();
                setErrors({
                    amount: error.errors.amount?.[0] ?? error.message,
                });
            }
        }
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                void submit();
            }}
        >
            <Field
                label="Jumlah dibayar"
                inputMode="decimal"
                hint={`Sisa tagihan ${rupiah(order.balance)}`}
                error={errors.amount}
                value={amount}
                onChange={(e) => setAmount(e.target.value)}
            />
            <SelectField
                label="Metode"
                value={method}
                onChange={(e) => setMethod(e.target.value)}
            >
                {Object.entries(methodLabels).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
            </SelectField>
            <Field
                label="Referensi"
                hint="Opsional, mis. nomor transfer."
                maxLength={100}
                value={reference}
                onChange={(e) => setReference(e.target.value)}
            />
            <SubmitButton pending={pending}>Catat pembayaran</SubmitButton>
        </form>
    );
}
