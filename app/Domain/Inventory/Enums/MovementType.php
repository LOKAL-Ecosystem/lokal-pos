<?php

namespace App\Domain\Inventory\Enums;

enum MovementType: string
{
    case Purchase = 'purchase';
    case Sale = 'sale';
    case SaleReversal = 'sale_reversal';
    case Adjustment = 'adjustment';
    case Opname = 'opname';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Waste = 'waste';
    case Expired = 'expired';
    case ManualIn = 'manual_in';
    case ManualOut = 'manual_out';

    /**
     * Those a person records directly, without approval.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::ManualIn, self::ManualOut, self::Waste, self::Expired];
    }

    public function isInbound(): bool
    {
        return in_array($this, [self::Purchase, self::SaleReversal, self::TransferIn, self::ManualIn], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Pembelian',
            self::Sale => 'Penjualan',
            self::SaleReversal => 'Pembatalan penjualan',
            self::Adjustment => 'Penyesuaian',
            self::Opname => 'Stok opname',
            self::TransferOut => 'Transfer keluar',
            self::TransferIn => 'Transfer masuk',
            self::Waste => 'Terbuang',
            self::Expired => 'Kedaluwarsa',
            self::ManualIn => 'Stok masuk',
            self::ManualOut => 'Stok keluar',
        };
    }
}
