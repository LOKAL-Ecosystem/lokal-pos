import { zodResolver } from '@hookform/resolvers/zod';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { AuthLayout } from '@/layouts/AuthLayout';
import { useLogin } from '../api';
import { type LoginValues, loginSchema } from '../schemas';

export function LoginPage() {
    const login = useLogin();
    const {
        register,
        handleSubmit,
        formState: { errors },
    } = useForm<LoginValues>({
        resolver: zodResolver(loginSchema),
        defaultValues: { email: '', password: '', remember: false },
    });

    return (
        <AuthLayout title="Masuk">
            <form
                className="flex flex-col gap-4"
                onSubmit={handleSubmit((values) => login.mutate(values))}
                noValidate
            >
                {login.error && (
                    <div role="alert" className="alert alert-error alert-soft">
                        {login.error.message}
                    </div>
                )}
                <Field
                    label="Email"
                    type="email"
                    autoComplete="username"
                    error={errors.email?.message}
                    {...register('email')}
                />
                <Field
                    label="Kata sandi"
                    type="password"
                    autoComplete="current-password"
                    error={errors.password?.message}
                    {...register('password')}
                />
                <div className="flex items-center justify-between text-sm">
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="checkbox checkbox-sm"
                            {...register('remember')}
                        />
                        Ingat saya
                    </label>
                    <Link to="/forgot-password" className="link">
                        Lupa kata sandi?
                    </Link>
                </div>
                <SubmitButton pending={login.isPending}>Masuk</SubmitButton>
            </form>
        </AuthLayout>
    );
}
