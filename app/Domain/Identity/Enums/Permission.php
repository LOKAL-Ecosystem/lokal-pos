<?php

namespace App\Domain\Identity\Enums;

/**
 * Only permissions that the code enforces are listed; each module adds its own.
 * Run `php artisan access:sync` after adding a case.
 */
enum Permission: string
{
    case BranchesCreate = 'branches.create';
    case BranchesUpdate = 'branches.update';
    case EmployeesView = 'employees.view';
    case EmployeesManage = 'employees.manage';
    case UsersManage = 'users.manage';
    case ActivityLogsView = 'activity_logs.view';
    case CatalogManage = 'catalog.manage';
    case CatalogBranchPricing = 'catalog.branch_pricing';
    case InventoryView = 'inventory.view';
    case InventoryManage = 'inventory.manage';
    case InventoryApprove = 'inventory.approve';
    case CashOperate = 'cash.operate';
    case CashManage = 'cash.manage';
    case SalesOperate = 'sales.operate';
    case SalesDiscount = 'sales.discount';
    case SalesManage = 'sales.manage';
    case SalesReverse = 'sales.reverse';
    case ReportsView = 'reports.view';
    case KitchenOperate = 'kitchen.operate';
    case PurchasingManage = 'purchasing.manage';
    case AttendanceClock = 'attendance.clock';
    case ShiftsManage = 'shifts.manage';
    case ExpensesManage = 'expenses.manage';
    case ExpensesApprove = 'expenses.approve';
    case IncomeManage = 'income.manage';
    case CustomersOperate = 'customers.operate';
    case CustomersManage = 'customers.manage';
    case LoyaltyManage = 'loyalty.manage';
    case RolesManage = 'roles.manage';
    case SettingsManage = 'settings.manage';

    public function label(): string
    {
        return match ($this) {
            self::BranchesCreate => 'Menambah dan menonaktifkan cabang',
            self::BranchesUpdate => 'Mengubah konfigurasi cabang',
            self::EmployeesView => 'Melihat karyawan',
            self::EmployeesManage => 'Mengelola karyawan',
            self::UsersManage => 'Mengelola akun pengguna',
            self::ActivityLogsView => 'Melihat log aktivitas',
            self::CatalogManage => 'Mengelola produk, bahan baku, dan menu pusat',
            self::CatalogBranchPricing => 'Mengatur harga dan ketersediaan cabang',
            self::InventoryView => 'Melihat stok',
            self::InventoryManage => 'Mencatat stok dan opname',
            self::InventoryApprove => 'Menyetujui penyesuaian dan opname',
            self::CashOperate => 'Membuka dan menutup kas sendiri',
            self::CashManage => 'Mengelola mesin kasir dan semua sesi kas',
            self::SalesOperate => 'Berjualan dan menerima pembayaran',
            self::SalesDiscount => 'Memberi diskon di atas batas kasir',
            self::SalesManage => 'Mengelola meja dan mengurangi pesanan terbuka',
            self::SalesReverse => 'Menyetujui void dan refund',
            self::ReportsView => 'Melihat laporan penjualan',
            self::KitchenOperate => 'Memakai layar dapur',
            self::PurchasingManage => 'Mengelola pemasok, pembelian, dan pembayarannya',
            self::AttendanceClock => 'Absen masuk dan pulang, melihat jadwal sendiri',
            self::ShiftsManage => 'Mengatur jadwal shift dan mengoreksi absensi',
            self::ExpensesManage => 'Mencatat pengeluaran',
            self::ExpensesApprove => 'Menyetujui pengeluaran (manajer sampai batas)',
            self::IncomeManage => 'Mencatat pemasukan lain',
            self::CustomersOperate => 'Mencari dan mendaftarkan pelanggan, memilihnya di kasir',
            self::CustomersManage => 'Mengubah dan menghapus pelanggan, menyesuaikan poin',
            self::LoyaltyManage => 'Mengatur nama dan batas tingkat keanggotaan',
            self::RolesManage => 'Mengatur peran dan izin',
            self::SettingsManage => 'Mengubah pengaturan bisnis',
        };
    }

    /** Never grantable to other roles, otherwise they could escalate. */
    public function isOwnerOnly(): bool
    {
        return in_array($this, [self::BranchesCreate, self::RolesManage, self::SettingsManage], true);
    }

    /**
     * @return list<RoleName>
     */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::BranchesCreate, self::RolesManage, self::SettingsManage => [RoleName::Owner],
            self::BranchesUpdate, self::ActivityLogsView, self::CatalogManage, self::LoyaltyManage => [RoleName::Owner, RoleName::Admin],
            self::EmployeesView, self::EmployeesManage, self::UsersManage, self::CatalogBranchPricing,
            self::InventoryView, self::InventoryManage, self::InventoryApprove, self::CashManage, self::SalesDiscount, self::SalesManage,
            self::SalesReverse, self::ReportsView, self::PurchasingManage, self::ShiftsManage, self::ExpensesManage, self::ExpensesApprove, self::IncomeManage, self::CustomersManage => [RoleName::Owner, RoleName::Admin, RoleName::Manager],
            self::CashOperate, self::SalesOperate, self::CustomersOperate => [RoleName::Owner, RoleName::Admin, RoleName::Manager, RoleName::Cashier],
            self::KitchenOperate, self::AttendanceClock => [RoleName::Owner, RoleName::Admin, RoleName::Manager, RoleName::Cashier, RoleName::Barista],
        };
    }
}
