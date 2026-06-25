<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Services\NotificationService;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\PayrollItem;
use App\Modules\HR\Models\PayrollPeriod;
use App\Modules\HR\Models\PayrollRun;
use App\Modules\HR\Models\Payslip;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayrollService
{
    public function __construct(
        protected NotificationService $notifications,
        protected PayslipPdfService $payslipPdf
    ) {}

    public function paginatePeriods(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = PayrollPeriod::query()->where('organization_id', $organizationId);

        if ($year = $filters['year'] ?? null) {
            $query->where('year', $year);
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('year')->orderByDesc('month')->paginate($perPage);
    }

    public function createPeriod(int $organizationId, array $data): PayrollPeriod
    {
        $periodNumber = $data['period_number'] ?? sprintf('PAY-%04d-%02d', $data['year'], $data['month']);

        return PayrollPeriod::create([
            'organization_id' => $organizationId,
            'period_number' => $periodNumber,
            'month' => $data['month'],
            'year' => $data['year'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'status' => 'draft',
        ]);
    }

    public function runPayroll(PayrollPeriod $period, int $processedBy): PayrollRun
    {
        return DB::transaction(function () use ($period, $processedBy) {
            if (! in_array($period->status, ['draft', 'processing'], true)) {
                throw new InvalidArgumentException('Payroll period cannot be processed in current status.');
            }

            $period->update(['status' => 'processing']);

            $runNumber = sprintf('RUN-%s-%02d', $period->period_number, PayrollRun::query()->where('payroll_period_id', $period->id)->count() + 1);

            $run = PayrollRun::create([
                'organization_id' => $period->organization_id,
                'payroll_period_id' => $period->id,
                'run_number' => $runNumber,
                'month' => $period->month,
                'year' => $period->year,
                'pay_date' => $period->end_date,
                'status' => 'processed',
                'processed_by' => $processedBy,
                'processed_at' => now(),
            ]);

            $employees = Employee::query()
                ->where('organization_id', $period->organization_id)
                ->where('is_active', true)
                ->get();

            $totalGross = 0;
            $totalDeductions = 0;
            $totalNet = 0;

            foreach ($employees as $employee) {
                $gross = (float) ($employee->gross_salary ?: $employee->basic_salary);
                $deductions = (float) $employee->provident_fund + (float) $employee->tax_deduction + (float) $employee->other_deduction;
                $net = (float) ($employee->net_salary ?: ($gross - $deductions));
                $allowances = $gross - (float) $employee->basic_salary;

                $item = PayrollItem::create([
                    'organization_id' => $period->organization_id,
                    'payroll_run_id' => $run->id,
                    'employee_id' => $employee->id,
                    'basic_salary' => $employee->basic_salary,
                    'allowances' => max(0, $allowances),
                    'overtime' => 0,
                    'gross_pay' => $gross,
                    'tax_deduction' => $employee->tax_deduction,
                    'pf_deduction' => $employee->provident_fund,
                    'other_deductions' => $employee->other_deduction,
                    'net_pay' => $net,
                ]);

                $payslip = Payslip::create([
                    'organization_id' => $period->organization_id,
                    'employee_id' => $employee->id,
                    'payroll_period_id' => $period->id,
                    'payroll_run_id' => $run->id,
                    'payroll_item_id' => $item->id,
                    'month' => $period->month,
                    'year' => $period->year,
                    'gross_salary' => $gross,
                    'total_deduction' => $deductions,
                    'net_payable' => $net,
                    'payment_status' => 'pending',
                ]);

                $this->payslipPdf->store($payslip);

                $totalGross += $gross;
                $totalDeductions += $deductions;
                $totalNet += $net;
            }

            $run->update([
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_net' => $totalNet,
            ]);

            $period->update([
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_net' => $totalNet,
                'status' => 'processing',
            ]);

            $this->notifications->notifyPayrollGenerated($period->organization_id, [
                'payroll_period_id' => $period->id,
                'payroll_run_id' => $run->id,
                'period_number' => $period->period_number,
            ], $processedBy);

            return $run->load('items.employee');
        });
    }

    public function approvePeriod(PayrollPeriod $period, int $approvedBy): PayrollPeriod
    {
        $period->update([
            'status' => 'approved',
            'approved_by' => $approvedBy,
            'approved_at' => now(),
        ]);

        return $period->fresh(['approvedBy']);
    }

    public function listItems(PayrollRun $run): \Illuminate\Support\Collection
    {
        return PayrollItem::query()
            ->where('payroll_run_id', $run->id)
            ->with('employee')
            ->orderBy('employee_id')
            ->get();
    }
}
