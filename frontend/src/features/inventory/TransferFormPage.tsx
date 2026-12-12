import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import {
    parseQuantity,
    quantity,
    quantityMessage,
    unitChoices,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import {
    type StockRow,
    useInventory,
    useRequestTransfer,
    useTransferSources,
} from './api';
import { BranchGate } from './StockLayout';

const back = { to: '/stock/transfers', label: 'Transfer stok' };

type Line = { ingredient_id: string; quantity: string; unit: string };

const blank = (): Line => ({ ingredient_id: '', quantity: '', unit: '' });

export default function TransferFormPage() {
    return (
        <BranchGate title="Minta stok">
            {(branch) => <Loader branchId={branch.id} />}
        </BranchGate>
    );
}

function Loader({ branchId }: { branchId: number }) {
    const stock = useInventory(branchId);
    const sources = useTransferSources(branchId);
    const error = stock.error ?? sources.error;

    return (
        <>
            <PageHeader title="Minta stok" back={back} />
            {stock.data && sources.data ? (
                sources.data.length === 0 ? (
                    <EmptyState title="Tidak ada cabang lain">
                        Transfer butuh cabang lain yang aktif.
                    </EmptyState>
                ) : (
                    <Form
                        branchId={branchId}
                        stock={stock.data.data}
                        sources={sources.data}
                    />
                )
            ) : error ? (
                <ErrorState
                    error={error}
                    onRetry={() => {
                        void stock.refetch();
                        void sources.refetch();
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
    stock,
    sources,
}: {
    branchId: number;
    stock: StockRow[];
    sources: { id: number; name: string }[];
}) {
    const navigate = useNavigate();
    const request = useRequestTransfer(branchId);
    const [from, setFrom] = useState('');
    const [note, setNote] = useState('');
    const [lines, setLines] = useState<Line[]>([blank()]);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const change = (index: number, patch: Partial<Line>) =>
        setLines(lines.map((l, i) => (i === index ? { ...l, ...patch } : l)));

    const submit = () => {
        const found: Record<string, string> = {};
        const taken = new Set<string>();

        if (!from) {
            found.from = 'Pilih cabang pengirim.';
        }

        lines.forEach((line, index) => {
            if (!line.ingredient_id) {
                found[`ingredient_${index}`] = 'Pilih bahan.';
            } else if (taken.has(line.ingredient_id)) {
                found[`ingredient_${index}`] = 'Bahan ini sudah ada di atas.';
            }

            taken.add(line.ingredient_id);
            const amount = parseQuantity(line.quantity);

            if (amount === null || Number(amount) <= 0) {
                found[`quantity_${index}`] = quantityMessage;
            }
        });
        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        request.mutate(
            {
                from_branch_id: Number(from),
                note: note.trim() || null,
                items: lines.map((l) => ({
                    ingredient_id: Number(l.ingredient_id),
                    quantity: parseQuantity(l.quantity),
                    unit: l.unit,
                })),
            },
            {
                onSuccess: () => {
                    toast.success('Permintaan dikirim.');
                    navigate(back.to);
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors({
                            from: error.errors.from_branch_id?.[0] ?? '',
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
                title="Dari cabang"
                description="Cabang itu yang menyetujui dan mengirim. Stok baru bergeser saat dikirim dan diterima."
            >
                <SelectField
                    label="Cabang pengirim"
                    value={from}
                    error={errors.from || undefined}
                    onChange={(e) => setFrom(e.target.value)}
                >
                    <option value="">Pilih cabang</option>
                    {sources.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name}
                        </option>
                    ))}
                </SelectField>
                <Field
                    label="Catatan"
                    hint="Opsional, mis. untuk stok akhir pekan."
                    maxLength={255}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
            </Section>

            <Section title="Bahan yang diminta">
                {lines.map((line, index) => {
                    const chosen = stock.find(
                        (s) => String(s.ingredient_id) === line.ingredient_id,
                    );

                    return (
                        <fieldset
                            key={index}
                            className="border-base-300 rounded-box grid grid-cols-2 gap-3 border p-4"
                        >
                            <legend className="sr-only">
                                Bahan {index + 1}
                            </legend>
                            <div className="col-span-2">
                                <SelectField
                                    label="Bahan"
                                    hint={
                                        chosen &&
                                        `Stok di sini ${quantity(chosen.quantity, chosen.unit)}`
                                    }
                                    error={errors[`ingredient_${index}`]}
                                    value={line.ingredient_id}
                                    onChange={(e) =>
                                        change(index, {
                                            ingredient_id: e.target.value,
                                            unit:
                                                stock.find(
                                                    (s) =>
                                                        String(
                                                            s.ingredient_id,
                                                        ) === e.target.value,
                                                )?.unit ?? '',
                                        })
                                    }
                                >
                                    <option value="">Pilih bahan</option>
                                    {stock.map((s) => (
                                        <option
                                            key={s.ingredient_id}
                                            value={s.ingredient_id}
                                        >
                                            {s.name}
                                        </option>
                                    ))}
                                </SelectField>
                            </div>
                            <Field
                                label="Jumlah"
                                inputMode="decimal"
                                error={errors[`quantity_${index}`]}
                                value={line.quantity}
                                onChange={(e) =>
                                    change(index, { quantity: e.target.value })
                                }
                            />
                            <SelectField
                                label="Satuan"
                                disabled={!chosen}
                                value={line.unit}
                                onChange={(e) =>
                                    change(index, { unit: e.target.value })
                                }
                            >
                                {(unitChoices[chosen?.unit ?? ''] ?? []).map(
                                    (unit) => (
                                        <option key={unit} value={unit}>
                                            {unit}
                                        </option>
                                    ),
                                )}
                            </SelectField>
                            {lines.length > 1 && (
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error col-span-2 justify-self-end"
                                    onClick={() =>
                                        setLines(
                                            lines.filter((_, i) => i !== index),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" aria-hidden />
                                    Hapus baris
                                </button>
                            )}
                        </fieldset>
                    );
                })}
                <button
                    type="button"
                    className="btn btn-outline btn-primary w-fit"
                    onClick={() => setLines([...lines, blank()])}
                >
                    <Plus className="size-4" aria-hidden />
                    Tambah bahan
                </button>
            </Section>

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex justify-end border-t py-3">
                <SubmitButton pending={request.isPending}>
                    Kirim permintaan
                </SubmitButton>
            </div>
        </form>
    );
}
