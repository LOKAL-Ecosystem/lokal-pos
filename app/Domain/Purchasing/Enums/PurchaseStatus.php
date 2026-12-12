<?php

namespace App\Domain\Purchasing\Enums;

enum PurchaseStatus: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    /** Whether goods may still arrive. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Ordered, self::PartiallyReceived], true);
    }
}
