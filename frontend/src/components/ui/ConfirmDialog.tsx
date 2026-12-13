import Swal from 'sweetalert2';
import { type ReactNode, useEffect, useRef } from 'react';
import { type Tone, textOf } from '@/lib/alert';

type Props = {
    open: boolean;
    title: string;
    /** The question, as plain words. */
    children?: ReactNode;
    confirmLabel: string;
    pending?: boolean;
    tone?: Tone;
    onConfirm: () => void;
    onClose: () => void;
};

/**
 * Asks before something that cannot be taken back. It shows a SweetAlert2
 * dialog while `open` is true; after Confirm it waits with a spinner until
 * the caller sets `open` to false (or a failure message replaces it).
 */
export function ConfirmDialog(props: Props) {
    const latest = useRef(props);

    useEffect(() => {
        latest.current = props;
    });

    useEffect(() => {
        if (!props.open) {
            return;
        }

        let owned = true;
        const {
            title,
            children,
            confirmLabel,
            tone = 'danger',
        } = latest.current;

        void Swal.fire({
            title,
            text: textOf(children),
            icon: tone === 'danger' ? 'warning' : 'question',
            buttonsStyling: false,
            reverseButtons: true,
            showCancelButton: true,
            cancelButtonText: 'Batal',
            confirmButtonText: confirmLabel,
            focusCancel: tone === 'danger',
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !Swal.isLoading(),
            allowEscapeKey: () => !Swal.isLoading(),
            customClass: {
                popup: 'lokal-swal',
                title: 'lokal-swal-title',
                htmlContainer: 'lokal-swal-text',
                actions: 'lokal-swal-actions',
                confirmButton:
                    tone === 'danger' ? 'btn btn-error' : 'btn btn-neutral',
                cancelButton: 'btn btn-outline',
            },
            // Stays open and busy until the caller closes it.
            preConfirm: () => {
                latest.current.onConfirm();

                return new Promise<never>(() => undefined);
            },
            didClose: () => {
                if (owned) {
                    latest.current.onClose();
                }
            },
        });

        return () => {
            owned = false;

            if (Swal.isVisible()) {
                Swal.close();
            }
        };
    }, [props.open]);

    return null;
}
