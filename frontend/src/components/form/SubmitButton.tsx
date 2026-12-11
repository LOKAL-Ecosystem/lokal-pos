import type { ReactNode } from 'react';

export function SubmitButton({
    pending,
    children,
}: {
    pending: boolean;
    children: ReactNode;
}) {
    return (
        <button type="submit" className="btn btn-primary" disabled={pending}>
            {pending && <span className="loading loading-spinner loading-sm" />}
            {children}
        </button>
    );
}
