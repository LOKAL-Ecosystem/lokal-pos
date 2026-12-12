import { useState } from 'react';
import { compactNumber } from '@/lib/money';
import { niceMax, ticks } from './scale';
import { Tooltip, TooltipRow } from './Tooltip';
import { useWidth } from './useWidth';

export type LinePoint = {
    label: string;
    value: number;
    /** The same position one period earlier, when comparing. */
    previous?: number;
};

const HEIGHT = 220;
const MARGIN = { top: 12, right: 16, bottom: 26, left: 48 };

const INK = 'var(--chart-ink)';
const GRID = 'var(--chart-grid)';

/**
 * One line, optionally against the period before it. The tooltip lists both at
 * the day under the pointer, and arrow keys move it for those without one.
 */
export function LineChart({
    points,
    format,
    describe,
    title,
    previousName,
}: {
    points: LinePoint[];
    format: (value: number) => string;
    describe: (point: LinePoint) => string;
    title: string;
    previousName: string;
}) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);
    const compare = points.some((p) => p.previous !== undefined);

    const plotW = Math.max(width - MARGIN.left - MARGIN.right, 1);
    const plotH = HEIGHT - MARGIN.top - MARGIN.bottom;
    const top = niceMax(
        Math.max(...points.flatMap((p) => [p.value, p.previous ?? 0])),
    );
    const x = (i: number) =>
        MARGIN.left +
        (points.length === 1 ? plotW / 2 : (i / (points.length - 1)) * plotW);
    const y = (v: number) => MARGIN.top + (1 - v / top) * plotH;

    const path = (pick: (p: LinePoint) => number | undefined) =>
        points
            .flatMap((p, i) => {
                const v = pick(p);

                return v === undefined ? [] : [[x(i), y(v)] as const];
            })
            .map(([px, py], i) => `${i === 0 ? 'M' : 'L'}${px},${py}`)
            .join(' ');

    const line = path((p) => p.value);
    const last = points.length - 1;
    // About six labels along the bottom, always including the first and last.
    const every = Math.max(1, Math.ceil(points.length / 6));
    const current = active === null ? null : points[active];

    const move = (clientX: number, left: number) => {
        const at = ((clientX - left - MARGIN.left) / plotW) * last;
        setActive(Math.min(Math.max(Math.round(at), 0), last));
    };

    return (
        <div ref={ref} className="relative">
            {compare && (
                <p className="mb-2 flex flex-wrap gap-x-4 text-sm">
                    <Key color="var(--chart-1)" name="Periode ini" />
                    <Key color="var(--chart-muted)" name={previousName} />
                </p>
            )}
            {width > 0 && (
                <svg
                    width={width}
                    height={HEIGHT}
                    role="img"
                    aria-label={title}
                    tabIndex={0}
                    className="block touch-pan-y"
                    onPointerMove={(e) =>
                        move(
                            e.clientX,
                            e.currentTarget.getBoundingClientRect().left,
                        )
                    }
                    onPointerLeave={() => setActive(null)}
                    onFocus={() => setActive((a) => a ?? last)}
                    onBlur={() => setActive(null)}
                    onKeyDown={(e) => {
                        if (e.key === 'ArrowLeft') {
                            e.preventDefault();
                            setActive((a) => Math.max((a ?? last) - 1, 0));
                        } else if (e.key === 'ArrowRight') {
                            e.preventDefault();
                            setActive((a) => Math.min((a ?? 0) + 1, last));
                        }
                    }}
                >
                    {ticks(top).map((t) => (
                        <g key={t}>
                            <line
                                x1={MARGIN.left}
                                x2={width - MARGIN.right}
                                y1={y(t)}
                                y2={y(t)}
                                stroke={t === 0 ? 'var(--chart-axis)' : GRID}
                                strokeWidth={1}
                            />
                            <text
                                x={MARGIN.left - 8}
                                y={y(t)}
                                textAnchor="end"
                                dominantBaseline="middle"
                                fontSize={12}
                                fill={INK}
                            >
                                {compactNumber(t)}
                            </text>
                        </g>
                    ))}
                    {points.map((p, i) =>
                        i % every === 0 || i === last ? (
                            <text
                                key={p.label}
                                x={x(i)}
                                y={HEIGHT - 6}
                                textAnchor={
                                    i === 0 && points.length > 1
                                        ? 'start'
                                        : i === last && points.length > 1
                                          ? 'end'
                                          : 'middle'
                                }
                                fontSize={12}
                                fill={INK}
                            >
                                {p.label}
                            </text>
                        ) : null,
                    )}

                    {compare && (
                        <path
                            d={path((p) => p.previous)}
                            fill="none"
                            stroke="var(--chart-muted)"
                            strokeWidth={2}
                            strokeLinejoin="round"
                            strokeLinecap="round"
                        />
                    )}
                    {points.length > 1 && (
                        <path
                            d={`${line} L${x(last)},${y(0)} L${x(0)},${y(0)} Z`}
                            fill="var(--chart-1)"
                            opacity={0.1}
                        />
                    )}
                    <path
                        d={line}
                        fill="none"
                        stroke="var(--chart-1)"
                        strokeWidth={2}
                        strokeLinejoin="round"
                        strokeLinecap="round"
                    />

                    {current && active !== null && (
                        <line
                            x1={x(active)}
                            x2={x(active)}
                            y1={MARGIN.top}
                            y2={MARGIN.top + plotH}
                            stroke="var(--chart-axis)"
                            strokeWidth={1}
                        />
                    )}
                    {/* The end of the line is the one value printed on the chart. */}
                    <circle
                        cx={x(active ?? last)}
                        cy={y((current ?? points[last]!).value)}
                        r={4}
                        fill="var(--chart-1)"
                        stroke="var(--color-base-100)"
                        strokeWidth={2}
                    />
                    {active === null && (
                        <text
                            x={x(last) - 8}
                            y={y(points[last]!.value) - 10}
                            textAnchor="end"
                            fontSize={12}
                            fontWeight={600}
                            fill="var(--color-base-content)"
                        >
                            {format(points[last]!.value)}
                        </text>
                    )}
                </svg>
            )}
            {current && (
                <Tooltip
                    x={x(active ?? 0)}
                    width={width}
                    title={describe(current)}
                >
                    <TooltipRow
                        color="var(--chart-1)"
                        value={format(current.value)}
                    />
                    {current.previous !== undefined && (
                        <TooltipRow
                            color="var(--chart-muted)"
                            value={format(current.previous)}
                            name={previousName}
                        />
                    )}
                </Tooltip>
            )}
        </div>
    );
}

function Key({ color, name }: { color: string; name: string }) {
    return (
        <span className="flex items-center gap-2">
            <span
                aria-hidden="true"
                className="inline-block h-0.5 w-4 rounded-full"
                style={{ background: color }}
            />
            {name}
        </span>
    );
}
