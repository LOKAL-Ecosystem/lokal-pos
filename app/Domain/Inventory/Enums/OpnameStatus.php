<?php

namespace App\Domain\Inventory\Enums;

enum OpnameStatus: string
{
    case Counting = 'counting';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Counting, self::Submitted];
    }
}
