import { rupiah } from '@/lib/money';

type Amounts = {
    gross_amount: string;
    item_discount: string;
    order_discount: string;
    service_charge: string;
    tax_amount: string;
    tax_inclusive: boolean;
    rounding?: string;
    total: string;
};

/** Server figures only; rows that are zero are left out. */
export function Totals({ amounts }: { amounts: Amounts }) {
    const discount =
        Number(amounts.item_discount) + Number(amounts.order_discount);
    const rows: [string, string][] = [['Subtotal', amounts.gross_amount]];

    if (discount > 0) {
        rows.push(['Diskon', String(-discount)]);
    }

    if (Number(amounts.service_charge) > 0) {
        rows.push(['Layanan', amounts.service_charge]);
    }

    if (Number(amounts.tax_amount) > 0) {
        rows.push([
            amounts.tax_inclusive ? 'Termasuk pajak' : 'Pajak',
            amounts.tax_amount,
        ]);
    }

    if (Number(amounts.rounding ?? 0) !== 0) {
        rows.push(['Pembulatan', amounts.rounding ?? '0']);
    }

    return (
        <dl className="flex flex-col gap-1 text-sm tabular-nums">
            {rows.map(([label, value]) => (
                <div key={label} className="flex justify-between gap-3">
                    <dt>{label}</dt>
                    <dd>{rupiah(value)}</dd>
                </div>
            ))}
            <div className="flex justify-between gap-3 text-lg font-semibold">
                <dt>Total</dt>
                <dd>{rupiah(amounts.total)}</dd>
            </div>
        </dl>
    );
}
