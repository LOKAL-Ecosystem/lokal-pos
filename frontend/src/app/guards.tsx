import { useEffect, useRef } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router';
import { useMe } from '@/features/auth/api';
import { ApiError } from '@/lib/api';

/** How long the connection screen waits before it asks the server again. */
const RETRY_SECONDS = 5;

function SessionGate({ allow }: { allow: 'guest' | 'user' }) {
    const { data: user, isPending, isError, error, refetch } = useMe();
    const down = isError && user === undefined;

    // Asking again makes the query "pending" for a moment. The problem screen
    // stays up through that, or it would flicker between itself and a spinner.
    const lastError = useRef<Error | null>(null);

    if (down) lastError.current = error;
    else if (!isPending) lastError.current = null;

    const shownError = down ? error : lastError.current;
    const showProblem = down || (isPending && shownError !== null);

    // While the screen shows a connection problem it keeps asking by itself.
    useEffect(() => {
        if (!down) return;

        // Never cancel an attempt that is still going; it has its own retries.
        const timer = setInterval(
            () => void refetch({ cancelRefetch: false }),
            RETRY_SECONDS * 1000,
        );

        return () => clearInterval(timer);
    }, [down, refetch]);
    const location = useLocation();

    if (isPending && !showProblem) {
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

    if (showProblem && shownError) {
        const code =
            shownError instanceof ApiError ? shownError.code : undefined;
        const heading =
            code === 'network'
                ? 'Tidak bisa terhubung ke server'
                : code === 'headers_too_large'
                  ? 'Cookie peramban terlalu besar'
                  : 'Server sedang bermasalah';

        return (
            <div className="flex min-h-dvh flex-col items-center justify-center gap-3 p-6 text-center">
                <h1 className="text-xl font-medium">{heading}</h1>
                <p className="max-w-md">{shownError.message}</p>
                <p
                    role="status"
                    className="text-base-content/70 flex items-center gap-2 text-sm"
                >
                    <span
                        className="loading loading-spinner loading-xs"
                        aria-hidden
                    />
                    Mencoba lagi otomatis.
                </p>
                <button
                    type="button"
                    className="btn btn-primary"
                    onClick={() => refetch()}
                >
                    Coba lagi sekarang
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
