import {
    BookOpen,
    ChefHat,
    Coffee,
    LayoutDashboard,
    CalendarClock,
    Contact,
    ChartColumn,
    Landmark,
    Package,
    Receipt,
    Truck,
    type LucideIcon,
    ShieldCheck,
    ShoppingCart,
    Store,
    Users,
    Wallet,
} from 'lucide-react';

export type NavItem = {
    to: string;
    label: string;
    icon: LucideIcon;
    /** Shown when the user holds any of these; empty means everyone. */
    permissions: string[];
};

// Only modules that exist appear here.
export const navigation: NavItem[] = [
    { to: '/', label: 'Dasbor', icon: LayoutDashboard, permissions: [] },
    {
        to: '/pos',
        label: 'Kasir',
        icon: ShoppingCart,
        permissions: ['sales.operate'],
    },
    {
        to: '/kitchen',
        label: 'Dapur',
        icon: ChefHat,
        permissions: ['kitchen.operate'],
    },
    {
        to: '/cash',
        label: 'Kas',
        icon: Wallet,
        permissions: ['cash.operate'],
    },
    {
        to: '/customers',
        label: 'Pelanggan',
        icon: Contact,
        permissions: ['customers.operate'],
    },
    {
        to: '/products',
        label: 'Produk',
        icon: Coffee,
        permissions: ['catalog.manage'],
    },
    {
        to: '/menu',
        label: 'Menu cabang',
        icon: BookOpen,
        permissions: ['catalog.branch_pricing'],
    },
    {
        to: '/stock',
        label: 'Stok',
        icon: Package,
        permissions: ['inventory.view'],
    },
    {
        to: '/expenses',
        label: 'Pengeluaran',
        icon: Receipt,
        permissions: ['expenses.manage'],
    },
    {
        to: '/analytics',
        label: 'Analitik',
        icon: ChartColumn,
        permissions: ['reports.view'],
    },
    {
        to: '/finance',
        label: 'Keuangan',
        icon: Landmark,
        permissions: ['reports.view', 'income.manage'],
    },
    {
        to: '/purchasing',
        label: 'Pembelian',
        icon: Truck,
        permissions: ['purchasing.manage'],
    },
    {
        to: '/schedule',
        label: 'Jadwal',
        icon: CalendarClock,
        permissions: ['attendance.clock'],
    },
    {
        to: '/branches',
        label: 'Cabang',
        icon: Store,
        permissions: ['branches.create', 'branches.update', 'employees.view'],
    },
    {
        to: '/employees',
        label: 'Karyawan',
        icon: Users,
        permissions: ['employees.view'],
    },
    {
        to: '/users',
        label: 'Pengguna',
        icon: ShieldCheck,
        permissions: ['users.manage'],
    },
];
