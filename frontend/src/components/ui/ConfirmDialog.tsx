import { type ReactNode, useEffect, useRef } from 'react';

type Props = {
    open: boolean;
    title: string;
    children: ReactNode;
    confirmLabel: string;
    pending?: boolean;
    onConfirm: () => void;
    onClose: () => void;
};

/** A native dialog: focus is trapped and Escape closes it. */
export function ConfirmDialog(props: Props) {
    const ref = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        const dialog = ref.current;

        if (props.open && !dialog?.open) {
            dialog?.showModal();
        } else if (!props.open && dialog?.open) {
            dialog.close();
        }
    }, [props.open]);

    return (
        <dialog ref={ref} className="modal" onClose={props.onClose}>
            <div className="modal-box max-w-md">
                <h2 className="text-lg font-semibold">{props.title}</h2>
                <div className="py-3 text-sm">{props.children}</div>
                <div className="modal-action">
                    <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={props.onClose}
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        className="btn btn-error"
                        disabled={props.pending}
                        onClick={props.onConfirm}
                    >
                        {props.pending && (
                            <span className="loading loading-spinner loading-sm" />
                        )}
                        {props.confirmLabel}
                    </button>
                </div>
            </div>
        </dialog>
    );
}
