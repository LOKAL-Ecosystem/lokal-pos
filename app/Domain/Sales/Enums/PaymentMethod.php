<?php

namespace App\Domain\Sales\Enums;

/** Everything but cash is confirmed by the cashier until a gateway is added. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Qris = 'qris';
    case BankTransfer = 'bank_transfer';
    case Card = 'card';
    case Ewallet = 'ewallet';
}
