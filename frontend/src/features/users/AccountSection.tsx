import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { StatusBadge } from '@/components/ui/Badge';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Section } from '@/components/ui/PageHeader';
import { type Employee, useStaffMutation } from '@/features/employees/api';
import { api } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { roleLabels } from '@/lib/roles';
import { toast } from '@/stores/toast';
import { useRoles } from './api';

const accountSchema = z.object({
    email: z.email('Masukkan alamat email yang valid.'),
    role: z.string().min(1, 'Pilih peran.'),
});

type AccountValues = z.infer<typeof accountSchema>;

/** The sign-in account of one employee. */
export function AccountSection({
    employee,
    canManage,
}: {
    employee: Employee;
    canManage: boolean;
}) {
    const { account } = employee;

    if (!canManage) {
        return (
            <Section title="Akun masuk">
                {account ? (
                    <dl className="grid grid-cols-[8rem_1fr] gap-y-2 text-sm">
                        <dt>Email</dt>
                        <dd className="break-all">{account.email}</dd>
                        <dt>Peran</dt>
                        <dd>
                            {account.role ? roleLabels[account.role] : '—'}
                        </dd>
                        <dt>Status</dt>
                        <dd>
                            <StatusBadge active={account.is_active} />
                        </dd>
                    </dl>
                ) : (
                    <p className="text-sm">Belum punya akun.</p>
                )}
            </Section>
        );
    }

    return <AccountForm employee={employee} />;
}

function AccountForm({ employee }: { employee: Employee }) {
    const { account } = employee;
    const roles = useRoles(true);
    const [confirming, setConfirming] = useState(false);
    const assignable = roles.data?.filter((role) => role.assignable) ?? [];

    const {
        register,
        handleSubmit,
        setError,
        reset,
        formState: { errors, isDirty },
    } = useForm<AccountValues>({
        resolver: zodResolver(accountSchema),
        defaultValues: {
            email: account?.email ?? '',
            role: account?.role ?? '',
        },
    });

    const save = useStaffMutation((values: AccountValues) =>
        account
            ? api('PATCH', `/users/${account.id}`, values)
            : api('POST', '/users', { ...values, employee_id: employee.id }),
    );
    const setStatus = useStaffMutation((active: boolean) =>
        api(
            'POST',
            `/users/${account?.id}/${active ? 'activate' : 'deactivate'}`,
        ),
    );

    const changeStatus = (active: boolean) =>
        setStatus.mutate(active, {
            onSuccess: () => {
                setConfirming(false);
                toast.success(
                    active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.',
                );
            },
            onError: (error) => {
                setConfirming(false);
                toast.error(error.message);
            },
        });

    const submit = handleSubmit((values) =>
        save.mutate(values, {
            onSuccess: () => {
                toast.success(
                    account
                        ? 'Akun disimpan.'
                        : `Akun dibuat. Tautan kata sandi dikirim ke ${values.email}.`,
                );
                reset(values);
            },
            onError: (error) => {
                applyServerErrors(error, setError);
                toast.error(error.message);
            },
        }),
    );

    return (
        <Section
            title="Akun masuk"
            description={
                account
                    ? undefined
                    : 'Karyawan akan menerima email untuk membuat kata sandinya sendiri.'
            }
        >
            {account && (
                <div className="flex items-center gap-3">
                    <StatusBadge active={account.is_active} />
                    {account.is_active ? (
                        <button
                            type="button"
                            className="btn btn-sm btn-outline btn-error"
                            onClick={() => setConfirming(true)}
                        >
                            Nonaktifkan akun
                        </button>
                    ) : (
                        <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            disabled={setStatus.isPending}
                            onClick={() => changeStatus(true)}
                        >
                            Aktifkan akun
                        </button>
                    )}
                </div>
            )}

            <form onSubmit={submit} noValidate className="flex flex-col gap-4">
                <Field
                    label="Email"
                    type="email"
                    autoComplete="off"
                    error={errors.email?.message}
                    {...register('email')}
                />
                <SelectField
                    label="Peran"
                    error={errors.role?.message}
                    // Re-mounted when the roles arrive so the value applies.
                    key={assignable.length}
                    {...register('role')}
                >
                    <option value="">Pilih peran</option>
                    {assignable.map((role) => (
                        <option key={role.name} value={role.name}>
                            {role.label}
                        </option>
                    ))}
                </SelectField>
                <div>
                    <SubmitButton
                        pending={save.isPending}
                        disabled={account !== null && !isDirty}
                    >
                        {account ? 'Simpan akun' : 'Buat akun'}
                    </SubmitButton>
                </div>
            </form>

            <ConfirmDialog
                open={confirming}
                title={`Nonaktifkan akun ${employee.name}?`}
                confirmLabel="Nonaktifkan"
                pending={setStatus.isPending}
                onClose={() => setConfirming(false)}
                onConfirm={() => changeStatus(false)}
            >
                Sesi yang sedang berjalan langsung diputus. Akun bisa diaktifkan
                lagi kapan saja.
            </ConfirmDialog>
        </Section>
    );
}
