import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import type { BranchMenu } from '@/features/catalog/api';
import { idempotencyKey } from '@/lib/api';
import { rupiah } from '@/lib/money';
import type { CartLine } from './cart';
import { DiscountInput, usable } from './DiscountInput';

export type MenuProduct = BranchMenu['products'][number];

export function Stepper({
    value,
    label,
    onChange,
    min = 1,
}: {
    value: number;
    label: string;
    onChange: (value: number) => void;
    min?: number;
}) {
    return (
        <div
            className="flex items-center gap-2"
            role="group"
            aria-label={label}
        >
            <button
                type="button"
                className="btn btn-square"
                aria-label={`Kurangi ${label}`}
                disabled={value <= min}
                onClick={() => onChange(value - 1)}
            >
                <Minus className="size-4" aria-hidden />
            </button>
            <output className="border-base-300 rounded-field grid h-11 w-12 place-items-center border font-semibold tabular-nums">
                {value}
            </output>
            <button
                type="button"
                className="btn btn-square"
                aria-label={`Tambah ${label}`}
                disabled={value >= 999}
                onClick={() => onChange(value + 1)}
            >
                <Plus className="size-4" aria-hidden />
            </button>
        </div>
    );
}

/** Variant, add-ons, quantity, note and line discount of one cart line. */
export function ItemForm({
    product,
    line,
    onSave,
}: {
    product: MenuProduct;
    line: CartLine | null;
    onSave: (line: CartLine) => void;
}) {
    const available = product.variants.filter((v) => v.is_available);
    const [variantId, setVariantId] = useState(
        () =>
            available.find((v) => v.id === line?.variantId)?.id ??
            available[0]?.id ??
            0,
    );
    const [chosen, setChosen] = useState<number[]>(line?.modifierIds ?? []);
    const [quantity, setQuantity] = useState(line?.quantity ?? 1);
    const [notes, setNotes] = useState(line?.notes ?? '');
    const [discount, setDiscount] = useState(line?.discount ?? null);

    const variant = available.find((v) => v.id === variantId);
    const missing = product.modifier_groups.find(
        (group) =>
            group.modifiers.filter((m) => chosen.includes(m.id)).length <
            group.min_select,
    );

    const save = () => {
        if (!variant) {
            return;
        }

        // Menu order, so identical choices make identical lines.
        const modifiers = product.modifier_groups
            .flatMap((group) => group.modifiers)
            .filter((m) => chosen.includes(m.id));

        onSave({
            id: line?.id ?? idempotencyKey(),
            productId: product.id,
            variantId: variant.id,
            name: product.name,
            variantName: variant.name,
            modifierIds: modifiers.map((m) => m.id),
            modifierNames: modifiers.map((m) => m.name),
            quantity,
            notes: notes.trim(),
            discount: usable(discount),
        });
    };

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                save();
            }}
        >
            {available.length > 1 && (
                <fieldset className="flex flex-col gap-1">
                    <legend className="mb-1 text-sm font-medium">Varian</legend>
                    {available.map((v) => (
                        <label
                            key={v.id}
                            className="flex min-h-11 cursor-pointer items-center gap-3"
                        >
                            <input
                                type="radio"
                                name="variant"
                                className="radio radio-primary"
                                checked={v.id === variantId}
                                onChange={() => setVariantId(v.id)}
                            />
                            <span className="flex-1">{v.name}</span>
                            <span className="tabular-nums">
                                {rupiah(v.price)}
                            </span>
                        </label>
                    ))}
                </fieldset>
            )}

            {product.modifier_groups.map((group) => {
                const inGroup = group.modifiers.map((m) => m.id);
                const picked = chosen.filter((id) => inGroup.includes(id));
                const single = group.max_select === 1;

                return (
                    <fieldset key={group.id} className="flex flex-col gap-1">
                        <legend className="mb-1 text-sm font-medium">
                            {group.name}
                            <span className="font-normal">
                                {group.min_select > 0
                                    ? ` (wajib, maks. ${group.max_select})`
                                    : ` (maks. ${group.max_select})`}
                            </span>
                        </legend>
                        {group.modifiers.map((m) => {
                            const checked = picked.includes(m.id);

                            return (
                                <label
                                    key={m.id}
                                    className="flex min-h-11 cursor-pointer items-center gap-3"
                                >
                                    <input
                                        type="checkbox"
                                        className="checkbox checkbox-primary"
                                        checked={checked}
                                        disabled={
                                            !checked &&
                                            !single &&
                                            picked.length >= group.max_select
                                        }
                                        onChange={() =>
                                            setChosen((current) =>
                                                checked
                                                    ? current.filter(
                                                          (id) => id !== m.id,
                                                      )
                                                    : [
                                                          // One-of groups swap.
                                                          ...current.filter(
                                                              (id) =>
                                                                  !single ||
                                                                  !inGroup.includes(
                                                                      id,
                                                                  ),
                                                          ),
                                                          m.id,
                                                      ],
                                            )
                                        }
                                    />
                                    <span className="flex-1">{m.name}</span>
                                    {Number(m.price) > 0 && (
                                        <span className="tabular-nums">
                                            +{rupiah(m.price)}
                                        </span>
                                    )}
                                </label>
                            );
                        })}
                    </fieldset>
                );
            })}

            <label className="flex flex-col gap-1">
                <span className="text-sm font-medium">Catatan item</span>
                <input
                    className="input w-full"
                    maxLength={255}
                    placeholder="mis. sedikit gula"
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                />
            </label>
            <DiscountInput
                label="Diskon item"
                value={discount}
                onChange={setDiscount}
            />

            <div className="flex items-center justify-between gap-3">
                <Stepper
                    label="jumlah"
                    value={quantity}
                    onChange={setQuantity}
                />
                <button
                    type="submit"
                    className="btn btn-primary min-h-11 flex-1"
                    disabled={!variant || missing !== undefined}
                >
                    {line ? 'Simpan perubahan' : 'Masukkan keranjang'}
                </button>
            </div>
            {missing && (
                <p className="text-sm" role="status">
                    Pilih {missing.name} dulu.
                </p>
            )}
        </form>
    );
}
