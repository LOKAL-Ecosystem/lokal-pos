import { z } from 'zod';

const email = z.email('Masukkan alamat email yang valid.');

export const loginSchema = z.object({
    email,
    password: z.string().min(1, 'Kata sandi wajib diisi.'),
    remember: z.boolean(),
});

export const forgotPasswordSchema = z.object({ email });

export const resetPasswordSchema = z
    .object({
        password: z.string().min(8, 'Kata sandi minimal 8 karakter.'),
        password_confirmation: z.string(),
    })
    .refine((v) => v.password === v.password_confirmation, {
        message: 'Konfirmasi kata sandi tidak cocok.',
        path: ['password_confirmation'],
    });

export type LoginValues = z.infer<typeof loginSchema>;
export type ForgotPasswordValues = z.infer<typeof forgotPasswordSchema>;
export type ResetPasswordValues = z.infer<typeof resetPasswordSchema>;
