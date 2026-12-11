import { createBrowserRouter, Navigate } from 'react-router';
import { ForgotPasswordPage } from '@/features/auth/pages/ForgotPasswordPage';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { ResetPasswordPage } from '@/features/auth/pages/ResetPasswordPage';
import { HomePage } from '@/pages/HomePage';
import { GuestOnly, RequireUser } from './guards';

export const router = createBrowserRouter([
    {
        element: <GuestOnly />,
        children: [
            { path: '/login', element: <LoginPage /> },
            { path: '/forgot-password', element: <ForgotPasswordPage /> },
        ],
    },
    // Reachable while signed in too: the email link must always work.
    { path: '/reset-password', element: <ResetPasswordPage /> },
    {
        element: <RequireUser />,
        children: [{ path: '/', element: <HomePage /> }],
    },
    { path: '*', element: <Navigate to="/" replace /> },
]);
