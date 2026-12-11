import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SearchInput } from '@/components/data/SearchInput';
import { useListState } from '@/components/data/useListState';
import { StatusBadge } from '@/components/ui/Badge';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { roleLabels } from '@/lib/roles';
import { useSelectedBranch } from '@/stores/branch';
import { useAccounts } from './api';

export default function UsersPage() {
    const can = useCan();

    return can('users.manage') ? (
        <AccountList />
    ) : (
        <ErrorState error={new Error('Anda tidak punya akses.')} />
    );
}

function AccountList() {
    const can = useCan();
    const branch = useSelectedBranch();
    const list = useListState(branch?.id);
    const query = useAccounts({
        search: list.search,
        page: list.page,
        branch_id: branch?.id ?? null,
    });

    return (
        <>
            <PageHeader title="Pengguna" />
            <p className="mb-4 max-w-prose text-sm">
                Akun baru dibuat dari halaman{' '}
                <Link to="/employees" className="link">
                    karyawan
                </Link>
                . Pilih nama untuk mengubah peran atau menonaktifkan akun.
            </p>
            <SearchInput
                label="Cari nama atau email"
                onSearch={list.setSearch}
            />
            <DataTable
                rows={query.data?.data}
                rowKey={(account) => account.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={<EmptyState title="Tidak ada akun yang cocok" />}
                columns={[
                    {
                        header: 'Nama',
                        cell: (a) => (
                            <>
                                {a.employee_id && can('employees.view') ? (
                                    <Link
                                        to={`/employees/${a.employee_id}`}
                                        className="link link-hover font-medium"
                                    >
                                        {a.name}
                                    </Link>
                                ) : (
                                    <span className="font-medium">
                                        {a.name}
                                    </span>
                                )}
                                <div className="text-sm break-all">
                                    {a.email}
                                </div>
                            </>
                        ),
                    },
                    {
                        header: 'Peran',
                        cell: (a) => (a.role ? roleLabels[a.role] : '—'),
                    },
                    {
                        header: 'Status',
                        cell: (a) => <StatusBadge active={a.is_active} />,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={list.setPage} />
        </>
    );
}
