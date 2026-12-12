import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import { idempotencyKey } from '@/lib/api';

export type OrderType = 'dine_in' | 'takeaway' | 'pickup';

export const orderTypes: [OrderType, string][] = [
    ['dine_in', 'Dine-in'],
    ['takeaway', 'Takeaway'],
    ['pickup', 'Pickup'],
];

export type Discount = { type: 'percent' | 'amount'; value: string };

export type CartLine = {
    id: string;
    productId: number;
    variantId: number;
    name: string;
    variantName: string;
    modifierIds: number[];
    modifierNames: string[];
    quantity: number;
    notes: string;
    discount: Discount | null;
};

export type Cart = {
    /** Names the order, so sending it twice records it once. */
    uuid: string;
    type: OrderType;
    tableId: number | null;
    customerName: string;
    /** A registered customer; points are earned and spent on them. */
    customer: { id: number; name: string } | null;
    notes: string;
    discount: Discount | null;
    lines: CartLine[];
};

const uuid = () => {
    const hex = idempotencyKey();

    // Version 4 layout; randomUUID is missing over plain http.
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-4${hex.slice(13, 16)}-a${hex.slice(17, 20)}-${hex.slice(20)}`;
};

const empty = (): Cart => ({
    uuid: uuid(),
    type: 'dine_in',
    tableId: null,
    customerName: '',
    customer: null,
    notes: '',
    discount: null,
    lines: [],
});

const same = (a: CartLine, b: CartLine) =>
    a.variantId === b.variantId &&
    a.modifierIds.join() === b.modifierIds.join() &&
    !a.notes &&
    !b.notes &&
    !a.discount &&
    !b.discount;

type CartState = {
    carts: Record<string, Cart>;
    change: (key: string, update: (cart: Cart) => Partial<Cart>) => void;
    clear: (key: string) => void;
};

const useCartStore = create<CartState>()(
    persist(
        (set) => ({
            carts: {},
            change: (key, update) =>
                set((state) => {
                    const cart = { ...empty(), ...state.carts[key] };

                    return {
                        carts: {
                            ...state.carts,
                            [key]: { ...cart, ...update(cart) },
                        },
                    };
                }),
            clear: (key) =>
                set((state) => ({
                    carts: { ...state.carts, [key]: empty() },
                })),
        }),
        { name: 'lokal-pos-cart' },
    ),
);

const placeholder = empty();

/** One cart per branch, and one for what is being added to each open bill. */
export function useCart(key: string) {
    const stored = useCartStore((s) => s.carts[key]);
    const change = useCartStore((s) => s.change);
    const clear = useCartStore((s) => s.clear);

    return {
        cart: stored ? { ...placeholder, ...stored } : placeholder,
        set: (values: Partial<Cart>) => change(key, () => values),
        clear: () => clear(key),
        /** Adds a line, or one more of an identical one. */
        add: (line: CartLine) =>
            change(key, (cart) => {
                const twin = cart.lines.find((other) => same(other, line));

                return {
                    lines: twin
                        ? cart.lines.map((other) =>
                              other === twin
                                  ? {
                                        ...other,
                                        quantity: Math.min(
                                            999,
                                            other.quantity + line.quantity,
                                        ),
                                    }
                                  : other,
                          )
                        : [...cart.lines, line],
                };
            }),
        replace: (line: CartLine) =>
            change(key, (cart) => ({
                lines: cart.lines.map((other) =>
                    other.id === line.id ? line : other,
                ),
            })),
        remove: (id: string) =>
            change(key, (cart) => ({
                lines: cart.lines.filter((line) => line.id !== id),
            })),
    };
}

/** The lines as the API reads them. */
export const lineBody = (lines: CartLine[]) =>
    lines.map((line) => ({
        variant_id: line.variantId,
        quantity: line.quantity,
        modifier_ids: line.modifierIds,
        notes: line.notes || null,
        discount: line.discount,
    }));
