import { RankedBars } from '@/components/charts/RankedBars';
import { DataTable } from '@/components/data/DataTable';
import { EmptyState } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { type ProductMargin, useProductMargins } from './api';
import { AnalyticsFrame, percent } from './AnalyticsFrame';

const name = (p: ProductMargin) => `${p.product} (${p.variant})`;

export default function ProductsPage() {
    return (
        <AnalyticsFrame
            report="product-margin"
            label="Margin per produk"
            query={useProductMargins}
        >
            {({ products }, busy) => (
                <div className="flex flex-col gap-4">
                    <section
                        aria-label="Laba kotor per produk"
                        className={`border-base-300 bg-base-100 rounded-box border p-4 ${busy ? 'opacity-60' : ''}`}
                    >
                        <h2 className="font-semibold">Laba kotor per produk</h2>
                        <p className="mb-3 text-sm">
                            Sepuluh teratas. Dihitung sebelum refund.
                        </p>
                        {products.length === 0 ? (
                            <EmptyState title="Belum ada penjualan" />
                        ) : (
                            <RankedBars
                                title="Laba kotor per produk"
                                rows={products.slice(0, 10).map((p) => ({
                                    label: name(p),
                                    value: Math.max(Number(p.profit), 0),
                                    shown: rupiah(p.profit),
                                }))}
                            />
                        )}
                    </section>
                    <ProductTable products={products} />
                </div>
            )}
        </AnalyticsFrame>
    );
}

function ProductTable({ products }: { products: ProductMargin[] }) {
    return (
        <DataTable
            rows={products}
            rowKey={(p) => `${p.product}|${p.variant}|${p.category}`}
            empty={<EmptyState title="Belum ada penjualan" />}
            columns={[
                { header: 'Produk', cell: name },
                {
                    header: 'Kategori',
                    cell: (p) => p.category,
                    className: 'hidden md:table-cell',
                },
                {
                    header: 'Terjual',
                    cell: (p) => p.quantity,
                    className: 'text-right tabular-nums',
                },
                {
                    header: 'Penjualan',
                    cell: (p) => rupiah(p.revenue),
                    className: 'text-right tabular-nums',
                },
                {
                    header: 'HPP',
                    cell: (p) => rupiah(p.cost),
                    className: 'hidden text-right tabular-nums md:table-cell',
                },
                {
                    header: 'Laba kotor',
                    cell: (p) => rupiah(p.profit),
                    className: 'text-right tabular-nums',
                },
                {
                    header: 'Margin',
                    cell: (p) => percent(p.margin),
                    className: 'text-right tabular-nums',
                },
            ]}
        />
    );
}
