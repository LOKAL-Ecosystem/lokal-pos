import { Flag } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { orderTypes } from '@/features/pos/cart';
import { useNewArrivals } from '@/lib/motion';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import { useSelectedBranch } from '@/stores/branch';
import {
    type KitchenOrder,
    type KitchenStatus,
    useKitchenQueue,
    useMoveOrder,
    usePriority,
} from './api';

/** Minutes after which a customer is probably noticing the wait. */
const slowAfter = 10;
const lateAfter = 15;

const columns: {
    status: KitchenStatus;
    title: string;
    next: KitchenStatus;
    action: string;
    back?: [KitchenStatus, string];
}[] = [
    { status: 'confirmed', title: 'Baru', next: 'preparing', action: 'Mulai' },
    {
        status: 'preparing',
        title: 'Dibuat',
        next: 'ready',
        action: 'Siap',
        back: ['confirmed', 'Kembalikan'],
    },
    {
        status: 'ready',
        title: 'Siap diantar',
        next: 'completed',
        action: 'Sudah diantar',
        back: ['preparing', 'Kembalikan'],
    },
];

export default function KitchenPage() {
    const branch = useSelectedBranch();
    const can = useCan();

    if (!can('kitchen.operate')) {
        return (
            <EmptyState title="Anda tidak punya akses">
                Akun ini tidak memakai layar dapur.
            </EmptyState>
        );
    }

    if (!branch) {
        return (
            <EmptyState title="Pilih satu cabang">
                Dapur bekerja per cabang. Pilih cabang di bagian atas halaman.
            </EmptyState>
        );
    }

    return <Queue key={branch.id} branchId={branch.id} />;
}

function Queue({ branchId }: { branchId: number }) {
    const query = useKitchenQueue(branchId);
    const move = useMoveOrder(branchId);
    const priority = usePriority(branchId);
    const [, tick] = useState(0);

    // Waiting times move on without a refetch.
    useEffect(() => {
        const timer = setInterval(() => tick((n) => n + 1), 15_000);

        return () => clearInterval(timer);
    }, []);

    // The server's clock, so a tablet with the wrong time still shows true waits.
    const skew = useMemo(
        () => (query.data ? Date.parse(query.data.now) - Date.now() : 0),
        [query.data],
    );

    // A ticket that was not here a moment ago glows once, so it is not missed.
    const board = useRef<HTMLDivElement>(null);
    useNewArrivals(
        board,
        query.data?.data.map((order) => order.id),
    );

    if (query.error && !query.data) {
        return (
            <ErrorState error={query.error} onRetry={() => query.refetch()} />
        );
    }

    if (!query.data) {
        return (
            <div className="p-4">
                <FormSkeleton />
            </div>
        );
    }

    const orders = query.data.data;
    const advance = async (order: KitchenOrder, to: KitchenStatus) => {
        try {
            await move.mutateAsync({
                id: order.id,
                from: order.status,
                status: to,
            });
        } catch (error) {
            toast.error((error as Error).message);
        }
    };

    return (
        <div ref={board} className="flex-1 overflow-y-auto p-4 md:p-6">
            <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                <h1 className="text-2xl font-semibold">Dapur</h1>
                {query.isError && (
                    <p
                        role="status"
                        className="text-warning text-sm font-medium"
                    >
                        Tidak bisa memperbarui. Mencoba lagi…
                    </p>
                )}
            </div>

            {orders.length === 0 ? (
                <EmptyState title="Tidak ada pesanan">
                    Pesanan baru muncul di sini beberapa detik setelah masuk.
                </EmptyState>
            ) : (
                <div className="grid items-start gap-6 md:grid-cols-3">
                    {columns.map((column) => {
                        const list = orders.filter(
                            (o) => o.status === column.status,
                        );

                        return (
                            <section
                                key={column.status}
                                aria-label={column.title}
                                className="flex flex-col gap-3"
                            >
                                <h2 className="font-semibold">
                                    {column.title}{' '}
                                    <span className="font-normal">
                                        ({list.length})
                                    </span>
                                </h2>
                                {list.map((order) => (
                                    <Ticket
                                        key={order.id}
                                        order={order}
                                        skew={skew}
                                        column={column}
                                        busy={move.isPending}
                                        onMove={(to) => advance(order, to)}
                                        onPriority={() =>
                                            priority.mutate({
                                                id: order.id,
                                                priority: !order.priority,
                                            })
                                        }
                                    />
                                ))}
                            </section>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

function Ticket({
    order,
    skew,
    column,
    busy,
    onMove,
    onPriority,
}: {
    order: KitchenOrder;
    skew: number;
    column: (typeof columns)[number];
    busy: boolean;
    onMove: (to: KitchenStatus) => void;
    onPriority: () => void;
}) {
    const minutes = Math.max(
        0,
        Math.floor((Date.now() + skew - Date.parse(order.created_at)) / 60_000),
    );
    // Once handed to the counter the wait no longer grows.
    const slow = column.status !== 'ready' && minutes >= slowAfter;
    const late = column.status !== 'ready' && minutes >= lateAfter;
    const where = [order.table, order.customer_name]
        .filter(Boolean)
        .join(' · ');

    return (
        <article
            aria-label={where || order.order_number}
            data-ticket={order.id}
            className={`rounded-box border p-3 ${late ? 'border-error' : slow ? 'border-warning' : 'border-base-300'} bg-base-100`}
        >
            <header className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <h3 className="truncate text-lg font-semibold">
                        {where ||
                            order.order_number.split('-').slice(-2).join('-')}
                    </h3>
                    <p className="text-sm">
                        {orderTypes.find(([t]) => t === order.type)?.[1]} ·{' '}
                        {order.order_number}
                    </p>
                </div>
                <div className="text-right">
                    <p className="text-lg font-semibold tabular-nums">
                        {minutes} mnt
                    </p>
                    {late ? (
                        <p className="text-error text-sm font-medium">
                            Terlambat
                        </p>
                    ) : slow ? (
                        <p className="text-warning text-sm font-medium">
                            Cukup lama
                        </p>
                    ) : null}
                </div>
            </header>

            <div className="mt-1 flex flex-wrap gap-1">
                {order.priority && (
                    <span className="badge badge-warning">Prioritas</span>
                )}
                {!order.paid && (
                    <span className="badge badge-soft badge-neutral">
                        Belum dibayar
                    </span>
                )}
            </div>

            <ul className="my-3 flex flex-col gap-2" aria-label="Item">
                {order.items.map((item) => (
                    <li key={item.id}>
                        <p className="font-medium">
                            {item.quantity}× {item.product_name} (
                            {item.variant_name})
                        </p>
                        {item.modifiers.length > 0 && (
                            <p className="text-sm">
                                + {item.modifiers.join(', ')}
                            </p>
                        )}
                        {item.notes && (
                            <p className="text-sm italic">{item.notes}</p>
                        )}
                    </li>
                ))}
            </ul>
            {order.notes && (
                <p className="mb-3 text-sm italic">Catatan: {order.notes}</p>
            )}

            <div className="flex gap-2">
                <button
                    type="button"
                    className="btn btn-primary min-h-11 flex-1"
                    disabled={busy}
                    onClick={() => onMove(column.next)}
                >
                    {column.action}
                </button>
                {column.back && (
                    <button
                        type="button"
                        className="btn min-h-11"
                        disabled={busy}
                        onClick={() => onMove(column.back![0])}
                    >
                        {column.back[1]}
                    </button>
                )}
                <button
                    type="button"
                    className="btn btn-square min-h-11"
                    aria-label={
                        order.priority ? 'Cabut prioritas' : 'Jadikan prioritas'
                    }
                    aria-pressed={order.priority}
                    onClick={onPriority}
                >
                    <Flag
                        className={`size-4 ${order.priority ? 'fill-current' : ''}`}
                        aria-hidden
                    />
                </button>
            </div>
        </article>
    );
}
