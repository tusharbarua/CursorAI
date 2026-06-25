<?php

namespace App\Http\Resources\HR;

use App\Http\Resources\BaseApiResource;
use Illuminate\Http\Request;

class PayrollItemResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payroll_run_id' => $this->payroll_run_id,
            'employee_id' => $this->employee_id,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
            'basic_salary' => (float) $this->basic_salary,
            'allowances' => (float) $this->allowances,
            'overtime' => (float) $this->overtime,
            'gross_pay' => (float) $this->gross_pay,
            'tax_deduction' => (float) $this->tax_deduction,
            'pf_deduction' => (float) $this->pf_deduction,
            'other_deductions' => (float) $this->other_deductions,
            'net_pay' => (float) $this->net_pay,
        ];
    }
}
