<?php

namespace App\Domain\Sales\Enums;

/** Fulfilment: the kitchen moves an order along; cancelling ends it. */
enum OrderStatus: string
{
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** One step forward, or one step back to correct a mistake. */
    public function canMoveTo(self $next): bool
    {
        return match ($this) {
            self::Confirmed => $next === self::Preparing,
            self::Preparing => in_array($next, [self::Ready, self::Confirmed], true),
            self::Ready => in_array($next, [self::Completed, self::Preparing], true),
            self::Completed, self::Cancelled => false,
        };
    }
}
