import { useState } from 'react';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { quantity } from '@/lib/quantity';
import { useInventory, useMovements } from './api';
import { BranchGate, StockTabs } from './StockLayout';

// Types that can occur today; sales and transfers join later.
const types = [
    ['manual_in', 'Stok masuk'],
    ['manual_out', 'Stok keluar'],
    ['waste', 'Terbuang'],
    ['expired', 'Kedaluwarsa'],
    ['adjustment', 'Penyesuaian'],
    ['opname', 'Stok opname'],
] as const;

export default function MovementsPage() {
    return (
        <BranchGate title="Kartu stok">
            {(branch) => <Movements branchId={branch.id} />}
        </BranchGate>
    );
}

function Movements({ branchId }: { branchId: number }) {
    const [filter, setFilter] = useState({
        page: 1,
        ingredient_id: null as number | null,
        type: '',
    });
    const query = useMovements(branchId, filter);
    const stock = useInventory(branchId);

    return (
        <>
            <PageHeader title="Kartu stok" />
            <StockTabs />
            <div className="mb-4 flex flex-wrap gap-3">
                <select
                    className="select w-full sm:w-56"
                    aria-label="Saring bahan"
                    value={filter.ingredient_id ?? ''}
                    onChange={(e) =>
                        setFilter({
                            ...filter,
                            page: 1,
                            ingredient_id: Number(e.target.value) || null,
                        })
                    }
                >
                    <option value="">Semua bahan</option>
                    {stock.data?.data.map((s) => (
                        <option key={s.ingredient_id} value={s.ingredient_id}>
                            {s.name}
                        </option>
                    ))}
                </select>
                <select
                    className="select w-full sm:w-56"
                    aria-label="Saring jenis"
                    value={filter.type}
                    onChange={(e) =>
                        setFilter({ ...filter, page: 1, type: e.target.value })
                    }
                >
                    <option value="">Semua jenis</option>
                    {types.map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </div>
            <DataTable
                rows={query.data?.data}
                rowKey={(m) => m.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={<EmptyState title="Belum ada pergerakan stok" />}
                columns={[
                    {
                        header: 'Bahan',
                        cell: (m) => (
                            <>
                                <div className="font-medium">
                                    {m.ingredient.name}
                                </div>
                                <div className="text-sm">
                                    {dateTime(m.occurred_at)}
                                </div>
                            </>
                        ),
                    },
                    {
                        header: 'Jenis',
                        cell: (m) => (
                            <>
                                {m.type_label}
                                {m.reason && (
                                    <div className="text-sm">{m.reason}</div>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Jumlah',
                        className: 'whitespace-nowrap tabular-nums',
                        cell: (m) => (
                            <span
                                className={
                                    Number(m.quantity) < 0
                                        ? 'text-error'
                                        : 'text-success'
                                }
                            >
                                {Number(m.quantity) > 0 && '+'}
                                {quantity(m.quantity, m.ingredient.unit)}
                            </span>
                        ),
                    },
                    {
                        header: 'Saldo',
                        className:
                            'hidden sm:table-cell whitespace-nowrap tabular-nums',
                        cell: (m) =>
                            quantity(m.balance_after, m.ingredient.unit),
                    },
                    {
                        header: 'Oleh',
                        className: 'hidden md:table-cell',
                        cell: (m) => m.user,
                    },
                ]}
            />
            <Pagination
                meta={query.data?.meta}
                onPage={(page) => setFilter({ ...filter, page })}
            />
        </>
    );
}
