import type { ReactNode } from 'react';
import { NavLink } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';

export function CashTabs() {
    const can = useCan();
    const tabs = [
        ['/cash', 'Sesi saya'],
        ['/cash/sessions', 'Riwayat'],
        ...(can('cash.manage') ? [['/cash/registers', 'Mesin kasir']] : []),
    ] as [string, string][];

    return (
        <nav className="tabs tabs-border mb-4" aria-label="Kas">
            {tabs.map(([to, label]) => (
                <NavLink
                    key={to}
                    to={to}
                    end
                    className={({ isActive }) =>
                        `tab text-base-content ${isActive ? 'tab-active font-semibold' : ''}`
                    }
                >
                    {label}
                </NavLink>
            ))}
        </nav>
    );
}

/** A drawer stands in one branch, so these screens need one chosen. */
export function CashGate({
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
                <CashTabs />
                <EmptyState title="Pilih satu cabang">
                    Kas dicatat per cabang. Pilih cabang di bagian atas
                    halaman.
                </EmptyState>
            </>
        );
    }

    // Keyed so that switching branch drops anything half typed.
    return <div key={branch.id}>{children(branch)}</div>;
}

/** Short, over or exact; for display, the server does the arithmetic. */
export function Difference({ amount }: { amount: string }) {
    const value = Number(amount);
    const [tone, text] =
        value === 0
            ? ['badge-success', 'Pas']
            : value < 0
              ? ['badge-error', `Kurang ${rupiah(String(-value))}`]
              : ['badge-warning text-base-content', `Lebih ${rupiah(amount)}`];

    return (
        <span className={`badge badge-soft whitespace-nowrap ${tone}`}>
            {text}
        </span>
    );
}
