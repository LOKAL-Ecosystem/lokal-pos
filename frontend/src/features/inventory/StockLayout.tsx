import type { ReactNode } from 'react';
import { NavLink } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';

export function StockTabs() {
    const can = useCan();
    const tabs = [
        ['/stock', 'Stok'],
        ['/stock/movements', 'Kartu stok'],
        ['/stock/transfers', 'Transfer'],
        ['/stock/adjustments', 'Penyesuaian'],
        ['/stock/opnames', 'Opname'],
        ...(can('catalog.manage') ? [['/stock/ingredients', 'Bahan baku']] : []),
    ] as [string, string][];

    return (
        <nav
            className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
            aria-label="Stok"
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

/** Stock belongs to a branch, so these screens need one chosen. */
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
                <StockTabs />
                <EmptyState title="Pilih satu cabang">
                    Stok dicatat per cabang. Pilih cabang di bagian atas
                    halaman.
                </EmptyState>
            </>
        );
    }

    // Keyed so that switching branch drops anything half typed.
    return <div key={branch.id}>{children(branch)}</div>;
}

const tones = {
    pending: ['badge-warning text-base-content', 'Menunggu'],
    counting: ['badge-info', 'Dihitung'],
    submitted: ['badge-warning text-base-content', 'Menunggu'],
    approved: ['badge-success', 'Disetujui'],
    shipped: ['badge-info', 'Dikirim'],
    received: ['badge-success', 'Diterima'],
    rejected: ['badge-error', 'Ditolak'],
    cancelled: ['badge-neutral', 'Dibatalkan'],
} as const;

export function DocumentStatus({ status }: { status: keyof typeof tones }) {
    const [tone, label] = tones[status];

    return (
        <span className={`badge badge-soft whitespace-nowrap ${tone}`}>
            {label}
        </span>
    );
}
