import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { useSessions } from './api';
import { CashGate, CashTabs, Difference } from './CashLayout';

export default function SessionsPage() {
    return (
        <CashGate title="Riwayat kas">
            {(branch) => <Sessions branchId={branch.id} />}
        </CashGate>
    );
}

function Sessions({ branchId }: { branchId: number }) {
    const [page, setPage] = useState(1);
    const query = useSessions(branchId, page);

    return (
        <>
            <PageHeader title="Riwayat kas" />
            <CashTabs />
            <DataTable
                rows={query.data?.data}
                rowKey={(s) => s.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Belum ada sesi kas">
                        Sesi muncul di sini setelah kas dibuka.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Dibuka',
                        cell: (s) => (
                            <>
                                <Link
                                    to={`/cash/sessions/${s.id}`}
                                    className="link link-hover font-medium"
                                >
                                    {dateTime(s.opened_at)}
                                </Link>
                                <div className="text-sm md:hidden">
                                    {s.cashier}
                                </div>
                            </>
                        ),
                    },
                    {
                        header: 'Kasir',
                        className: 'hidden md:table-cell',
                        cell: (s) => s.cashier,
                    },
                    {
                        header: 'Mesin',
                        className: 'hidden md:table-cell',
                        cell: (s) => s.register,
                    },
                    {
                        header: 'Hasil',
                        cell: (s) =>
                            s.difference === null ? (
                                <span className="badge badge-soft badge-info">
                                    Terbuka
                                </span>
                            ) : (
                                <Difference amount={s.difference} />
                            ),
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
    );
}
