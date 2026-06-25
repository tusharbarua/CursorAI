<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class PayslipResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
            'payroll_period_id' => $this->payroll_period_id,
            'payroll_period' => new PayrollPeriodResource($this->whenLoaded('payrollPeriod')),
            'month' => (int) $this->month,
            'year' => (int) $this->year,
            'gross_salary' => (float) $this->gross_salary,
            'total_deduction' => (float) $this->total_deduction,
            'net_payable' => (float) $this->net_payable,
            'payment_status' => $this->payment_status,
            'pdf_path' => $this->pdf_path,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
