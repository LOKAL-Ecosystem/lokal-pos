import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SearchInput } from '@/components/data/SearchInput';
import { useListState } from '@/components/data/useListState';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useCustomers } from './api';
import { CustomerForm } from './CustomerForm';
import { CustomerTabs } from './CustomersLayout';

export default function CustomersPage() {
    const can = useCan();
    const list = useListState();
    const [inactive, setInactive] = useState(false);
    const [adding, setAdding] = useState(false);
    const query = useCustomers(list.search, list.page, inactive);
    const add = (
        <button
            type="button"
            className="btn btn-primary"
            onClick={() => setAdding(true)}
        >
            <Plus className="size-4" aria-hidden />
            Tambah pelanggan
        </button>
    );

    return (
        <>
            <PageHeader title="Pelanggan" actions={add} />
            <CustomerTabs />
            <div className="flex flex-wrap items-start gap-x-4">
                <SearchInput
                    label="Cari nama atau telepon"
                    onSearch={list.setSearch}
                />
                {can('customers.manage') && (
                    <label className="mt-2 flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="checkbox checkbox-sm"
                            checked={inactive}
                            onChange={(e) => {
                                setInactive(e.target.checked);
                                list.setPage(1);
                            }}
                        />
                        Termasuk yang nonaktif
                    </label>
                )}
            </div>
            <DataTable
                rows={query.data?.data}
                rowKey={(c) => c.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState
                        title={
                            list.search
                                ? 'Tidak ada yang cocok'
                                : 'Belum ada pelanggan'
                        }
                        action={list.search ? undefined : add}
                    >
                        {list.search
                            ? 'Coba nama atau nomor telepon yang lain.'
                            : 'Daftarkan pelanggan supaya poin dan tingkat keanggotaannya tercatat.'}
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Pelanggan',
                        cell: (c) => (
                            <>
                                <Link
                                    to={`/customers/${c.id}`}
                                    className="link font-medium"
                                >
                                    {c.name}
                                </Link>
                                {!c.is_active && (
                                    <span className="badge badge-sm ml-2">
                                        Nonaktif
                                    </span>
                                )}
                                <span className="block text-sm">
                                    {c.phone ?? 'Tanpa telepon'}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Tingkat',
                        className: 'hidden sm:table-cell',
                        cell: (c) => c.level,
                    },
                    {
                        header: 'Poin',
                        className: 'text-right tabular-nums',
                        cell: (c) => c.points.toLocaleString('id-ID'),
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={list.setPage} />

            <Dialog
                open={adding}
                title="Tambah pelanggan"
                onClose={() => setAdding(false)}
            >
                <CustomerForm
                    customer={null}
                    onSaved={() => setAdding(false)}
                />
            </Dialog>
        </>
    );
}
