import { useState } from 'react';
import { useParams } from 'react-router';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { dateTime } from '@/lib/date';
import {
    parseQuantity,
    quantity,
    quantityInput,
    quantityMessage,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import {
    type Transfer,
    type TransferDetail,
    useTransfer,
    useTransferStep,
} from './api';
import { BranchGate, DocumentStatus } from './StockLayout';

const back = { to: '/stock/transfers', label: 'Transfer stok' };

export default function TransferDetailPage() {
    const id = Number(useParams().id);

    return (
        <BranchGate title="Transfer stok">
            {(branch) => <Loader branchId={branch.id} id={id} />}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number }) {
    const query = useTransfer(branchId, id);

    return (
        <>
            <PageHeader title="Transfer stok" back={back} />
            {query.data ? (
                <Detail branchId={branchId} detail={query.data} />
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
    detail: { data, can },
}: {
    branchId: number;
    detail: TransferDetail;
}) {
    const step = useTransferStep(branchId, data.id);
    const [rejecting, setRejecting] = useState(false);
    const [counting, setCounting] = useState<'ship' | 'receive' | null>(null);
    const [note, setNote] = useState('');
    const shipped = data.status === 'shipped' || data.status === 'received';
    const lost = data.items.some((i) => Number(i.lost ?? 0) > 0);

    return (
        <div className="max-w-2xl">
            <div className="mb-2 flex flex-wrap items-center gap-3">
                <h2 className="text-lg font-semibold">
                    {data.from} → {data.to}
                </h2>
                <DocumentStatus status={data.status} />
            </div>
            <p className="text-sm">
                Diminta {data.requested_by}, {dateTime(data.created_at)}
                {data.note && ` · ${data.note}`}
            </p>
            {data.decision_note && (
                <p className="text-sm">Ditolak: {data.decision_note}</p>
            )}
            {data.shipped_at && (
                <p className="text-sm">Dikirim {dateTime(data.shipped_at)}</p>
            )}
            {data.received_at && (
                <p className="text-sm">
                    Diterima {dateTime(data.received_at)}
                    {data.receive_note && ` · ${data.receive_note}`}
                </p>
            )}

            <div className="border-base-300 rounded-box my-4 overflow-x-auto border">
                <table className="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th className="text-right">Diminta</th>
                            {shipped && <th className="text-right">Dikirim</th>}
                            {data.status === 'received' && (
                                <th className="text-right">Diterima</th>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {data.items.map((item) => (
                            <tr key={item.ingredient_id}>
                                <td>{item.name}</td>
                                <td className="text-right whitespace-nowrap tabular-nums">
                                    {quantity(item.requested, item.unit)}
                                </td>
                                {shipped && (
                                    <td className="text-right whitespace-nowrap tabular-nums">
                                        {quantity(item.shipped ?? 0, item.unit)}
                                    </td>
                                )}
                                {data.status === 'received' && (
                                    <td className="text-right whitespace-nowrap tabular-nums">
                                        {quantity(
                                            item.received ?? 0,
                                            item.unit,
                                        )}
                                        {Number(item.lost ?? 0) > 0 && (
                                            <span className="text-error block text-sm">
                                                hilang{' '}
                                                {quantity(
                                                    item.lost ?? 0,
                                                    item.unit,
                                                )}
                                            </span>
                                        )}
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {lost && (
                <p className="mb-4 text-sm">
                    Selisih dicatat sebagai hilang di perjalanan; stok cabang
                    pengirim tidak dikembalikan.
                </p>
            )}

            <div className="flex flex-wrap gap-2">
                {can.approve && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        disabled={step.isPending}
                        onClick={() =>
                            step.mutate(
                                { step: 'approve' },
                                {
                                    onSuccess: () =>
                                        toast.success('Permintaan disetujui.'),
                                },
                            )
                        }
                    >
                        Setujui
                    </button>
                )}
                {can.ship && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => setCounting('ship')}
                    >
                        Kirim barang
                    </button>
                )}
                {can.receive && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => setCounting('receive')}
                    >
                        Terima barang
                    </button>
                )}
                {can.reject && (
                    <button
                        type="button"
                        className="btn btn-ghost text-error"
                        onClick={() => setRejecting(true)}
                    >
                        Tolak
                    </button>
                )}
            </div>

            <Dialog
                open={counting !== null}
                title={counting === 'ship' ? 'Kirim barang' : 'Terima barang'}
                onClose={() => setCounting(null)}
            >
                {counting && (
                    <CountForm
                        key={counting}
                        transfer={data}
                        mode={counting}
                        pending={step.isPending}
                        onSubmit={(body) =>
                            step
                                .mutateAsync({ step: counting, body })
                                .then(() => {
                                    toast.success(
                                        counting === 'ship'
                                            ? 'Barang dikirim. Stok cabang ini berkurang.'
                                            : 'Barang diterima. Stok bertambah.',
                                    );
                                    setCounting(null);
                                })
                        }
                    />
                )}
            </Dialog>

            <ConfirmDialog
                open={rejecting}
                title="Tolak permintaan?"
                confirmLabel="Tolak"
                pending={step.isPending}
                onClose={() => setRejecting(false)}
                onConfirm={() =>
                    step.mutate(
                        { step: 'reject', body: { note: note.trim() } },
                        {
                            onSuccess: () => {
                                toast.success('Permintaan ditolak.');
                                setRejecting(false);
                            },
                        },
                    )
                }
            >
                <Field
                    label="Alasan penolakan"
                    maxLength={255}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
            </ConfirmDialog>
        </div>
    );
}

/** The quantities that really left, or really arrived. */
function CountForm({
    transfer,
    mode,
    pending,
    onSubmit,
}: {
    transfer: Transfer;
    mode: 'ship' | 'receive';
    pending: boolean;
    onSubmit: (body: unknown) => Promise<unknown>;
}) {
    const rows = transfer.items.filter(
        (i) => mode === 'ship' || Number(i.shipped ?? 0) > 0,
    );
    const [values, setValues] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            rows.map((i) => [
                i.ingredient_id,
                quantityInput(mode === 'ship' ? i.requested : i.shipped),
            ]),
        ),
    );
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const limit = (i: Transfer['items'][number]) =>
        Number(mode === 'ship' ? i.requested : (i.shipped ?? 0));
    const short =
        mode === 'receive' &&
        rows.some(
            (i) =>
                Number(parseQuantity(values[i.ingredient_id] ?? '')) < limit(i),
        );

    const submit = async () => {
        const found: Record<string, string> = {};

        for (const item of rows) {
            const amount = parseQuantity(values[item.ingredient_id] ?? '');

            if (amount === null) {
                found[item.ingredient_id] = quantityMessage;
            } else if (Number(amount) > limit(item)) {
                found[item.ingredient_id] =
                    `Paling banyak ${quantity(limit(item), item.unit)}.`;
            }
        }

        if (short && note.trim() === '') {
            found.note = 'Jelaskan kenapa jumlah yang diterima kurang.';
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        try {
            await onSubmit({
                items: rows.map((item) => ({
                    ingredient_id: item.ingredient_id,
                    quantity: parseQuantity(values[item.ingredient_id] ?? ''),
                    unit: item.unit,
                })),
                ...(mode === 'receive' ? { note: note.trim() || null } : {}),
            });
        } catch (error) {
            if (error instanceof ApiError) {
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
                    hint={`${mode === 'ship' ? 'Diminta' : 'Dikirim'} ${quantity(limit(item), item.unit)}`}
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
            {mode === 'receive' && short && (
                <Field
                    label="Kenapa kurang?"
                    maxLength={255}
                    error={errors.note}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
            )}
            {errors.form && (
                <p role="alert" className="text-error text-sm">
                    {errors.form}
                </p>
            )}
            <SubmitButton pending={pending}>
                {mode === 'ship' ? 'Kirim' : 'Konfirmasi penerimaan'}
            </SubmitButton>
        </form>
    );
}
