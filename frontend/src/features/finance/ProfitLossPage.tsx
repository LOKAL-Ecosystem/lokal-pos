import { useState } from 'react';
import { DataTable } from '@/components/data/DataTable';
import { ExportMenu } from '@/components/data/ExportMenu';
import { defaultRange, RangeFilter } from '@/components/data/RangeFilter';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { useSelectedBranch } from '@/stores/branch';
import { type ProfitLoss, useProfitLoss } from './api';
import { FinanceTabs } from './FinanceLayout';

export default function ProfitLossPage() {
    const branch = useSelectedBranch();
    const [range, setRange] = useState(defaultRange);
    const query = useProfitLoss(branch?.id ?? null, range);

    return (
        <>
            <PageHeader title="Keuangan" />
            <FinanceTabs />
            <RangeFilter
                range={range}
                onChange={setRange}
                actions={
                    <ExportMenu
                        reports={[{ type: 'profit-loss', label: 'Laba rugi' }]}
                        range={range}
                        branchId={branch?.id ?? null}
                    />
                }
            />

            {query.error ? (
                <ErrorState
                    error={query.error}
                    onRetry={() => query.refetch()}
                />
            ) : !query.data ? (
                <FormSkeleton />
            ) : (
                <Statement data={query.data} />
            )}
        </>
    );
}

type Line = {
    label: string;
    value: string;
    /** Taken off the profit rather than added to it. */
    minus?: boolean;
    hint?: string;
};

function Statement({ data }: { data: ProfitLoss }) {
    const loss = data.inventory_losses;
    const negative = Number(data.operating_profit) < 0;

    const tiles = [
        ['Penjualan bersih', rupiah(data.net_sales)],
        [
            'Laba kotor',
            data.gross_margin === null
                ? rupiah(data.gross_profit)
                : `${rupiah(data.gross_profit)} (${data.gross_margin.replace('.', ',')}%)`,
        ],
        ['Laba operasional', rupiah(data.operating_profit)],
    ];

    const lines: Line[] = [
        { label: 'Penjualan bersih', value: data.net_sales },
        { label: 'HPP (biaya bahan terjual)', value: data.cogs, minus: true },
        { label: 'Laba kotor', value: data.gross_profit },
        { label: 'Biaya layanan', value: data.service_charge },
        { label: 'Pemasukan lain', value: data.other_income },
        {
            label: 'Kerugian stok',
            value: loss.total,
            minus: true,
            hint: 'Rinciannya ada di bawah.',
        },
        {
            label: 'Pengeluaran disetujui',
            value: data.expenses.total,
            minus: true,
        },
        { label: 'Laba operasional', value: data.operating_profit },
    ];

    return (
        <div className="flex flex-col gap-6">
            <dl
                aria-label="Ringkasan laba rugi"
                className="grid grid-cols-1 gap-3 sm:grid-cols-3"
            >
                {tiles.map(([label, value]) => (
                    <div
                        key={label}
                        className="border-base-300 bg-base-100 rounded-box border p-4"
                    >
                        <dt className="text-sm">{label}</dt>
                        <dd
                            className={`mt-1 text-xl font-semibold break-words sm:text-2xl ${
                                label === 'Laba operasional' && negative
                                    ? 'text-error'
                                    : ''
                            }`}
                        >
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>

            <section>
                <h2 className="mb-2 font-semibold">Laporan laba rugi</h2>
                <dl className="border-base-300 rounded-box divide-base-300 divide-y border">
                    {lines.map((line) => {
                        const total =
                            line.label === 'Laba kotor' ||
                            line.label === 'Laba operasional';

                        return (
                            <div
                                key={line.label}
                                className={`flex justify-between gap-3 px-4 py-2 ${total ? 'bg-base-200 font-semibold' : ''}`}
                            >
                                <dt>
                                    {line.minus ? 'Dikurangi: ' : ''}
                                    {line.label}
                                    {line.hint && (
                                        <span className="ml-2 text-sm font-normal">
                                            {line.hint}
                                        </span>
                                    )}
                                </dt>
                                <dd className="tabular-nums">
                                    {rupiah(line.value)}
                                </dd>
                            </div>
                        );
                    })}
                </dl>
            </section>

            <div className="grid items-start gap-6 lg:grid-cols-2">
                <section>
                    <h2 className="mb-2 font-semibold">Kerugian stok</h2>
                    <dl className="border-base-300 rounded-box divide-base-300 divide-y border">
                        {(
                            [
                                ['Terbuang', loss.waste],
                                ['Kedaluwarsa', loss.expired],
                                ['Penyesuaian stok (kurang)', loss.adjustments],
                                ['Stok opname (kurang)', loss.opname],
                                [
                                    'Hilang di perjalanan transfer',
                                    loss.transfers,
                                ],
                            ] as [string, string][]
                        ).map(([label, value]) => (
                            <div
                                key={label}
                                className="flex justify-between gap-3 px-4 py-2"
                            >
                                <dt>{label}</dt>
                                <dd className="tabular-nums">
                                    {rupiah(value)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section>
                    <h2 className="mb-2 font-semibold">
                        Pengeluaran per kategori
                    </h2>
                    <DataTable
                        rows={data.expenses.categories}
                        rowKey={(c) => c.name}
                        empty={
                            <EmptyState title="Belum ada pengeluaran disetujui" />
                        }
                        columns={[
                            { header: 'Kategori', cell: (c) => c.name },
                            {
                                header: 'Jumlah',
                                className: 'text-right tabular-nums',
                                cell: (c) => rupiah(c.amount),
                            },
                        ]}
                    />
                </section>
            </div>

            {data.branches.length > 0 && (
                <section>
                    <h2 className="mb-2 font-semibold">Per cabang</h2>
                    <DataTable
                        rows={data.branches}
                        rowKey={(b) => b.name}
                        empty={<EmptyState title="Tidak ada data" />}
                        columns={[
                            { header: 'Cabang', cell: (b) => b.name },
                            {
                                header: 'Penjualan bersih',
                                className: 'text-right tabular-nums',
                                cell: (b) => rupiah(b.net_sales),
                            },
                            {
                                header: 'Laba kotor',
                                className: 'text-right tabular-nums',
                                cell: (b) => rupiah(b.gross_profit),
                            },
                            {
                                header: 'Laba operasional',
                                className: 'text-right tabular-nums',
                                cell: (b) => rupiah(b.operating_profit),
                            },
                        ]}
                    />
                </section>
            )}

            <p className="text-sm">
                Pembelian bahan tidak dihitung sebagai pengeluaran: bahan masuk
                ke stok dan baru menjadi biaya lewat HPP saat terjual. Hanya
                selisih kurang pada stok yang dihitung sebagai kerugian.
            </p>
        </div>
    );
}
