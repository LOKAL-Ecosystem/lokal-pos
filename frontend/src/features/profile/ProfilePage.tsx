import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { z } from 'zod';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { useMe } from '@/features/auth/api';
import { api } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { toast } from '@/stores/toast';

const profileSchema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.'),
    email: z.email('Masukkan alamat email yang valid.'),
});

const passwordSchema = z
    .object({
        current_password: z.string().min(1, 'Wajib diisi.'),
        password: z.string().min(8, 'Kata sandi minimal 8 karakter.'),
        password_confirmation: z.string(),
    })
    .refine((v) => v.password === v.password_confirmation, {
        message: 'Konfirmasi kata sandi tidak cocok.',
        path: ['password_confirmation'],
    });

export default function ProfilePage() {
    return (
        <>
            <PageHeader title="Profil saya" />
            <DetailsForm />
            <PasswordForm />
        </>
    );
}

function DetailsForm() {
    const { data: me } = useMe();
    const client = useQueryClient();
    const form = useForm<z.infer<typeof profileSchema>>({
        resolver: zodResolver(profileSchema),
        defaultValues: { name: me?.name ?? '', email: me?.email ?? '' },
    });
    const save = useMutation({
        mutationFn: (values: z.infer<typeof profileSchema>) =>
            api('PATCH', '/me', values),
        onSuccess: () => client.invalidateQueries({ queryKey: ['me'] }),
    });

    const submit = form.handleSubmit((values) =>
        save.mutate(values, {
            onSuccess: () => {
                toast.success('Profil disimpan.');
                form.reset(values);
            },
            onError: (error) => {
                applyServerErrors(error, form.setError);
                toast.error(error.message);
            },
        }),
    );

    return (
        <Section title="Data diri">
            <form onSubmit={submit} noValidate className="flex flex-col gap-4">
                <Field
                    label="Nama"
                    autoComplete="name"
                    error={form.formState.errors.name?.message}
                    {...form.register('name')}
                />
                <Field
                    label="Email"
                    type="email"
                    autoComplete="username"
                    error={form.formState.errors.email?.message}
                    {...form.register('email')}
                />
                <div>
                    <SubmitButton
                        pending={save.isPending}
                        disabled={!form.formState.isDirty}
                    >
                        Simpan profil
                    </SubmitButton>
                </div>
            </form>
        </Section>
    );
}

function PasswordForm() {
    const form = useForm<z.infer<typeof passwordSchema>>({
        resolver: zodResolver(passwordSchema),
        defaultValues: {
            current_password: '',
            password: '',
            password_confirmation: '',
        },
    });
    const save = useMutation({
        mutationFn: (values: z.infer<typeof passwordSchema>) =>
            api('PUT', '/me/password', values),
    });
    const { errors } = form.formState;

    const submit = form.handleSubmit((values) =>
        save.mutate(values, {
            onSuccess: () => {
                toast.success('Kata sandi diganti.');
                form.reset();
            },
            onError: (error) => {
                applyServerErrors(error, form.setError);
                toast.error(error.message);
            },
        }),
    );

    return (
        <Section title="Kata sandi">
            <form onSubmit={submit} noValidate className="flex flex-col gap-4">
                <Field
                    label="Kata sandi saat ini"
                    type="password"
                    autoComplete="current-password"
                    error={errors.current_password?.message}
                    {...form.register('current_password')}
                />
                <Field
                    label="Kata sandi baru"
                    type="password"
                    autoComplete="new-password"
                    error={errors.password?.message}
                    {...form.register('password')}
                />
                <Field
                    label="Ulangi kata sandi baru"
                    type="password"
                    autoComplete="new-password"
                    error={errors.password_confirmation?.message}
                    {...form.register('password_confirmation')}
                />
                <div>
                    <SubmitButton pending={save.isPending}>
                        Ganti kata sandi
                    </SubmitButton>
                </div>
            </form>
        </Section>
    );
}
