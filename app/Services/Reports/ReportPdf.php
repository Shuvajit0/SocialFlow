<?php

namespace App\Services\Reports;

use App\Models\Channel;
use App\Models\Workspace;
use App\Services\Analytics\DateRange;
use App\Services\Reports\Pdf\PdfRenderer;

/**
 * Builds the report HTML (reports/pdf.blade.php) and renders it to PDF.
 */
class ReportPdf
{
    public function __construct(
        protected ReportData $data,
        protected ReportFonts $fonts,
        protected PdfRenderer $renderer,
    ) {}

    public function html(Workspace $workspace, DateRange $range, ?Channel $channel = null): string
    {
        $data = $this->data->build($workspace, $range, $channel);

        // Fonts for every character the report prints (plus the fixed labels).
        $text = ReportData::text($data).'Analytics report Compared with 0123456789 —–·÷%+−';
        $fontCss = $this->fonts->cssFor($text).'body{font-family:'.ReportFonts::stack().';}';

        return view('reports.pdf', [
            ...$data,
            'fontCss' => $fontCss,
            'trendSvg' => ReportCharts::trendSvg($data['series']),
            'kpiLabels' => ReportFormat::KPI_LABELS,
        ])->render();
    }

    public function render(Workspace $workspace, DateRange $range, ?Channel $channel = null): string
    {
        return $this->renderer->render($this->html($workspace, $range, $channel));
    }
}
