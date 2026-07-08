<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseReport;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class ProjectExpenseReportPdfService
{
    public function __construct(
        protected ProjectExpenseTrackingService $tracking
    ) {}

    public function generate(Project $project, ProjectExpenseReport $report): \Barryvdh\DomPDF\PDF
    {
        $project->load(['customer']);
        $bounds = $this->tracking->projectDateBounds($project);
        $dateFrom = $report->date_from?->format('Y-m-d') ?? $bounds['from'];
        $dateTo = $report->date_to?->format('Y-m-d') ?? $bounds['to'];

        $dashboard = $this->tracking->dashboard($project, [
            'from' => $dateFrom,
            'to' => $dateTo,
        ]);
        $daily = $this->tracking->dailyTable($project, [
            'from' => $dateFrom,
            'to' => $dateTo,
        ]);

        $template = QuotationTemplate::query()
            ->where('organization_id', $project->organization_id)
            ->where('is_default', true)
            ->first();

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
                ]);
            }
        }

        $dateRangeLabel = $this->formatDateRangeLabel($dateFrom, $dateTo);
        $completion = (int) ($dashboard['work_completion_status'] ?? 0);

        return PdfRenderer::configure(Pdf::loadView('pdf.project-expense-report', [
            'project' => $project,
            'report' => $report,
            'dashboard' => $dashboard,
            'rows' => $rows,
            'template' => $template,
            'preparedBy' => $report->generator?->name,
            'dateRangeLabel' => $dateRangeLabel,
            'completionPercent' => $completion,
        ]));
    }

    public function download(Project $project, ProjectExpenseReport $report): Response
    {
        return $this->generate($project, $report)->download("{$report->report_no}.pdf");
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
