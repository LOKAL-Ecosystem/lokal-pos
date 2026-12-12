import { type ComponentType, lazy } from 'react';
import { createBrowserRouter, Navigate } from 'react-router';
import { ForgotPasswordPage } from '@/features/auth/pages/ForgotPasswordPage';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { ResetPasswordPage } from '@/features/auth/pages/ResetPasswordPage';
import { DashboardPage } from '@/features/dashboard/DashboardPage';
import { DashboardLayout } from '@/layouts/DashboardLayout';
import { KitchenLayout } from '@/layouts/KitchenLayout';
import { PosLayout } from '@/layouts/PosLayout';
import { GuestOnly, RequireUser } from './guards';

// Management screens load on first visit.
const page = (load: () => Promise<{ default: ComponentType }>) => {
    const Page = lazy(load);

    return <Page />;
};

const branchForm = () => import('@/features/branches/BranchFormPage');
const employeeForm = () => import('@/features/employees/EmployeeFormPage');
const BranchForm = page(branchForm);
const StockForm = page(() => import('@/features/inventory/StockFormPage'));
const ProductForm = page(() => import('@/features/catalog/ProductFormPage'));
const GroupForm = page(
    () => import('@/features/catalog/ModifierGroupFormPage'),
);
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
                element: <PosLayout />,
                children: [
                    {
                        path: '/pos',
                        element: page(() => import('@/features/pos/SellPage')),
                    },
                    {
                        path: '/pos/bills',
                        element: page(() => import('@/features/pos/BillsPage')),
                    },
                    {
                        path: '/pos/bills/:id',
                        element: page(() => import('@/features/pos/BillPage')),
                    },
                    {
                        path: '/pos/receipts',
                        element: page(
                            () => import('@/features/pos/ReceiptsPage'),
                        ),
                    },
                    {
                        path: '/pos/tables',
                        element: page(
                            () => import('@/features/pos/TablesPage'),
                        ),
                    },
                ],
            },
            {
                element: <KitchenLayout />,
                children: [
                    {
                        path: '/kitchen',
                        element: page(
                            () => import('@/features/kitchen/KitchenPage'),
                        ),
                    },
                ],
            },
            {
                element: <DashboardLayout />,
                children: [
                    { path: '/', element: <DashboardPage /> },
                    {
                        path: '/products',
                        element: page(
                            () => import('@/features/catalog/ProductsPage'),
                        ),
                    },
                    { path: '/products/new', element: ProductForm },
                    { path: '/products/:id', element: ProductForm },
                    {
                        path: '/categories',
                        element: page(
                            () => import('@/features/catalog/CategoriesPage'),
                        ),
                    },
                    {
                        path: '/modifiers',
                        element: page(
                            () =>
                                import('@/features/catalog/ModifierGroupsPage'),
                        ),
                    },
                    { path: '/modifiers/new', element: GroupForm },
                    { path: '/modifiers/:id', element: GroupForm },
                    {
                        path: '/cash',
                        element: page(() => import('@/features/cash/CashPage')),
                    },
                    {
                        path: '/cash/sessions',
                        element: page(
                            () => import('@/features/cash/SessionsPage'),
                        ),
                    },
                    {
                        path: '/cash/sessions/:id',
                        element: page(
                            () => import('@/features/cash/SessionPage'),
                        ),
                    },
                    {
                        path: '/cash/registers',
                        element: page(
                            () => import('@/features/cash/RegistersPage'),
                        ),
                    },
                    {
                        path: '/menu',
                        element: page(
                            () => import('@/features/catalog/BranchMenuPage'),
                        ),
                    },
                    {
                        path: '/purchasing',
                        element: page(
                            () =>
                                import('@/features/purchasing/PurchaseOrdersPage'),
                        ),
                    },
                    {
                        path: '/purchasing/new',
                        element: page(
                            () =>
                                import('@/features/purchasing/PurchaseFormPage'),
                        ),
                    },
                    {
                        path: '/purchasing/suppliers',
                        element: page(
                            () => import('@/features/purchasing/SuppliersPage'),
                        ),
                    },
                    {
                        path: '/purchasing/:id',
                        element: page(
                            () =>
                                import('@/features/purchasing/PurchaseDetailPage'),
                        ),
                    },
                    {
                        path: '/purchasing/:id/edit',
                        element: page(
                            () =>
                                import('@/features/purchasing/PurchaseFormPage'),
                        ),
                    },
                    {
                        path: '/schedule',
                        element: page(
                            () => import('@/features/workforce/ClockPage'),
                        ),
                    },
                    {
                        path: '/schedule/shifts',
                        element: page(
                            () => import('@/features/workforce/ShiftsPage'),
                        ),
                    },
                    {
                        path: '/schedule/attendance',
                        element: page(
                            () => import('@/features/workforce/AttendancePage'),
                        ),
                    },
                    {
                        path: '/expenses',
                        element: page(
                            () => import('@/features/expenses/ExpensesPage'),
                        ),
                    },
                    {
                        path: '/expenses/new',
                        element: page(
                            () => import('@/features/expenses/ExpenseFormPage'),
                        ),
                    },
                    {
                        path: '/expenses/categories',
                        element: page(
                            () => import('@/features/expenses/CategoriesPage'),
                        ),
                    },
                    {
                        path: '/expenses/:id',
                        element: page(
                            () =>
                                import('@/features/expenses/ExpenseDetailPage'),
                        ),
                    },
                    {
                        path: '/expenses/:id/edit',
                        element: page(
                            () => import('@/features/expenses/ExpenseFormPage'),
                        ),
                    },
                    {
                        path: '/customers',
                        element: page(
                            () => import('@/features/customers/CustomersPage'),
                        ),
                    },
                    {
                        path: '/customers/levels',
                        element: page(
                            () => import('@/features/customers/LevelsPage'),
                        ),
                    },
                    {
                        path: '/customers/:id',
                        element: page(
                            () =>
                                import('@/features/customers/CustomerDetailPage'),
                        ),
                    },
                    {
                        path: '/analytics',
                        element: page(
                            () => import('@/features/analytics/ProductsPage'),
                        ),
                    },
                    {
                        path: '/analytics/categories',
                        element: page(
                            () => import('@/features/analytics/CategoriesPage'),
                        ),
                    },
                    {
                        path: '/analytics/branches',
                        element: page(
                            () => import('@/features/analytics/BranchesPage'),
                        ),
                    },
                    {
                        path: '/finance',
                        element: page(
                            () => import('@/features/finance/CashFlowPage'),
                        ),
                    },
                    {
                        path: '/finance/profit',
                        element: page(
                            () => import('@/features/finance/ProfitLossPage'),
                        ),
                    },
                    {
                        path: '/finance/income',
                        element: page(
                            () => import('@/features/finance/IncomePage'),
                        ),
                    },
                    {
                        path: '/stock',
                        element: page(
                            () => import('@/features/inventory/StockPage'),
                        ),
                    },
                    { path: '/stock/entry', element: StockForm },
                    {
                        path: '/stock/movements',
                        element: page(
                            () => import('@/features/inventory/MovementsPage'),
                        ),
                    },
                    {
                        path: '/stock/transfers',
                        element: page(
                            () => import('@/features/inventory/TransfersPage'),
                        ),
                    },
                    {
                        path: '/stock/transfers/new',
                        element: page(
                            () =>
                                import('@/features/inventory/TransferFormPage'),
                        ),
                    },
                    {
                        path: '/stock/transfers/:id',
                        element: page(
                            () =>
                                import('@/features/inventory/TransferDetailPage'),
                        ),
                    },
                    {
                        path: '/stock/adjustments',
                        element: page(
                            () =>
                                import('@/features/inventory/AdjustmentsPage'),
                        ),
                    },
                    {
                        path: '/stock/adjustments/new',
                        element: StockForm,
                    },
                    {
                        path: '/stock/adjustments/:id',
                        element: page(
                            () =>
                                import('@/features/inventory/AdjustmentDetailPage'),
                        ),
                    },
                    {
                        path: '/stock/opnames',
                        element: page(
                            () => import('@/features/inventory/OpnamesPage'),
                        ),
                    },
                    {
                        path: '/stock/opnames/:id',
                        element: page(
                            () =>
                                import('@/features/inventory/OpnameDetailPage'),
                        ),
                    },
                    {
                        path: '/stock/ingredients',
                        element: page(
                            () =>
                                import('@/features/inventory/IngredientsPage'),
                        ),
                    },
                    {
                        path: '/products/:id/recipe',
                        element: page(
                            () =>
                                import('@/features/recipes/ProductRecipePage'),
                        ),
                    },
                    {
                        path: '/modifiers/:id/recipe',
                        element: page(
                            () =>
                                import('@/features/recipes/ModifierRecipePage'),
                        ),
                    },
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
