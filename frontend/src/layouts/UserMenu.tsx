import { ChevronDown, LogOut, UserRound } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router';
import { useLogout, useMe } from '@/features/auth/api';
import { roleLabels } from '@/lib/roles';
import { toast } from '@/stores/toast';

export function UserMenu() {
    const { data: me } = useMe();
    const logout = useLogout();
    const [open, setOpen] = useState(false);
    const container = useRef<HTMLDivElement>(null);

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

    return (
        <div ref={container} className="relative">
            <button
                type="button"
                className="btn btn-ghost"
                aria-expanded={open}
                aria-label="Menu akun"
                onClick={() => setOpen(!open)}
            >
                <UserRound className="size-5" aria-hidden />
                <span className="hidden max-w-40 truncate sm:inline">
                    {me?.name}
                </span>
                <ChevronDown className="size-4" aria-hidden />
            </button>
            {open && (
                <div className="border-base-300 bg-base-100 rounded-box absolute right-0 z-30 mt-1 w-60 border p-2 shadow-lg">
                    <div className="px-3 py-2">
                        <p className="truncate font-semibold">{me?.name}</p>
                        <p className="truncate text-sm">{me?.email}</p>
                        <p className="mt-1 text-sm">
                            {me?.role ? roleLabels[me.role] : 'Tanpa peran'}
                        </p>
                    </div>
                    <ul className="menu w-full p-0">
                        <li>
                            <Link to="/profile" onClick={() => setOpen(false)}>
                                <UserRound className="size-4" aria-hidden />
                                Profil saya
                            </Link>
                        </li>
                        <li>
                            <button
                                type="button"
                                disabled={logout.isPending}
                                onClick={() =>
                                    logout.mutate(undefined, {
                                        onError: (e) => toast.error(e.message),
                                    })
                                }
                            >
                                <LogOut className="size-4" aria-hidden />
                                Keluar
                            </button>
                        </li>
                    </ul>
                </div>
            )}
        </div>
    );
}
