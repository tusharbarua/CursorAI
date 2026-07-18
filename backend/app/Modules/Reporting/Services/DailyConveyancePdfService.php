<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\User;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Services\AuditService;
use App\Support\DailyConveyanceAuthorization;
use App\Support\PdfImage;
use App\Support\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DailyConveyancePdfService
{
    public function __construct(
        protected DailyConveyanceService $conveyance
    ) {}

    public function download(User $actor, int $targetUserId, int $year, int $month): Response
    {
        if (! DailyConveyanceAuthorization::canAccessUserReport($actor, $targetUserId)) {
            abort(403, 'You are not allowed to download this conveyance report.');
        }

        $this->conveyance->assertPeriod($year, $month);
        $entries = $this->conveyance->entriesForPeriod($targetUserId, $year, $month);
        if ($entries->isEmpty()) {
            abort(422, 'No conveyance entries found for this month.');
        }

        $owner = User::query()->findOrFail($targetUserId);
        $report = DailyConveyanceMonthlyReport::query()
            ->with(['submitter', 'approver'])
            ->where('user_id', $targetUserId)
            ->where('report_year', $year)
            ->where('report_month', $month)
            ->first();

        $total = $this->conveyance->monthlyTotal($targetUserId, $year, $month);
        $monthLabel = Carbon::create($year, $month, 1)->format('F Y');
        $org = Organization::query()->find($owner->organization_id);

        $template = QuotationTemplate::query()
            ->where('organization_id', $owner->organization_id)
            ->where('is_default', true)
            ->first();
        $logoPath = PdfImage::resolvePublicStoragePath($template?->logo_path);

        $rows = [];
        $serial = 1;
        foreach ($entries as $entry) {
            $rows[] = [
                'serial' => $serial++,
                'date' => $entry->conveyance_date?->format('d M Y'),
                'from' => $entry->started_from,
                'departure' => $this->conveyance->formatTime12((string) $entry->departure_time),
                'to' => $entry->destination,
                'arrival' => $this->conveyance->formatTime12((string) $entry->arrival_time),
                'means' => $entry->transportMeansLabel(),
                'amount' => number_format((float) $entry->amount, 2),
                'remarks' => $entry->remarks ?: '—',
            ];
        }

        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.daily-conveyance-report', [
            'logoPath' => $logoPath,
            'companyName' => $org?->name ?? 'Alektra Renewable',
            'employeeName' => $owner->name,
            'employeeCode' => $owner->employee_code,
            'designation' => $owner->designation,
            'department' => $owner->department,
            'roles' => $owner->getRoleNames()->implode(', '),
            'monthLabel' => $monthLabel,
            'status' => ucfirst((string) ($report?->status ?? 'draft')),
            'submittedAt' => $report?->submitted_at?->timezone(config('app.timezone'))->format('d M Y h:i A'),
            'approvedAt' => $report?->approved_at?->timezone(config('app.timezone'))->format('d M Y h:i A'),
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d M Y h:i A'),
            'rows' => $rows,
            'monthlyTotal' => number_format($total, 2),
            'isApproved' => ($report?->status ?? '') === DailyConveyanceMonthlyReport::STATUS_APPROVED
                || ($report?->status ?? '') === DailyConveyanceMonthlyReport::STATUS_LOCKED,
            'submitterName' => $report?->submitter?->name ?? $owner->name,
            'approverName' => $report?->approver?->name,
        ]));

        $binary = $pdf->output();
        $safeName = Str::slug($owner->name) ?: 'employee';
        $filename = 'Daily-Conveyance-'.$safeName.'-'.Carbon::create($year, $month, 1)->format('F-Y').'.pdf';

        if ($report) {
            AuditService::logSensitiveAction(
                event: 'daily_conveyance.pdf_downloaded',
                module: 'reporting',
                model: $report,
                newValues: ['year' => $year, 'month' => $month, 'total' => $total],
            );
        }

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
