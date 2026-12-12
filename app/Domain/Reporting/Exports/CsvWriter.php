<?php

namespace App\Domain\Reporting\Exports;

use RuntimeException;

/** A sheet as CSV: UTF-8 with a byte order mark so Excel reads the accents. */
class CsvWriter
{
    public function __invoke(Sheet $sheet): string
    {
        $out = fopen('php://temp', 'r+') ?: throw new RuntimeException('Tidak bisa menyiapkan berkas ekspor.');
        $put = fn (array $row) => fputcsv($out, $row, ',', '"', '', "\r\n");

        $put([$sheet->title]);

        foreach ($sheet->meta as $line) {
            $put([$line]);
        }

        foreach ($sheet->sections() as $section) {
            $put([]);

            if ($section['heading'] !== null) {
                $put([$section['heading']]);
            }

            $put($section['columns']);

            foreach ($section['rows'] as $row) {
                $put(array_map($this->value(...), $row));
            }
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF".$csv;
    }

    /**
     * Money and counts stay plain numbers, so a spreadsheet can add them up.
     * Words that a spreadsheet would run as a formula are made harmless.
     */
    private function value(Cell $cell): string
    {
        if ($cell->type !== Cell::TEXT) {
            return $cell->value;
        }

        return preg_match('/^[=+\-@\t\r]/', $cell->value) === 1 ? "'".$cell->value : $cell->value;
    }
}
