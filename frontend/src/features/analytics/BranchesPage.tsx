import { TrendingDown, TrendingUp } from 'lucide-react';
import { RankedBars } from '@/components/charts/RankedBars';
import { DataTable } from '@/components/data/DataTable';
import { EmptyState } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { type BranchComparison, useBranchComparison } from './api';
import { AnalyticsFrame, percent } from './AnalyticsFrame';

/** Up or down against the period before, in words as well as an arrow. */
function Growth({ value }: { value: string | null }) {
    if (value === null) {
        return <span title="Periode sebelumnya tidak ada penjualan">-</span>;
    }

    const up = Number(value) >= 0;
    const Icon = up ? TrendingUp : TrendingDown;

    return (
        <span className="inline-flex items-center justify-end gap-1">
            <Icon size={14} aria-hidden="true" />
            {up ? 'Naik' : 'Turun'} {percent(value.replace('-', ''))}
        </span>
    );
}

export default function BranchesPage() {
    return (
        <AnalyticsFrame
            report="branch-comparison"
            label="Perbandingan cabang"
            query={useBranchComparison}
        >
            {({ branches }, busy) => (
                <div className="flex flex-col gap-4">
                    <section
                        aria-label="Penjualan bersih per cabang"
                        className={`border-base-300 bg-base-100 rounded-box border p-4 ${busy ? 'opacity-60' : ''}`}
                    >
                        <h2 className="font-semibold">
                            Penjualan bersih per cabang
                        </h2>
                        <p className="mb-3 text-sm">
                            Setelah refund. Pertumbuhan dibandingkan dengan
                            periode sebelumnya yang sama panjang.
                        </p>
                        {branches.length === 0 ? (
                            <EmptyState title="Tidak ada cabang" />
                        ) : (
                            <RankedBars
                                title="Penjualan bersih per cabang"
                                rows={branches.map((b) => ({
                                    label: b.name,
                                    value: Math.max(Number(b.net_sales), 0),
                                    shown: rupiah(b.net_sales),
                                }))}
                            />
                        )}
                    </section>
                    <DataTable<BranchComparison>
                        rows={branches}
                        rowKey={(b) => b.name}
                        empty={<EmptyState title="Tidak ada cabang" />}
                        columns={[
                            { header: 'Cabang', cell: (b) => b.name },
                            {
                                header: 'Transaksi',
                                cell: (b) => b.orders,
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Penjualan bersih',
                                cell: (b) => rupiah(b.net_sales),
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Rata-rata',
                                cell: (b) => rupiah(b.average_order),
                                className:
                                    'hidden text-right tabular-nums md:table-cell',
                            },
                            {
                                header: 'Laba kotor',
                                cell: (b) => rupiah(b.gross_profit),
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Margin',
                                cell: (b) => percent(b.gross_margin),
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Pertumbuhan',
                                cell: (b) => <Growth value={b.growth} />,
                                className: 'text-right tabular-nums',
                            },
                        ]}
                    />
                </div>
            )}
        </AnalyticsFrame>
    );
}
