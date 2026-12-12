import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { api, ApiError, idempotencyKey } from '@/lib/api';
import { today } from '@/lib/date';
import { amountMessage, amountPattern, toInput } from '@/lib/money';
import { toast } from '@/stores/toast';
import {
    type Expense,
    type ExpenseCategory,
    useExpense,
    useExpenseCategories,
    useSaveExpense,
} from './api';
import { BranchGate } from './ExpensesLayout';

const back = { to: '/expenses', label: 'Pengeluaran' };
const maxFiles = 5;
const maxBytes = 5 * 1024 * 1024;
const accept = '.jpg,.jpeg,.png,.webp,.pdf';

export default function ExpenseFormPage() {
    const id = useParams().id;

    return (
        <BranchGate title="Catat pengeluaran">
            {(branch) => (
                <Loader branchId={branch.id} id={id ? Number(id) : null} />
            )}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number | null }) {
    const categories = useExpenseCategories();
    const existing = useExpense(branchId, id ?? 0);
    const error = categories.error ?? (id ? existing.error : null);
    const ready = categories.data && (id === null || existing.data);
    const active = categories.data?.filter((c) => c.is_active) ?? [];

    return (
        <>
            <PageHeader
                title={id ? 'Ubah pengeluaran' : 'Catat pengeluaran'}
                back={back}
            />
            {ready ? (
                active.length === 0 ? (
                    <EmptyState title="Belum ada kategori pengeluaran">
                        Minta admin atau pemilik menambahkan kategori di tab
                        Kategori, mis. Listrik, Sewa, atau Perawatan.
                    </EmptyState>
                ) : (
                    <Form
                        branchId={branchId}
                        expense={existing.data ?? null}
                        categories={active}
                    />
                )
            ) : error ? (
                <ErrorState
                    error={error}
                    onRetry={() => {
                        void categories.refetch();
                        void existing.refetch();
                    }}
                />
            ) : (
                <FormSkeleton />
            )}
        </>
    );
}

function Form({
    branchId,
    expense,
    categories,
}: {
    branchId: number;
    expense: Expense | null;
    categories: ExpenseCategory[];
}) {
    const navigate = useNavigate();
    const save = useSaveExpense(branchId);
    // One key per opened form: a double tap or a retry cannot record it twice.
    const [key] = useState(idempotencyKey);
    const [category, setCategory] = useState(
        expense ? String(expense.category_id) : '',
    );
    const [date, setDate] = useState(expense?.expense_date ?? today());
    const [amount, setAmount] = useState(toInput(expense?.amount));
    const [description, setDescription] = useState(expense?.description ?? '');
    const [payee, setPayee] = useState(expense?.payee ?? '');
    const [files, setFiles] = useState<File[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [uploading, setUploading] = useState(false);

    const pickFiles = (picked: FileList | null) => {
        const list = Array.from(picked ?? []);

        if (list.length > maxFiles) {
            setErrors({ files: `Paling banyak ${maxFiles} lampiran.` });
        } else if (list.some((f) => f.size > maxBytes)) {
            setErrors({ files: 'Setiap lampiran paling besar 5 MB.' });
        } else {
            setErrors({});
            setFiles(list);
        }
    };

    const submit = () => {
        const found: Record<string, string> = {};

        if (!category) {
            found.category = 'Pilih kategori.';
        }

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
                id: expense?.id,
                key,
                body: {
                    expense_category_id: Number(category),
                    expense_date: date,
                    amount,
                    description: description.trim(),
                    payee: payee.trim() || null,
                },
            },
            {
                onSuccess: async (response) => {
                    const saved = response.data;
                    let failed = 0;

                    setUploading(true);

                    for (const file of files) {
                        const body = new FormData();
                        body.set('file', file);

                        try {
                            await api(
                                'POST',
                                `/branches/${branchId}/expenses/${saved.id}/attachments`,
                                body,
                            );
                        } catch {
                            failed += 1;
                        }
                    }

                    setUploading(false);

                    if (failed > 0) {
                        toast.error(
                            `${failed} lampiran gagal diunggah. Tambahkan lagi dari halaman pengeluaran.`,
                        );
                    } else {
                        toast.success(
                            expense
                                ? 'Pengeluaran disimpan.'
                                : 'Pengeluaran dicatat.',
                        );
                    }

                    navigate(`/expenses/${saved.id}`);
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors({
                            category:
                                error.errors.expense_category_id?.[0] ?? '',
                            date: error.errors.expense_date?.[0] ?? '',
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
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <Section
                title="Pengeluaran"
                description={
                    expense
                        ? 'Masih bisa diubah selama belum diputuskan.'
                        : 'Disetujui oleh orang lain sebelum masuk laporan. Pembelian bahan tidak dicatat di sini.'
                }
            >
                <SelectField
                    label="Kategori"
                    value={category}
                    error={errors.category || undefined}
                    onChange={(e) => setCategory(e.target.value)}
                >
                    <option value="">Pilih kategori</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </SelectField>
                <Field
                    label="Tanggal"
                    type="date"
                    max={today()}
                    error={errors.date || undefined}
                    value={date}
                    onChange={(e) => setDate(e.target.value)}
                />
                <Field
                    label="Jumlah"
                    inputMode="decimal"
                    hint="Dalam rupiah, mis. 250000."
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
                    label="Dibayarkan kepada"
                    hint="Opsional, mis. PLN atau nama tukang."
                    maxLength={120}
                    value={payee}
                    onChange={(e) => setPayee(e.target.value)}
                />
            </Section>

            {!expense && (
                <Section
                    title="Lampiran"
                    description="Foto nota atau PDF, paling banyak 5 berkas, masing-masing 5 MB."
                >
                    <Field
                        label="Berkas nota"
                        type="file"
                        accept={accept}
                        multiple
                        error={errors.files}
                        onChange={(e) => pickFiles(e.target.files)}
                    />
                </Section>
            )}

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex justify-end border-t py-3">
                <SubmitButton pending={save.isPending || uploading}>
                    {expense ? 'Simpan' : 'Catat pengeluaran'}
                </SubmitButton>
            </div>
        </form>
    );
}
