import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import { ApiError } from './api';

/** Put the server's validation messages under the matching fields. */
export function applyServerErrors<T extends FieldValues>(
    error: unknown,
    setError: UseFormSetError<T>,
): void {
    if (!(error instanceof ApiError)) {
        return;
    }

    for (const [field, messages] of Object.entries(error.errors)) {
        // "branch_ids.0" belongs to the "branch_ids" control.
        const name = field.replace(/\.\d+$/, '') as Path<T>;
        setError(name, { type: 'server', message: messages[0] });
    }
}
