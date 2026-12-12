<?php

namespace App\Domain\Customers\Enums;

enum LoyaltyType: string
{
    case Earn = 'earn';
    case Redeem = 'redeem';
    /** Points taken back because the sale was refunded or voided. */
    case Reverse = 'reverse';
    /** Points given back because a sale that used them was voided. */
    case Restore = 'restore';
    case Adjust = 'adjust';

    public function label(): string
    {
        return match ($this) {
            self::Earn => 'Poin didapat',
            self::Redeem => 'Poin ditukar',
            self::Reverse => 'Poin ditarik kembali',
            self::Restore => 'Poin dikembalikan',
            self::Adjust => 'Penyesuaian manual',
        };
    }
}
