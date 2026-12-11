import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link, useSearchParams } from 'react-router';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { AuthLayout } from '@/layouts/AuthLayout';
import { ApiError } from '@/lib/api';
import { useResetPassword } from '../api';
import { type ResetPasswordValues, resetPasswordSchema } from '../schemas';

export function ResetPasswordPage() {
    const [params] = useSearchParams();
    const reset = useResetPassword();
    const {
        register,
        handleSubmit,
        formState: { errors },
    } = useForm<ResetPasswordValues>({
        resolver: zodResolver(resetPasswordSchema),
        defaultValues: { password: '', password_confirmation: '' },
    });

    const token = params.get('token') ?? '';
    const email = params.get('email') ?? '';
    // An invalid token comes back as an error on the (hidden) email field.
    const failure =
        reset.error instanceof ApiError
            ? (Object.values(reset.error.errors)[0]?.[0] ?? reset.error.message)
            : reset.error?.message;

    return (
        <AuthLayout title="Atur ulang kata sandi">
            {reset.data ? (
                <div role="status" className="alert alert-success alert-soft">
                    {reset.data.message}
                </div>
            ) : (
                <form
                    className="flex flex-col gap-4"
                    onSubmit={handleSubmit((values) =>
                        reset.mutate({ ...values, token, email }),
                    )}
                    noValidate
                >
                    {failure && (
                        <div role="alert" className="alert alert-error alert-soft">
                            {failure}
                        </div>
                    )}
                    <Field
                        label="Kata sandi baru"
                        type="password"
                        autoComplete="new-password"
                        error={errors.password?.message}
                        {...register('password')}
                    />
                    <Field
                        label="Ulangi kata sandi baru"
                        type="password"
                        autoComplete="new-password"
                        error={errors.password_confirmation?.message}
                        {...register('password_confirmation')}
                    />
                    <SubmitButton pending={reset.isPending}>Simpan</SubmitButton>
                </form>
            )}
            <Link to="/login" className="link text-sm">
                Kembali ke halaman masuk
            </Link>
        </AuthLayout>
    );
}
