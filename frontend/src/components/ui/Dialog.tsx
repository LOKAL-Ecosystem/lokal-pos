import { X } from 'lucide-react';
import { type ReactNode, useEffect, useId, useRef } from 'react';

/**
 * A native dialog: focus is trapped and Escape closes it. The content is
 * mounted only while open, so every opening starts fresh.
 */
export function Dialog({
    open,
    title,
    onClose,
    children,
}: {
    open: boolean;
    title: string;
    onClose: () => void;
    children: ReactNode;
}) {
    const ref = useRef<HTMLDialogElement>(null);
    const heading = useId();

    useEffect(() => {
        const dialog = ref.current;

        if (open && !dialog?.open) {
            dialog?.showModal();
        } else if (!open && dialog?.open) {
            dialog.close();
        }
    }, [open]);

    return (
        <dialog
            ref={ref}
            className="modal modal-bottom sm:modal-middle"
            aria-labelledby={heading}
            onClose={onClose}
        >
            {open && (
                <div className="modal-box max-w-lg">
                    <div className="mb-3 flex items-start justify-between gap-3">
                        <h2 id={heading} className="text-lg font-semibold">
                            {title}
                        </h2>
                        <button
                            type="button"
                            className="btn btn-ghost btn-square -mt-2 -mr-2"
                            aria-label="Tutup"
                            onClick={onClose}
                        >
                            <X className="size-5" aria-hidden />
                        </button>
                    </div>
                    {children}
                </div>
            )}
        </dialog>
    );
}
