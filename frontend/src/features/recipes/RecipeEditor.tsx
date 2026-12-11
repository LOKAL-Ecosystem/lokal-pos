import { Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { Ingredient } from '@/features/inventory/api';
import { ApiError, idempotencyKey } from '@/lib/api';
import {
    parseQuantity,
    quantityInput,
    quantityMessage,
    unitChoices,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import { type RecipeItem, useSaveRecipe } from './api';

type Row = {
    key: string;
    swap: boolean;
    ingredient: string;
    replaces: string;
    quantity: string;
    unit: string;
};

type Props = {
    owner: 'variants' | 'modifiers';
    id: number;
    /** For screen readers: which variant or modifier this edits. */
    label: string;
    items: RecipeItem[];
    ingredients: Ingredient[];
};

/** Edits one whole recipe; saving replaces it. */
export function RecipeEditor(props: Props) {
    const { ingredients } = props;
    const save = useSaveRecipe(props.owner, props.id);
    const unitOf = (id: string) =>
        ingredients.find((i) => String(i.id) === id)?.unit ?? '';

    const initial = (): Row[] =>
        props.items.map((item) => ({
            key: idempotencyKey(),
            swap: item.replaces_ingredient_id !== null,
            ingredient: String(item.ingredient_id),
            replaces: String(item.replaces_ingredient_id ?? ''),
            quantity: quantityInput(item.quantity),
            unit: unitOf(String(item.ingredient_id)),
        }));

    const [rows, setRows] = useState(initial);
    const [dirty, setDirty] = useState(false);
    const [checked, setChecked] = useState(false);
    const server = save.error instanceof ApiError ? save.error.errors : {};

    const change = (next: Row[]) => {
        setRows(next);
        setDirty(true);
        save.reset();
    };
    const patch = (index: number, values: Partial<Row>) =>
        change(
            rows.map((row, i) => (i === index ? { ...row, ...values } : row)),
        );
    const add = (swap: boolean) =>
        change([
            ...rows,
            {
                key: idempotencyKey(),
                swap,
                ingredient: '',
                replaces: '',
                quantity: '',
                unit: '',
            },
        ]);

    const problem = (row: Row) => {
        if (row.swap && !row.replaces) {
            return 'Pilih bahan yang diganti.';
        }

        if (!row.ingredient) {
            return row.swap ? 'Pilih penggantinya.' : 'Pilih bahan.';
        }

        return !row.swap && !(Number(parseQuantity(row.quantity)) > 0)
            ? quantityMessage
            : null;
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setChecked(true);

        if (rows.some(problem)) {
            return;
        }

        save.mutate(
            rows.map((row) =>
                row.swap
                    ? {
                          ingredient_id: Number(row.ingredient),
                          replaces_ingredient_id: Number(row.replaces),
                      }
                    : {
                          ingredient_id: Number(row.ingredient),
                          quantity: parseQuantity(row.quantity),
                          unit: row.unit,
                      },
            ),
            {
                onSuccess: () => {
                    setDirty(false);
                    setChecked(false);
                    toast.success('Resep disimpan.');
                },
                onError: (error) => toast.error(error.message),
            },
        );
    };

    // Retired ingredients stay selectable where a recipe already uses them.
    const choices = (current: string, unit?: string) =>
        ingredients.filter(
            (i) =>
                (i.is_active || String(i.id) === current) &&
                (!unit || i.unit === unit),
        );
    const options = (current: string, unit?: string) =>
        choices(current, unit).map((i) => (
            <option key={i.id} value={i.id}>
                {i.name}
            </option>
        ));

    return (
        <form onSubmit={submit} noValidate aria-label={`Resep ${props.label}`}>
            {rows.length === 0 && <p className="text-sm">Belum ada bahan.</p>}
            <ul className="flex flex-col gap-3">
                {rows.map((row, index) => {
                    const error =
                        (checked ? problem(row) : null) ??
                        Object.entries(server).find(([field]) =>
                            field.startsWith(`items.${index}.`),
                        )?.[1][0];

                    return (
                        <li key={row.key}>
                            <div className="flex flex-wrap items-center gap-2">
                                {row.swap ? (
                                    <>
                                        <span className="text-sm">Ganti</span>
                                        <select
                                            className="select w-full sm:w-52"
                                            aria-label={`Bahan yang diganti, ${props.label} baris ${index + 1}`}
                                            value={row.replaces}
                                            onChange={(e) =>
                                                patch(index, {
                                                    replaces: e.target.value,
                                                    ingredient: '',
                                                })
                                            }
                                        >
                                            <option value="">
                                                Pilih bahan
                                            </option>
                                            {options(row.replaces)}
                                        </select>
                                        <span className="text-sm">dengan</span>
                                        <select
                                            className="select w-full sm:w-52"
                                            aria-label={`Pengganti, ${props.label} baris ${index + 1}`}
                                            value={row.ingredient}
                                            disabled={!row.replaces}
                                            onChange={(e) =>
                                                patch(index, {
                                                    ingredient: e.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                Pilih pengganti
                                            </option>
                                            {choices(
                                                row.ingredient,
                                                unitOf(row.replaces),
                                            )
                                                .filter(
                                                    (i) =>
                                                        String(i.id) !==
                                                        row.replaces,
                                                )
                                                .map((i) => (
                                                    <option
                                                        key={i.id}
                                                        value={i.id}
                                                    >
                                                        {i.name}
                                                    </option>
                                                ))}
                                        </select>
                                    </>
                                ) : (
                                    <>
                                        <select
                                            className="select w-full sm:w-64"
                                            aria-label={`Bahan, ${props.label} baris ${index + 1}`}
                                            value={row.ingredient}
                                            onChange={(e) =>
                                                patch(index, {
                                                    ingredient: e.target.value,
                                                    unit: unitOf(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                        >
                                            <option value="">
                                                Pilih bahan
                                            </option>
                                            {options(row.ingredient)}
                                        </select>
                                        <input
                                            className="input w-24"
                                            inputMode="decimal"
                                            aria-label={`Jumlah, ${props.label} baris ${index + 1}`}
                                            placeholder="Jumlah"
                                            value={row.quantity}
                                            onChange={(e) =>
                                                patch(index, {
                                                    quantity: e.target.value,
                                                })
                                            }
                                        />
                                        <select
                                            className="select w-20"
                                            aria-label={`Satuan, ${props.label} baris ${index + 1}`}
                                            value={row.unit}
                                            disabled={!row.ingredient}
                                            onChange={(e) =>
                                                patch(index, {
                                                    unit: e.target.value,
                                                })
                                            }
                                        >
                                            {unitChoices[
                                                unitOf(row.ingredient)
                                            ]?.map((unit) => (
                                                <option key={unit}>
                                                    {unit}
                                                </option>
                                            ))}
                                        </select>
                                    </>
                                )}
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-square text-error"
                                    aria-label={`Hapus baris ${index + 1}, ${props.label}`}
                                    onClick={() =>
                                        change(
                                            rows.filter((_, i) => i !== index),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" aria-hidden />
                                </button>
                            </div>
                            {error && (
                                <p className="text-error mt-1 text-sm">
                                    {error}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>
            <div className="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    className="btn btn-outline btn-primary btn-sm"
                    onClick={() => add(false)}
                >
                    <Plus className="size-4" aria-hidden />
                    Tambah bahan
                </button>
                {props.owner === 'modifiers' && (
                    <button
                        type="button"
                        className="btn btn-outline btn-primary btn-sm"
                        onClick={() => add(true)}
                    >
                        <Plus className="size-4" aria-hidden />
                        Ganti bahan
                    </button>
                )}
                <button
                    type="submit"
                    className="btn btn-primary btn-sm ml-auto"
                    disabled={!dirty || save.isPending}
                >
                    {save.isPending && (
                        <span className="loading loading-spinner loading-xs" />
                    )}
                    Simpan resep
                </button>
            </div>
        </form>
    );
}
