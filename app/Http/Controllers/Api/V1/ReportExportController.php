<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reporting\Exports\ExportReport;
use App\Domain\Reporting\Exports\ReportSheets;
use App\Http\Controllers\Api\V1\Concerns\ScopesReports;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ReportExportController extends Controller
{
    use ScopesReports;

    /** A report as a file to download; the same range and branch rules as the screen. */
    public function show(Request $request, string $type, ExportReport $export): Response
    {
        abort_unless(array_key_exists($type, ReportSheets::TYPES), 404);

        // The permission is checked before anything is asked of the request.
        [$actor, $from, $to, $branches] = $this->reportScope($request, 6);
        $request->validate(['format' => ['required', Rule::in(array_keys(ExportReport::FORMATS))]]);

        $file = $export($actor, $type, $request->string('format')->toString(), $branches, $from, $to);

        return response($file['body'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
