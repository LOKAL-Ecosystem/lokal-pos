<?php

namespace App\Domain\Sales\Enums;

/** Fulfilment only; the kitchen and cancellation steps add their own states. */
enum OrderStatus: string
{
    case Confirmed = 'confirmed';
    case Completed = 'completed';
}
