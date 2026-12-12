import { useState } from 'react';
import { compactNumber } from '@/lib/money';
import { niceMax, ticks } from './scale';
import { Tooltip, TooltipRow } from './Tooltip';
import { useWidth } from './useWidth';

export type Column = { label: string; value: number };

const HEIGHT = 200;
const MARGIN = { top: 12, right: 8, bottom: 26, left: 36 };
const MAX_BAR = 24;

/**
 * Counts per slot, such as orders per hour. Every column is the same colour;
 * only the highest carries its number, and the tooltip holds the rest.
 */
export function ColumnChart({
    columns,
    title,
    describe,
    unit,
}: {
    columns: Column[];
    title: string;
    describe: (column: Column) => string;
    unit: string;
}) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);

    const plotW = Math.max(width - MARGIN.left - MARGIN.right, 1);
    const plotH = HEIGHT - MARGIN.top - MARGIN.bottom;
    const top = niceMax(Math.max(...columns.map((c) => c.value)), true);
    const slot = plotW / columns.length;
    const bar = Math.min(MAX_BAR, Math.max(slot - 2, 2));
    const y = (v: number) => MARGIN.top + (1 - v / top) * plotH;
    const highest = Math.max(...columns.map((c) => c.value));
    const every = Math.max(
        1,
        Math.ceil(24 / Math.max(Math.floor(plotW / 40), 1)),
    );

    return (
        <div ref={ref} className="relative">
            {width > 0 && (
                <svg
                    width={width}
                    height={HEIGHT}
                    role="img"
                    aria-label={title}
                    className="block"
                    onPointerLeave={() => setActive(null)}
                >
                    {ticks(top).map((t) => (
                        <g key={t}>
                            <line
                                x1={MARGIN.left}
                                x2={width - MARGIN.right}
                                y1={y(t)}
                                y2={y(t)}
                                stroke={
                                    t === 0
                                        ? 'var(--chart-axis)'
                                        : 'var(--chart-grid)'
                                }
                                strokeWidth={1}
                            />
                            <text
                                x={MARGIN.left - 8}
                                y={y(t)}
                                textAnchor="end"
                                dominantBaseline="middle"
                                fontSize={12}
                                fill="var(--chart-ink)"
                            >
                                {compactNumber(t)}
                            </text>
                        </g>
                    ))}
                    {columns.map((c, i) => {
                        const cx = MARGIN.left + slot * i + slot / 2;
                        const h = (c.value / top) * plotH;
                        const r = Math.min(4, bar / 2, h);

                        return (
                            <g key={c.label}>
                                {c.value > 0 && (
                                    // Rounded at the end of the bar, square on the baseline.
                                    <path
                                        d={`M${cx - bar / 2},${y(0)} V${y(c.value) + r} Q${cx - bar / 2},${y(c.value)} ${cx - bar / 2 + r},${y(c.value)} H${cx + bar / 2 - r} Q${cx + bar / 2},${y(c.value)} ${cx + bar / 2},${y(c.value) + r} V${y(0)} Z`}
                                        fill="var(--chart-1)"
                                        opacity={
                                            active === null || active === i
                                                ? 1
                                                : 0.55
                                        }
                                    />
                                )}
                                {c.value === highest && c.value > 0 && (
                                    <text
                                        x={cx}
                                        y={y(c.value) - 6}
                                        textAnchor="middle"
                                        fontSize={12}
                                        fontWeight={600}
                                        fill="var(--color-base-content)"
                                    >
                                        {c.value}
                                    </text>
                                )}
                                {i % every === 0 && (
                                    <text
                                        x={cx}
                                        y={HEIGHT - 6}
                                        textAnchor="middle"
                                        fontSize={12}
                                        fill="var(--chart-ink)"
                                    >
                                        {c.label}
                                    </text>
                                )}
                                {/* The whole slot answers the pointer, not just the painted bar. */}
                                <rect
                                    x={MARGIN.left + slot * i}
                                    y={MARGIN.top}
                                    width={slot}
                                    height={plotH}
                                    fill="transparent"
                                    tabIndex={0}
                                    role="img"
                                    aria-label={`${describe(c)}: ${c.value} ${unit}`}
                                    onPointerEnter={() => setActive(i)}
                                    onFocus={() => setActive(i)}
                                    onBlur={() => setActive(null)}
                                />
                            </g>
                        );
                    })}
                </svg>
            )}
            {active !== null && columns[active] && (
                <Tooltip
                    x={MARGIN.left + slot * active + slot / 2}
                    width={width}
                    title={describe(columns[active])}
                >
                    <TooltipRow
                        color="var(--chart-1)"
                        value={String(columns[active].value)}
                        name={unit}
                    />
                </Tooltip>
            )}
        </div>
    );
}
