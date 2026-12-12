import { Plus } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { ApiError, idempotencyKey } from '@/lib/api';
import { dayLabel, today } from '@/lib/date';
import { amountMessage, amountPattern, rupiah, toInput } from '@/lib/money';
import { toast } from '@/stores/toast';
import { type Income, useDeleteIncome, useIncomes, useSaveIncome } from './api';
import { BranchGate, FinanceTabs } from './FinanceLayout';

export default function IncomePage() {
    return (
        <BranchGate title="Pemasukan lain">
            {(branch) => <Incomes branchId={branch.id} />}
        </BranchGate>
    );
}

function Incomes({ branchId }: { branchId: number }) {
    const [page, setPage] = useState(1);
    const query = useIncomes(branchId, page);
    const remove = useDeleteIncome(branchId);
    const [editing, setEditing] = useState<Income | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Income | null>(null);
    const add = (
        <button
            type="button"
            className="btn btn-primary"
            onClick={() => setEditing('new')}
        >
            <Plus className="size-4" aria-hidden />
            Catat pemasukan
        </button>
    );

    return (
        <>
            <PageHeader title="Pemasukan lain" actions={add} />
            <FinanceTabs />
            <DataTable
                rows={query.data?.data}
                rowKey={(i) => i.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada pemasukan lain" action={add}>
                        Catat uang masuk yang bukan dari penjualan, mis. sewa
                        tempat atau penjualan alat bekas. Penjualan kopi sudah
                        tercatat dari kasir.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Pemasukan',
                        cell: (i) => (
                            <>
                                <span className="font-medium">
                                    {i.description}
                                </span>
                                <span className="block text-sm">
                                    {dayLabel(i.income_date)}
                                    {i.payer && ` · ${i.payer}`}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Jumlah',
                        className: 'text-right whitespace-nowrap tabular-nums',
                        cell: (i) => rupiah(i.amount),
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right whitespace-nowrap',
                        cell: (i) => (
                            <>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    onClick={() => setEditing(i)}
                                >
                                    Ubah
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error"
                                    onClick={() => setDeleting(i)}
                                >
                                    Hapus
                                </button>
                            </>
                        ),
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />

            <Dialog
                open={editing !== null}
                title={editing === 'new' ? 'Catat pemasukan' : 'Ubah pemasukan'}
                onClose={() => setEditing(null)}
            >
                {editing && (
                    <IncomeForm
                        branchId={branchId}
                        income={editing === 'new' ? null : editing}
                        onDone={() => setEditing(null)}
                    />
                )}
            </Dialog>
            <ConfirmDialog
                open={deleting !== null}
                title="Hapus pemasukan?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => toast.success('Pemasukan dihapus.'),
                        onSettled: () => setDeleting(null),
                    })
                }
            >
                {deleting?.description} ({deleting && rupiah(deleting.amount)})
                akan dihapus dari laporan. Perubahan ini tercatat di log
                aktivitas.
            </ConfirmDialog>
        </>
    );
}

function IncomeForm({
    branchId,
    income,
    onDone,
}: {
    branchId: number;
    income: Income | null;
    onDone: () => void;
}) {
    const save = useSaveIncome(branchId);
    // One key per opened form: a double tap or a retry cannot record it twice.
    const [key] = useState(idempotencyKey);
    const [date, setDate] = useState(income?.income_date ?? today());
    const [amount, setAmount] = useState(toInput(income?.amount));
    const [description, setDescription] = useState(income?.description ?? '');
    const [payer, setPayer] = useState(income?.payer ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = () => {
        const found: Record<string, string> = {};

        if (!amountPattern.test(amount) || Number(amount) <= 0) {
            found.amount = amountMessage;
        }

        if (description.trim() === '') {
            found.description = 'Keterangan wajib diisi.';
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        save.mutate(
            {
                id: income?.id,
                key,
                body: {
                    income_date: date,
                    amount,
                    description: description.trim(),
                    payer: payer.trim() || null,
                },
            },
            {
                onSuccess: () => {
                    toast.success('Pemasukan disimpan.');
                    onDone();
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors({
                            income_date: error.errors.income_date?.[0] ?? '',
                            amount: error.errors.amount?.[0] ?? '',
                            description: error.errors.description?.[0] ?? '',
                        });
                    }
                },
            },
        );
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <Field
                label="Tanggal"
                type="date"
                max={today()}
                error={errors.income_date || undefined}
                value={date}
                onChange={(e) => setDate(e.target.value)}
            />
            <Field
                label="Jumlah"
                inputMode="decimal"
                hint="Dalam rupiah, mis. 100000."
                error={errors.amount || undefined}
                value={amount}
                onChange={(e) => setAmount(e.target.value)}
            />
            <Field
                label="Keterangan"
                maxLength={255}
                error={errors.description || undefined}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
            />
            <Field
                label="Dari"
                hint="Opsional, mis. nama penyewa."
                maxLength={120}
                value={payer}
                onChange={(e) => setPayer(e.target.value)}
            />
            <SubmitButton pending={save.isPending}>Simpan</SubmitButton>
        </form>
    );
}
