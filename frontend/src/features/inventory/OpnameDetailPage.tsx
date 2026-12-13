import { useState } from 'react';
import { useParams } from 'react-router';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import {
    parseQuantity,
    quantity,
    quantityInput,
    quantityMessage,
    unitChoices,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import { type OpnameDetail, useOpname, useOpnameStep } from './api';
import { BranchGate, DocumentStatus } from './StockLayout';

const back = { to: '/stock/opnames', label: 'Opname' };

export default function OpnameDetailPage() {
    const id = Number(useParams().id);

    return (
        <BranchGate title="Stok opname">
            {(branch) => <Loader branchId={branch.id} id={id} />}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number }) {
    const query = useOpname(branchId, id);

    return (
        <>
            <PageHeader title="Stok opname" back={back} />
            {query.data ? (
                <Count
                    key={query.data.data.status}
                    branchId={branchId}
                    detail={query.data}
                />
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

type Typed = { value: string; unit: string };

function Count({
    branchId,
    detail: { data, can },
}: {
    branchId: number;
    detail: OpnameDetail;
}) {
    const step = useOpnameStep(branchId, data.id);
    const [confirming, setConfirming] = useState<'approve' | 'cancel' | null>(
        null,
    );
    // Only what was edited: the rest stays as the server has it.
    const [typed, setTyped] = useState<Record<number, Typed>>({});

    const invalid = Object.values(typed).some(
        (t) => t.value.trim() !== '' && parseQuantity(t.value) === null,
    );
    const changes = Object.entries(typed).map(([id, t]) => ({
        ingredient_id: Number(id),
        quantity: t.value.trim() === '' ? null : parseQuantity(t.value),
        unit: t.unit,
    }));

    const run = (
        name: 'save' | 'submit' | 'approve' | 'cancel',
        message: string,
    ) =>
        step.mutate(
            { step: name, items: can.count ? changes : undefined },
            {
                onSuccess: () => {
                    setTyped({});
                    toast.success(message);
                },
                onSettled: () => setConfirming(null),
            },
        );

    return (
        <>
            <div className="mb-4 flex flex-wrap items-center gap-3 text-sm">
                <DocumentStatus status={data.status} />
                <span>
                    Dimulai {data.started_by}, {dateTime(data.created_at)}
                </span>
                {data.approved_by && data.approved_at && (
                    <span>
                        Disetujui {data.approved_by},{' '}
                        {dateTime(data.approved_at)}
                    </span>
                )}
            </div>
            {can.count && (
                <p className="mb-4 max-w-prose text-sm">
                    Isi jumlah fisik. Bahan yang dikosongkan tidak diubah.
                    Penjualan selama menghitung tetap diperhitungkan.
                </p>
            )}

            <div className="border-base-300 rounded-box overflow-x-auto border">
                <table className="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th className="hidden sm:table-cell">Catatan</th>
                            <th>Fisik</th>
                            <th className="text-right">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.items.map((item) => {
                            const current = typed[item.ingredient_id] ?? {
                                value: quantityInput(item.counted_quantity),
                                unit: item.unit,
                            };
                            const parsed = parseQuantity(current.value);
                            const bad =
                                current.value.trim() !== '' && parsed === null;
                            const factor = ['kg', 'l'].includes(current.unit)
                                ? 1000
                                : 1;
                            // A preview; the server computes what is posted.
                            const difference =
                                parsed === null
                                    ? null
                                    : Math.round(
                                          (Number(parsed) * factor -
                                              Number(item.system_quantity)) *
                                              1000,
                                      ) / 1000;
                            const update = (next: Partial<Typed>) =>
                                setTyped({
                                    ...typed,
                                    [item.ingredient_id]: {
                                        ...current,
                                        ...next,
                                    },
                                });

                            return (
                                <tr key={item.ingredient_id}>
                                    <td>
                                        <div className="font-medium">
                                            {item.name}
                                        </div>
                                        <div className="text-sm sm:hidden">
                                            Catatan{' '}
                                            {quantity(
                                                item.system_quantity,
                                                item.unit,
                                            )}
                                        </div>
                                    </td>
                                    <td className="hidden whitespace-nowrap tabular-nums sm:table-cell">
                                        {quantity(
                                            item.system_quantity,
                                            item.unit,
                                        )}
                                    </td>
                                    <td>
                                        {can.count ? (
                                            <>
                                                <div className="flex gap-1">
                                                    <input
                                                        className={`input input-sm w-20 ${bad ? 'input-error' : ''}`}
                                                        inputMode="decimal"
                                                        aria-label={`Jumlah fisik ${item.name}`}
                                                        value={current.value}
                                                        onChange={(e) =>
                                                            update({
                                                                value: e.target
                                                                    .value,
                                                            })
                                                        }
                                                    />
                                                    <select
                                                        className="select select-sm w-20"
                                                        aria-label={`Satuan ${item.name}`}
                                                        value={current.unit}
                                                        onChange={(e) =>
                                                            update({
                                                                unit: e.target
                                                                    .value,
                                                            })
                                                        }
                                                    >
                                                        {unitChoices[
                                                            item.unit
                                                        ]?.map((unit) => (
                                                            <option key={unit}>
                                                                {unit}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                                {bad && (
                                                    <p className="text-error mt-1 max-w-40 text-sm">
                                                        {quantityMessage}
                                                    </p>
                                                )}
                                            </>
                                        ) : item.counted_quantity === null ? (
                                            '—'
                                        ) : (
                                            quantity(
                                                item.counted_quantity,
                                                item.unit,
                                            )
                                        )}
                                    </td>
                                    <td
                                        className={`text-right whitespace-nowrap tabular-nums ${difference !== null && difference < 0 ? 'text-error' : ''}`}
                                    >
                                        {difference === null
                                            ? '—'
                                            : `${difference > 0 ? '+' : ''}${quantity(difference, item.unit)}`}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex flex-wrap justify-end gap-2 border-t py-3">
                {can.cancel && (
                    <button
                        type="button"
                        className="btn btn-ghost text-error mr-auto"
                        onClick={() => setConfirming('cancel')}
                    >
                        Batalkan opname
                    </button>
                )}
                {can.count && (
                    <>
                        <button
                            type="button"
                            className="btn btn-outline btn-primary"
                            disabled={
                                invalid || !changes.length || step.isPending
                            }
                            onClick={() => run('save', 'Hitungan disimpan.')}
                        >
                            Simpan
                        </button>
                        <button
                            type="button"
                            className="btn btn-primary"
                            disabled={invalid || step.isPending}
                            onClick={() => run('submit', 'Opname diajukan.')}
                        >
                            Ajukan
                        </button>
                    </>
                )}
                {can.approve && (
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => setConfirming('approve')}
                    >
                        Setujui
                    </button>
                )}
            </div>

            <ConfirmDialog
                open={confirming !== null}
                title={
                    confirming === 'approve'
                        ? 'Setujui opname?'
                        : 'Batalkan opname?'
                }
                confirmLabel={
                    confirming === 'approve' ? 'Setujui' : 'Batalkan opname'
                }
                tone={confirming === 'approve' ? 'primary' : 'danger'}
                pending={step.isPending}
                onClose={() => setConfirming(null)}
                onConfirm={() =>
                    confirming === 'approve'
                        ? run('approve', 'Stok diperbarui.')
                        : run('cancel', 'Opname dibatalkan.')
                }
            >
                {confirming === 'approve'
                    ? 'Selisih akan dicatat di kartu stok dan tidak bisa dibatalkan.'
                    : 'Hitungan dibuang dan stok tidak berubah.'}
            </ConfirmDialog>
        </>
    );
}
