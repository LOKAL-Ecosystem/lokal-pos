import { type ComponentType, lazy } from 'react';
import { createBrowserRouter, Navigate } from 'react-router';
import { ForgotPasswordPage } from '@/features/auth/pages/ForgotPasswordPage';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { ResetPasswordPage } from '@/features/auth/pages/ResetPasswordPage';
import { DashboardPage } from '@/features/dashboard/DashboardPage';
import { DashboardLayout } from '@/layouts/DashboardLayout';
import { GuestOnly, RequireUser } from './guards';

// Management screens load on first visit.
const page = (load: () => Promise<{ default: ComponentType }>) => {
    const Page = lazy(load);

    return <Page />;
};

const branchForm = () => import('@/features/branches/BranchFormPage');
const employeeForm = () => import('@/features/employees/EmployeeFormPage');
const BranchForm = page(branchForm);
const EmployeeForm = page(employeeForm);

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
        children: [
            {
                element: <DashboardLayout />,
                children: [
                    { path: '/', element: <DashboardPage /> },
                    {
                        path: '/branches',
                        element: page(
                            () => import('@/features/branches/BranchesPage'),
                        ),
                    },
                    { path: '/branches/new', element: BranchForm },
                    { path: '/branches/:id', element: BranchForm },
                    {
                        path: '/employees',
                        element: page(
                            () => import('@/features/employees/EmployeesPage'),
                        ),
                    },
                    { path: '/employees/new', element: EmployeeForm },
                    { path: '/employees/:id', element: EmployeeForm },
                    {
                        path: '/users',
                        element: page(
                            () => import('@/features/users/UsersPage'),
                        ),
                    },
                    {
                        path: '/profile',
                        element: page(
                            () => import('@/features/profile/ProfilePage'),
                        ),
                    },
                ],
            },
        ],
    },
    { path: '*', element: <Navigate to="/" replace /> },
]);
