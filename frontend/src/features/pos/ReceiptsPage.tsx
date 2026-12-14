import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SearchInput } from '@/components/data/SearchInput';
import { Field, SelectField } from '@/components/form/Field';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { type HistoryFilter, useHistory, usePendingReversals } from './api';
import { PosGate } from './PosGate';
import { usePrintReceipt } from './Receipt';
import { orderState } from './status';

const states: [HistoryFilter['state'], string][] = [
    ['all', 'Semua'],
    ['paid', 'Sudah dibayar'],
    ['refunded', 'Direfund'],
    ['voided', 'Void'],
    ['cancelled', 'Dibatalkan'],
];

export default function ReceiptsPage() {
    return <PosGate>{(branch) => <History branchId={branch.id} />}</PosGate>;
}

function History({ branchId }: { branchId: number }) {
    const can = useCan();
    // Others see today, plus any day by exact number; the API enforces it.
    const allDates = can('sales.manage');
    const [filter, setFilter] = useState<HistoryFilter>({
        state: 'all',
        date_from: '',
        date_to: '',
        search: '',
        page: 1,
    });
    const set = (change: Partial<HistoryFilter>) =>
        setFilter((current) => ({ ...current, page: 1, ...change }));
    const query = useHistory(branchId, filter);
    const receipt = usePrintReceipt(branchId);

    return (
        <div className="flex-1 overflow-y-auto p-4 md:p-8">
            <h1 className="mb-1 text-2xl font-semibold">Riwayat transaksi</h1>
            <p className="mb-4 text-sm">
                {allDates
                    ? 'Semua transaksi cabang ini.'
                    : 'Transaksi hari ini. Untuk hari lain, cari nomor struk lengkap.'}
            </p>

            {can('sales.reverse') && <Waiting branchId={branchId} />}

            <div className="mb-4 flex flex-wrap items-end gap-3">
                <SearchInput
                    label="Cari nomor struk"
                    className=""
                    onSearch={(search) => set({ search })}
                />
                <div className="w-44">
                    <SelectField
                        label="Status"
                        value={filter.state}
                        onChange={(e) =>
                            set({
                                state: e.target.value as HistoryFilter['state'],
                            })
                        }
                    >
                        {states.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </SelectField>
                </div>
                {allDates && (
                    <>
                        <Field
                            label="Dari tanggal"
                            type="date"
                            value={filter.date_from}
                            onChange={(e) => set({ date_from: e.target.value })}
                        />
                        <Field
                            label="Sampai tanggal"
                            type="date"
                            value={filter.date_to}
                            onChange={(e) => set({ date_to: e.target.value })}
                        />
                    </>
                )}
            </div>

            <DataTable
                rows={query.data?.data}
                rowKey={(o) => o.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Tidak ada transaksi">
                        Ubah filter, atau mulai berjualan dari tab Jual.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Nomor',
                        cell: (o) => (
                            <>
                                <Link
                                    to={`/pos/bills/${o.id}`}
                                    className="link font-medium"
                                >
                                    {o.receipt_number ?? o.order_number}
                                </Link>
                                <div className="text-sm">
                                    {dateTime(o.paid_at ?? o.created_at)}
                                </div>
                            </>
                        ),
                    },
                    { header: 'Status', cell: (o) => orderState(o) },
                    {
                        header: 'Total',
                        className: 'text-right',
                        cell: (o) => rupiah(o.total),
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right',
                        cell: (o) =>
                            o.paid_at && (
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm"
                                    disabled={receipt.pending}
                                    onClick={() => receipt.print(o.id)}
                                >
                                    Cetak
                                </button>
                            ),
                    },
                ]}
            />
            <Pagination
                meta={query.data?.meta}
                onPage={(page) => set({ page })}
            />
            {receipt.paper}
        </div>
    );
}

/** Requests from cashiers that need a decision. */
function Waiting({ branchId }: { branchId: number }) {
    const pending = usePendingReversals(branchId, true).data ?? [];

    if (pending.length === 0) {
        return null;
    }

    return (
        <section
            aria-label="Menunggu persetujuan"
            className="border-warning rounded-box mb-6 border p-4"
        >
            <h2 className="mb-2 font-semibold">
                Menunggu persetujuan ({pending.length})
            </h2>
            <ul className="divide-base-300 divide-y">
                {pending.map((r) => (
                    <li
                        key={r.id}
                        className="flex flex-wrap items-center justify-between gap-2 py-2"
                    >
                        <span>
                            {r.type === 'void' ? 'Void' : 'Refund'}{' '}
                            {rupiah(r.amount)} · {r.requested_by} · {r.reason}
                        </span>
                        <Link
                            to={`/pos/bills/${r.order_id}`}
                            className="btn btn-sm"
                        >
                            Periksa {r.receipt_number}
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
