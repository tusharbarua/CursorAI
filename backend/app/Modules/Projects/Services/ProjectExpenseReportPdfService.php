<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseReport;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\PdfImage;
use App\Support\PdfRenderer;
use App\Support\QuotationDefaultAssets;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ProjectExpenseReportPdfService
{
    public function __construct(
        protected ProjectExpenseTrackingService $tracking
    ) {}

    /**
     * @return array{binary: string, filename: string, bytes: int, timings_ms: array<string, float>}
     */
    public function render(Project $project, ProjectExpenseReport $report): array
    {
        $timings = [];
        $t0 = microtime(true);

        $project->loadMissing(['customer']);
        $bounds = $this->tracking->projectDateBounds($project);
        $dateFrom = $report->date_from?->format('Y-m-d') ?? $bounds['from'];
        $dateTo = $report->date_to?->format('Y-m-d') ?? $bounds['to'];

        $tQuery = microtime(true);
        $dashboard = $this->tracking->dashboard($project, [
            'from' => $dateFrom,
            'to' => $dateTo,
        ]);
        $daily = $this->tracking->dailyTable($project, [
            'from' => $dateFrom,
            'to' => $dateTo,
        ]);
        $timings['query_ms'] = round((microtime(true) - $tQuery) * 1000, 1);

        QuotationDefaultAssets::ensureOnPublicDisk();

        $template = QuotationTemplate::query()
            ->where('organization_id', $project->organization_id)
            ->where('is_default', true)
            ->first();

        $logoPath = PdfImage::resolvePublicStoragePath(
            $template?->logo_path,
            QuotationDefaultAssets::LOGO_RELATIVE
        );

        $rows = [];
        foreach ($daily as $day) {
            $expenses = $this->tracking->expenseDetailsForDate($project, $day['date']);
            $received = $this->tracking->receivedDetailsForDate($project, $day['date']);
            if ($expenses->isEmpty() && $received->isEmpty()) {
                $rows[] = array_merge($day, [
                    'expense_type' => '—',
                    'expense_description' => '—',
                    'expense_amount' => 0,
                    'received_amount' => $day['total_received'],
                    'remarks' => $day['notes'] ?? '—',
                ]);
                continue;
            }
            foreach ($expenses as $expense) {
                $rows[] = array_merge($day, [
                    'expense_type' => $expense['expense_type'],
                    'expense_description' => $expense['description'],
                    'expense_amount' => $expense['amount'],
                    'received_amount' => 0,
                    'remarks' => $expense['remarks'] ?? '—',
                    'has_receipt' => (bool) ($expense['has_receipt'] ?? false),
                ]);
            }
            foreach ($received as $recv) {
                $remarkParts = array_filter([
                    'Medium: '.ucfirst(str_replace('_', ' ', $recv['medium'])),
                    $recv['reference_no'] ? 'Ref: '.$recv['reference_no'] : null,
                    $recv['remarks'] ?? null,
                ]);
                $rows[] = array_merge($day, [
                    'expense_type' => 'Received',
                    'expense_description' => '—',
                    'expense_amount' => 0,
                    'received_amount' => $recv['amount'],
                    'remarks' => implode(' · ', $remarkParts) ?: '—',
                    'has_receipt' => (bool) ($recv['has_receipt'] ?? false),
                ]);
            }
        }

        $dateRangeLabel = $this->formatDateRangeLabel($dateFrom, $dateTo);
        $completion = (int) ($dashboard['work_completion_status'] ?? 0);
        $filename = sprintf(
            'Project-Expense-Report-%s.pdf',
            preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($project->project_code ?: $report->report_no)) ?: 'report'
        );

        $tRender = microtime(true);
        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.project-expense-report', [
            'project' => $project,
            'report' => $report,
            'dashboard' => $dashboard,
            'rows' => $rows,
            'template' => $template,
            'logoPath' => $logoPath,
            'preparedBy' => $report->generator?->name,
            'dateRangeLabel' => $dateRangeLabel,
            'completionPercent' => $completion,
            'reportDate' => now()->format('d M Y'),
        ]));

        $binary = $pdf->output();
        $timings['render_ms'] = round((microtime(true) - $tRender) * 1000, 1);
        $timings['total_ms'] = round((microtime(true) - $t0) * 1000, 1);

        $this->assertValidPdfBinary($binary, $project->id, $report->id, $timings);

        return [
            'binary' => $binary,
            'filename' => $filename,
            'bytes' => strlen($binary),
            'timings_ms' => $timings,
        ];
    }

    public function download(Project $project, ProjectExpenseReport $report): Response
    {
        $rendered = $this->render($project, $report);

        return response($rendered['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$rendered['filename'].'"',
            'Content-Length' => (string) $rendered['bytes'],
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  array<string, float>  $timings
     */
    protected function assertValidPdfBinary(string $binary, int $projectId, int $reportId, array $timings): void
    {
        $bytes = strlen($binary);
        if ($bytes < 200 || ! str_starts_with($binary, '%PDF-')) {
            Log::error('project_expense_pdf.invalid_output', [
                'project_id' => $projectId,
                'report_id' => $reportId,
                'bytes' => $bytes,
                'prefix' => substr($binary, 0, 16),
                'timings_ms' => $timings,
            ]);

            throw new RuntimeException('Expense report PDF renderer returned invalid output.');
        }

        Log::info('project_expense_pdf.generated', [
            'project_id' => $projectId,
            'report_id' => $reportId,
            'bytes' => $bytes,
            'timings_ms' => $timings,
        ]);
    }

    protected function formatDateRangeLabel(?string $from, ?string $to): string
    {
        if (! $from && ! $to) {
            return 'Not Available';
        }

        $fromLabel = $from ? \Carbon\Carbon::parse($from)->format('d-M-Y') : null;
        $toLabel = $to ? \Carbon\Carbon::parse($to)->format('d-M-Y') : null;

        if ($fromLabel && $toLabel) {
            return $fromLabel === $toLabel ? $fromLabel : "{$fromLabel} to {$toLabel}";
        }

        return $fromLabel ?? $toLabel ?? 'Not Available';
    }
}
