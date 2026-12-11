import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useNavigate, useParams } from 'react-router';
import { z } from 'zod';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { useMe } from '@/features/auth/api';
import { AccountSection } from '@/features/users/AccountSection';
import { api } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import { BranchChecklist } from './BranchChecklist';
import {
    type Employee,
    type EmployeeDetail,
    useEmployee,
    useStaffMutation,
} from './api';

const profileSchema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.'),
    code: z.string().max(30, 'Maksimal 30 karakter.'),
    phone: z.string().max(30, 'Maksimal 30 karakter.'),
    hired_at: z.string(),
    // A lone checkbox yields its value or false instead of a list.
    branch_ids: z.union([z.array(z.string()), z.string(), z.literal(false)]),
});

type ProfileValues = z.infer<typeof profileSchema>;

const toForm = (employee?: Employee, branchIds: string[] = []) => ({
    name: employee?.name ?? '',
    code: employee?.code ?? '',
    phone: employee?.phone ?? '',
    hired_at: employee?.hired_at ?? '',
    branch_ids: employee?.branches.map((b) => String(b.id)) ?? branchIds,
});

const toPayload = (values: ProfileValues) => ({
    name: values.name,
    code: values.code || null,
    phone: values.phone || null,
    hired_at: values.hired_at || null,
});

const selectedIds = (values: ProfileValues) =>
    [values.branch_ids || []].flat().map(Number);

export default function EmployeeFormPage() {
    const params = useParams();
    const id = params.id ? Number(params.id) : null;
    const query = useEmployee(id);
    const can = useCan();
    const back = { to: '/employees', label: 'Karyawan' };

    if (id !== null && !query.data) {
        return (
            <>
                <PageHeader title="Karyawan" back={back} />
                {query.error ? (
                    <ErrorState
                        error={query.error}
                        onRetry={() => query.refetch()}
                    />
                ) : (
                    <FormSkeleton />
                )}
            </>
        );
    }

    if (id === null && !can('employees.manage')) {
        return <ErrorState error={new Error('Anda tidak punya akses.')} />;
    }

    return (
        <>
            <PageHeader
                title={query.data?.data.name ?? 'Karyawan baru'}
                back={back}
            />
            {query.data ? (
                <ExistingEmployee key={id} detail={query.data} />
            ) : (
                <NewEmployee />
            )}
        </>
    );
}

function useEmployeeForm(employee?: Employee, branchIds?: string[]) {
    return useForm<ProfileValues>({
        resolver: zodResolver(profileSchema),
        defaultValues: toForm(employee, branchIds),
    });
}

function ProfileFields({
    form,
}: {
    form: ReturnType<typeof useEmployeeForm>;
}) {
    const { errors } = form.formState;

    return (
        <>
            <Field
                label="Nama lengkap"
                error={errors.name?.message}
                {...form.register('name')}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Kode karyawan (opsional)"
                    error={errors.code?.message}
                    {...form.register('code')}
                />
                <Field
                    label="Telepon (opsional)"
                    type="tel"
                    error={errors.phone?.message}
                    {...form.register('phone')}
                />
            </div>
            <Field
                label="Tanggal masuk (opsional)"
                type="date"
                error={errors.hired_at?.message}
                {...form.register('hired_at')}
            />
        </>
    );
}

function NewEmployee() {
    const navigate = useNavigate();
    const { data: me } = useMe();
    // With a single branch there is nothing to choose.
    const only =
        me?.branches.length === 1 ? [String(me.branches[0]!.id)] : undefined;
    const form = useEmployeeForm(undefined, only);
    const create = useStaffMutation((values: ProfileValues) =>
        api<{ data: Employee }>('POST', '/employees', {
            ...toPayload(values),
            branch_ids: selectedIds(values),
        }),
    );

    const submit = form.handleSubmit((values) =>
        create.mutate(values, {
            onSuccess: ({ data }) => {
                toast.success('Karyawan ditambahkan.');
                navigate(`/employees/${data.id}`, { replace: true });
            },
            onError: (error) => {
                applyServerErrors(error, form.setError);
                toast.error(error.message);
            },
        }),
    );

    return (
        <form onSubmit={submit} noValidate>
            <Section title="Data diri">
                <ProfileFields form={form} />
            </Section>
            <Section
                title="Penugasan"
                description="Akun masuk bisa dibuat setelah karyawan disimpan."
            >
                <BranchChecklist
                    registration={form.register('branch_ids')}
                    error={form.formState.errors.branch_ids?.message}
                />
                <div>
                    <SubmitButton pending={create.isPending}>
                        Simpan karyawan
                    </SubmitButton>
                </div>
            </Section>
        </form>
    );
}

function ExistingEmployee({ detail }: { detail: EmployeeDetail }) {
    const { data: employee, can } = detail;
    const navigate = useNavigate();
    const profile = useEmployeeForm(employee);
    const branches = useEmployeeForm(employee);
    const [confirming, setConfirming] = useState(false);

    const saveProfile = useStaffMutation((values: ProfileValues) =>
        api('PATCH', `/employees/${employee.id}`, toPayload(values)),
    );
    const saveBranches = useStaffMutation((values: ProfileValues) =>
        api('PUT', `/employees/${employee.id}/branches`, {
            branch_ids: selectedIds(values),
        }),
    );
    const remove = useStaffMutation(() =>
        api('DELETE', `/employees/${employee.id}`),
    );

    const submitProfile = profile.handleSubmit((values) =>
        saveProfile.mutate(values, {
            onSuccess: () => {
                toast.success('Data karyawan disimpan.');
                profile.reset(values);
            },
            onError: (error) => {
                applyServerErrors(error, profile.setError);
                toast.error(error.message);
            },
        }),
    );
    const submitBranches = branches.handleSubmit((values) =>
        saveBranches.mutate(values, {
            onSuccess: () => {
                toast.success('Penugasan cabang disimpan.');
                branches.reset(values);
            },
            onError: (error) => {
                applyServerErrors(error, branches.setError);
                toast.error(error.message);
            },
        }),
    );

    return (
        <>
            <Section title="Data diri">
                <form onSubmit={submitProfile} noValidate>
                    <fieldset
                        disabled={!can.update}
                        className="flex flex-col gap-4"
                    >
                        <ProfileFields form={profile} />
                        {can.update && (
                            <div>
                                <SubmitButton
                                    pending={saveProfile.isPending}
                                    disabled={!profile.formState.isDirty}
                                >
                                    Simpan data diri
                                </SubmitButton>
                            </div>
                        )}
                    </fieldset>
                </form>
            </Section>

            <Section title="Penugasan">
                <form onSubmit={submitBranches} noValidate>
                    <fieldset
                        disabled={!can.update}
                        className="flex flex-col gap-4"
                    >
                        <BranchChecklist
                            registration={branches.register('branch_ids')}
                            error={
                                branches.formState.errors.branch_ids?.message
                            }
                        />
                        {can.update && (
                            <div>
                                <SubmitButton
                                    pending={saveBranches.isPending}
                                    disabled={!branches.formState.isDirty}
                                >
                                    Simpan penugasan
                                </SubmitButton>
                            </div>
                        )}
                    </fieldset>
                </form>
            </Section>

            <AccountSection
                employee={employee}
                canManage={can.manage_account}
            />

            {can.delete && (
                <Section
                    title="Hapus karyawan"
                    description="Akun masuknya ikut dinonaktifkan. Riwayat tetap tersimpan."
                >
                    <div>
                        <button
                            type="button"
                            className="btn btn-outline btn-error"
                            onClick={() => setConfirming(true)}
                        >
                            Hapus karyawan
                        </button>
                    </div>
                </Section>
            )}

            <ConfirmDialog
                open={confirming}
                title={`Hapus ${employee.name}?`}
                confirmLabel="Hapus karyawan"
                pending={remove.isPending}
                onClose={() => setConfirming(false)}
                onConfirm={() =>
                    remove.mutate(undefined, {
                        onSuccess: () => {
                            toast.success('Karyawan dihapus.');
                            navigate('/employees', { replace: true });
                        },
                        onError: (error) => {
                            setConfirming(false);
                            toast.error(error.message);
                        },
                    })
                }
            >
                Karyawan tidak akan muncul lagi di daftar dan tidak bisa masuk.
            </ConfirmDialog>
        </>
    );
}
