import type { RoleName } from '@/features/auth/api';

export const roleLabels: Record<RoleName, string> = {
    owner: 'Pemilik',
    admin: 'Admin',
    manager: 'Manajer Cabang',
    cashier: 'Kasir',
    barista: 'Barista / Dapur',
};
