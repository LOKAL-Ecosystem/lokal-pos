import { UserRound, X } from 'lucide-react';
import { useState } from 'react';
import { Dialog } from '@/components/ui/Dialog';
import { type Customer, useCustomers } from './api';
import { CustomerForm } from './CustomerForm';

export type Picked = { id: number; name: string };

/** Attaches a customer to the order being built; also registers a new one. */
export function CustomerPicker({
    value,
    onChange,
}: {
    value: Picked | null;
    onChange: (customer: Picked | null) => void;
}) {
    const [open, setOpen] = useState(false);

    const choose = (customer: Customer) => {
        onChange({ id: customer.id, name: customer.name });
        setOpen(false);
    };

    return (
        <>
            {value ? (
                <div className="border-base-300 flex items-center gap-2 rounded-lg border px-3 py-2">
                    <UserRound className="size-4 shrink-0" aria-hidden />
                    <span className="min-w-0 flex-1 truncate font-medium">
                        {value.name}
                    </span>
                    <button
                        type="button"
                        className="btn btn-ghost btn-square btn-sm"
                        aria-label="Lepas pelanggan"
                        onClick={() => onChange(null)}
                    >
                        <X className="size-4" aria-hidden />
                    </button>
                </div>
            ) : (
                <button
                    type="button"
                    className="btn min-h-11 w-full justify-start"
                    onClick={() => setOpen(true)}
                >
                    <UserRound className="size-4" aria-hidden />
                    Pilih pelanggan
                </button>
            )}
            <Dialog
                open={open}
                title="Pilih pelanggan"
                onClose={() => setOpen(false)}
            >
                {open && <Search onPick={choose} />}
            </Dialog>
        </>
    );
}

function Search({ onPick }: { onPick: (customer: Customer) => void }) {
    const [search, setSearch] = useState('');
    const [adding, setAdding] = useState(false);
    const query = useCustomers(search.trim(), 1);

    if (adding) {
        return (
            <div className="flex flex-col gap-3">
                <CustomerForm
                    customer={null}
                    initialName={search.trim()}
                    onSaved={onPick}
                />
                <button
                    type="button"
                    className="btn btn-ghost"
                    onClick={() => setAdding(false)}
                >
                    Kembali ke pencarian
                </button>
            </div>
        );
    }

    const rows = query.data?.data ?? [];

    return (
        <div className="flex flex-col gap-3">
            <input
                className="input w-full"
                aria-label="Cari pelanggan"
                placeholder="Nama atau nomor telepon"
                value={search}
                autoFocus
                onChange={(e) => setSearch(e.target.value)}
            />
            {query.error ? (
                <p role="alert" className="text-error text-sm">
                    Pelanggan tidak bisa dimuat.
                </p>
            ) : (
                <ul
                    aria-label="Hasil pencarian"
                    className="flex max-h-72 flex-col overflow-y-auto"
                >
                    {rows.map((customer) => (
                        <li key={customer.id}>
                            <button
                                type="button"
                                className="hover:bg-base-200 flex min-h-11 w-full items-center justify-between gap-3 rounded-lg px-2 py-2 text-left"
                                onClick={() => onPick(customer)}
                            >
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {customer.name}
                                    </span>
                                    <span className="block text-sm">
                                        {customer.phone ?? 'Tanpa telepon'}
                                    </span>
                                </span>
                                <span className="text-sm whitespace-nowrap">
                                    {customer.level} ·{' '}
                                    {customer.points.toLocaleString('id-ID')}{' '}
                                    poin
                                </span>
                            </button>
                        </li>
                    ))}
                    {query.data && rows.length === 0 && (
                        <li className="px-2 py-3 text-sm">
                            Tidak ada pelanggan yang cocok.
                        </li>
                    )}
                </ul>
            )}
            <button
                type="button"
                className="btn min-h-11"
                onClick={() => setAdding(true)}
            >
                Daftarkan pelanggan baru
            </button>
        </div>
    );
}
