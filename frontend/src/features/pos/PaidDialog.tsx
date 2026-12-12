import { Printer } from 'lucide-react';
import { Dialog } from '@/components/ui/Dialog';
import { rupiah } from '@/lib/money';
import type { Order } from './api';

/** The sale is recorded; what is left is the change and the paper. */
export function PaidDialog({
    order,
    printing,
    onPrint,
    onClose,
}: {
    order: Order | null;
    printing: boolean;
    onPrint: (id: number) => void;
    onClose: () => void;
}) {
    const change = order?.payments.find((p) => p.method === 'cash')?.change;

    return (
        <Dialog
            open={order !== null}
            title="Pembayaran diterima"
            onClose={onClose}
        >
            {order && (
                <div className="flex flex-col gap-4">
                    <p className="text-sm">
                        {order.receipt_number} · {rupiah(order.total)}
                    </p>
                    {order.loyalty &&
                        (order.loyalty.points_earned > 0 ||
                            order.loyalty.points_redeemed > 0) && (
                            <p className="text-sm">
                                {order.loyalty.points_redeemed > 0 &&
                                    `Poin dipakai ${order.loyalty.points_redeemed}. `}
                                {order.loyalty.points_earned > 0 &&
                                    `Poin didapat ${order.loyalty.points_earned}.`}
                            </p>
                        )}
                    {change !== undefined && change !== null && (
                        <p className="text-3xl font-semibold tabular-nums">
                            Kembalian {rupiah(change)}
                        </p>
                    )}
                    <div className="flex gap-2">
                        <button
                            type="button"
                            className="btn min-h-11 flex-1"
                            disabled={printing}
                            onClick={() => onPrint(order.id)}
                        >
                            <Printer className="size-4" aria-hidden />
                            Cetak struk
                        </button>
                        <button
                            type="button"
                            className="btn btn-primary min-h-11 flex-1"
                            autoFocus
                            onClick={onClose}
                        >
                            Selesai
                        </button>
                    </div>
                </div>
            )}
        </Dialog>
    );
}
