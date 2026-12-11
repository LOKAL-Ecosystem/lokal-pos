<?php

namespace App\Domain\Sales\Enums;

enum OrderType: string
{
    case DineIn = 'dine_in';
    case Takeaway = 'takeaway';
    case Pickup = 'pickup';
}
