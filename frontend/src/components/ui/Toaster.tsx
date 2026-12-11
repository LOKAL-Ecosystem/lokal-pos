import { X } from 'lucide-react';
import { useToastStore } from '@/stores/toast';

export function Toaster() {
    const { toasts, dismiss } = useToastStore();

    return (
        <div className="toast toast-end z-50" aria-live="polite">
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
                        className="btn btn-ghost btn-xs btn-square"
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
