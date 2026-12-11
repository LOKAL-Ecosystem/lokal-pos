import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { dateTime } from '@/lib/date';
import { toast } from '@/stores/toast';
import { methodNames, type ReceiptData, useReceipt } from './api';
import { orderTypes } from './cart';

const number = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
const amount = (value: string | number) => number.format(Number(value));

/**
 * Prints through the browser: the receipt is put beside the application, which
 * the print style hides (see theme.css).
 */
export function usePrintReceipt(branchId: number) {
    const receipt = useReceipt(branchId);
    const [data, setData] = useState<ReceiptData | null>(null);

    useEffect(() => {
        if (data) {
            window.print();
        }
    }, [data]);

    return {
        pending: receipt.isPending,
        print: async (orderId: number) => {
            try {
                // A new object each time, so printing again works.
                setData(await receipt.mutateAsync(orderId));
            } catch (error) {
                toast.error((error as Error).message);
            }
        },
        paper: data && createPortal(<Paper data={data} />, document.body),
    };
}

function Row({ left, right }: { left: string; right: string }) {
    return (
        <div className="flex justify-between gap-2">
            <span>{left}</span>
            <span className="whitespace-nowrap">{right}</span>
        </div>
    );
}

const rule = <hr className="my-1 border-t border-dashed border-black" />;

function Paper({ data }: { data: ReceiptData }) {
    const { order, branch } = data;
    const status = order.payment_status;
    const discount = Number(order.item_discount) + Number(order.order_discount);

    return (
        <div
            className="print-root"
            // The printable part of 58 mm and 80 mm rolls.
            style={{ width: data.paper_width === 58 ? '48mm' : '72mm' }}
        >
            <style>{'@page { margin: 0; }'}</style>
            <div className="text-center">
                <p className="font-bold">{data.business}</p>
                <p>{branch.name}</p>
                {branch.address && <p>{branch.address}</p>}
                {branch.phone && <p>{branch.phone}</p>}
                {data.header && (
                    <p className="whitespace-pre-line">{data.header}</p>
                )}
                {status === 'unpaid' && (
                    <p className="font-bold">TAGIHAN - BELUM DIBAYAR</p>
                )}
                {status === 'voided' && (
                    <p className="font-bold">VOID - TRANSAKSI DIBATALKAN</p>
                )}
                {(status === 'refunded' || status === 'partially_refunded') && (
                    <p className="font-bold">ADA PENGEMBALIAN DANA</p>
                )}
                {data.copy && <p className="font-bold">CETAK ULANG</p>}
            </div>
            {rule}
            <p>{order.receipt_number ?? order.order_number}</p>
            <p>{dateTime(order.paid_at ?? order.created_at)}</p>
            <p>Kasir: {order.cashier}</p>
            <p>
                {orderTypes.find(([type]) => type === order.type)?.[1]}
                {order.table && ` · ${order.table}`}
                {order.customer_name && ` · ${order.customer_name}`}
            </p>
            {rule}
            {order.items.map((item) => (
                <div key={item.id}>
                    <p>
                        {item.product_name} ({item.variant_name})
                    </p>
                    {item.modifiers.map((m, index) => (
                        <p key={index} className="pl-2">
                            + {m.name}
                        </p>
                    ))}
                    <Row
                        left={`${item.quantity} x ${amount(Number(item.gross_amount) / item.quantity)}`}
                        right={amount(item.gross_amount)}
                    />
                    {Number(item.discount) > 0 && (
                        <Row
                            left="Diskon item"
                            right={`-${amount(item.discount)}`}
                        />
                    )}
                </div>
            ))}
            {rule}
            <Row left="Subtotal" right={amount(order.gross_amount)} />
            {discount > 0 && (
                <Row left="Diskon" right={`-${amount(discount)}`} />
            )}
            {Number(order.service_charge) > 0 && (
                <Row left="Layanan" right={amount(order.service_charge)} />
            )}
            {Number(order.tax_amount) > 0 && (
                <Row
                    left={order.tax_inclusive ? 'Termasuk pajak' : 'Pajak'}
                    right={amount(order.tax_amount)}
                />
            )}
            {Number(order.rounding) !== 0 && (
                <Row left="Pembulatan" right={amount(order.rounding)} />
            )}
            <div className="text-[1.2em] font-bold">
                <Row left="TOTAL" right={amount(order.total)} />
            </div>
            {order.payments.map((payment, index) => (
                <div key={index}>
                    <Row
                        left={methodNames[payment.method]}
                        right={amount(payment.tendered ?? payment.amount)}
                    />
                    {Number(payment.change ?? 0) > 0 && (
                        <Row left="Kembali" right={amount(payment.change!)} />
                    )}
                </div>
            ))}
            {data.footer && (
                <>
                    {rule}
                    <p className="text-center whitespace-pre-line">
                        {data.footer}
                    </p>
                </>
            )}
        </div>
    );
}
