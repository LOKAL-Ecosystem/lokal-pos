import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { useCan } from '@/lib/permissions';
import { useTransfers } from './api';
import { BranchGate, DocumentStatus, StockTabs } from './StockLayout';

export default function TransfersPage() {
    return (
        <BranchGate title="Transfer stok">
            {(branch) => <Transfers branchId={branch.id} />}
        </BranchGate>
    );
}

function Transfers({ branchId }: { branchId: number }) {
    const can = useCan();
    const [page, setPage] = useState(1);
    const query = useTransfers(branchId, page);
    const add = can('inventory.manage') && (
        <Link to="/stock/transfers/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Minta stok
        </Link>
    );

    return (
        <>
            <PageHeader title="Transfer stok" actions={add} />
            <StockTabs />
            <DataTable
                rows={query.data?.data}
                rowKey={(t) => t.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada transfer" action={add}>
                        Minta bahan dari cabang lain, atau lihat permintaan yang
                        masuk ke cabang ini.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Transfer',
                        cell: (t) => (
                            <>
                                <Link
                                    to={`/stock/transfers/${t.id}`}
                                    className="link link-hover font-medium"
                                >
                                    {t.from} → {t.to}
                                </Link>
                                <div className="text-sm">
                                    {dateTime(t.created_at)}
                                </div>
                            </>
                        ),
                    },
                    {
                        header: 'Arah',
                        className: 'hidden sm:table-cell',
                        cell: (t) =>
                            t.direction === 'incoming' ? 'Masuk' : 'Keluar',
                    },
                    {
                        header: 'Bahan',
                        className: 'hidden md:table-cell',
                        cell: (t) => t.items.length,
                    },
                    {
                        header: 'Status',
                        cell: (t) => <DocumentStatus status={t.status} />,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
    );
}
