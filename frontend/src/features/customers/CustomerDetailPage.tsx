import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError, idempotencyKey } from '@/lib/api';
import { dateTime } from '@/lib/date';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import {
    type Customer,
    useAdjustPoints,
    useCustomer,
    useCustomerLoyalty,
    useCustomerOrders,
    useDeleteCustomer,
} from './api';
import { CustomerForm } from './CustomerForm';

export default function CustomerDetailPage() {
    const id = Number(useParams().id);
    const query = useCustomer(id);

    if (query.error) {
        return (
            <ErrorState error={query.error} onRetry={() => query.refetch()} />
        );
    }

    if (!query.data) {
        return <FormSkeleton />;
    }

    return <Detail customer={query.data} />;
}

function Detail({ customer }: { customer: Customer }) {
    const can = useCan();
    const manage = can('customers.manage');
    const navigate = useNavigate();
    const remove = useDeleteCustomer();
    const [editing, setEditing] = useState(false);
    const [adjusting, setAdjusting] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const actions = manage && (
        <div className="flex flex-wrap gap-2">
            <button
                type="button"
                className="btn"
                onClick={() => setAdjusting(true)}
            >
                Sesuaikan poin
            </button>
            <button
                type="button"
                className="btn"
                onClick={() => setEditing(true)}
            >
                Ubah
            </button>
            <button
                type="button"
                className="btn text-error"
                onClick={() => setDeleting(true)}
            >
                Hapus
            </button>
        </div>
    );

    const tiles = [
        ['Poin', customer.points.toLocaleString('id-ID')],
        ['Tingkat', customer.level],
        ['Total belanja', rupiah(customer.lifetime_spend ?? '0')],
    ];

    return (
        <>
            <PageHeader title={customer.name} actions={actions} />
            <p className="-mt-2 mb-4 text-sm">
                <Link to="/customers" className="link">
                    Semua pelanggan
                </Link>
                {' · '}
                {customer.phone ?? 'Tanpa telepon'}
                {customer.email && ` · ${customer.email}`}
                {!customer.is_active && ' · Nonaktif'}
            </p>

            <dl
                aria-label="Ringkasan pelanggan"
                className="mb-2 grid grid-cols-1 gap-3 sm:grid-cols-3"
            >
                {tiles.map(([label, value]) => (
                    <div
                        key={label}
                        className="border-base-300 bg-base-100 rounded-box border p-4"
                    >
                        <dt className="text-sm">{label}</dt>
                        <dd className="mt-1 text-xl font-semibold break-words sm:text-2xl">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>
            <p className="mb-6 text-sm">
                {customer.next_level
                    ? `Belanja ${rupiah(customer.next_level.remaining)} lagi untuk naik ke ${customer.next_level.name}. `
                    : 'Sudah di tingkat tertinggi. '}
                Poin didapat {customer.multiplier?.replace('.', ',')}× dari
                belanja.
                {customer.notes && ` Catatan: ${customer.notes}`}
            </p>

            {manage && (
                <div className="grid items-start gap-6 lg:grid-cols-2">
                    <Points id={customer.id} />
                    <Orders id={customer.id} />
                </div>
            )}

            <Dialog
                open={editing}
                title="Ubah pelanggan"
                onClose={() => setEditing(false)}
            >
                <CustomerForm
                    customer={customer}
                    onSaved={() => setEditing(false)}
                />
            </Dialog>
            <Dialog
                open={adjusting}
                title="Sesuaikan poin"
                onClose={() => setAdjusting(false)}
            >
                <AdjustForm
                    customer={customer}
                    onDone={() => setAdjusting(false)}
                />
            </Dialog>
            <ConfirmDialog
                open={deleting}
                title="Hapus pelanggan?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(false)}
                onConfirm={() =>
                    remove.mutate(customer.id, {
                        onSuccess: () => {
                            toast.success('Pelanggan dihapus.');
                            navigate('/customers');
                        },
                        onSettled: () => setDeleting(false),
                    })
                }
            >
                {customer.name} tidak muncul lagi di kasir. Riwayat penjualan
                dan poinnya tetap tercatat.
            </ConfirmDialog>
        </>
    );
}

function Points({ id }: { id: number }) {
    const [page, setPage] = useState(1);
    const query = useCustomerLoyalty(id, page);

    return (
        <section>
            <h2 className="mb-2 font-semibold">Riwayat poin</h2>
            <DataTable
                rows={query.data?.data}
                rowKey={(r) => r.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={<EmptyState title="Belum ada poin" />}
                columns={[
                    {
                        header: 'Keterangan',
                        cell: (r) => (
                            <>
                                <span className="font-medium">{r.label}</span>
                                <span className="block text-sm">
                                    {dateTime(r.created_at)}
                                    {r.receipt_number &&
                                        ` · ${r.receipt_number}`}
                                    {r.reason && ` · ${r.reason}`}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Poin',
                        className: 'text-right whitespace-nowrap tabular-nums',
                        cell: (r) => (r.points > 0 ? `+${r.points}` : r.points),
                    },
                    {
                        header: 'Saldo',
                        className: 'text-right tabular-nums',
                        cell: (r) => r.balance_after,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </section>
    );
}

function Orders({ id }: { id: number }) {
    const [page, setPage] = useState(1);
    const query = useCustomerOrders(id, page);

    return (
        <section>
            <h2 className="mb-2 font-semibold">Pesanan</h2>
            <DataTable
                rows={query.data?.data}
                rowKey={(o) => o.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={<EmptyState title="Belum ada pesanan" />}
                columns={[
                    {
                        header: 'Struk',
                        cell: (o) => (
                            <>
                                <span className="font-medium">
                                    {o.receipt_number}
                                </span>
                                <span className="block text-sm">
                                    {o.branch}
                                    {o.paid_at && ` · ${dateTime(o.paid_at)}`}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Total',
                        className: 'text-right whitespace-nowrap tabular-nums',
                        cell: (o) => rupiah(o.total),
                    },
                    {
                        header: 'Poin',
                        className: 'text-right whitespace-nowrap tabular-nums',
                        cell: (o) =>
                            `+${o.points_earned}${o.points_redeemed > 0 ? ` / -${o.points_redeemed}` : ''}`,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={setPage} />
        </section>
    );
}

function AdjustForm({
    customer,
    onDone,
}: {
    customer: Customer;
    onDone: () => void;
}) {
    const adjust = useAdjustPoints(customer.id);
    // One key per opened form: a double tap or a retry cannot adjust twice.
    const [key] = useState(() => idempotencyKey().slice(0, 32));
    const [points, setPoints] = useState('');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = () => {
        const found: Record<string, string> = {};
        const value = Number(points);

        if (!/^-?\d+$/.test(points) || value === 0) {
            found.points = 'Isi jumlah poin bulat, mis. 50 atau -20.';
        }

        if (reason.trim() === '') {
            found.reason = 'Alasan wajib diisi.';
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        adjust.mutate(
            { key, points: value, reason: reason.trim() },
            {
                onSuccess: () => {
                    toast.success('Poin disesuaikan.');
                    onDone();
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors({
                            points: error.errors.points?.[0] ?? error.message,
                            reason: error.errors.reason?.[0] ?? '',
                        });
                    }
                },
            },
        );
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <p className="text-sm">
                Saldo sekarang {customer.points} poin. Tulis angka negatif untuk
                mengurangi. Perubahan tercatat di log aktivitas.
            </p>
            <Field
                label="Tambah atau kurangi poin"
                inputMode="numeric"
                value={points}
                error={errors.points}
                autoFocus
                onChange={(e) => setPoints(e.target.value)}
            />
            <Field
                label="Alasan"
                value={reason}
                error={errors.reason}
                maxLength={150}
                onChange={(e) => setReason(e.target.value)}
            />
            <SubmitButton pending={adjust.isPending}>Simpan</SubmitButton>
        </form>
    );
}
