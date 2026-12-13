import type { ReactNode } from 'react';
import { Field } from '@/components/form/Field';

export type DateRange = { from: string; to: string };

/** Calendar date where the cafés are, whatever the device is set to. */
export const dateIn = (daysAgo: number) =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(
        Date.now() - daysAgo * 86_400_000,
    );

export const defaultRange = (): DateRange => ({
    from: dateIn(6),
    to: dateIn(0),
});

export const isValidRange = (range: DateRange) =>
    range.from !== '' && range.to >= range.from;

type Quick = readonly (readonly [string, number, number])[];

export const defaultQuick: Quick = [
    ['Hari ini', 0, 0],
    ['7 hari', 6, 0],
    ['30 hari', 29, 0],
];

export function RangeFilter({
    range,
    onChange,
    quick = defaultQuick,
    spaced = true,
    actions,
}: {
    range: DateRange;
    onChange: (range: DateRange) => void;
    quick?: Quick;
    spaced?: boolean;
    /** Sits at the end of the row, e.g. the export menu. */
    actions?: ReactNode;
}) {
    return (
        <div
            className={`flex flex-wrap items-end gap-3 ${spaced ? 'mb-6' : ''}`}
        >
            <div
                className="join max-sm:w-full"
                role="group"
                aria-label="Rentang cepat"
            >
                {quick.map(([label, from, to]) => {
                    const active =
                        range.from === dateIn(from) && range.to === dateIn(to);

                    return (
                        <button
                            key={label}
                            type="button"
                            aria-pressed={active}
                            className={`btn join-item max-sm:flex-1 max-sm:px-2 ${active ? 'btn-primary' : ''}`}
                            onClick={() =>
                                onChange({ from: dateIn(from), to: dateIn(to) })
                            }
                        >
                            {label}
                        </button>
                    );
                })}
            </div>
            <Field
                label="Dari tanggal"
                type="date"
                value={range.from}
                onChange={(e) => onChange({ ...range, from: e.target.value })}
            />
            <Field
                label="Sampai tanggal"
                type="date"
                value={range.to}
                error={
                    isValidRange(range)
                        ? undefined
                        : 'Tidak boleh sebelum awal.'
                }
                onChange={(e) => onChange({ ...range, to: e.target.value })}
            />
            {actions && <div className="ml-auto">{actions}</div>}
        </div>
    );
}
