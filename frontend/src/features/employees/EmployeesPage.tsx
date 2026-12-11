import { Plus } from 'lucide-react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SearchInput } from '@/components/data/SearchInput';
import { useListState } from '@/components/data/useListState';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { roleLabels } from '@/lib/roles';
import { useSelectedBranch } from '@/stores/branch';
import { useEmployees } from './api';

export default function EmployeesPage() {
    const can = useCan();
    const branch = useSelectedBranch();
    const list = useListState(branch?.id);
    const query = useEmployees({
        search: list.search,
        page: list.page,
        branch_id: branch?.id ?? null,
    });

    const add = can('employees.manage') && (
        <Link to="/employees/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Tambah karyawan
        </Link>
    );

    return (
        <>
            <PageHeader title="Karyawan" actions={add} />
            <SearchInput
                label="Cari nama atau kode"
                onSearch={list.setSearch}
            />
            <DataTable
                rows={query.data?.data}
                rowKey={(employee) => employee.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState
                        title={
                            list.search
                                ? 'Tidak ada karyawan yang cocok'
                                : branch
                                  ? `Belum ada karyawan di ${branch.name}`
                                  : 'Belum ada karyawan'
                        }
                        action={!list.search && add}
                    />
                }
                columns={[
                    {
                        header: 'Nama',
                        cell: (e) => (
                            <>
                                <Link
                                    to={`/employees/${e.id}`}
                                    className="link link-hover font-medium"
                                >
                                    {e.name}
                                </Link>
                                {e.code && (
                                    <div className="text-sm">{e.code}</div>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Cabang',
                        cell: (e) =>
                            e.branches.map((b) => b.name).join(', ') || '—',
                    },
                    {
                        header: 'Peran',
                        className: 'hidden sm:table-cell',
                        cell: (e) =>
                            e.account?.role
                                ? roleLabels[e.account.role]
                                : 'Tanpa akun',
                    },
                    {
                        header: 'Telepon',
                        className: 'hidden md:table-cell',
                        cell: (e) => e.phone ?? '—',
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={list.setPage} />
        </>
    );
}
