export type Ranked = { label: string; value: number; shown: string };

/**
 * One bar per part, largest first, all on one baseline so close values can be
 * told apart. The number at the end of a bar is the only one printed.
 */
export function RankedBars({ rows, title }: { rows: Ranked[]; title: string }) {
    const largest = Math.max(...rows.map((r) => r.value), 0);

    return (
        <ul aria-label={title} className="flex flex-col gap-3">
            {rows.map((row) => (
                <li key={row.label}>
                    <div className="mb-1 flex justify-between gap-3">
                        <span className="min-w-0 truncate" title={row.label}>
                            {row.label}
                        </span>
                        <strong className="shrink-0 tabular-nums">
                            {row.shown}
                        </strong>
                    </div>
                    <div aria-hidden="true" className="h-2.5 w-full">
                        <div
                            className="h-full rounded-r"
                            style={{
                                width: `${largest === 0 ? 0 : Math.max((row.value / largest) * 100, 1)}%`,
                                background: 'var(--chart-1)',
                            }}
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}
