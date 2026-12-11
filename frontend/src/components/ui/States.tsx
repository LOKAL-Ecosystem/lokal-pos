import type { ReactNode } from 'react';
import { ApiError } from '@/lib/api';

export function EmptyState({
    title,
    children,
    action,
}: {
    title: string;
    children?: ReactNode;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-2 px-6 py-12 text-center">
            <p className="font-semibold">{title}</p>
            {children && <p className="max-w-prose text-sm">{children}</p>}
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}

export function ErrorState({
    error,
    onRetry,
}: {
    error: Error;
    onRetry?: () => void;
}) {
    const status = error instanceof ApiError ? error.status : null;
    const title =
        status === 404
            ? 'Data tidak ditemukan'
            : status === 403
              ? 'Anda tidak punya akses'
              : 'Gagal memuat data';

    return (
        <div role="alert">
            <EmptyState
                title={title}
                action={
                    onRetry &&
                    status !== 404 &&
                    status !== 403 && (
                        <button
                            type="button"
                            className="btn btn-primary btn-sm"
                            onClick={onRetry}
                        >
                            Coba lagi
                        </button>
                    )
                }
            >
                {status === 404 || status === 403 ? null : error.message}
            </EmptyState>
        </div>
    );
}

export function FormSkeleton() {
    return (
        <div className="flex max-w-xl flex-col gap-4" aria-busy="true">
            {[0, 1, 2, 3].map((row) => (
                <div key={row} className="skeleton h-10 w-full" />
            ))}
        </div>
    );
}
