import { Menu, PanelLeftClose, PanelLeftOpen, X } from 'lucide-react';
import { Suspense, useEffect, useRef, useState } from 'react';
import { NavLink, Outlet, useLocation } from 'react-router';
import { BrandMark } from '@/components/ui/BrandMark';
import { FormSkeleton } from '@/components/ui/States';
import { useMe } from '@/features/auth/api';
import { useRouteEntrance } from '@/lib/motion';
import { useCan } from '@/lib/permissions';
import { useUiStore } from '@/stores/ui';
import { BranchSelector } from './BranchSelector';
import { navigation } from './navigation';
import { NotificationBell } from './NotificationBell';
import { UserMenu } from './UserMenu';

function Navigation({ collapsed }: { collapsed: boolean }) {
    const can = useCan();

    return (
        <nav aria-label="Utama">
            <ul className="menu w-full gap-1 p-2">
                {navigation
                    .filter(
                        (item) =>
                            item.permissions.length === 0 ||
                            can(...item.permissions),
                    )
                    .map((item) => (
                        <li key={item.to}>
                            <NavLink
                                to={item.to}
                                end={item.to === '/'}
                                title={collapsed ? item.label : undefined}
                                className={({ isActive }) =>
                                    `min-h-11 content-center items-center ${collapsed ? 'justify-center' : ''} ${isActive ? 'bg-primary text-primary-content' : ''}`
                                }
                            >
                                <item.icon className="size-5" aria-hidden />
                                <span className={collapsed ? 'sr-only' : ''}>
                                    {item.label}
                                </span>
                            </NavLink>
                        </li>
                    ))}
            </ul>
        </nav>
    );
}

function Brand({ collapsed }: { collapsed: boolean }) {
    const { data: me } = useMe();

    return (
        <div
            className={`border-base-300 flex h-16 items-center gap-2 border-b px-4 ${collapsed ? 'justify-center' : ''}`}
        >
            <BrandMark />
            <div className={collapsed ? 'sr-only' : 'min-w-0'}>
                <p className="leading-tight font-medium">Lokal POS</p>
                <p className="truncate text-xs">{me?.organization.name}</p>
            </div>
        </div>
    );
}

export function DashboardLayout() {
    const collapsed = useUiStore((s) => s.sidebarCollapsed);
    const toggle = useUiStore((s) => s.toggleSidebar);
    const [mobileOpen, setMobileOpen] = useState(false);
    const { pathname } = useLocation();
    const page = useRef<HTMLDivElement>(null);
    useRouteEntrance(page, pathname);

    // Following a link closes the mobile drawer.
    useEffect(() => setMobileOpen(false), [pathname]);

    return (
        <div className="flex min-h-dvh">
            <aside
                className={`border-base-300 bg-base-200 sticky top-0 hidden h-dvh shrink-0 flex-col border-r lg:flex ${collapsed ? 'w-18' : 'w-60'}`}
            >
                <Brand collapsed={collapsed} />
                <div className="flex-1 overflow-y-auto">
                    <Navigation collapsed={collapsed} />
                </div>
                <button
                    type="button"
                    className={`btn btn-ghost m-2 ${collapsed ? '' : 'justify-start'}`}
                    onClick={toggle}
                    aria-label={collapsed ? 'Lebarkan menu' : 'Ciutkan menu'}
                >
                    {collapsed ? (
                        <PanelLeftOpen className="size-5" aria-hidden />
                    ) : (
                        <>
                            <PanelLeftClose className="size-5" aria-hidden />
                            Ciutkan
                        </>
                    )}
                </button>
            </aside>

            {mobileOpen && (
                <div
                    className="fixed inset-0 z-40 lg:hidden"
                    onKeyDown={(e) =>
                        e.key === 'Escape' && setMobileOpen(false)
                    }
                >
                    <button
                        type="button"
                        className="absolute inset-0 bg-black/40"
                        aria-label="Tutup menu"
                        tabIndex={-1}
                        onClick={() => setMobileOpen(false)}
                    />
                    <aside className="bg-base-200 relative flex h-full w-64 flex-col shadow-xl">
                        <button
                            type="button"
                            className="btn btn-ghost btn-square absolute top-3 right-2"
                            aria-label="Tutup menu"
                            autoFocus
                            onClick={() => setMobileOpen(false)}
                        >
                            <X className="size-5" aria-hidden />
                        </button>
                        <Brand collapsed={false} />
                        <Navigation collapsed={false} />
                    </aside>
                </div>
            )}

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="border-base-300 bg-base-100 sticky top-0 z-20 flex h-16 items-center gap-2 border-b px-4">
                    <button
                        type="button"
                        className="btn btn-ghost btn-square lg:hidden"
                        aria-label="Buka menu"
                        onClick={() => setMobileOpen(true)}
                    >
                        <Menu className="size-5" aria-hidden />
                    </button>
                    <div className="flex min-w-0 flex-1">
                        <BranchSelector />
                    </div>
                    <NotificationBell />
                    <UserMenu />
                </header>
                <main className="flex-1 p-4 md:p-8">
                    <div ref={page}>
                        <Suspense fallback={<FormSkeleton />}>
                            <Outlet />
                        </Suspense>
                    </div>
                </main>
            </div>
        </div>
    );
}
