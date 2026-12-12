import { Pencil, Trash2 } from 'lucide-react';
import { EmptyState } from '@/components/ui/States';
import { CustomerPicker } from '@/features/customers/CustomerPicker';
import type { DiningTable } from './api';
import { type Cart, type CartLine, orderTypes, type useCart } from './cart';
import { DiscountInput } from './DiscountInput';
import { Stepper } from './ItemDialog';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';

type Actions = ReturnType<typeof useCart>;

/** The order being built. Adding to a bill shows only the new lines. */
export function CartLines({
    cart,
    actions,
    amounts,
    onEdit,
}: {
    cart: Cart;
    actions: Actions;
    /** Line totals from the quote, in cart order. */
    amounts: { line_total: string }[] | undefined;
    onEdit: (line: CartLine) => void;
}) {
    if (cart.lines.length === 0) {
        return (
            <EmptyState title="Keranjang kosong">
                Ketuk menu untuk menambahkannya.
            </EmptyState>
        );
    }

    return (
        <ul aria-label="Isi keranjang" className="flex flex-col">
            {cart.lines.map((line, index) => (
                <li
                    key={line.id}
                    className="border-base-300 flex flex-col gap-2 border-b py-3"
                >
                    <div className="flex justify-between gap-3">
                        <div className="min-w-0">
                            <p className="font-medium">{line.name}</p>
                            <p className="text-sm">
                                {[line.variantName, ...line.modifierNames].join(
                                    ', ',
                                )}
                            </p>
                            {line.notes && (
                                <p className="text-sm italic">{line.notes}</p>
                            )}
                            {line.discount && (
                                <p className="text-sm">
                                    Diskon{' '}
                                    {line.discount.type === 'percent'
                                        ? `${line.discount.value}%`
                                        : rupiah(line.discount.value)}
                                </p>
                            )}
                        </div>
                        <p className="text-sm font-semibold whitespace-nowrap tabular-nums">
                            {amounts?.[index]
                                ? rupiah(amounts[index].line_total)
                                : '…'}
                        </p>
                    </div>
                    <div className="flex items-center gap-1">
                        <Stepper
                            label={line.name}
                            value={line.quantity}
                            onChange={(quantity) =>
                                actions.replace({ ...line, quantity })
                            }
                        />
                        <button
                            type="button"
                            className="btn btn-ghost btn-square ml-auto"
                            aria-label={`Ubah ${line.name}`}
                            onClick={() => onEdit(line)}
                        >
                            <Pencil className="size-4" aria-hidden />
                        </button>
                        <button
                            type="button"
                            className="btn btn-ghost btn-square"
                            aria-label={`Hapus ${line.name}`}
                            onClick={() => actions.remove(line.id)}
                        >
                            <Trash2 className="size-4" aria-hidden />
                        </button>
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** Who and where: only for a new order. */
export function OrderDetails({
    cart,
    actions,
    tables,
}: {
    cart: Cart;
    actions: Actions;
    tables: DiningTable[];
}) {
    const open = tables.filter((t) => t.is_active);
    const can = useCan();

    return (
        <div className="flex flex-col gap-3">
            <div
                className="join w-full"
                role="group"
                aria-label="Jenis pesanan"
            >
                {orderTypes.map(([type, label]) => (
                    <button
                        key={type}
                        type="button"
                        aria-pressed={cart.type === type}
                        className={`btn join-item min-h-11 flex-1 ${cart.type === type ? 'btn-primary' : ''}`}
                        onClick={() => actions.set({ type })}
                    >
                        {label}
                    </button>
                ))}
            </div>
            {cart.type === 'dine_in' && open.length > 0 && (
                <select
                    className="select w-full"
                    aria-label="Meja"
                    value={cart.tableId ?? ''}
                    onChange={(e) =>
                        actions.set({
                            tableId: Number(e.target.value) || null,
                        })
                    }
                >
                    <option value="">Tanpa meja</option>
                    {open.map((t) => (
                        <option key={t.id} value={t.id}>
                            {t.name}
                            {t.open_bills > 0 &&
                                ` (${t.open_bills} tagihan terbuka)`}
                        </option>
                    ))}
                </select>
            )}
            {can('customers.operate') && (
                <CustomerPicker
                    value={cart.customer}
                    onChange={(customer) => actions.set({ customer })}
                />
            )}
            {!cart.customer && (
                <input
                    className="input w-full"
                    aria-label="Nama pelanggan"
                    placeholder="Nama pelanggan (opsional)"
                    maxLength={100}
                    value={cart.customerName}
                    onChange={(e) =>
                        actions.set({ customerName: e.target.value })
                    }
                />
            )}
        </div>
    );
}

export function OrderExtras({
    cart,
    actions,
}: {
    cart: Cart;
    actions: Actions;
}) {
    return (
        <div className="flex flex-col gap-3 pt-3">
            <DiscountInput
                label="Diskon pesanan"
                value={cart.discount}
                onChange={(discount) => actions.set({ discount })}
            />
            <input
                className="input w-full"
                aria-label="Catatan pesanan"
                placeholder="Catatan pesanan (opsional)"
                maxLength={255}
                value={cart.notes}
                onChange={(e) => actions.set({ notes: e.target.value })}
            />
        </div>
    );
}
