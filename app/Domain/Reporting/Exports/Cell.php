<?php

namespace App\Domain\Reporting\Exports;

/** One value in an exported table, and how it should be shown. */
final readonly class Cell
{
    public const TEXT = 'text';

    public const MONEY = 'money';

    public const INT = 'int';

    public const PERCENT = 'percent';

    private function __construct(public string $value, public string $type) {}

    public static function text(string $value): self
    {
        return new self($value, self::TEXT);
    }

    /** Rupiah as the decimal string the report holds. */
    public static function money(string $value): self
    {
        return new self($value, self::MONEY);
    }

    public static function int(int $value): self
    {
        return new self((string) $value, self::INT);
    }

    /** A percentage as a number, 12.3 for 12,3%. */
    public static function percent(string $value): self
    {
        return new self($value, self::PERCENT);
    }

    /** Words and whole numbers become cells; a cell stays as it is. */
    public static function of(self|string|int $value): self
    {
        return match (true) {
            $value instanceof self => $value,
            is_int($value) => self::int($value),
            default => self::text($value),
        };
    }
}
