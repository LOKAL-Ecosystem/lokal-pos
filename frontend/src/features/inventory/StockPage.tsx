import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { SearchInput } from '@/components/data/SearchInput';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import {
    parseQuantity,
    quantity,
    quantityInput,
    quantityMessage,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import { type StockRow, useInventory, useSetMinimum } from './api';
import { BranchGate, StockTabs } from './StockLayout';

export default function StockPage() {
    return (
        <BranchGate title="Stok">
            {(branch) => <Stock branch={branch} />}
        </BranchGate>
    );
}

function Stock({ branch }: { branch: { id: number; name: string } }) {
    const can = useCan();
    const query = useInventory(branch.id);
    const [search, setSearch] = useState('');
    const [lowOnly, setLowOnly] = useState(false);

    const term = search.toLowerCase();
    const rows = query.data?.data.filter(
        (row) =>
            row.name.toLowerCase().includes(term) && (!lowOnly || row.is_low),
    );
    const lowCount = query.data?.meta.low_count ?? 0;

    const record = can('inventory.manage') && (
        <Link to="/stock/entry" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Catat stok
        </Link>
    );

    return (
        <>
            <PageHeader title={`Stok ${branch.name}`} actions={record} />
            <StockTabs />
            {query.data && (
                <p className="mb-4 text-sm">
                    Nilai persediaan{' '}
                    <strong className="tabular-nums">
                        {rupiah(query.data.meta.total_value)}
                    </strong>
                    {lowCount > 0 && ` · ${lowCount} bahan menipis`}
                </p>
            )}
            <div className="flex flex-wrap items-start gap-x-4">
                <SearchInput label="Cari bahan" onSearch={setSearch} />
                <label className="mb-4 flex min-h-10 cursor-pointer items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="checkbox checkbox-primary checkbox-sm"
                        checked={lowOnly}
                        onChange={(e) => setLowOnly(e.target.checked)}
                    />
                    Hanya yang menipis
                </label>
            </div>
            <DataTable
                rows={rows}
                rowKey={(row) => row.ingredient_id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState
                        title={
                            search || lowOnly
                                ? 'Tidak ada bahan yang cocok'
                                : 'Belum ada bahan baku'
                        }
                    >
                        {!search &&
                            !lowOnly &&
                            'Bahan baku ditambahkan oleh pemilik atau admin di tab Bahan baku.'}
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Bahan',
                        cell: (r) => (
                            <>
                                <div className="font-medium">{r.name}</div>
                                <div className="text-sm">{r.sku}</div>
                            </>
                        ),
                    },
                    {
                        header: 'Stok',
                        className: 'whitespace-nowrap tabular-nums',
                        cell: (r) => (
                            <>
                                {quantity(r.quantity, r.unit)}
                                {r.is_low && (
                                    <span className="badge badge-soft badge-error ml-2">
                                        Menipis
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Minimum',
                        cell: (r) =>
                            can('inventory.manage') ? (
                                <MinimumInput
                                    // Refilled after each save.
                                    key={r.minimum_quantity}
                                    branchId={branch.id}
                                    row={r}
                                />
                            ) : (
                                quantity(r.minimum_quantity, r.unit)
                            ),
                    },
                    {
                        header: 'Harga rata-rata',
                        className:
                            'hidden lg:table-cell whitespace-nowrap tabular-nums',
                        cell: (r) =>
                            Number(r.average_cost) === 0
                                ? '—'
                                : `${rupiah(r.average_cost)}/${r.unit}`,
                    },
                    {
                        header: 'Nilai',
                        className:
                            'hidden sm:table-cell whitespace-nowrap tabular-nums',
                        cell: (r) => rupiah(r.value),
                    },
                ]}
            />
        </>
    );
}

function MinimumInput({ branchId, row }: { branchId: number; row: StockRow }) {
    const save = useSetMinimum(branchId);
    const saved = quantityInput(row.minimum_quantity);
    const [value, setValue] = useState(saved);
    const parsed = parseQuantity(value);
    const changed = value !== saved;

    return (
        <form
            noValidate
            onSubmit={(event) => {
                event.preventDefault();

                if (changed && parsed !== null) {
                    save.mutate(
                        { id: row.ingredient_id, minimum: parsed },
                        {
                            onSuccess: () =>
                                toast.success('Stok minimum disimpan.'),
                        },
                    );
                }
            }}
        >
            <div className="flex items-center gap-2">
                <input
                    className={`input input-sm w-24 ${changed && parsed === null ? 'input-error' : ''}`}
                    inputMode="decimal"
                    aria-label={`Stok minimum ${row.name} (${row.unit})`}
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                />
                <span className="text-sm">{row.unit}</span>
                {changed && (
                    <button
                        type="submit"
                        className="btn btn-primary btn-sm"
                        disabled={parsed === null || save.isPending}
                    >
                        Simpan
                    </button>
                )}
            </div>
            {changed && parsed === null && (
                <p className="text-error mt-1 max-w-48 text-sm">
                    {quantityMessage}
                </p>
            )}
        </form>
    );
}
