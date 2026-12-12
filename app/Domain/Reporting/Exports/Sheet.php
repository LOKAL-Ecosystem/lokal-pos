<?php

namespace App\Domain\Reporting\Exports;

/**
 * A report laid out as plain tables, so one layout feeds CSV, XLSX and PDF
 * alike. Figures come from the Reporting queries and are never recomputed here.
 */
final class Sheet
{
    /** @var list<array{heading: ?string, columns: list<string>, rows: list<list<Cell>>}> */
    private array $sections = [];

    /** @param  list<string>  $meta  lines under the title: business, period, branches, who and when */
    public function __construct(public readonly string $title, public readonly array $meta) {}

    /**
     * @param  list<string>  $columns
     * @param  list<list<Cell|string|int>>  $rows
     */
    public function section(?string $heading, array $columns, array $rows): self
    {
        $this->sections[] = [
            'heading' => $heading,
            'columns' => $columns,
            'rows' => array_map(fn (array $row): array => array_map(Cell::of(...), $row), $rows),
        ];

        return $this;
    }

    /** @return list<array{heading: ?string, columns: list<string>, rows: list<list<Cell>>}> */
    public function sections(): array
    {
        return $this->sections;
    }
}
