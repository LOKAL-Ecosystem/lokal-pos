import { type ComponentProps, useId } from 'react';

type Props = ComponentProps<'input'> & { label: string; error?: string };

export function Field({ label, error, ...input }: Props) {
    const id = useId();

    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            <input
                id={id}
                className={`input w-full ${error ? 'input-error' : ''}`}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                {...input}
            />
            {error && (
                <p id={`${id}-error`} className="text-error text-sm">
                    {error}
                </p>
            )}
        </div>
    );
}
