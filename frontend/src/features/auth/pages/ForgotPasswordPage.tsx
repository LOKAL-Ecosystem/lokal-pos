import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { AuthLayout } from '@/layouts/AuthLayout';
import { useForgotPassword } from '../api';
import { type ForgotPasswordValues, forgotPasswordSchema } from '../schemas';

export function ForgotPasswordPage() {
    const forgot = useForgotPassword();
    const {
        register,
        handleSubmit,
        formState: { errors },
    } = useForm<ForgotPasswordValues>({
        resolver: zodResolver(forgotPasswordSchema),
        defaultValues: { email: '' },
    });

    return (
        <AuthLayout title="Lupa kata sandi">
            <form
                className="flex flex-col gap-4"
                onSubmit={handleSubmit((values) => forgot.mutate(values))}
                noValidate
            >
                {forgot.data && (
                    <div role="status" className="alert alert-success alert-soft">
                        {forgot.data.message}
                    </div>
                )}
                {forgot.error && (
                    <div role="alert" className="alert alert-error alert-soft">
                        {forgot.error.message}
                    </div>
                )}
                <Field
                    label="Email"
                    type="email"
                    autoComplete="username"
                    error={errors.email?.message}
                    {...register('email')}
                />
                <SubmitButton pending={forgot.isPending}>
                    Kirim tautan
                </SubmitButton>
                <Link to="/login" className="link text-sm">
                    Kembali ke halaman masuk
                </Link>
            </form>
        </AuthLayout>
    );
}
