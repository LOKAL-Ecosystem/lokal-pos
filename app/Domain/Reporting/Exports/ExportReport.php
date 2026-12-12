<?php

namespace App\Domain\Reporting\Exports;

use App\Domain\Identity\Models\User;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Builds the file for one report, from the same figures the screen shows. */
class ExportReport
{
    public const FORMATS = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pdf' => 'application/pdf',
    ];

    public function __construct(
        private readonly ReportSheets $sheets,
        private readonly CsvWriter $csv,
        private readonly XlsxWriter $xlsx,
        private readonly PdfWriter $pdf,
    ) {}

    /**
     * @param  list<int>  $branchIds  already limited to what the caller may see
     * @return array{filename: string, mime: string, body: string}
     */
    public function __invoke(User $actor, string $type, string $format, array $branchIds, string $from, string $to): array
    {
        $zone = $actor->organization->timezone;
        $names = DB::table('branches')->whereIn('id', $branchIds)->orderBy('name')->pluck('name')->all();

        $sheet = $this->sheets->build($type, $branchIds, $from, $to, $zone, [
            $actor->organization->name,
            'Periode: '.CarbonImmutable::parse($from)->format('d/m/Y').' - '.CarbonImmutable::parse($to)->format('d/m/Y'),
            'Cabang: '.($names === [] ? '-' : implode(', ', $names)),
            'Dibuat oleh '.$actor->name.' pada '.now($zone)->format('d/m/Y H:i'),
        ]);

        $body = match ($format) {
            'csv' => ($this->csv)($sheet),
            'xlsx' => ($this->xlsx)($sheet),
            default => ($this->pdf)($sheet),
        };

        Audit::record('report.exported', null, [], [
            'report' => $type,
            'format' => $format,
            'date_from' => $from,
            'date_to' => $to,
            'branch_ids' => $branchIds,
        ], actor: $actor);

        return [
            'filename' => 'laporan-'.Str::slug($sheet->title).'_'.$from.'_'.$to.'.'.$format,
            'mime' => self::FORMATS[$format],
            'body' => $body,
        ];
    }
}
