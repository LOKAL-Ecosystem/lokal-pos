import { RankedBars } from '@/components/charts/RankedBars';
import { DataTable } from '@/components/data/DataTable';
import { EmptyState } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { type CategoryMargin, useCategoryMargins } from './api';
import { AnalyticsFrame, percent } from './AnalyticsFrame';

export default function CategoriesPage() {
    return (
        <AnalyticsFrame
            report="category-margin"
            label="Margin per kategori"
            query={useCategoryMargins}
        >
            {({ categories, total_revenue }, busy) => (
                <div className="flex flex-col gap-4">
                    <section
                        aria-label="Penjualan per kategori"
                        className={`border-base-300 bg-base-100 rounded-box border p-4 ${busy ? 'opacity-60' : ''}`}
                    >
                        <h2 className="font-semibold">
                            Penjualan per kategori
                        </h2>
                        <p className="mb-3 text-sm">
                            Dari total {rupiah(total_revenue)}, sebelum refund.
                        </p>
                        {categories.length === 0 ? (
                            <EmptyState title="Belum ada penjualan" />
                        ) : (
                            <RankedBars
                                title="Penjualan per kategori"
                                rows={[...categories]
                                    .sort(
                                        (a, b) =>
                                            Number(b.revenue) -
                                            Number(a.revenue),
                                    )
                                    .map((c) => ({
                                        label: c.category,
                                        value: Math.max(Number(c.revenue), 0),
                                        shown: `${rupiah(c.revenue)} (${percent(c.share)})`,
                                    }))}
                            />
                        )}
                    </section>
                    <DataTable<CategoryMargin>
                        rows={categories}
                        rowKey={(c) => c.category}
                        empty={<EmptyState title="Belum ada penjualan" />}
                        columns={[
                            { header: 'Kategori', cell: (c) => c.category },
                            {
                                header: 'Terjual',
                                cell: (c) => c.quantity,
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Penjualan',
                                cell: (c) => rupiah(c.revenue),
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Bagian',
                                cell: (c) => percent(c.share),
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'HPP',
                                cell: (c) => rupiah(c.cost),
                                className:
                                    'hidden text-right tabular-nums md:table-cell',
                            },
                            {
                                header: 'Laba kotor',
                                cell: (c) => rupiah(c.profit),
                                className: 'text-right tabular-nums',
                            },
                            {
                                header: 'Margin',
                                cell: (c) => percent(c.margin),
                                className: 'text-right tabular-nums',
                            },
                        ]}
                    />
                </div>
            )}
        </AnalyticsFrame>
    );
}
