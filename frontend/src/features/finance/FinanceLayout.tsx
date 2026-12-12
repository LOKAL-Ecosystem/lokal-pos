import type { ReactNode } from 'react';
import { NavLink } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';

export function FinanceTabs() {
    const can = useCan();
    const tabs: [string, string][] = [
        ...(can('reports.view')
            ? ([
                  ['/finance', 'Arus kas'],
                  ['/finance/profit', 'Laba rugi'],
              ] as [string, string][])
            : []),
        ...(can('income.manage')
            ? ([['/finance/income', 'Pemasukan lain']] as [string, string][])
            : []),
    ];

    return (
        <nav
            className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
            aria-label="Keuangan"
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

/** Income is recorded per branch, so that screen needs one chosen. */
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
                <FinanceTabs />
                <EmptyState title="Pilih satu cabang">
                    Pemasukan dicatat per cabang. Pilih cabang di bagian atas
                    halaman.
                </EmptyState>
            </>
        );
    }

    // Keyed so that switching branch drops anything half typed.
    return <div key={branch.id}>{children(branch)}</div>;
}
