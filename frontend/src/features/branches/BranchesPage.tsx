import { Plus } from 'lucide-react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SearchInput } from '@/components/data/SearchInput';
import { useListState } from '@/components/data/useListState';
import { StatusBadge } from '@/components/ui/Badge';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useBranches } from './api';

export default function BranchesPage() {
    const can = useCan();
    const list = useListState();
    const query = useBranches({ search: list.search, page: list.page });

    const add = can('branches.create') && (
        <Link to="/branches/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Tambah cabang
        </Link>
    );

    return (
        <>
            <PageHeader title="Cabang" actions={add} />
            <SearchInput
                label="Cari nama atau kode"
                onSearch={list.setSearch}
            />
            <DataTable
                rows={query.data?.data}
                rowKey={(branch) => branch.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState
                        title={
                            list.search
                                ? 'Tidak ada cabang yang cocok'
                                : 'Belum ada cabang'
                        }
                        action={!list.search && add}
                    />
                }
                columns={[
                    {
                        header: 'Cabang',
                        cell: (b) => (
                            <>
                                <Link
                                    to={`/branches/${b.id}`}
                                    className="link link-hover font-medium"
                                >
                                    {b.name}
                                </Link>
                                <div className="text-sm">{b.code}</div>
                            </>
                        ),
                    },
                    {
                        header: 'Manajer',
                        className: 'hidden md:table-cell',
                        cell: (b) => b.manager?.name ?? '—',
                    },
                    {
                        header: 'Pajak',
                        className: 'hidden sm:table-cell',
                        cell: (b) => `${Number(b.tax_rate)}%`,
                    },
                    {
                        header: 'Layanan',
                        className: 'hidden sm:table-cell',
                        cell: (b) => `${Number(b.service_charge_rate)}%`,
                    },
                    {
                        header: 'Status',
                        cell: (b) => <StatusBadge active={b.is_active} />,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={list.setPage} />
        </>
    );
}
