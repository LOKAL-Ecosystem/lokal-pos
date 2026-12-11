import { Navigate, Outlet, useLocation } from 'react-router';
import { useMe } from '@/features/auth/api';

function SessionGate({ allow }: { allow: 'guest' | 'user' }) {
    const { data: user, isPending, isError, refetch } = useMe();
    const location = useLocation();

    if (isPending) {
        return (
            <div className="flex min-h-dvh items-center justify-center">
                <span
                    className="loading loading-spinner loading-lg text-primary"
                    role="status"
                    aria-label="Memuat"
                />
            </div>
        );
    }

    if (isError && user === undefined) {
        return (
            <div className="flex min-h-dvh flex-col items-center justify-center gap-4">
                <p>Server tidak dapat dihubungi.</p>
                <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => refetch()}
                >
                    Coba lagi
                </button>
            </div>
        );
    }

    if (allow === 'user' && !user) {
        return <Navigate to="/login" replace state={{ from: location }} />;
    }

    if (allow === 'guest' && user) {
        const from = location.state?.from?.pathname ?? '/';

        return <Navigate to={from} replace />;
    }

    return <Outlet />;
}

export const RequireUser = () => <SessionGate allow="user" />;
export const GuestOnly = () => <SessionGate allow="guest" />;
