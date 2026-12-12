import { LayoutDashboard } from 'lucide-react';
import { Suspense } from 'react';
import { Link, NavLink, Outlet } from 'react-router';
import { FormSkeleton } from '@/components/ui/States';
import { BranchSelector } from './BranchSelector';
import { NotificationBell } from './NotificationBell';
import { UserMenu } from './UserMenu';

const tabs = [
    ['/pos', 'Jual'],
    ['/pos/bills', 'Tagihan'],
    ['/pos/receipts', 'Riwayat'],
    ['/pos/tables', 'Meja'],
] as const;

/** The cashier's screen: no sidebar, the whole height for selling. */
export function PosLayout() {
    return (
        <div className="flex h-dvh flex-col">
            <header className="border-base-300 flex flex-wrap items-center gap-x-3 border-b px-3 py-2">
                <Link
                    to="/"
                    className="btn btn-ghost btn-square"
                    aria-label="Menu utama"
                >
                    <LayoutDashboard className="size-5" aria-hidden />
                </Link>
                <div className="flex min-w-0 flex-1">
                    <BranchSelector />
                </div>
                <div className="order-last w-full md:order-none md:w-auto">
                    <nav className="tabs tabs-border" aria-label="Kasir">
                        {tabs.map(([to, label]) => (
                            <NavLink
                                key={to}
                                to={to}
                                end={to === '/pos'}
                                className={({ isActive }) =>
                                    `tab text-base-content min-h-11 flex-1 ${isActive ? 'tab-active font-semibold' : ''}`
                                }
                            >
                                {label}
                            </NavLink>
                        ))}
                    </nav>
                </div>
                <NotificationBell />
                <UserMenu />
            </header>
            <main className="flex min-h-0 flex-1 flex-col">
                <Suspense
                    fallback={
                        <div className="p-4">
                            <FormSkeleton />
                        </div>
                    }
                >
                    <Outlet />
                </Suspense>
            </main>
        </div>
    );
}
