import type { OrderSummary } from './api';

export function orderState(
    order: Pick<OrderSummary, 'status' | 'payment_status'>,
): string {
    if (order.payment_status === 'unpaid') {
        return order.status === 'cancelled' ? 'Dibatalkan' : 'Belum dibayar';
    }

    return {
        paid: 'Lunas',
        partially_refunded: 'Refund sebagian',
        refunded: 'Direfund',
        voided: 'Void',
    }[order.payment_status];
}
