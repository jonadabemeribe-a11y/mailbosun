<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Reports;
use App\Guard\ReportPdf;
use App\Models\DailyReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** "Download PDF" on the Reports page: a day's, a week's or a month's summary as an A4 PDF. */
class ReportPdfController extends Controller
{
    public function __invoke(Request $request, ReportPdf $pdf): Response
    {
        $data = $request->validate([
            'period' => ['required', 'in:day,week,month'],
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        // The start of the period the date falls in, so any date in it gives the same report.
        $start = Carbon::parse($data['day'], config('guard.timezone'));
        $start = match ($data['period']) {
            'week' => $start->startOfWeek(Carbon::MONDAY),
            'month' => $start->startOfMonth(),
            default => $start,
        };
        [$summary, $previous] = Reports::summaryFor($data['period'], $start->toDateString());
        $report = new DailyReport(['period' => $data['period'], 'day' => $start->toDateString(), 'data' => $summary]);

        return response($pdf->render($report, $previous), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($report).'"',
        ]);
    }
}
