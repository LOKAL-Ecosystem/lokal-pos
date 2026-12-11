import { Link } from 'react-router';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { dateTime } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { useOrders } from './api';
import { PosGate } from './PosGate';

export default function BillsPage() {
    return <PosGate>{(branch) => <Bills branchId={branch.id} />}</PosGate>;
}

function Bills({ branchId }: { branchId: number }) {
    const query = useOrders(branchId, 'unpaid');

    return (
        <div className="flex-1 overflow-y-auto p-4 md:p-8">
            <h1 className="mb-4 text-2xl font-semibold">Tagihan terbuka</h1>
            {query.error ? (
                <ErrorState
                    error={query.error}
                    onRetry={() => query.refetch()}
                />
            ) : !query.data ? (
                <FormSkeleton />
            ) : query.data.data.length === 0 ? (
                <EmptyState title="Tidak ada tagihan terbuka">
                    Pesanan dine-in yang disimpan tanpa dibayar muncul di sini.
                </EmptyState>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {query.data.data.map((order) => (
                        <li key={order.id}>
                            <Link
                                to={`/pos/bills/${order.id}`}
                                className="border-base-300 rounded-box hover:border-primary flex h-full flex-col gap-1 border p-4"
                            >
                                <span className="text-lg font-semibold">
                                    {[order.table, order.customer_name]
                                        .filter(Boolean)
                                        .join(' · ') || order.order_number}
                                </span>
                                <span className="text-sm">
                                    {order.order_number} · {order.quantity} item
                                </span>
                                <span className="text-sm">
                                    {dateTime(order.created_at)} ·{' '}
                                    {order.cashier}
                                </span>
                                <span className="mt-1 font-semibold tabular-nums">
                                    {rupiah(order.total)}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
