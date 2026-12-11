import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { DataTable } from '@/components/data/DataTable';
import { Field } from '@/components/form/Field';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { methodNames, type PaymentMethod } from '@/features/pos/api';
import { api } from '@/lib/api';
import { rupiah } from '@/lib/money';
import { useSelectedBranch } from '@/stores/branch';

type Summary = {
    date_from: string;
    date_to: string;
    orders: number;
    gross_sales: string;
    discounts: string;
    refunds: string;
    refund_count: number;
    net_sales: string;
    average_order: string;
    service_charge: string;
    tax: string;
    collected: string;
    voided: number;
    cancelled: number;
    payment_methods: { method: PaymentMethod; amount: string }[];
    top_products: {
        product: string;
        variant: string;
        quantity: number;
        amount: string;
    }[];
    branches: { name: string; orders: number; collected: string }[];
};

/** Calendar date where the cafés are, whatever the device is set to. */
const dateIn = (daysAgo: number) =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(
        Date.now() - daysAgo * 86_400_000,
    );

const ranges = [
    ['Hari ini', 0, 0],
    ['Kemarin', 1, 1],
    ['7 hari', 6, 0],
] as const;

export function SalesDashboard() {
    const branch = useSelectedBranch();
    const [range, setRange] = useState(() => ({
        from: dateIn(0),
        to: dateIn(0),
    }));
    const valid = range.from !== '' && range.to >= range.from;
    const query = useQuery({
        queryKey: ['reports', 'summary', branch?.id ?? null, range],
        queryFn: async () => {
            const params = new URLSearchParams({
                date_from: range.from,
                date_to: range.to,
            });

            if (branch) {
                params.append('branch_ids[]', String(branch.id));
            }

            return (
                await api<{ data: Summary }>(
                    'GET',
                    `/dashboard/summary?${params}`,
                )
            ).data;
        },
        enabled: valid,
        placeholderData: keepPreviousData,
    });
    const data = query.data;

    return (
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-end gap-3">
                <div className="join" role="group" aria-label="Rentang cepat">
                    {ranges.map(([label, from, to]) => {
                        const active =
                            range.from === dateIn(from) &&
                            range.to === dateIn(to);

                        return (
                            <button
                                key={label}
                                type="button"
                                aria-pressed={active}
                                className={`btn join-item ${active ? 'btn-primary' : ''}`}
                                onClick={() =>
                                    setRange({
                                        from: dateIn(from),
                                        to: dateIn(to),
                                    })
                                }
                            >
                                {label}
                            </button>
                        );
                    })}
                </div>
                <Field
                    label="Dari tanggal"
                    type="date"
                    value={range.from}
                    onChange={(e) =>
                        setRange({ ...range, from: e.target.value })
                    }
                />
                <Field
                    label="Sampai tanggal"
                    type="date"
                    value={range.to}
                    error={valid ? undefined : 'Tidak boleh sebelum awal.'}
                    onChange={(e) => setRange({ ...range, to: e.target.value })}
                />
            </div>

            {query.error ? (
                <ErrorState
                    error={query.error}
                    onRetry={() => query.refetch()}
                />
            ) : !data ? (
                <FormSkeleton />
            ) : (
                <Figures data={data} perBranch={!branch} />
            )}
        </div>
    );
}

function Figures({ data, perBranch }: { data: Summary; perBranch: boolean }) {
    const tiles = [
        ['Penjualan bersih', rupiah(data.net_sales)],
        ['Transaksi', String(data.orders)],
        ['Rata-rata per transaksi', rupiah(data.average_order)],
        ['Uang diterima', rupiah(data.collected)],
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
                aria-label="Ringkasan"
                className="grid grid-cols-2 gap-3 lg:grid-cols-4"
            >
                {tiles.map(([label, value]) => (
                    <div
                        key={label}
                        className="border-base-300 bg-base-100 rounded-box border p-4"
                    >
                        <dt className="text-sm">{label}</dt>
                        <dd className="mt-1 text-xl font-semibold break-words sm:text-2xl">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="grid items-start gap-6 lg:grid-cols-2">
                <section>
                    <h2 className="mb-2 font-semibold">Rincian penjualan</h2>
                    <dl className="border-base-300 rounded-box divide-base-300 divide-y border">
                        {breakdown.map(([label, value]) => (
                            <div
                                key={label}
                                className="flex justify-between gap-3 px-4 py-2"
                            >
                                <dt>{label}</dt>
                                <dd className="tabular-nums">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section>
                    <h2 className="mb-2 font-semibold">Metode pembayaran</h2>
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
                </section>

                <section>
                    <h2 className="mb-2 font-semibold">
                        Produk terlaris (sebelum refund)
                    </h2>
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
                </section>

                {perBranch && (
                    <section>
                        <h2 className="mb-2 font-semibold">Per cabang</h2>
                        <DataTable
                            rows={data.branches}
                            rowKey={(b) => b.name}
                            empty={<EmptyState title="Belum ada penjualan" />}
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
                    </section>
                )}
            </div>
        </>
    );
}
