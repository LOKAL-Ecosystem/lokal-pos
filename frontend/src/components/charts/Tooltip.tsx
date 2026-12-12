import type { ReactNode } from 'react';

/**
 * Sits above the plot at a given x. Values lead and names follow, as the
 * reader already has the series and wants the number.
 */
export function Tooltip({
    x,
    width,
    title,
    children,
}: {
    x: number;
    width: number;
    title: string;
    children: ReactNode;
}) {
    // Kept inside the chart, whichever side the pointer is on.
    const right = x > width / 2;

    return (
        <div
            role="status"
            className="border-base-300 bg-base-100 rounded-field pointer-events-none absolute top-0 z-10 min-w-36 border px-3 py-2 text-sm shadow-sm"
            style={right ? { right: width - x + 12 } : { left: x + 12 }}
        >
            <p className="mb-1">{title}</p>
            {children}
        </div>
    );
}

/** One row of a tooltip: a short key of the series colour, the value, then its name. */
export function TooltipRow({
    color,
    value,
    name,
}: {
    color: string;
    value: string;
    name?: string;
}) {
    return (
        <p className="flex items-center gap-2">
            <span
                aria-hidden="true"
                className="inline-block h-0.5 w-3 shrink-0 rounded-full"
                style={{ background: color }}
            />
            <strong className="tabular-nums">{value}</strong>
            {name && <span>{name}</span>}
        </p>
    );
}
