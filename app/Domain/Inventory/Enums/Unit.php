<?php

namespace App\Domain\Inventory\Enums;

/** Stock is stored in the base unit of its dimension; the others convert on input. */
enum Unit: string
{
    case Gram = 'g';
    case Kilogram = 'kg';
    case Millilitre = 'ml';
    case Litre = 'l';
    case Piece = 'pcs';

    public function base(): self
    {
        return match ($this) {
            self::Gram, self::Kilogram => self::Gram,
            self::Millilitre, self::Litre => self::Millilitre,
            self::Piece => self::Piece,
        };
    }

    /** How many base units one of these is. */
    public function factor(): int
    {
        return match ($this) {
            self::Kilogram, self::Litre => 1000,
            default => 1,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Gram => 'Gram',
            self::Kilogram => 'Kilogram',
            self::Millilitre => 'Mililiter',
            self::Litre => 'Liter',
            self::Piece => 'Buah',
        };
    }
}
