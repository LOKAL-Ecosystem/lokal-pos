import { X } from 'lucide-react';
import { useToastStore } from '@/stores/toast';

export function Toaster() {
    const { toasts, dismiss } = useToastStore();

    return (
        // Never in the way of a click: forms keep their save button at the bottom.
        <div
            className="toast toast-top toast-center pointer-events-none z-50"
            aria-live="polite"
        >
            {toasts.map((t) => (
                <div
                    key={t.id}
                    role={t.tone === 'error' ? 'alert' : 'status'}
                    className={`alert shadow-md ${t.tone === 'error' ? 'alert-error' : 'alert-success'}`}
                >
                    <span className="max-w-xs whitespace-normal">
                        {t.message}
                    </span>
                    <button
                        type="button"
                        className="btn btn-ghost btn-xs btn-square pointer-events-auto"
                        aria-label="Tutup"
                        onClick={() => dismiss(t.id)}
                    >
                        <X className="size-4" aria-hidden />
                    </button>
                </div>
            ))}
        </div>
    );
}
