import { useState } from 'react';
import { useParams } from 'react-router';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { quantity } from '@/lib/quantity';
import { toast } from '@/stores/toast';
import {
    type AdjustmentDetail,
    useAdjustment,
    useDecideAdjustment,
} from './api';
import { BranchGate, DocumentStatus } from './StockLayout';

const back = { to: '/stock/adjustments', label: 'Penyesuaian' };

export default function AdjustmentDetailPage() {
    const id = Number(useParams().id);

    return (
        <BranchGate title="Penyesuaian">
            {(branch) => <Loader branchId={branch.id} id={id} />}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number }) {
    const query = useAdjustment(branchId, id);

    return (
        <>
            <PageHeader title="Penyesuaian" back={back} />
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
    detail: AdjustmentDetail;
}) {
    const decide = useDecideAdjustment(branchId, data.id);
    const [confirming, setConfirming] = useState(false);
    const [note, setNote] = useState('');

    return (
        <div className="max-w-2xl">
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <h2 className="text-lg font-semibold">{data.reason}</h2>
                <DocumentStatus status={data.status} />
            </div>
            <p className="text-sm">
                Diajukan {data.requested_by}, {dateTime(data.created_at)}
            </p>
            {data.decided_by && data.decided_at && (
                <p className="text-sm">
                    {data.status === 'approved' ? 'Disetujui' : 'Ditolak'}{' '}
                    {data.decided_by}, {dateTime(data.decided_at)}
                    {data.decision_note && `: ${data.decision_note}`}
                </p>
            )}

            <div className="border-base-300 rounded-box my-4 overflow-x-auto border">
                <table className="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th className="text-right">Perubahan</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.items.map((item) => (
                            <tr key={item.ingredient_id}>
                                <td>{item.name}</td>
                                <td className="text-right whitespace-nowrap tabular-nums">
                                    {Number(item.quantity) > 0 && '+'}
                                    {quantity(item.quantity, item.unit)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {can.approve && (
                <button
                    type="button"
                    className="btn btn-primary mb-4"
                    disabled={decide.isPending}
                    onClick={() =>
                        decide.mutate(
                            { step: 'approve' },
                            {
                                onSuccess: () =>
                                    toast.success('Stok disesuaikan.'),
                            },
                        )
                    }
                >
                    Setujui dan ubah stok
                </button>
            )}
            {can.reject && (
                <div className="flex flex-wrap gap-2">
                    <input
                        className="input w-full sm:w-80"
                        aria-label="Alasan penolakan"
                        placeholder="Alasan penolakan"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                    />
                    <button
                        type="button"
                        className="btn btn-ghost text-error"
                        disabled={note.trim() === ''}
                        onClick={() => setConfirming(true)}
                    >
                        Tolak
                    </button>
                </div>
            )}
            <ConfirmDialog
                open={confirming}
                title="Tolak pengajuan?"
                confirmLabel="Tolak"
                pending={decide.isPending}
                onClose={() => setConfirming(false)}
                onConfirm={() =>
                    decide.mutate(
                        { step: 'reject', note: note.trim() },
                        {
                            onSuccess: () => toast.success('Pengajuan ditolak.'),
                            onSettled: () => setConfirming(false),
                        },
                    )
                }
            >
                Stok tidak berubah. Pengajuan yang ditolak tidak bisa dibuka
                lagi.
            </ConfirmDialog>
        </div>
    );
}
