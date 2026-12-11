import { type ComponentProps, type ReactNode, useId } from 'react';

type Shared = { label: string; error?: string; hint?: string };

function Wrapper({
    id,
    label,
    error,
    hint,
    children,
}: Shared & { id: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            {children}
            {error ? (
                <p id={`${id}-error`} className="text-error text-sm">
                    {error}
                </p>
            ) : (
                hint && <p className="text-sm">{hint}</p>
            )}
        </div>
    );
}

const describe = (id: string, error?: string) => ({
    id,
    'aria-invalid': error ? true : undefined,
    'aria-describedby': error ? `${id}-error` : undefined,
});

export function Field({
    label,
    error,
    hint,
    ...input
}: ComponentProps<'input'> & Shared) {
    const id = useId();

    return (
        <Wrapper id={id} label={label} error={error} hint={hint}>
            <input
                className={`input w-full ${error ? 'input-error' : ''}`}
                {...describe(id, error)}
                {...input}
            />
        </Wrapper>
    );
}

export function SelectField({
    label,
    error,
    hint,
    children,
    ...select
}: ComponentProps<'select'> & Shared) {
    const id = useId();

    return (
        <Wrapper id={id} label={label} error={error} hint={hint}>
            <select
                className={`select w-full ${error ? 'select-error' : ''}`}
                {...describe(id, error)}
                {...select}
            >
                {children}
            </select>
        </Wrapper>
    );
}

export function TextAreaField({
    label,
    error,
    hint,
    ...textarea
}: ComponentProps<'textarea'> & Shared) {
    const id = useId();

    return (
        <Wrapper id={id} label={label} error={error} hint={hint}>
            <textarea
                className={`textarea w-full ${error ? 'textarea-error' : ''}`}
                rows={3}
                {...describe(id, error)}
                {...textarea}
            />
        </Wrapper>
    );
}

export function ToggleField({
    label,
    hint,
    ...input
}: ComponentProps<'input'> & { label: string; hint?: string }) {
    return (
        <label className="flex cursor-pointer items-start justify-between gap-4">
            <span>
                <span className="block text-sm font-medium">{label}</span>
                {hint && <span className="block text-sm">{hint}</span>}
            </span>
            <input
                type="checkbox"
                className="toggle toggle-primary"
                {...input}
            />
        </label>
    );
}
