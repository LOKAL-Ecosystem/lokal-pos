import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { useCan } from '@/lib/permissions';
import { useAdjustments } from './api';
import { BranchGate, DocumentStatus, StockTabs } from './StockLayout';

export default function AdjustmentsPage() {
    return (
        <BranchGate title="Penyesuaian">
            {(branch) => <Adjustments branchId={branch.id} />}
        </BranchGate>
    );
}

function Adjustments({ branchId }: { branchId: number }) {
    const can = useCan();
    const [page, setPage] = useState(1);
    const query = useAdjustments(branchId, page);
    const add = can('inventory.manage') && (
        <Link to="/stock/adjustments/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Ajukan penyesuaian
        </Link>
    );

    return (
        <>
            <PageHeader title="Penyesuaian" actions={add} />
            <StockTabs />
            <DataTable
                rows={query.data?.data}
                rowKey={(a) => a.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada penyesuaian" action={add}>
                        Untuk mengoreksi stok dengan persetujuan orang kedua.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Alasan',
                        cell: (a) => (
                            <>
                                <Link
                                    to={`/stock/adjustments/${a.id}`}
                                    className="link link-hover font-medium"
                                >
                                    {a.reason}
                                </Link>
                                <div className="text-sm">
                                    {dateTime(a.created_at)}
                                </div>
                            </>
                        ),
                    },
                    {
                        header: 'Diajukan oleh',
                        className: 'hidden sm:table-cell',
                        cell: (a) => a.requested_by,
                    },
                    {
                        header: 'Bahan',
                        className: 'hidden md:table-cell',
                        cell: (a) => a.items.length,
                    },
                    {
                        header: 'Status',
                        cell: (a) => <DocumentStatus status={a.status} />,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
    );
}
