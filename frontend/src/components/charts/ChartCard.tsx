import { type ReactNode, useId, useState } from 'react';

/**
 * A titled chart that can be read as a table instead. The table holds every
 * value the chart shows, so nothing depends on hovering or on seeing colour.
 */
export function ChartCard({
    title,
    note,
    chart,
    table,
    busy = false,
}: {
    title: string;
    note?: string;
    chart: ReactNode;
    table: ReactNode;
    /** Fetching again: the last render stays, dimmed, so the page does not jump. */
    busy?: boolean;
}) {
    const [asTable, setAsTable] = useState(false);
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="border-base-300 bg-base-100 rounded-box border p-4"
        >
            <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id={id} className="font-semibold">
                        {title}
                    </h2>
                    {note && <p className="text-sm">{note}</p>}
                </div>
                <div className="join" role="group" aria-label="Tampilan">
                    {(
                        [
                            ['Grafik', false],
                            ['Tabel', true],
                        ] as const
                    ).map(([label, value]) => (
                        <button
                            key={label}
                            type="button"
                            aria-pressed={asTable === value}
                            className={`btn btn-sm join-item max-sm:min-h-11 ${asTable === value ? 'btn-primary' : ''}`}
                            onClick={() => setAsTable(value)}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>
            <div className={busy ? 'opacity-60 transition-opacity' : ''}>
                {asTable ? table : chart}
            </div>
        </section>
    );
}
