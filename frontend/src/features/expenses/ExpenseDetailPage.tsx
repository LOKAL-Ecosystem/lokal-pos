import { Paperclip, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { Field } from '@/components/form/Field';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { dateTime, dayLabel } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { toast } from '@/stores/toast';
import {
    type Expense,
    fileUrl,
    useAttachFile,
    useDeleteExpense,
    useDetachFile,
    useExpense,
    useExpenseStep,
} from './api';
import { BranchGate, ExpenseStatusBadge } from './ExpensesLayout';

const back = { to: '/expenses', label: 'Pengeluaran' };
const maxBytes = 5 * 1024 * 1024;

export default function ExpenseDetailPage() {
    const id = Number(useParams().id);

    return (
        <BranchGate title="Pengeluaran">
            {(branch) => <Loader branchId={branch.id} id={id} />}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number }) {
    const query = useExpense(branchId, id);

    return (
        <>
            <PageHeader title="Pengeluaran" back={back} />
            {query.data ? (
                <Detail branchId={branchId} expense={query.data} />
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

function Detail({ branchId, expense }: { branchId: number; expense: Expense }) {
    const navigate = useNavigate();
    const step = useExpenseStep(branchId, expense.id);
    const remove = useDeleteExpense(branchId);
    const attach = useAttachFile(branchId);
    const detach = useDetachFile(branchId, expense.id);
    const picker = useRef<HTMLInputElement>(null);
    const [rejecting, setRejecting] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [note, setNote] = useState('');
    const { can } = expense;

    const upload = (files: FileList | null) => {
        for (const file of Array.from(files ?? [])) {
            if (file.size > maxBytes) {
                toast.error(`${file.name} lebih dari 5 MB.`);

                continue;
            }

            attach.mutate(
                { id: expense.id, file },
                { onSuccess: () => toast.success('Lampiran ditambahkan.') },
            );
        }

        if (picker.current) {
            picker.current.value = '';
        }
    };

    return (
        <div className="max-w-2xl">
            <div className="mb-2 flex flex-wrap items-center gap-3">
                <h2 className="text-lg font-semibold">{expense.description}</h2>
                <ExpenseStatusBadge status={expense.status} />
            </div>
            <p className="text-2xl font-semibold tabular-nums">
                {rupiah(expense.amount)}
            </p>
            <dl className="my-4 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm">
                <dt>Kategori</dt>
                <dd>{expense.category}</dd>
                <dt>Tanggal</dt>
                <dd>{dayLabel(expense.expense_date)}</dd>
                {expense.payee && (
                    <>
                        <dt>Dibayarkan kepada</dt>
                        <dd>{expense.payee}</dd>
                    </>
                )}
                <dt>Dicatat oleh</dt>
                <dd>
                    {expense.created_by}, {dateTime(expense.created_at)}
                </dd>
                {expense.decided_by && expense.decided_at && (
                    <>
                        <dt>
                            {expense.status === 'approved'
                                ? 'Disetujui oleh'
                                : 'Ditolak oleh'}
                        </dt>
                        <dd>
                            {expense.decided_by}, {dateTime(expense.decided_at)}
                            {expense.decision_note &&
                                ` · ${expense.decision_note}`}
                        </dd>
                    </>
                )}
            </dl>

            <section className="mb-6">
                <h3 className="mb-2 font-semibold">Lampiran</h3>
                {expense.attachments.length === 0 ? (
                    <p className="text-sm">Belum ada lampiran.</p>
                ) : (
                    <ul className="flex flex-col gap-1 text-sm">
                        {expense.attachments.map((file) => (
                            <li
                                key={file.id}
                                className="flex items-center gap-2"
                            >
                                <Paperclip className="size-4" aria-hidden />
                                <a
                                    className="link"
                                    href={fileUrl(
                                        branchId,
                                        expense.id,
                                        file.id,
                                    )}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    {file.name}
                                </a>
                                {can.edit && (
                                    <button
                                        type="button"
                                        className="btn btn-ghost btn-xs text-error"
                                        aria-label={`Hapus ${file.name}`}
                                        disabled={detach.isPending}
                                        onClick={() => detach.mutate(file.id)}
                                    >
                                        <Trash2
                                            className="size-4"
                                            aria-hidden
                                        />
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {can.edit && (
                    <>
                        <input
                            ref={picker}
                            type="file"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                            multiple
                            hidden
                            data-testid="attach-input"
                            onChange={(e) => upload(e.target.files)}
                        />
                        <button
                            type="button"
                            className="btn btn-outline btn-sm mt-3"
                            disabled={attach.isPending}
                            onClick={() => picker.current?.click()}
                        >
                            Tambah lampiran
                        </button>
                    </>
                )}
            </section>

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
                                        toast.success('Pengeluaran disetujui.'),
                                },
                            )
                        }
                    >
                        Setujui
                    </button>
                )}
                {can.edit && (
                    <Link
                        to={`/expenses/${expense.id}/edit`}
                        className="btn btn-outline"
                    >
                        Ubah
                    </Link>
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
                {can.edit && (
                    <button
                        type="button"
                        className="btn btn-ghost text-error"
                        onClick={() => setDeleting(true)}
                    >
                        Hapus
                    </button>
                )}
            </div>
            {expense.status === 'pending' && !can.approve && can.reject && (
                <p className="mt-3 text-sm">
                    Anda tidak bisa menyetujui yang ini: pengeluaran sendiri,
                    atau di atas batas manajer.
                </p>
            )}

            <ConfirmDialog
                open={rejecting}
                title="Tolak pengeluaran?"
                confirmLabel="Tolak"
                pending={step.isPending}
                onClose={() => setRejecting(false)}
                onConfirm={() =>
                    step.mutate(
                        { step: 'reject', note: note.trim() },
                        {
                            onSuccess: () => {
                                toast.success('Pengeluaran ditolak.');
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
            <ConfirmDialog
                open={deleting}
                title="Hapus pengeluaran?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(false)}
                onConfirm={() =>
                    remove.mutate(expense.id, {
                        onSuccess: () => {
                            toast.success('Pengeluaran dihapus.');
                            navigate(back.to);
                        },
                        onSettled: () => setDeleting(false),
                    })
                }
            >
                Pengeluaran ini dan lampirannya akan dihapus.
            </ConfirmDialog>
        </div>
    );
}
