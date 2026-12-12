import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { Dialog } from '@/components/ui/Dialog';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { useCurrentSession } from '@/features/cash/api';
import { useBranchMenu } from '@/features/catalog/api';
import { ApiError, idempotencyKey } from '@/lib/api';
import { rupiah } from '@/lib/money';
import { toast } from '@/stores/toast';
import {
    type Order,
    type PaymentInput,
    useAddItems,
    useOrder,
    usePlaceOrder,
    useQuote,
    useTables,
} from './api';
import { type CartLine, lineBody, useCart } from './cart';
import { CartLines, OrderDetails, OrderExtras } from './CartPanel';
import { usable } from './DiscountInput';
import { ItemForm, type MenuProduct } from './ItemDialog';
import { LoyaltyPanel } from './LoyaltyPanel';
import { PaidDialog } from './PaidDialog';
import { PaymentForm } from './PaymentForm';
import { PosGate } from './PosGate';
import { ProductGrid } from './ProductGrid';
import { usePrintReceipt } from './Receipt';
import { Totals } from './Totals';

export default function SellPage() {
    const [params] = useSearchParams();
    const bill = Number(params.get('bill')) || null;

    return (
        <PosGate>
            {(branch) => (
                <Sell key={bill ?? 'new'} branchId={branch.id} billId={bill} />
            )}
        </PosGate>
    );
}

/** The first message of a refusal, which says what to fix. */
const reason = (error: unknown) =>
    error instanceof ApiError
        ? (Object.values(error.errors)[0]?.[0] ?? error.message)
        : (error as Error).message;

function Sell({
    branchId,
    billId,
}: {
    branchId: number;
    billId: number | null;
}) {
    const adding = billId !== null;
    const menu = useBranchMenu(branchId);
    const tables = useTables(branchId);
    const session = useCurrentSession(branchId);
    const bill = useOrder(branchId, billId);
    const actions = useCart(adding ? `bill:${billId}` : `branch:${branchId}`);
    const { cart } = actions;
    const navigate = useNavigate();

    const [editing, setEditing] = useState<{
        product: MenuProduct;
        line: CartLine | null;
    } | null>(null);
    const [sheet, setSheet] = useState(false);
    const [paying, setPaying] = useState(false);
    const [paid, setPaid] = useState<Order | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    // Points to spend on this payment; only ever sent while paying.
    const [redeem, setRedeem] = useState(0);

    const place = usePlaceOrder(branchId);
    const addItems = useAddItems(branchId, billId ?? 0);
    const receipt = usePrintReceipt(branchId);

    const type = adding ? bill.data?.type : cart.type;
    const discount = adding ? null : usable(cart.discount);
    const customerId = adding ? null : (cart.customer?.id ?? null);
    const points = paying && customerId ? redeem : 0;
    const quoteBody =
        cart.lines.length > 0 && type
            ? {
                  type,
                  items: lineBody(cart.lines),
                  discount,
                  customer_id: customerId,
                  redeem_points: points,
              }
            : null;
    const quote = useQuote(branchId, quoteBody);
    // The last figures stay on screen while new ones load, so nothing jumps;
    // only figures for this exact cart may be charged.
    const shown = quoteBody && !quote.isError ? quote.data : undefined;
    const totals = quote.isPlaceholderData ? undefined : shown;

    const body = (payments: PaymentInput[]) => ({
        uuid: cart.uuid,
        type: cart.type,
        dining_table_id: cart.type === 'dine_in' ? cart.tableId : null,
        customer_name: cart.customer ? null : cart.customerName.trim() || null,
        customer_id: cart.customer?.id ?? null,
        redeem_points: points,
        notes: cart.notes.trim() || null,
        items: lineBody(cart.lines),
        discount,
        expected_total: totals?.total,
        payments,
    });

    const pay = async (payments: PaymentInput[]) => {
        setFailure(null);

        try {
            const order = await place.mutateAsync({
                key: cart.uuid,
                body: body(payments),
            });
            setPaying(false);
            setRedeem(0);
            setSheet(false);
            actions.clear();
            setPaid(order);
        } catch (error) {
            setFailure(reason(error));
        }
    };

    const saveBill = async () => {
        try {
            const order = await place.mutateAsync({
                key: cart.uuid,
                body: body([]),
            });
            actions.clear();
            setSheet(false);
            toast.success(`Tagihan ${order.order_number} disimpan.`);
        } catch (error) {
            toast.error(reason(error));
        }
    };

    const addToBill = async () => {
        try {
            await addItems.mutateAsync({
                // Stable until it succeeds, so a retry cannot add twice.
                key: cart.uuid,
                items: lineBody(cart.lines),
            });
            actions.clear();
            toast.success('Item ditambahkan ke tagihan.');
            navigate(`/pos/bills/${billId}`);
        } catch (error) {
            toast.error(reason(error));
        }
    };

    if (menu.error || bill.error) {
        return (
            <ErrorState
                error={(menu.error ?? bill.error)!}
                onRetry={() => (menu.error ? menu : bill).refetch()}
            />
        );
    }

    if (!menu.data || (adding && !bill.data)) {
        return (
            <div className="p-4">
                <FormSkeleton />
            </div>
        );
    }

    const pick = (product: MenuProduct) => {
        const only = product.variants.filter((v) => v.is_available);
        const [variant] = only;

        // Nothing to choose: one tap puts it in the cart.
        if (
            only.length === 1 &&
            variant &&
            product.modifier_groups.length === 0
        ) {
            actions.add({
                id: idempotencyKey(),
                productId: product.id,
                variantId: variant.id,
                name: product.name,
                variantName: variant.name,
                modifierIds: [],
                modifierNames: [],
                quantity: 1,
                notes: '',
                discount: null,
            });
        } else {
            setEditing({ product, line: null });
        }
    };

    const count = cart.lines.reduce((sum, line) => sum + line.quantity, 0);
    const noSession = session.data === null;

    return (
        <div className="flex min-h-0 flex-1">
            <div className="min-w-0 flex-1 overflow-y-auto p-4 pb-24 md:pb-4">
                {noSession && !adding && (
                    <div role="alert" className="alert alert-warning mb-4">
                        <span>
                            Kas belum dibuka, jadi pembayaran belum bisa
                            diterima.{' '}
                            <Link to="/cash" className="link font-semibold">
                                Buka kas
                            </Link>
                        </span>
                    </div>
                )}
                <ProductGrid menu={menu.data} onPick={pick} />
            </div>

            <aside
                aria-label="Keranjang"
                className={`bg-base-100 border-base-300 flex-col md:static md:z-auto md:flex md:w-80 md:shrink-0 md:border-l xl:w-96 ${sheet ? 'fixed inset-0 z-30 flex' : 'hidden'}`}
            >
                <div className="flex items-center justify-between gap-2 px-4 pt-3">
                    <h2 className="font-semibold">
                        {adding
                            ? `Tambah ke ${bill.data!.order_number}`
                            : 'Pesanan baru'}
                    </h2>
                    <div className="flex gap-1">
                        {cart.lines.length > 0 && (
                            <button
                                type="button"
                                className="btn btn-ghost btn-sm"
                                onClick={actions.clear}
                            >
                                Kosongkan
                            </button>
                        )}
                        <button
                            type="button"
                            className="btn btn-sm md:hidden"
                            onClick={() => setSheet(false)}
                        >
                            Kembali ke menu
                        </button>
                    </div>
                </div>

                <div className="min-h-0 flex-1 overflow-y-auto px-4 py-3">
                    {adding ? (
                        <p className="text-sm">
                            Tagihan sekarang {rupiah(bill.data!.total)}.{' '}
                            <Link to={`/pos/bills/${billId}`} className="link">
                                Batal menambah
                            </Link>
                        </p>
                    ) : (
                        <OrderDetails
                            cart={cart}
                            actions={actions}
                            tables={tables.data ?? []}
                        />
                    )}
                    <CartLines
                        cart={cart}
                        actions={actions}
                        amounts={totals?.items}
                        onEdit={(line) => {
                            const product = menu.data.products.find(
                                (p) => p.id === line.productId,
                            );

                            if (product) {
                                setEditing({ product, line });
                            }
                        }}
                    />
                    {!adding && cart.lines.length > 0 && (
                        <OrderExtras cart={cart} actions={actions} />
                    )}
                </div>

                {cart.lines.length > 0 && (
                    <div className="border-base-300 flex flex-col gap-3 border-t p-4">
                        {quote.error && (
                            <p role="alert" className="text-error text-sm">
                                {reason(quote.error)}
                            </p>
                        )}
                        {shown?.shortages.map((shortage) => (
                            <p
                                key={shortage}
                                role="alert"
                                className="text-error text-sm"
                            >
                                {shortage}
                            </p>
                        ))}
                        {shown && (
                            <div className={totals ? '' : 'opacity-60'}>
                                {adding ? (
                                    <p className="flex justify-between gap-3 font-semibold tabular-nums">
                                        <span>Tambahan</span>
                                        <span>{rupiah(shown.total)}</span>
                                    </p>
                                ) : (
                                    <Totals amounts={shown} />
                                )}
                            </div>
                        )}

                        {adding ? (
                            <button
                                type="button"
                                className="btn btn-primary btn-lg"
                                disabled={
                                    !totals ||
                                    totals.shortages.length > 0 ||
                                    addItems.isPending
                                }
                                onClick={addToBill}
                            >
                                Tambahkan ke tagihan
                            </button>
                        ) : (
                            <div className="flex gap-2">
                                {shown?.allow_open_bill &&
                                    cart.type === 'dine_in' && (
                                        <button
                                            type="button"
                                            className="btn btn-lg"
                                            disabled={
                                                place.isPending ||
                                                !totals ||
                                                totals.shortages.length > 0
                                            }
                                            onClick={saveBill}
                                        >
                                            Simpan tagihan
                                        </button>
                                    )}
                                <button
                                    type="button"
                                    className="btn btn-primary btn-lg flex-1"
                                    disabled={
                                        !totals ||
                                        totals.shortages.length > 0 ||
                                        !session.data
                                    }
                                    onClick={() => {
                                        setFailure(null);
                                        setPaying(true);
                                    }}
                                >
                                    Bayar
                                </button>
                            </div>
                        )}
                    </div>
                )}
            </aside>

            {/* On a phone the cart is a sheet behind this bar. */}
            {!sheet && (
                <button
                    type="button"
                    className="btn btn-primary btn-lg fixed inset-x-3 bottom-3 z-20 justify-between md:hidden"
                    onClick={() => setSheet(true)}
                >
                    <span>Keranjang ({count})</span>
                    <span className="tabular-nums">
                        {shown ? rupiah(shown.total) : ''}
                    </span>
                </button>
            )}

            <Dialog
                open={editing !== null}
                title={editing?.product.name ?? ''}
                onClose={() => setEditing(null)}
            >
                {editing && (
                    <ItemForm
                        product={editing.product}
                        line={editing.line}
                        onSave={(line) => {
                            if (editing.line) {
                                actions.replace(line);
                            } else {
                                actions.add(line);
                            }

                            setEditing(null);
                        }}
                    />
                )}
            </Dialog>

            <Dialog
                open={paying}
                title="Pembayaran"
                onClose={() => {
                    setPaying(false);
                    setRedeem(0);
                }}
            >
                {shown?.loyalty && (
                    <LoyaltyPanel
                        loyalty={shown.loyalty}
                        redeem={redeem}
                        onRedeem={setRedeem}
                    />
                )}
                {totals && (
                    <PaymentForm
                        key={totals.total}
                        total={totals.total}
                        rounding={totals.cash_rounding}
                        pending={place.isPending}
                        error={failure}
                        onPay={pay}
                    />
                )}
            </Dialog>

            <PaidDialog
                order={paid}
                printing={receipt.pending}
                onPrint={receipt.print}
                onClose={() => setPaid(null)}
            />
            {receipt.paper}
        </div>
    );
}
