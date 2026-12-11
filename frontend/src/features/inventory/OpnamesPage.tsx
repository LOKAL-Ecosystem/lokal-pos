import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { useCan } from '@/lib/permissions';
import { useOpnames, useStartOpname } from './api';
import { BranchGate, DocumentStatus, StockTabs } from './StockLayout';

export default function OpnamesPage() {
    return (
        <BranchGate title="Stok opname">
            {(branch) => <Opnames branchId={branch.id} />}
        </BranchGate>
    );
}

function Opnames({ branchId }: { branchId: number }) {
    const can = useCan();
    const navigate = useNavigate();
    const [page, setPage] = useState(1);
    const query = useOpnames(branchId, page);
    const start = useStartOpname(branchId);

    const add = can('inventory.manage') && (
        <button
            type="button"
            className="btn btn-primary"
            disabled={start.isPending}
            onClick={() =>
                start.mutate(undefined, {
                    onSuccess: ({ data }) =>
                        navigate(`/stock/opnames/${data.id}`),
                })
            }
        >
            <Plus className="size-4" aria-hidden />
            Mulai opname
        </button>
    );

    return (
        <>
            <PageHeader title="Stok opname" actions={add} />
            <StockTabs />
            <DataTable
                rows={query.data?.data}
                rowKey={(o) => o.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada opname" action={add}>
                        Hitung stok fisik dan cocokkan dengan catatan.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Mulai',
                        cell: (o) => (
                            <Link
                                to={`/stock/opnames/${o.id}`}
                                className="link link-hover font-medium"
                            >
                                {dateTime(o.created_at)}
                            </Link>
                        ),
                    },
                    {
                        header: 'Oleh',
                        className: 'hidden sm:table-cell',
                        cell: (o) => o.started_by,
                    },
                    {
                        header: 'Bahan',
                        className: 'hidden sm:table-cell',
                        cell: (o) => o.items_count,
                    },
                    {
                        header: 'Status',
                        cell: (o) => <DocumentStatus status={o.status} />,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
    );
}
