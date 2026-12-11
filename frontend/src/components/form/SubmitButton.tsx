import type { ReactNode } from 'react';

export function SubmitButton({
    pending,
    disabled,
    children,
}: {
    pending: boolean;
    disabled?: boolean;
    children: ReactNode;
}) {
    return (
        <button
            type="submit"
            className="btn btn-primary"
            disabled={pending || disabled}
        >
            {pending && <span className="loading loading-spinner loading-sm" />}
            {children}
        </button>
    );
}
