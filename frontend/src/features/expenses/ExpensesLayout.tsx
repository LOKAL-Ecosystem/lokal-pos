import type { ReactNode } from 'react';
import { NavLink } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';
import type { ExpenseStatus } from './api';

export function ExpenseTabs() {
    const can = useCan();
    const tabs: [string, string][] = [
        ['/expenses', 'Pengeluaran'],
        ...(can('catalog.manage')
            ? ([['/expenses/categories', 'Kategori']] as [string, string][])
            : []),
    ];

    return (
        <nav
            className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
            aria-label="Pengeluaran"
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

/** Spending belongs to a branch, so these screens need one chosen. */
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
                <ExpenseTabs />
                <EmptyState title="Pilih satu cabang">
                    Pengeluaran dicatat per cabang. Pilih cabang di bagian atas
                    halaman.
                </EmptyState>
            </>
        );
    }

    // Keyed so that switching branch drops anything half typed.
    return <div key={branch.id}>{children(branch)}</div>;
}

const statuses: Record<ExpenseStatus, [string, string]> = {
    pending: ['badge-warning text-base-content', 'Menunggu'],
    approved: ['badge-success', 'Disetujui'],
    rejected: ['badge-error', 'Ditolak'],
};

export function ExpenseStatusBadge({ status }: { status: ExpenseStatus }) {
    const [tone, label] = statuses[status];

    return (
        <span className={`badge badge-soft whitespace-nowrap ${tone}`}>
            {label}
        </span>
    );
}
