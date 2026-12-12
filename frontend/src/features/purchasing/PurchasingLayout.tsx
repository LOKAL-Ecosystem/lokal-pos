import type { ReactNode } from 'react';
import { NavLink } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useSelectedBranch } from '@/stores/branch';
import type { PurchaseStatus } from './api';

export function PurchasingTabs() {
    const tabs: [string, string][] = [
        ['/purchasing', 'Pesanan pembelian'],
        ['/purchasing/suppliers', 'Pemasok'],
    ];

    return (
        <nav
            className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
            aria-label="Pembelian"
        >
            {tabs.map(([to, label]) => (
                <NavLink
                    key={to}
                    to={to}
                    end
                    className={({ isActive }) =>
                        `tab text-base-content whitespace-nowrap ${isActive ? 'tab-active font-semibold' : ''}`
                    }
                >
                    {label}
                </NavLink>
            ))}
        </nav>
    );
}

/** Orders belong to a branch, so these screens need one chosen. */
export function BranchGate({
    title,
    children,
}: {
    title: string;
    children: (branch: { id: number; name: string }) => ReactNode;
}) {
    const branch = useSelectedBranch();

    if (!branch) {
        return (
            <>
                <PageHeader title={title} />
                <PurchasingTabs />
                <EmptyState title="Pilih satu cabang">
                    Pesanan pembelian dicatat per cabang. Pilih cabang di bagian
                    atas halaman.
                </EmptyState>
            </>
        );
    }

    // Keyed so that switching branch drops anything half typed.
    return <div key={branch.id}>{children(branch)}</div>;
}

const statuses: Record<PurchaseStatus, [string, string]> = {
    draft: ['badge-neutral', 'Draf'],
    ordered: ['badge-info', 'Dipesan'],
    partially_received: [
        'badge-warning text-base-content',
        'Diterima sebagian',
    ],
    received: ['badge-success', 'Diterima'],
    cancelled: ['badge-neutral', 'Dibatalkan'],
};

export function PurchaseStatusBadge({ status }: { status: PurchaseStatus }) {
    const [tone, label] = statuses[status];

    return (
        <span className={`badge badge-soft whitespace-nowrap ${tone}`}>
            {label}
        </span>
    );
}

const payments = {
    unpaid: ['badge-neutral', 'Belum dibayar'],
    partial: ['badge-warning text-base-content', 'Dibayar sebagian'],
    paid: ['badge-success', 'Lunas'],
} as const;

export function PaymentBadge({ status }: { status: keyof typeof payments }) {
    const [tone, label] = payments[status];

    return (
        <span className={`badge badge-soft whitespace-nowrap ${tone}`}>
            {label}
        </span>
    );
}

export const methodLabels: Record<string, string> = {
    cash: 'Tunai',
    qris: 'QRIS',
    bank_transfer: 'Transfer bank',
    card: 'Kartu',
    ewallet: 'E-wallet',
};
