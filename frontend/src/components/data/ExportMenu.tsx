import { Download } from 'lucide-react';
import { useState } from 'react';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import { type DateRange, isValidRange } from './RangeFilter';

export type ExportFormat = 'csv' | 'xlsx' | 'pdf';

const formats: [ExportFormat, string][] = [
    ['xlsx', 'Excel (XLSX)'],
    ['csv', 'CSV'],
    ['pdf', 'PDF'],
];

/** The report is built by the server from the same figures as the screen. */
async function download(
    type: string,
    format: ExportFormat,
    range: DateRange,
    branchId: number | null,
) {
    const params = new URLSearchParams({
        format,
        date_from: range.from,
        date_to: range.to,
    });

    if (branchId !== null) {
        params.append('branch_ids[]', String(branchId));
    }

    const response = await fetch(`/api/v1/reports/${type}/export?${params}`, {
        credentials: 'same-origin',
        headers: { Accept: '*/*' },
    });

    if (!response.ok) {
        const body = (await response.json().catch(() => null)) as {
            message?: string;
        } | null;

        throw new Error(body?.message ?? 'Laporan tidak bisa diekspor.');
    }

    const name =
        /filename="([^"]+)"/.exec(
            response.headers.get('Content-Disposition') ?? '',
        )?.[1] ?? `laporan.${format}`;
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');

    link.href = url;
    link.download = name;
    document.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

/**
 * One menu for the reports of a screen. Each report offers the same three
 * formats, for the range and branch the screen is showing.
 */
export function ExportMenu({
    reports,
    range,
    branchId,
}: {
    reports: { type: string; label: string }[];
    range: DateRange;
    branchId: number | null;
}) {
    const can = useCan();
    const [busy, setBusy] = useState(false);
    const ready = isValidRange(range);

    const run = async (type: string, format: ExportFormat) => {
        // The menu opens on focus, so let it go before the file is prepared.
        (document.activeElement as HTMLElement | null)?.blur();
        setBusy(true);

        try {
            await download(type, format, range, branchId);
        } catch (error) {
            toast.error((error as Error).message);
        } finally {
            setBusy(false);
        }
    };

    // The server refuses it too; this only keeps a button out of sight.
    if (!can('reports.view')) {
        return null;
    }

    return (
        <div className="dropdown dropdown-end">
            <button
                type="button"
                tabIndex={0}
                className="btn min-h-11"
                disabled={!ready || busy}
                aria-haspopup="menu"
            >
                <Download className="size-4" aria-hidden />
                {busy ? 'Menyiapkan…' : 'Ekspor'}
            </button>
            <ul
                tabIndex={0}
                aria-label="Ekspor laporan"
                className="menu dropdown-content bg-base-100 rounded-box border-base-300 z-10 mt-1 w-56 border p-2 shadow"
            >
                {reports.map((report) => (
                    <li key={report.type}>
                        {reports.length > 1 && (
                            <h3 className="menu-title">{report.label}</h3>
                        )}
                        <ul>
                            {formats.map(([format, label]) => (
                                <li key={format}>
                                    <button
                                        type="button"
                                        className="min-h-11"
                                        onClick={() => run(report.type, format)}
                                    >
                                        {label}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </li>
                ))}
            </ul>
        </div>
    );
}
