<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Payslip;
use App\Support\PdfRenderer;
use App\Support\PrivateStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use RuntimeException;

class PayslipPdfService
{
    public function generate(Payslip $payslip): \Barryvdh\DomPDF\PDF
    {
        $payslip->load(['employee.department', 'employee.designationRelation', 'payrollPeriod', 'payrollItem']);

        return PdfRenderer::configure(Pdf::loadView('pdf.payslip', [
            'payslip' => $payslip,
            'employee' => $payslip->employee,
            'period' => $payslip->payrollPeriod,
            'item' => $payslip->payrollItem,
        ]));
    }

    public function store(Payslip $payslip): string
    {
        $binary = $this->generate($payslip)->output();
        $path = "payslips/{$payslip->organization_id}/{$payslip->id}.pdf";
        if (! PrivateStorage::put('local', $path, $binary)) {
            throw new RuntimeException('Failed to store payslip PDF in private storage.');
        }
        $payslip->update(['pdf_path' => $path]);

        return $path;
    }

    public function download(Payslip $payslip): Response
    {
        $filename = sprintf('payslip-%s-%02d-%d.pdf', $payslip->employee?->employee_code ?? $payslip->employee_id, $payslip->month, $payslip->year);

        return $this->generate($payslip)->download($filename);
    }

    public function stream(Payslip $payslip): Response
    {
        return $this->generate($payslip)->stream("payslip-{$payslip->id}.pdf");
    }
}
