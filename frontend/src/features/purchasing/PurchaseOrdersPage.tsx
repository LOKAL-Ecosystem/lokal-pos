import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SelectField } from '@/components/form/Field';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { usePurchases } from './api';
import {
    BranchGate,
    PaymentBadge,
    PurchaseStatusBadge,
    PurchasingTabs,
} from './PurchasingLayout';

export default function PurchaseOrdersPage() {
    return (
        <BranchGate title="Pembelian">
            {(branch) => <Orders branchId={branch.id} />}
        </BranchGate>
    );
}

function Orders({ branchId }: { branchId: number }) {
    const [page, setPage] = useState(1);
    const [status, setStatus] = useState('');
    const query = usePurchases(branchId, { page, status });
    const add = (
        <Link to="/purchasing/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Pesanan baru
        </Link>
    );

    return (
        <>
            <PageHeader title="Pembelian" actions={add} />
            <PurchasingTabs />
            <div className="mb-4 w-full sm:w-56">
                <SelectField
                    label="Status"
                    value={status}
                    onChange={(e) => {
                        setStatus(e.target.value);
                        setPage(1);
                    }}
                >
                    <option value="">Semua</option>
                    <option value="draft">Draf</option>
                    <option value="ordered">Dipesan</option>
                    <option value="partially_received">
                        Diterima sebagian
                    </option>
                    <option value="received">Diterima</option>
                    <option value="cancelled">Dibatalkan</option>
                </SelectField>
            </div>
            <DataTable
                rows={query.data?.data}
                rowKey={(o) => o.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState
                        title="Belum ada pesanan pembelian"
                        action={add}
                    >
                        Buat pesanan ke pemasok, lalu catat barang yang datang.
                        Stok bertambah saat barang diterima.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Pesanan',
                        cell: (o) => (
                            <>
                                <Link
                                    to={`/purchasing/${o.id}`}
                                    className="link font-medium"
                                >
                                    {o.number}
                                </Link>
                                <span className="block text-sm">
                                    {o.supplier} · {dateTime(o.created_at)}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Status',
                        cell: (o) => <PurchaseStatusBadge status={o.status} />,
                    },
                    {
                        header: 'Pembayaran',
                        className: 'hidden sm:table-cell',
                        cell: (o) =>
                            o.status === 'draft' || o.status === 'cancelled' ? (
                                '-'
                            ) : (
                                <PaymentBadge status={o.payment_status} />
                            ),
                    },
                    {
                        header: 'Total',
                        className: 'text-right whitespace-nowrap tabular-nums',
                        cell: (o) => rupiah(o.total),
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
    );
}
