import type { ReactNode } from 'react';
import { NavLink } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';

export function ScheduleTabs() {
    const can = useCan();
    const tabs: [string, string][] = [
        ['/schedule', 'Absen'],
        ...(can('shifts.manage')
            ? ([
                  ['/schedule/shifts', 'Jadwal shift'],
                  ['/schedule/attendance', 'Rekap absensi'],
              ] as [string, string][])
            : []),
    ];

    return (
        <nav
            className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
            aria-label="Jadwal dan absensi"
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

/** Shifts and attendance belong to a branch, so these screens need one chosen. */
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
                <ScheduleTabs />
                <EmptyState title="Pilih satu cabang">
                    Jadwal dan absensi dicatat per cabang. Pilih cabang di
                    bagian atas halaman.
                </EmptyState>
            </>
        );
    }

    // Keyed so that switching branch drops anything half typed.
    return <div key={branch.id}>{children(branch)}</div>;
}

/** Local calendar day as "2026-12-14", without a timezone shift. */
export function isoDay(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

export function addDays(day: string, days: number): string {
    const date = new Date(`${day}T12:00:00`);
    date.setDate(date.getDate() + days);

    return isoDay(date);
}

const dayName = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});

export const longDay = (day: string) =>
    dayName.format(new Date(`${day}T12:00:00`));
