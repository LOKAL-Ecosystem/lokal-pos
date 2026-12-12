import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { amountMessage, amountPattern, rupiah, toInput } from '@/lib/money';
import {
    parseQuantity,
    quantityInput,
    quantityMessage,
    unitChoices,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import { useIngredients } from '../inventory/api';
import {
    type PurchaseOrder,
    usePurchase,
    useSavePurchase,
    useSuppliers,
} from './api';
import { BranchGate } from './PurchasingLayout';

const back = { to: '/purchasing', label: 'Pembelian' };

type Line = {
    ingredient_id: string;
    quantity: string;
    unit: string;
    price: string;
};

const blank = (): Line => ({
    ingredient_id: '',
    quantity: '',
    unit: '',
    price: '',
});

export default function PurchaseFormPage() {
    const id = useParams().id;

    return (
        <BranchGate title="Pesanan pembelian">
            {(branch) => (
                <Loader branchId={branch.id} id={id ? Number(id) : null} />
            )}
        </BranchGate>
    );
}

function Loader({ branchId, id }: { branchId: number; id: number | null }) {
    const suppliers = useSuppliers();
    const ingredients = useIngredients();
    const existing = usePurchase(branchId, id ?? 0);
    const error =
        suppliers.error ?? ingredients.error ?? (id ? existing.error : null);
    const ready =
        suppliers.data && ingredients.data && (id === null || existing.data);
    const title = id ? 'Ubah pesanan' : 'Pesanan pembelian';
    const active = suppliers.data?.filter((s) => s.is_active) ?? [];

    return (
        <>
            <PageHeader title={title} back={back} />
            {ready ? (
                active.length === 0 ? (
                    <EmptyState
                        title="Belum ada pemasok"
                        action={
                            <Link
                                to="/purchasing/suppliers"
                                className="btn btn-primary"
                            >
                                Tambah pemasok
                            </Link>
                        }
                    >
                        Pesanan pembelian butuh pemasok.
                    </EmptyState>
                ) : (
                    <Form
                        branchId={branchId}
                        order={existing.data ?? null}
                        suppliers={active}
                        ingredients={ingredients.data.filter(
                            (i) => i.is_active,
                        )}
                    />
                )
            ) : error ? (
                <ErrorState
                    error={error}
                    onRetry={() => {
                        void suppliers.refetch();
                        void ingredients.refetch();
                        void existing.refetch();
                    }}
                />
            ) : (
                <FormSkeleton />
            )}
        </>
    );
}

/** The order's line, priced the way the supplier quotes: per kg, per litre, per piece. */
function startLines(order: PurchaseOrder | null): Line[] {
    if (!order) {
        return [blank()];
    }

    return order.items.map((item) => {
        // Stored per base unit; shown per kg or litre when that is the larger unit.
        const big =
            item.unit === 'g' ? 'kg' : item.unit === 'ml' ? 'l' : item.unit;
        const factor = big === item.unit ? 1 : 1000;

        return {
            ingredient_id: String(item.ingredient_id),
            quantity: quantityInput(String(Number(item.ordered) / factor)),
            unit: big,
            price: toInput(
                String(Math.round(Number(item.unit_cost) * factor * 100) / 100),
            ),
        };
    });
}

function Form({
    branchId,
    order,
    suppliers,
    ingredients,
}: {
    branchId: number;
    order: PurchaseOrder | null;
    suppliers: { id: number; name: string }[];
    ingredients: { id: number; name: string; unit: string }[];
}) {
    const navigate = useNavigate();
    const save = useSavePurchase(branchId);
    const [supplier, setSupplier] = useState(
        order ? String(order.supplier_id) : '',
    );
    const [expected, setExpected] = useState(order?.expected_date ?? '');
    const [note, setNote] = useState(order?.note ?? '');
    const [lines, setLines] = useState<Line[]>(() => startLines(order));
    const [errors, setErrors] = useState<Record<string, string>>({});

    const change = (index: number, patch: Partial<Line>) =>
        setLines(lines.map((l, i) => (i === index ? { ...l, ...patch } : l)));

    const total = lines.reduce((sum, line) => {
        const amount = Number(parseQuantity(line.quantity) ?? 0);
        return (
            sum +
            amount * (amountPattern.test(line.price) ? Number(line.price) : 0)
        );
    }, 0);

    const submit = () => {
        const found: Record<string, string> = {};
        const taken = new Set<string>();

        if (!supplier) {
            found.supplier = 'Pilih pemasok.';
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

            if (!amountPattern.test(line.price)) {
                found[`price_${index}`] = amountMessage;
            }
        });
        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        save.mutate(
            {
                id: order?.id,
                body: {
                    supplier_id: Number(supplier),
                    expected_date: expected || null,
                    note: note.trim() || null,
                    items: lines.map((l) => ({
                        ingredient_id: Number(l.ingredient_id),
                        quantity: parseQuantity(l.quantity),
                        unit: l.unit,
                        price: l.price,
                    })),
                },
            },
            {
                onSuccess: (response) => {
                    toast.success('Pesanan disimpan sebagai draf.');
                    navigate(`/purchasing/${response.data.id}`);
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors({
                            supplier: error.errors.supplier_id?.[0] ?? '',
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
                title="Pemasok"
                description="Pesanan disimpan sebagai draf dulu. Stok baru bertambah saat barang diterima."
            >
                <SelectField
                    label="Pemasok"
                    value={supplier}
                    error={errors.supplier || undefined}
                    onChange={(e) => setSupplier(e.target.value)}
                >
                    <option value="">Pilih pemasok</option>
                    {suppliers.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name}
                        </option>
                    ))}
                </SelectField>
                <Field
                    label="Perkiraan tiba"
                    type="date"
                    value={expected}
                    onChange={(e) => setExpected(e.target.value)}
                />
                <Field
                    label="Catatan"
                    maxLength={255}
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
            </Section>

            <Section title="Bahan yang dipesan">
                {lines.map((line, index) => {
                    const chosen = ingredients.find(
                        (i) => String(i.id) === line.ingredient_id,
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
                                    error={errors[`ingredient_${index}`]}
                                    value={line.ingredient_id}
                                    onChange={(e) => {
                                        const next = ingredients.find(
                                            (i) =>
                                                String(i.id) === e.target.value,
                                        );
                                        change(index, {
                                            ingredient_id: e.target.value,
                                            unit: next
                                                ? (unitChoices[next.unit]?.at(
                                                      -1,
                                                  ) ?? '')
                                                : '',
                                        });
                                    }}
                                >
                                    <option value="">Pilih bahan</option>
                                    {ingredients.map((i) => (
                                        <option key={i.id} value={i.id}>
                                            {i.name}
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
                            <div className="col-span-2">
                                <Field
                                    label={`Harga per ${line.unit || 'satuan'}`}
                                    inputMode="decimal"
                                    hint="Dalam rupiah, mis. 150000."
                                    error={errors[`price_${index}`]}
                                    value={line.price}
                                    onChange={(e) =>
                                        change(index, { price: e.target.value })
                                    }
                                />
                            </div>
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

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex items-center justify-between gap-3 border-t py-3">
                <p className="text-sm">
                    Perkiraan total{' '}
                    <strong className="tabular-nums">
                        {rupiah(String(total))}
                    </strong>
                </p>
                <SubmitButton pending={save.isPending}>
                    Simpan draf
                </SubmitButton>
            </div>
        </form>
    );
}
