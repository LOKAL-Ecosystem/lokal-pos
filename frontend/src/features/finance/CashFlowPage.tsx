import { useState } from 'react';
import { DataTable } from '@/components/data/DataTable';
import { ExportMenu } from '@/components/data/ExportMenu';
import { defaultRange, RangeFilter } from '@/components/data/RangeFilter';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { methodNames } from '@/features/pos/api';
import { dayLabel } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { useSelectedBranch } from '@/stores/branch';
import { type CashFlow, useCashFlow } from './api';
import { FinanceTabs } from './FinanceLayout';

export default function CashFlowPage() {
    const branch = useSelectedBranch();
    const [range, setRange] = useState(defaultRange);
    const query = useCashFlow(branch?.id ?? null, range);

    return (
        <>
            <PageHeader title="Keuangan" />
            <FinanceTabs />
            <RangeFilter
                range={range}
                onChange={setRange}
                actions={
                    <ExportMenu
                        reports={[{ type: 'cash-flow', label: 'Arus kas' }]}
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
                <Figures data={query.data} perBranch={!branch} />
            )}
        </>
    );
}

function Figures({ data, perBranch }: { data: CashFlow; perBranch: boolean }) {
    const tiles = [
        ['Uang masuk', rupiah(data.inflows.total)],
        ['Uang keluar', rupiah(data.outflows.total)],
        ['Arus kas bersih', rupiah(data.net)],
    ];
    const incoming = [
        ['Penjualan', rupiah(data.inflows.sales)],
        ['Pemasukan lain', rupiah(data.inflows.other_income)],
    ];
    const outgoing = [
        ['Refund', rupiah(data.outflows.refunds)],
        ['Pembayaran ke pemasok', rupiah(data.outflows.supplier_payments)],
        ['Pengeluaran disetujui', rupiah(data.outflows.expenses)],
    ];

    return (
        <div className="flex flex-col gap-6">
            <dl
                aria-label="Ringkasan arus kas"
                className="grid grid-cols-1 gap-3 sm:grid-cols-3"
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
                <Breakdown title="Uang masuk" rows={incoming} />
                <Breakdown title="Uang keluar" rows={outgoing} />
            </div>
            <p className="text-sm">
                Pembelian bahan terhitung saat dibayar ke pemasok, bukan saat
                barang dipakai. Penjualan dihitung pada tanggal transaksinya,
                sama seperti laporan penjualan.
            </p>

            <section>
                <h2 className="mb-2 font-semibold">Penjualan per metode</h2>
                <DataTable
                    rows={data.inflows.payment_methods}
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
                <h2 className="mb-2 font-semibold">Per hari</h2>
                <DataTable
                    rows={data.daily}
                    rowKey={(d) => d.date}
                    empty={
                        <EmptyState title="Tidak ada uang bergerak">
                            Belum ada penjualan, pemasukan, atau pengeluaran
                            pada rentang ini.
                        </EmptyState>
                    }
                    columns={[
                        { header: 'Tanggal', cell: (d) => dayLabel(d.date) },
                        {
                            header: 'Masuk',
                            className: 'text-right tabular-nums',
                            cell: (d) => rupiah(d.inflow),
                        },
                        {
                            header: 'Keluar',
                            className: 'text-right tabular-nums',
                            cell: (d) => rupiah(d.outflow),
                        },
                        {
                            header: 'Bersih',
                            className:
                                'text-right tabular-nums whitespace-nowrap',
                            cell: (d) => rupiah(d.net),
                        },
                    ]}
                />
            </section>

            {perBranch && data.branches.length > 0 && (
                <section>
                    <h2 className="mb-2 font-semibold">Per cabang</h2>
                    <DataTable
                        rows={data.branches}
                        rowKey={(b) => b.name}
                        empty={<EmptyState title="Tidak ada data" />}
                        columns={[
                            { header: 'Cabang', cell: (b) => b.name },
                            {
                                header: 'Masuk',
                                className: 'text-right tabular-nums',
                                cell: (b) => rupiah(b.inflow),
                            },
                            {
                                header: 'Keluar',
                                className: 'text-right tabular-nums',
                                cell: (b) => rupiah(b.outflow),
                            },
                            {
                                header: 'Bersih',
                                className: 'text-right tabular-nums',
                                cell: (b) => rupiah(b.net),
                            },
                        ]}
                    />
                </section>
            )}
        </div>
    );
}

function Breakdown({ title, rows }: { title: string; rows: string[][] }) {
    return (
        <section>
            <h2 className="mb-2 font-semibold">{title}</h2>
            <dl className="border-base-300 rounded-box divide-base-300 divide-y border">
                {rows.map(([label, value]) => (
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
    );
}
