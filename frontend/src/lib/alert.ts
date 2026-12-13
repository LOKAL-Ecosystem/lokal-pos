import Swal from 'sweetalert2';
import type { ReactNode } from 'react';
import { Children, isValidElement } from 'react';

/**
 * Every alert in the app goes through here: toasts for what just happened,
 * and dialogs that ask before something is deleted, rejected or closed.
 * Messages are always set as text, never as HTML, because they can carry
 * names that people typed.
 */

const toastBase = Swal.mixin({
    toast: true,
    position: 'top',
    showConfirmButton: false,
    showCloseButton: true,
    closeButtonAriaLabel: 'Tutup',
    timerProgressBar: true,
    customClass: {
        popup: 'lokal-toast',
        htmlContainer: 'lokal-toast-text',
        closeButton: 'lokal-swal-close',
    },
    didOpen: (popup) => {
        // Reading takes time: hovering holds the message.
        popup.addEventListener('mouseenter', Swal.stopTimer);
        popup.addEventListener('mouseleave', Swal.resumeTimer);
    },
});

export const toast = {
    success: (message: string): void => {
        void toastBase.fire({ icon: 'success', text: message, timer: 4000 });
    },
    error: (message: string): void => {
        void toastBase.fire({ icon: 'error', text: message, timer: 8000 });
    },
};

export type Tone = 'danger' | 'primary';

const dialog = (tone: Tone) =>
    Swal.mixin({
        buttonsStyling: false,
        reverseButtons: true,
        showCancelButton: true,
        cancelButtonText: 'Batal',
        returnFocus: true,
        customClass: {
            popup: 'lokal-swal',
            title: 'lokal-swal-title',
            htmlContainer: 'lokal-swal-text',
            actions: 'lokal-swal-actions',
            closeButton: 'lokal-swal-close',
            confirmButton:
                tone === 'danger' ? 'btn btn-error' : 'btn btn-neutral',
            cancelButton: 'btn btn-outline',
            input: 'textarea w-full',
            inputLabel: 'lokal-swal-label',
            validationMessage: 'lokal-swal-validation',
        },
    });

/** The words of a dialog body: plain text, so nothing typed can become markup. */
export function textOf(node: ReactNode): string {
    return Children.toArray(node)
        .map((child) => {
            if (typeof child === 'string' || typeof child === 'number') {
                return String(child);
            }

            return isValidElement<{ children?: ReactNode }>(child)
                ? textOf(child.props.children)
                : '';
        })
        .join('')
        .replace(/\s+/g, ' ')
        .trim();
}

type AskNote = {
    title: string;
    label: string;
    confirmLabel: string;
    maxLength?: number;
    /** Refuse an empty answer. */
    required?: boolean;
    tone?: Tone;
};

/** Asks for a reason. Resolves to the trimmed text, or null if the person backed out. */
export async function askNote(options: AskNote): Promise<string | null> {
    const result = await dialog(options.tone ?? 'danger').fire({
        title: options.title,
        icon: 'warning',
        input: 'textarea',
        inputLabel: options.label,
        inputAttributes: {
            maxlength: String(options.maxLength ?? 255),
            'aria-label': options.label,
        },
        confirmButtonText: options.confirmLabel,
        focusCancel: false,
        inputValidator: (value) =>
            options.required !== false && value.trim() === ''
                ? 'Alasan wajib diisi.'
                : undefined,
    });

    return result.isConfirmed ? String(result.value ?? '').trim() : null;
}

export { Swal as alerts };
