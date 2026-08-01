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
        $dataset = $this->conveyance->buildPeriodDataset($targetUserId, $year, $month);
        if ($dataset['entry_count'] < 1) {
            abort(422, 'No conveyance entries found for this month.');
        }

        $owner = User::query()->findOrFail($targetUserId);
        $report = DailyConveyanceMonthlyReport::query()
            ->with(['submitter', 'approver'])
            ->where('user_id', $targetUserId)
            ->where('report_year', $year)
            ->where('report_month', $month)
            ->first();

        $monthly = $dataset['monthly'];
        $monthLabel = Carbon::create($year, $month, 1)->format('F Y');
        $org = Organization::query()->find($owner->organization_id);

        $template = QuotationTemplate::query()
            ->where('organization_id', $owner->organization_id)
            ->where('is_default', true)
            ->first();
        $logoPath = PdfImage::resolvePublicStoragePath($template?->logo_path);

        $status = (string) ($report?->status ?? 'draft');
        $isApproved = in_array($status, [
            DailyConveyanceMonthlyReport::STATUS_APPROVED,
            DailyConveyanceMonthlyReport::STATUS_LOCKED,
        ], true);

        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.daily-conveyance-report', [
            'logoPath' => $logoPath,
            'companyName' => $org?->name ?? 'Alektra Renewable',
            'employeeName' => $owner->name,
            'employeeCode' => $owner->employee_code,
            'designation' => $owner->designation,
            'department' => $owner->department,
            'roles' => $owner->getRoleNames()->implode(', '),
            'monthLabel' => $monthLabel,
            'status' => ucfirst($status),
            'submittedAt' => $report?->submitted_at?->timezone(config('app.timezone'))->format('d M Y h:i A'),
            'approvedAt' => $report?->approved_at?->timezone(config('app.timezone'))->format('d M Y h:i A'),
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d M Y h:i A'),
            'groups' => $dataset['groups'],
            'monthly' => $monthly,
            'monthlyConveyance' => number_format($monthly['conveyance_total'], 2),
            'monthlyFood' => number_format($monthly['food_cost'], 2),
            'monthlyMisc' => number_format($monthly['miscellaneous_cost'], 2),
            'monthlyGross' => number_format($monthly['gross_cost'], 2),
            'monthlyAdvance' => number_format($monthly['advance_received'], 2),
            'monthlyDue' => number_format($monthly['due_to_employee'], 2),
            'monthlyExcess' => number_format($monthly['excess_advance'], 2),
            'netLabel' => $monthly['net_label'],
            'isApproved' => $isApproved,
            'submitterName' => $report?->submitter?->name ?? $owner->name,
            'approverName' => $report?->approver?->name,
            'independenceNote' => 'No amount has been carried forward from any previous month or into any subsequent month.',
        ]))->setPaper('a4', 'landscape');

        $binary = $pdf->output();
        $safeName = Str::slug($owner->name) ?: 'employee';
        $filename = 'Daily-Conveyance-'.$safeName.'-'.Carbon::create($year, $month, 1)->format('F-Y').'.pdf';

        if ($report) {
            AuditService::logSensitiveAction(
                event: 'daily_conveyance.pdf_downloaded',
                module: 'reporting',
                model: $report,
                newValues: [
                    'year' => $year,
                    'month' => $month,
                    'conveyance_total' => $monthly['conveyance_total'],
                    'gross_total' => $monthly['gross_cost'],
                    'net_position' => $monthly['net_position'],
                ],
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
