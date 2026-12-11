import { useId } from 'react';
import type { Discount } from './cart';
import { isAmount } from './money';

/** Empty means no discount; the server checks the limit and says so. */
export function DiscountInput({
    label,
    value,
    onChange,
}: {
    label: string;
    value: Discount | null;
    onChange: (discount: Discount | null) => void;
}) {
    const id = useId();
    const type = value?.type ?? 'percent';
    const text = value?.value ?? '';

    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            <div className="join">
                <select
                    className="select join-item w-20 shrink-0"
                    aria-label={`Jenis ${label.toLowerCase()}`}
                    value={type}
                    onChange={(e) =>
                        onChange({
                            type: e.target.value as Discount['type'],
                            value: text,
                        })
                    }
                >
                    <option value="percent">%</option>
                    <option value="amount">Rp</option>
                </select>
                <input
                    id={id}
                    className={`input join-item w-full ${text && !isAmount(text) ? 'input-error' : ''}`}
                    inputMode="decimal"
                    placeholder="0"
                    value={text}
                    onChange={(e) =>
                        onChange(
                            e.target.value || type === 'amount'
                                ? { type, value: e.target.value }
                                : null,
                        )
                    }
                />
            </div>
        </div>
    );
}

/** What is sent: a half-typed or zero discount is no discount. */
export const usable = (discount: Discount | null): Discount | null =>
    discount && isAmount(discount.value) && Number(discount.value) > 0
        ? { type: discount.type, value: discount.value.trim() }
        : null;
