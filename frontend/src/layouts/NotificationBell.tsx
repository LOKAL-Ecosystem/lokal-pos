import { Bell, CheckCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { useMe } from '@/features/auth/api';
import {
    type AppNotification,
    useMarkAllRead,
    useMarkRead,
    useNotifications,
} from '@/features/notifications/api';
import { dateTime } from '@/lib/date';
import { useBranchStore } from '@/stores/branch';

export function NotificationBell() {
    const { data: me } = useMe();
    const { data, isPending, isError } = useNotifications();
    const markRead = useMarkRead();
    const markAll = useMarkAllRead();
    const selectBranch = useBranchStore((s) => s.selectBranch);
    const navigate = useNavigate();
    const [open, setOpen] = useState(false);
    const container = useRef<HTMLDivElement>(null);

    const items = data?.data ?? [];
    const unread = data?.meta.unread_count ?? 0;

    useEffect(() => {
        if (!open) {
            return;
        }

        const close = (event: Event) => {
            if (
                (event instanceof KeyboardEvent && event.key === 'Escape') ||
                (event instanceof PointerEvent &&
                    !container.current?.contains(event.target as Node))
            ) {
                setOpen(false);
            }
        };

        document.addEventListener('keydown', close);
        document.addEventListener('pointerdown', close);

        return () => {
            document.removeEventListener('keydown', close);
            document.removeEventListener('pointerdown', close);
        };
    }, [open]);

    const openItem = (item: AppNotification) => {
        if (item.read_at === null) {
            markRead.mutate(item.id);
        }

        // The screen it links to shows the selected branch, so switch to its branch.
        if (
            item.branch_id !== null &&
            me?.branches.some((branch) => branch.id === item.branch_id)
        ) {
            selectBranch(item.branch_id);
        }

        setOpen(false);

        if (item.link) {
            navigate(item.link);
        }
    };

    return (
        <div ref={container} className="relative">
            <button
                type="button"
                className="btn btn-ghost btn-square relative"
                aria-expanded={open}
                aria-label={
                    unread > 0
                        ? `Notifikasi, ${unread} belum dibaca`
                        : 'Notifikasi'
                }
                onClick={() => setOpen(!open)}
            >
                <Bell className="size-5" aria-hidden />
                {unread > 0 && (
                    <span
                        className="badge badge-error badge-xs absolute top-1 right-1 min-w-4 px-1"
                        aria-hidden
                    >
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </button>
            {open && (
                <div className="border-base-300 bg-base-100 rounded-box absolute right-0 z-30 mt-1 flex max-h-[70dvh] w-[min(24rem,calc(100vw-2rem))] flex-col border shadow-lg">
                    <div className="border-base-300 flex items-center justify-between gap-2 border-b px-4 py-2">
                        <p className="font-semibold">Notifikasi</p>
                        <button
                            type="button"
                            className="btn btn-ghost btn-sm"
                            disabled={unread === 0 || markAll.isPending}
                            onClick={() => markAll.mutate(undefined)}
                        >
                            <CheckCheck className="size-4" aria-hidden />
                            Tandai semua dibaca
                        </button>
                    </div>
                    <div className="overflow-y-auto">
                        {isPending ? (
                            <p className="px-4 py-6 text-center text-sm">
                                Memuat…
                            </p>
                        ) : isError ? (
                            <p className="px-4 py-6 text-center text-sm">
                                Notifikasi tidak bisa dimuat.
                            </p>
                        ) : items.length === 0 ? (
                            <p className="px-4 py-6 text-center text-sm">
                                Belum ada notifikasi.
                            </p>
                        ) : (
                            <ul aria-label="Daftar notifikasi">
                                {items.map((item) => (
                                    <li key={item.id}>
                                        <button
                                            type="button"
                                            className={`hover:bg-base-200 flex w-full gap-3 px-4 py-3 text-left ${item.read_at === null ? 'bg-primary/5' : ''}`}
                                            onClick={() => openItem(item)}
                                        >
                                            <span
                                                className={`mt-1.5 size-2 shrink-0 rounded-full ${item.read_at === null ? 'bg-primary' : 'bg-transparent'}`}
                                                aria-hidden
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span
                                                    className={`block ${item.read_at === null ? 'font-semibold' : ''}`}
                                                >
                                                    {item.title}
                                                    {item.read_at === null && (
                                                        <span className="sr-only">
                                                            {' '}
                                                            (belum dibaca)
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="block text-sm break-words">
                                                    {item.body}
                                                </span>
                                                <span className="text-base-content/60 mt-1 block text-xs">
                                                    {dateTime(item.created_at)}
                                                    {item.branch_name &&
                                                        ` · ${item.branch_name}`}
                                                </span>
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
