import { Plus } from 'lucide-react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { type ModifierGroup, useModifierGroups } from './api';
import { CatalogTabs } from './CatalogTabs';

function rule({ min_select: min, max_select: max }: ModifierGroup) {
    if (min === 0) {
        return `Opsional, maks. ${max}`;
    }

    return min === max ? `Wajib pilih ${min}` : `Wajib ${min}–${max}`;
}

export default function ModifierGroupsPage() {
    const query = useModifierGroups();
    const add = (
        <Link to="/modifiers/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Tambah grup
        </Link>
    );

    return (
        <>
            <PageHeader title="Tambahan" actions={add} />
            <CatalogTabs />
            <DataTable
                rows={query.data}
                rowKey={(group) => group.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada grup tambahan" action={add}>
                        Misalnya pilihan gula, jenis susu, atau extra shot.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Grup',
                        cell: (g) => (
                            <>
                                <Link
                                    to={`/modifiers/${g.id}`}
                                    className="link link-hover font-medium"
                                >
                                    {g.name}
                                </Link>
                                <div className="text-sm">
                                    {g.modifiers.map((m) => m.name).join(', ')}
                                </div>
                            </>
                        ),
                    },
                    { header: 'Aturan', cell: rule },
                    {
                        header: 'Dipakai produk',
                        className: 'hidden sm:table-cell',
                        cell: (g) => g.products_count,
                    },
                ]}
            />
        </>
    );
}
