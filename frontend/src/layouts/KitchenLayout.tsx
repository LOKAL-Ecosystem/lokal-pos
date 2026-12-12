import { LayoutDashboard } from 'lucide-react';
import { Suspense } from 'react';
import { Link, Outlet } from 'react-router';
import { FormSkeleton } from '@/components/ui/States';
import { BranchSelector } from './BranchSelector';
import { NotificationBell } from './NotificationBell';
import { UserMenu } from './UserMenu';

/** The kitchen screen: no sidebar, the whole height for the queue. */
export function KitchenLayout() {
    return (
        <div className="flex h-dvh flex-col">
            <header className="border-base-300 flex items-center gap-3 border-b px-3 py-2">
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
