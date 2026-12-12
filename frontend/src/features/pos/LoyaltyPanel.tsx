import { rupiah } from '@/lib/money';
import type { Quote } from './api';

/** What the customer has, and how many points to spend on this payment. */
export function LoyaltyPanel({
    loyalty,
    redeem,
    onRedeem,
}: {
    loyalty: NonNullable<Quote['loyalty']>;
    redeem: number;
    onRedeem: (points: number) => void;
}) {
    const max = loyalty.max_redeemable;

    return (
        <section
            aria-label="Poin pelanggan"
            className="border-base-300 mb-4 flex flex-col gap-2 rounded-lg border p-3"
        >
            <p className="font-medium">
                {loyalty.customer.name} · {loyalty.level}
            </p>
            <p className="text-sm">
                Saldo {loyalty.balance.toLocaleString('id-ID')} poin. Dengan
                pembayaran ini mendapat {loyalty.points_to_earn} poin.
            </p>
            {max > 0 ? (
                <div className="flex items-center gap-2">
                    <label className="flex flex-1 flex-col gap-1 text-sm">
                        Tukar poin (maksimal {max})
                        <input
                            className="input w-full"
                            inputMode="numeric"
                            value={redeem === 0 ? '' : String(redeem)}
                            placeholder="0"
                            onChange={(e) => {
                                const value = Number(
                                    e.target.value.replace(/\D/g, ''),
                                );

                                onRedeem(Math.min(max, value || 0));
                            }}
                        />
                    </label>
                    <button
                        type="button"
                        className="btn mt-6 min-h-11"
                        onClick={() => onRedeem(max)}
                    >
                        Pakai maksimal
                    </button>
                </div>
            ) : (
                <p className="text-sm">Belum ada poin yang bisa ditukar.</p>
            )}
            {redeem > 0 && (
                <p className="text-sm font-medium">
                    Potongan poin {rupiah(loyalty.discount)}
                </p>
            )}
        </section>
    );
}
