<?php

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Reporting\Exports\Cell;
use App\Domain\Reporting\Exports\CsvWriter;
use App\Domain\Reporting\Exports\Sheet;
use App\Domain\Reporting\Exports\XlsxWriter;

use function Pest\Laravel\actingAs;

function exportUrl(string $type, string $format, string $query = ''): string
{
    $day = businessDay();

    return "/api/v1/reports/{$type}/export?format={$format}&date_from={$day}&date_to={$day}{$query}";
}

/**
 * A CSV file as the rows a spreadsheet would show, so the tests do not depend
 * on which fields the writer chose to quote.
 *
 * @return list<list<string|null>>
 */
function csvRows(string $csv): array
{
    $csv = str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;

    return array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), explode("\r\n", rtrim($csv, "\r\n")));
}

/** The text of one sheet inside an XLSX file. */
function sheetXml(string $xlsx): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
    file_put_contents($path, $xlsx);
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml').(string) $zip->getFromName('xl/sharedStrings.xml');
    $zip->close();
    unlink($path);

    return $xml;
}

test('every report comes as CSV, XLSX and PDF', function (string $type, string $title) {
    $shop = sold();

    foreach (['csv' => 'text/csv', 'xlsx' => 'spreadsheetml', 'pdf' => 'application/pdf'] as $format => $mime) {
        $response = actingAs($shop['owner'])->get(exportUrl($type, $format))->assertOk();

        expect($response->headers->get('Content-Type'))->toContain($mime);
        expect($response->headers->get('Content-Disposition'))->toContain('attachment; filename="laporan-')->toContain('.'.$format);

        $body = $response->getContent();
        match ($format) {
            'csv' => expect(str_starts_with($body, "\xEF\xBB\xBF") && csvRows($body)[0] === [$title])->toBeTrue(),
            'xlsx' => expect(substr($body, 0, 2))->toBe('PK'),
            default => expect($body)->toStartWith('%PDF-'),
        };
    }
})->with([
    ['sales-summary', 'Ringkasan penjualan'],
    ['sales-trend', 'Penjualan per hari'],
    ['cash-flow', 'Arus kas'],
    ['profit-loss', 'Laba rugi'],
]);

test('the file holds the figures the screen shows', function () {
    $shop = sold();
    earn($shop['manager'], $shop['a'])->assertCreated();

    $screen = actingAs($shop['owner'])->getJson('/api/v1/reports/cash-flow?date_from='.businessDay().'&date_to='.businessDay())->json('data');
    $csv = actingAs($shop['owner'])->get(exportUrl('cash-flow', 'csv'))->getContent();

    expect(csvRows($csv))
        ->toContain(['Pemasukan lain', $screen['inflows']['other_income']])
        ->toContain(['Uang masuk', $screen['inflows']['total']])
        ->toContain(['Arus kas bersih', $screen['net']]);
    expect($csv)->toContain('Periode: ')->toContain('Dibuat oleh ');

    $summary = actingAs($shop['owner'])->getJson('/api/v1/dashboard/summary?date_from='.businessDay().'&date_to='.businessDay())->json('data');
    expect(csvRows(actingAs($shop['owner'])->get(exportUrl('sales-summary', 'csv'))->getContent()))
        ->toContain(['Penjualan bersih', $summary['net_sales']])
        ->toContain(['Transaksi', (string) $summary['orders']]);

    $profit = actingAs($shop['owner'])->getJson('/api/v1/reports/profit-loss?date_from='.businessDay().'&date_to='.businessDay())->json('data');
    expect(csvRows(actingAs($shop['owner'])->get(exportUrl('profit-loss', 'csv'))->getContent()))
        ->toContain(['Laba operasional', $profit['operating_profit']]);

    // The workbook carries the same number as a real number, not as text.
    expect(sheetXml(actingAs($shop['owner'])->get(exportUrl('cash-flow', 'xlsx'))->getContent()))
        ->toContain('Pemasukan lain')
        ->toContain('<v>100000</v>');
});

test('an export is held to the range and branches a report is', function () {
    $shop = sold();
    $elsewhere = staff(RoleName::Manager, $shop['organization'], $shop['b']);
    earn($shop['manager'], $shop['a'])->assertCreated();

    actingAs($shop['cashier'])->get(exportUrl('cash-flow', 'csv'))->assertForbidden();
    // Another branch's manager gets their own branch, and nothing of branch A.
    $own = actingAs($elsewhere)->get(exportUrl('cash-flow', 'csv'))->getContent();
    expect(csvRows($own))->toContain(['Pemasukan lain', '0.00'])->toContain(["Cabang: {$shop['b']->name}"]);
    expect($own)->not->toContain($shop['a']->name);
    // Asking for a branch they cannot see leaves nothing to report.
    $asked = actingAs($elsewhere)->get(exportUrl('cash-flow', 'csv', "&branch_ids[]={$shop['a']->id}"))->getContent();
    expect(csvRows($asked))->toContain(['Pemasukan lain', '0.00'])->toContain(['Cabang: -']);
    expect($asked)->not->toContain($shop['a']->name);
    expect(csvRows(actingAs($shop['owner'])->get(exportUrl('cash-flow', 'csv', "&branch_ids[]={$shop['a']->id}"))->getContent()))
        ->toContain(['Pemasukan lain', '100000.00']);

    actingAs($shop['owner'])->get(exportUrl('nonsense', 'csv'))->assertNotFound();
    actingAs($shop['owner'])->getJson(exportUrl('cash-flow', 'docx'))->assertUnprocessable()->assertJsonValidationErrors('format');
    actingAs($shop['owner'])->getJson('/api/v1/reports/cash-flow/export')->assertUnprocessable();
    actingAs($shop['owner'])->getJson('/api/v1/reports/cash-flow/export?format=csv&date_from=2024-01-01&date_to=2026-01-01')->assertUnprocessable();
});

test('an export is written to the activity log', function () {
    $shop = sold();

    actingAs($shop['manager'])->get(exportUrl('profit-loss', 'pdf'))->assertOk();

    $this->assertDatabaseHas('activity_logs', ['action' => 'report.exported', 'user_id' => $shop['manager']->id]);
});

test('words a spreadsheet would run as a formula are made harmless in CSV', function () {
    $sheet = (new Sheet('Uji', []))->section(null, ['Produk', 'Nilai'], [
        ['=HYPERLINK("http://x")', Cell::money('-1500.00')],
        ['+1', Cell::int(3)],
        ['@SUM(A1)', Cell::percent('12.5')],
        ['Kopi, "tubruk"', Cell::money('0.00')],
    ]);

    $csv = (new CsvWriter)($sheet);

    expect($csv)
        ->toContain("'=HYPERLINK(")
        ->toContain("'+1,3\r\n")
        ->toContain("'@SUM(A1),12.5\r\n")
        // A real negative number is left alone, and a quote is doubled.
        ->toContain(',-1500.00')
        ->toContain('"Kopi, ""tubruk""",0.00');
});

test('words a spreadsheet would run as a formula stay text in XLSX', function () {
    $sheet = (new Sheet('Uji', ['=1+1']))->section(null, ['Produk', 'Nilai'], [
        ['=HYPERLINK("http://x")', Cell::money('1500.50')],
    ]);

    $xml = sheetXml((new XlsxWriter)($sheet));

    expect($xml)->not->toContain('<f>')->toContain('HYPERLINK')->toContain('<v>1500.5</v>');
});
