<?php

namespace App\Domain\Reporting\Exports;

use OpenSpout\Common\Entity\Cell as SheetCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/** A sheet as an XLSX workbook: figures are real numbers, words are plain text. */
class XlsxWriter
{
    public function __invoke(Sheet $sheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lokal-xlsx');

        try {
            $options = new Options;
            $options->setColumnWidth(38, 1);
            $options->setColumnWidth(22, 2, 3, 4);

            $writer = new Writer($options);
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName($sheet->title);

            $bold = (new Style)->withFontBold(true);
            $title = $bold->withFontSize(14);
            $head = $bold->withCellAlignment(CellAlignment::LEFT);
            $number = (new Style)->withFormat('#,##0');
            $percent = (new Style)->withFormat('0.0"%"');

            $writer->addRow(Row::fromValuesWithStyle([$sheet->title], $title, detectFormulas: false));

            foreach ($sheet->meta as $line) {
                $writer->addRow(Row::fromValues([$line], detectFormulas: false));
            }

            foreach ($sheet->sections() as $section) {
                $writer->addRow(Row::fromValues([], detectFormulas: false));

                if ($section['heading'] !== null) {
                    $writer->addRow(Row::fromValuesWithStyle([$section['heading']], $bold, detectFormulas: false));
                }

                $writer->addRow(Row::fromValuesWithStyle($section['columns'], $head, detectFormulas: false));

                foreach ($section['rows'] as $row) {
                    $writer->addRow(new Row(array_map(
                        fn (Cell $cell): SheetCell => match ($cell->type) {
                            Cell::MONEY => SheetCell::fromValue((float) $cell->value, $number),
                            Cell::INT => SheetCell::fromValue((int) $cell->value, $number),
                            Cell::PERCENT => SheetCell::fromValue((float) $cell->value, $percent),
                            // Text stays text: a product named "=..." must not become a formula.
                            default => SheetCell::fromValue($cell->value, detectFormulas: false),
                        },
                        $row,
                    )));
                }
            }

            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
