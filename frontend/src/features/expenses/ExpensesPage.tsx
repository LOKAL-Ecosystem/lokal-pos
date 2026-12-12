import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SelectField } from '@/components/form/Field';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dayLabel } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { useExpenses } from './api';
import { BranchGate, ExpenseStatusBadge, ExpenseTabs } from './ExpensesLayout';

export default function ExpensesPage() {
    return (
        <BranchGate title="Pengeluaran">
            {(branch) => <Expenses branchId={branch.id} />}
        </BranchGate>
    );
}

function Expenses({ branchId }: { branchId: number }) {
    const [page, setPage] = useState(1);
    const [status, setStatus] = useState('');
    const query = useExpenses(branchId, { page, status });
    const add = (
        <Link to="/expenses/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Catat pengeluaran
        </Link>
    );

    return (
        <>
            <PageHeader title="Pengeluaran" actions={add} />
            <ExpenseTabs />
            <div className="mb-4 w-full sm:w-56">
                <SelectField
                    label="Status"
                    value={status}
                    onChange={(e) => {
                        setStatus(e.target.value);
                        setPage(1);
                    }}
                >
                    <option value="">Semua</option>
                    <option value="pending">Menunggu</option>
                    <option value="approved">Disetujui</option>
                    <option value="rejected">Ditolak</option>
                </SelectField>
            </div>
            <DataTable
                rows={query.data?.data}
                rowKey={(e) => e.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada pengeluaran" action={add}>
                        Catat biaya operasional seperti listrik, sewa, dan
                        perawatan. Pengeluaran dihitung di laporan setelah
                        disetujui. Pembelian bahan dicatat di menu Pembelian.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Pengeluaran',
                        cell: (e) => (
                            <>
                                <Link
                                    to={`/expenses/${e.id}`}
                                    className="link font-medium"
                                >
                                    {e.description}
                                </Link>
                                <span className="block text-sm">
                                    {e.category} · {dayLabel(e.expense_date)}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Status',
                        cell: (e) => <ExpenseStatusBadge status={e.status} />,
                    },
                    {
                        header: 'Jumlah',
                        className: 'text-right whitespace-nowrap tabular-nums',
                        cell: (e) => rupiah(e.amount),
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
    );
}
