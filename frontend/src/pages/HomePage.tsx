import { Coffee, LogOut } from 'lucide-react';
import { useLogout, useMe } from '@/features/auth/api';

// Temporary landing screen; the dashboard layout arrives in step 1c.
export function HomePage() {
    const { data: user } = useMe();
    const logout = useLogout();

    return (
        <div className="bg-base-200 min-h-dvh">
            <header className="navbar bg-base-100 border-base-300 gap-2 border-b px-4">
                <div className="text-primary flex flex-1 items-center gap-2 font-semibold">
                    <Coffee className="size-6" aria-hidden />
                    Lokal POS
                </div>
                <span className="text-sm">{user?.name}</span>
                <button
                    type="button"
                    className="btn btn-ghost"
                    onClick={() => logout.mutate()}
                    disabled={logout.isPending}
                >
                    <LogOut className="size-4" aria-hidden />
                    Keluar
                </button>
            </header>
            <main className="p-6">
                <h1 className="text-2xl font-semibold">
                    Selamat datang, {user?.name}
                </h1>
                {logout.error && (
                    <div role="alert" className="alert alert-error alert-soft mt-4">
                        {logout.error.message}
                    </div>
                )}
            </main>
        </div>
    );
}
