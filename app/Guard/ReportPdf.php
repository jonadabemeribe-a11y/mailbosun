<?php

namespace App\Guard;

use App\Models\DailyReport;
use Dompdf\Dompdf;
use Dompdf\Options;

/** A stored report (a day, a week or a month) as a PDF: the same summary as the email, on A4. */
class ReportPdf
{
    /** @param  array<string, mixed>|null  $previous  the period before, for the ▲/▼ comparisons */
    public function render(DailyReport $report, ?array $previous = null): string
    {
        $html = view('reports.summary', ['data' => $report->data, 'previous' => $previous, 'company' => config('guard.company')])->render();
        // The PDF font has no colour emoji, and its own font covers ▲ ▼ · and the accents in place names.
        $html = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $html);
        $html = str_replace('Arial, Helvetica, sans-serif', "'DejaVu Sans', sans-serif", $html);

        // Nothing outside the report is fetched or run while it is made.
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(storage_path('app'));

        $pdf = new Dompdf($options);
        $pdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>@page { margin: 28px 30px; } body { margin: 0; }</style></head><body>'.$html.'</body></html>', 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function filename(DailyReport $report): string
    {
        return 'mailbosun-'.['day' => 'daily', 'week' => 'weekly', 'month' => 'monthly'][$report->period ?? 'day'].'-report-'.$report->day.'.pdf';
    }
}
