<?php

namespace App\Domain\Reporting\Exports;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Dompdf\Dompdf;
use Dompdf\Options;

/** A sheet as an A4 document, with rupiah written the way the screens write them. */
class PdfWriter
{
    public function __invoke(Sheet $sheet): string
    {
        $fonts = storage_path('app/dompdf');
        is_dir($fonts) || mkdir($fonts, 0775, true);

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('fontDir', $fonts);
        $options->set('fontCache', $fonts);
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('chroot', [$fonts]);

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHtml($this->html($sheet));
        $pdf->render();

        return (string) $pdf->output();
    }

    private function html(Sheet $sheet): string
    {
        $html = '<html><head><meta charset="utf-8"><style>
            body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #292524; }
            h1 { font-size: 17px; margin: 0 0 4px; color: #6F4E37; }
            h2 { font-size: 12px; margin: 18px 0 4px; }
            p.meta { margin: 0; color: #57534e; }
            table { width: 100%; border-collapse: collapse; margin-top: 4px; }
            th { text-align: left; background: #F5F0E8; border-bottom: 1px solid #6F4E37; padding: 4px 6px; }
            td { border-bottom: 1px solid #e7e5e4; padding: 4px 6px; }
            .n { text-align: right; }
            th.n { text-align: right; }
        </style></head><body>';
        $html .= '<h1>'.e($sheet->title).'</h1>';

        foreach ($sheet->meta as $line) {
            $html .= '<p class="meta">'.e($line).'</p>';
        }

        foreach ($sheet->sections() as $section) {
            if ($section['heading'] !== null) {
                $html .= '<h2>'.e($section['heading']).'</h2>';
            }

            // A column holds one kind of value, so the first row says how to align it.
            $first = $section['rows'][0] ?? [];
            $html .= '<table><thead><tr>';

            foreach ($section['columns'] as $index => $column) {
                $html .= '<th'.$this->align($first[$index] ?? null).'>'.e($column).'</th>';
            }

            $html .= '</tr></thead><tbody>';

            foreach ($section['rows'] as $row) {
                $html .= '<tr>';

                foreach ($row as $index => $cell) {
                    $html .= '<td'.$this->align($first[$index] ?? $cell).'>'.e($this->show($cell)).'</td>';
                }

                $html .= '</tr>';
            }

            if ($section['rows'] === []) {
                $html .= '<tr><td colspan="'.count($section['columns']).'">Tidak ada data.</td></tr>';
            }

            $html .= '</tbody></table>';
        }

        return $html.'</body></html>';
    }

    private function align(?Cell $cell): string
    {
        return $cell !== null && $cell->type !== Cell::TEXT ? ' class="n"' : '';
    }

    private function show(Cell $cell): string
    {
        return match ($cell->type) {
            Cell::MONEY => $this->rupiah($cell->value),
            Cell::INT => number_format((int) $cell->value, 0, ',', '.'),
            Cell::PERCENT => number_format((float) $cell->value, 1, ',', '.').'%',
            default => $cell->value,
        };
    }

    private function rupiah(string $value): string
    {
        $amount = BigDecimal::of($value)->toScale(0, RoundingMode::HalfUp);
        $digits = number_format((float) $amount->abs()->__toString(), 0, ',', '.');

        return ($amount->isNegative() ? '-' : '').'Rp'.$digits;
    }
}
