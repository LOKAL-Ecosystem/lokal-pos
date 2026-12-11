<?php

namespace App\Domain\Identity\Enums;

enum RoleName: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Barista = 'barista';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Pemilik',
            self::Admin => 'Admin',
            self::Manager => 'Manajer Cabang',
            self::Cashier => 'Kasir',
            self::Barista => 'Barista / Dapur',
        };
    }

    /**
     * Whether someone with this role may create or change an account holding
     * the other role. Owners manage everyone; the rest only roles below them.
     */
    public function canManage(self $other): bool
    {
        return $this === self::Owner || $this->rank() > $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Admin => 3,
            self::Manager => 2,
            self::Cashier, self::Barista => 1,
        };
    }
}
