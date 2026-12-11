import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { useOrders } from './api';
import { PosGate } from './PosGate';
import { usePrintReceipt } from './Receipt';

export default function ReceiptsPage() {
    return <PosGate>{(branch) => <Receipts branchId={branch.id} />}</PosGate>;
}

function Receipts({ branchId }: { branchId: number }) {
    const [page, setPage] = useState(1);
    const query = useOrders(branchId, 'paid', page);
    const receipt = usePrintReceipt(branchId);

    return (
        <div className="flex-1 overflow-y-auto p-4 md:p-8">
            <h1 className="mb-4 text-2xl font-semibold">Struk</h1>
            <DataTable
                rows={query.data?.data}
                rowKey={(o) => o.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada penjualan">
                        Struk yang sudah dibayar bisa dicetak ulang dari sini.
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
                                    {o.receipt_number}
                                </Link>
                                <div className="text-sm">
                                    {o.paid_at && dateTime(o.paid_at)}
                                </div>
                            </>
                        ),
                    },
                    {
                        header: 'Total',
                        className: 'text-right',
                        cell: (o) => rupiah(o.total),
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right',
                        cell: (o) => (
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
            <Pagination meta={query.data?.meta} onPage={setPage} />
            {receipt.paper}
        </div>
    );
}
