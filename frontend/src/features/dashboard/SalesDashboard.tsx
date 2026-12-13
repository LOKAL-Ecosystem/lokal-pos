import { TrendingDown, TrendingUp } from 'lucide-react';
import { useRef, useState } from 'react';
import { ColumnChart } from '@/components/charts/ColumnChart';
import { ChartCard } from '@/components/charts/ChartCard';
import { LineChart } from '@/components/charts/LineChart';
import { RankedBars } from '@/components/charts/RankedBars';
import { DataTable } from '@/components/data/DataTable';
import { ExportMenu } from '@/components/data/ExportMenu';
import {
    dateIn,
    isValidRange,
    RangeFilter,
} from '@/components/data/RangeFilter';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { methodNames } from '@/features/pos/api';
import { dayLabel, shortDay } from '@/lib/date';
import { useStaggerIn } from '@/lib/motion';
import { rupiah } from '@/lib/money';
import { useSelectedBranch } from '@/stores/branch';
import {
    previousRange,
    usePeakHours,
    useSalesTrend,
    useSummary,
    type PeakHour,
    type Summary,
    type TrendDay,
} from './api';

const quick = [
    ['Hari ini', 0, 0],
    ['Kemarin', 1, 1],
    ['7 hari', 6, 0],
    ['30 hari', 29, 0],
] as const;

/** Pastel tiles for the headline figures, beside the white cards below. */
const tints = ['tint-teal', 'tint-rose', 'tint-orange', 'tint-coral'];

export function SalesDashboard() {
    const branch = useSelectedBranch();
    const [range, setRange] = useState(() => ({
        from: dateIn(0),
        to: dateIn(0),
    }));
    const before = previousRange(range);
    const id = branch?.id ?? null;

    const summary = useSummary(id, range);
    const earlier = useSummary(id, before);
    const trend = useSalesTrend(id, range);
    const earlierTrend = useSalesTrend(id, before);
    const hours = usePeakHours(id, range);

    return (
        <div className="flex flex-col gap-6">
            <RangeFilter
                range={range}
                onChange={setRange}
                quick={quick}
                spaced={false}
                actions={
                    <ExportMenu
                        reports={[
                            {
                                type: 'sales-summary',
                                label: 'Ringkasan penjualan',
                            },
                            {
                                type: 'sales-trend',
                                label: 'Penjualan per hari',
                            },
                        ]}
                        range={range}
                        branchId={id}
                    />
                }
            />

            {!isValidRange(range) ? null : summary.error ? (
                <ErrorState
                    error={summary.error}
                    onRetry={() => summary.refetch()}
                />
            ) : !summary.data ? (
                <FormSkeleton />
            ) : (
                <Figures
                    data={summary.data}
                    earlier={earlier.data}
                    trend={trend.data?.days}
                    earlierTrend={earlierTrend.data?.days}
                    hours={hours.data?.hours}
                    busy={summary.isPlaceholderData}
                    perBranch={!branch}
                />
            )}
        </div>
    );
}

/** How this period compares with the one before it. Up is good for every figure here. */
function Delta({
    current,
    previous,
}: {
    current: number;
    previous: number | undefined;
}) {
    if (previous === undefined) {
        return null;
    }

    // Nothing to compare against: a percentage of zero says nothing.
    if (previous === 0) {
        return null;
    }

    const change = ((current - previous) / previous) * 100;
    const Icon = change < 0 ? TrendingDown : TrendingUp;
    const shown = `${change > 0 ? '+' : ''}${change.toFixed(1).replace('.', ',')}%`;

    return (
        <p
            className={`mt-1 flex items-center gap-1 text-sm ${
                change < 0 ? 'text-error' : change > 0 ? 'text-success' : ''
            }`}
        >
            <Icon aria-hidden="true" className="size-4 shrink-0" />
            <span>{shown} dari periode sebelumnya</span>
        </p>
    );
}

function Figures({
    data,
    earlier,
    trend,
    earlierTrend,
    hours,
    busy,
    perBranch,
}: {
    data: Summary;
    earlier: Summary | undefined;
    trend: TrendDay[] | undefined;
    earlierTrend: TrendDay[] | undefined;
    hours: PeakHour[] | undefined;
    busy: boolean;
    perBranch: boolean;
}) {
    // The headline tiles rise in once, when the first numbers land.
    const tilesRef = useRef<HTMLDListElement>(null);
    useStaggerIn(tilesRef, '[data-tile]', true);

    const tiles: [string, string, number, number | undefined][] = [
        [
            'Penjualan bersih',
            rupiah(data.net_sales),
            Number(data.net_sales),
            earlier ? Number(earlier.net_sales) : undefined,
        ],
        ['Transaksi', String(data.orders), data.orders, earlier?.orders],
        [
            'Rata-rata per transaksi',
            rupiah(data.average_order),
            Number(data.average_order),
            earlier ? Number(earlier.average_order) : undefined,
        ],
        [
            'Uang diterima',
            rupiah(data.collected),
            Number(data.collected),
            earlier ? Number(earlier.collected) : undefined,
        ],
    ];
    const breakdown = [
        ['Penjualan kotor', rupiah(data.gross_sales)],
        ['Diskon', rupiah(data.discounts)],
        [`Refund (${data.refund_count})`, rupiah(data.refunds)],
        ['Penjualan bersih', rupiah(data.net_sales)],
        ['Biaya layanan', rupiah(data.service_charge)],
        ['Pajak', rupiah(data.tax)],
        ['Transaksi di-void', String(data.voided)],
        ['Pesanan dibatalkan', String(data.cancelled)],
    ];

    return (
        <>
            <dl
                ref={tilesRef}
                aria-label="Ringkasan"
                className={`grid grid-cols-2 gap-3 lg:grid-cols-4 ${busy ? 'opacity-60' : ''}`}
            >
                {tiles.map(([label, value, current, previous], index) => (
                    <div
                        key={label}
                        data-tile
                        className={`tint-card p-5 ${tints[index % tints.length]}`}
                    >
                        <dt className="text-sm">{label}</dt>
                        <dd className="mt-1 text-xl font-medium break-words sm:text-2xl">
                            {value}
                        </dd>
                        <Delta current={current} previous={previous} />
                    </div>
                ))}
            </dl>

            {trend && trend.length > 1 && (
                <TrendCard days={trend} earlier={earlierTrend} busy={busy} />
            )}

            <div className="grid items-start gap-6 lg:grid-cols-2">
                {hours && <HoursCard hours={hours} busy={busy} />}

                <section className="border-base-300 bg-base-100 rounded-box border p-4">
                    <h2 className="mb-2 font-semibold">Rincian penjualan</h2>
                    <dl className="divide-base-300 divide-y">
                        {breakdown.map(([label, value]) => (
                            <div
                                key={label}
                                className="flex justify-between gap-3 py-2"
                            >
                                <dt>{label}</dt>
                                <dd className="tabular-nums">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <ChartCard
                    title="Metode pembayaran"
                    busy={busy}
                    chart={
                        data.payment_methods.length === 0 ? (
                            <EmptyState title="Belum ada pembayaran" />
                        ) : (
                            <RankedBars
                                title="Metode pembayaran"
                                rows={[...data.payment_methods]
                                    .sort(
                                        (a, b) =>
                                            Number(b.amount) - Number(a.amount),
                                    )
                                    .map((m) => ({
                                        label: methodNames[m.method],
                                        value: Math.max(Number(m.amount), 0),
                                        shown: rupiah(m.amount),
                                    }))}
                            />
                        )
                    }
                    table={
                        <DataTable
                            rows={data.payment_methods}
                            rowKey={(m) => m.method}
                            empty={<EmptyState title="Belum ada pembayaran" />}
                            columns={[
                                {
                                    header: 'Metode',
                                    cell: (m) => methodNames[m.method],
                                },
                                {
                                    header: 'Jumlah',
                                    className: 'text-right tabular-nums',
                                    cell: (m) => rupiah(m.amount),
                                },
                            ]}
                        />
                    }
                />

                <ChartCard
                    title="Produk terlaris"
                    note="Dihitung sebelum refund."
                    busy={busy}
                    chart={
                        data.top_products.length === 0 ? (
                            <EmptyState title="Belum ada penjualan" />
                        ) : (
                            <RankedBars
                                title="Produk terlaris"
                                rows={data.top_products.map((p) => ({
                                    label: `${p.product} (${p.variant})`,
                                    value: p.quantity,
                                    shown: `${p.quantity} terjual`,
                                }))}
                            />
                        )
                    }
                    table={
                        <DataTable
                            rows={data.top_products}
                            rowKey={(p) => `${p.product} ${p.variant}`}
                            empty={<EmptyState title="Belum ada penjualan" />}
                            columns={[
                                {
                                    header: 'Produk',
                                    cell: (p) => `${p.product} (${p.variant})`,
                                },
                                {
                                    header: 'Terjual',
                                    className: 'text-right tabular-nums',
                                    cell: (p) => p.quantity,
                                },
                                {
                                    header: 'Nilai',
                                    className: 'text-right tabular-nums',
                                    cell: (p) => rupiah(p.amount),
                                },
                            ]}
                        />
                    }
                />

                {perBranch && (
                    <ChartCard
                        title="Per cabang"
                        busy={busy}
                        chart={
                            data.branches.length === 0 ? (
                                <EmptyState title="Belum ada penjualan" />
                            ) : (
                                <RankedBars
                                    title="Penjualan per cabang"
                                    rows={data.branches.map((b) => ({
                                        label: b.name,
                                        value: Number(b.collected),
                                        shown: rupiah(b.collected),
                                    }))}
                                />
                            )
                        }
                        table={
                            <DataTable
                                rows={data.branches}
                                rowKey={(b) => b.name}
                                empty={
                                    <EmptyState title="Belum ada penjualan" />
                                }
                                columns={[
                                    { header: 'Cabang', cell: (b) => b.name },
                                    {
                                        header: 'Transaksi',
                                        className: 'text-right tabular-nums',
                                        cell: (b) => b.orders,
                                    },
                                    {
                                        header: 'Diterima',
                                        className: 'text-right tabular-nums',
                                        cell: (b) => rupiah(b.collected),
                                    },
                                ]}
                            />
                        }
                    />
                )}
            </div>
        </>
    );
}

function TrendCard({
    days,
    earlier,
    busy,
}: {
    days: TrendDay[];
    earlier: TrendDay[] | undefined;
    busy: boolean;
}) {
    // Compared day for day: the first day of this period with the first of the last.
    const aligned = earlier && earlier.length === days.length;

    return (
        <ChartCard
            title="Penjualan bersih per hari"
            busy={busy}
            chart={
                <LineChart
                    title="Penjualan bersih per hari"
                    previousName="Periode sebelumnya"
                    format={rupiah2}
                    describe={(p) => p.label}
                    points={days.map((d, i) => ({
                        label: shortDay(d.date),
                        value: Number(d.net_sales),
                        previous: aligned
                            ? Number(earlier[i]!.net_sales)
                            : undefined,
                    }))}
                />
            }
            table={
                <DataTable
                    rows={days}
                    rowKey={(d) => d.date}
                    empty={<EmptyState title="Belum ada penjualan" />}
                    columns={[
                        { header: 'Tanggal', cell: (d) => dayLabel(d.date) },
                        {
                            header: 'Transaksi',
                            className: 'text-right tabular-nums',
                            cell: (d) => d.orders,
                        },
                        {
                            header: 'Penjualan bersih',
                            className: 'text-right tabular-nums',
                            cell: (d) => rupiah(d.net_sales),
                        },
                        ...(aligned
                            ? [
                                  {
                                      header: 'Periode sebelumnya',
                                      className: 'text-right tabular-nums',
                                      cell: (d: TrendDay) =>
                                          rupiah(
                                              earlier[days.indexOf(d)]!
                                                  .net_sales,
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                />
            }
        />
    );
}

const rupiah2 = (value: number) => rupiah(String(value));

const hourName = (hour: number) => String(hour).padStart(2, '0');

function HoursCard({ hours, busy }: { hours: PeakHour[]; busy: boolean }) {
    const total = hours.reduce((sum, h) => sum + h.orders, 0);

    return (
        <ChartCard
            title="Jam ramai"
            note="Transaksi menurut jam pembayaran."
            busy={busy}
            chart={
                total === 0 ? (
                    <EmptyState title="Belum ada transaksi" />
                ) : (
                    <ColumnChart
                        title="Transaksi per jam"
                        unit="transaksi"
                        describe={(c) => `Pukul ${c.label}.00–${c.label}.59`}
                        columns={hours.map((h) => ({
                            label: hourName(h.hour),
                            value: h.orders,
                        }))}
                    />
                )
            }
            table={
                <DataTable
                    rows={hours.filter((h) => h.orders > 0)}
                    rowKey={(h) => h.hour}
                    empty={<EmptyState title="Belum ada transaksi" />}
                    columns={[
                        {
                            header: 'Jam',
                            cell: (h) => `${hourName(h.hour)}.00`,
                        },
                        {
                            header: 'Transaksi',
                            className: 'text-right tabular-nums',
                            cell: (h) => h.orders,
                        },
                        {
                            header: 'Diterima',
                            className: 'text-right tabular-nums',
                            cell: (h) => rupiah(h.collected),
                        },
                    ]}
                />
            }
        />
    );
}
