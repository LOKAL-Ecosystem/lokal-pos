import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { rupiah } from '@/lib/money';
import { methodNames, type PaymentInput, type PaymentMethod } from './api';
import { cents, fromCents, isAmount, roundCash } from './money';

type Part = {
    id: number;
    method: PaymentMethod;
    /** Non-cash only; cash settles whatever the others leave. */
    amount: string;
    reference: string;
    tendered: string;
};

const part = (id: number, method: PaymentMethod): Part => ({
    id,
    method,
    amount: '',
    reference: '',
    tendered: '',
});

const methods = Object.keys(methodNames) as PaymentMethod[];

export function PaymentForm({
    total,
    rounding,
    pending,
    error,
    onPay,
}: {
    total: string;
    /** The branch's cash rounding step in rupiah. */
    rounding: number;
    pending: boolean;
    error: string | null;
    onPay: (payments: PaymentInput[]) => void;
}) {
    const [parts, setParts] = useState<Part[]>([part(0, 'cash')]);
    const split = parts.length > 1;
    const due = cents(total);

    const change = (id: number, values: Partial<Part>) =>
        setParts((current) =>
            current.map((p) => (p.id === id ? { ...p, ...values } : p)),
        );

    const cash = parts.find((p) => p.method === 'cash');
    const others = parts.filter((p) => p.method !== 'cash');
    // On its own, a card or QRIS payment is simply the whole total.
    const amountOf = (p: Part) =>
        split ? (isAmount(p.amount) ? cents(p.amount) : 0) : due;
    const remaining = due - others.reduce((sum, p) => sum + amountOf(p), 0);
    const cashDue = cash ? roundCash(remaining, rounding) : 0;
    const tendered = cash?.tendered.trim()
        ? isAmount(cash.tendered)
            ? cents(cash.tendered)
            : NaN
        : cashDue;

    const problem = others.some((p) => amountOf(p) <= 0)
        ? 'Isi jumlah setiap pembayaran.'
        : cash && (remaining < 0 || (remaining === 0 && others.length > 0))
          ? 'Pembayaran lain sudah menutup total; hapus tunai.'
          : !cash && remaining !== 0
            ? `${remaining > 0 ? 'Masih kurang' : 'Kelebihan'} ${rupiah(fromCents(Math.abs(remaining)))}.`
            : cash && !(tendered >= cashDue)
              ? 'Uang diterima kurang.'
              : null;

    // Exact money, and the notes a customer is likely to hand over.
    const notes = [
        ...new Set(
            [
                cashDue,
                ...[20000, 50000, 100000].map(
                    (note) => Math.ceil(cashDue / (note * 100)) * note * 100,
                ),
            ].filter((value) => value > 0),
        ),
    ].sort((a, b) => a - b);

    const submit = () =>
        onPay(
            parts.map((p) =>
                p.method === 'cash'
                    ? { method: p.method, tendered: fromCents(tendered) }
                    : {
                          method: p.method,
                          amount: fromCents(amountOf(p)),
                          reference: p.reference.trim() || null,
                      },
            ),
        );

    return (
        <form
            className="flex flex-col gap-4"
            onSubmit={(e) => {
                e.preventDefault();

                if (!problem && !pending) {
                    submit();
                }
            }}
        >
            <p className="flex justify-between gap-3 text-xl font-semibold tabular-nums">
                <span>Total</span>
                <span>{rupiah(total)}</span>
            </p>

            {parts.map((p, index) => (
                <fieldset
                    key={p.id}
                    className="border-base-300 flex flex-col gap-3 border-t pt-4"
                >
                    <legend className="sr-only">Pembayaran {index + 1}</legend>
                    <div className="flex gap-2">
                        <select
                            className="select w-full"
                            aria-label={`Metode ${index + 1}`}
                            value={p.method}
                            onChange={(e) =>
                                change(p.id, {
                                    method: e.target.value as PaymentMethod,
                                })
                            }
                        >
                            {methods.map((method) => (
                                <option
                                    key={method}
                                    value={method}
                                    disabled={
                                        method === 'cash' &&
                                        cash !== undefined &&
                                        cash.id !== p.id
                                    }
                                >
                                    {methodNames[method]}
                                </option>
                            ))}
                        </select>
                        {split && (
                            <button
                                type="button"
                                className="btn btn-ghost btn-square"
                                aria-label={`Hapus pembayaran ${index + 1}`}
                                onClick={() =>
                                    setParts((current) =>
                                        current.filter((o) => o.id !== p.id),
                                    )
                                }
                            >
                                <Trash2 className="size-4" aria-hidden />
                            </button>
                        )}
                    </div>

                    {p.method === 'cash' ? (
                        <>
                            <label className="flex flex-col gap-1">
                                <span className="text-sm font-medium">
                                    Uang diterima (tagihan tunai{' '}
                                    {rupiah(fromCents(Math.max(0, cashDue)))})
                                </span>
                                <input
                                    className="input w-full text-lg"
                                    inputMode="decimal"
                                    placeholder="Uang pas"
                                    value={p.tendered}
                                    onChange={(e) =>
                                        change(p.id, {
                                            tendered: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <div className="flex flex-wrap gap-2">
                                {notes.map((value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        className="btn min-h-11 tabular-nums"
                                        onClick={() =>
                                            change(p.id, {
                                                tendered: fromCents(value),
                                            })
                                        }
                                    >
                                        {value === cashDue
                                            ? 'Uang pas'
                                            : rupiah(fromCents(value))}
                                    </button>
                                ))}
                            </div>
                        </>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2">
                            {split && (
                                <input
                                    className="input w-full"
                                    inputMode="decimal"
                                    aria-label={`Jumlah ${index + 1}`}
                                    placeholder="Jumlah"
                                    value={p.amount}
                                    onChange={(e) =>
                                        change(p.id, { amount: e.target.value })
                                    }
                                />
                            )}
                            <input
                                className="input w-full"
                                aria-label={`Nomor referensi ${index + 1}`}
                                placeholder="No. referensi (opsional)"
                                maxLength={100}
                                value={p.reference}
                                onChange={(e) =>
                                    change(p.id, { reference: e.target.value })
                                }
                            />
                        </div>
                    )}
                </fieldset>
            ))}

            {parts.length < 5 && (
                <button
                    type="button"
                    className="btn btn-ghost w-fit"
                    onClick={() =>
                        setParts((current) => [
                            ...current,
                            part(
                                Math.max(...current.map((p) => p.id)) + 1,
                                'qris',
                            ),
                        ])
                    }
                >
                    <Plus className="size-4" aria-hidden />
                    Bagi pembayaran
                </button>
            )}

            {cash && !problem && (
                <p className="flex justify-between gap-3 text-lg font-semibold tabular-nums">
                    <span>Kembalian</span>
                    <span>{rupiah(fromCents(tendered - cashDue))}</span>
                </p>
            )}
            {(error ?? problem) && (
                <p
                    className={`text-sm ${error ? 'text-error' : ''}`}
                    role={error ? 'alert' : 'status'}
                >
                    {error ?? problem}
                </p>
            )}

            <button
                type="submit"
                className="btn btn-primary btn-lg"
                disabled={pending || problem !== null}
            >
                {pending && (
                    <span className="loading loading-spinner loading-sm" />
                )}
                Terima pembayaran
            </button>
        </form>
    );
}
