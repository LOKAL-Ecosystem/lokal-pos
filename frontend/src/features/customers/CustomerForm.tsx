import { useState } from 'react';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ApiError } from '@/lib/api';
import { toast } from '@/stores/toast';
import { type Customer, useSaveCustomer } from './api';

/** Registers a customer, or changes one. Also used from the till. */
export function CustomerForm({
    customer,
    initialName = '',
    onSaved,
}: {
    customer: Customer | null;
    initialName?: string;
    onSaved: (customer: Customer) => void;
}) {
    const save = useSaveCustomer();
    const [name, setName] = useState(customer?.name ?? initialName);
    const [phone, setPhone] = useState(customer?.phone ?? '');
    const [email, setEmail] = useState(customer?.email ?? '');
    const [notes, setNotes] = useState(customer?.notes ?? '');
    const [active, setActive] = useState(customer?.is_active ?? true);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = () => {
        if (name.trim() === '') {
            setErrors({ name: 'Nama wajib diisi.' });

            return;
        }

        setErrors({});
        save.mutate(
            {
                id: customer?.id,
                body: {
                    name: name.trim(),
                    phone: phone.trim() || null,
                    email: email.trim() || null,
                    notes: notes.trim() || null,
                    ...(customer ? { is_active: active } : {}),
                },
            },
            {
                onSuccess: (saved) => {
                    toast.success('Pelanggan disimpan.');
                    onSaved(saved);
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors(
                            Object.fromEntries(
                                Object.entries(error.errors).map(([k, v]) => [
                                    k,
                                    v[0] ?? '',
                                ]),
                            ),
                        );
                    }
                },
            },
        );
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <Field
                label="Nama"
                value={name}
                error={errors.name}
                maxLength={120}
                autoFocus
                onChange={(e) => setName(e.target.value)}
            />
            <Field
                label="Telepon"
                inputMode="tel"
                value={phone}
                error={errors.phone}
                hint="Dipakai untuk mencari pelanggan di kasir."
                onChange={(e) => setPhone(e.target.value)}
            />
            <Field
                label="Email"
                type="email"
                value={email}
                error={errors.email}
                onChange={(e) => setEmail(e.target.value)}
            />
            <Field
                label="Catatan"
                value={notes}
                error={errors.notes}
                maxLength={255}
                onChange={(e) => setNotes(e.target.value)}
            />
            {customer && (
                <label className="flex items-center gap-2">
                    <input
                        type="checkbox"
                        className="checkbox"
                        checked={active}
                        onChange={(e) => setActive(e.target.checked)}
                    />
                    Aktif (bisa dipilih di kasir)
                </label>
            )}
            <SubmitButton pending={save.isPending}>Simpan</SubmitButton>
        </form>
    );
}
