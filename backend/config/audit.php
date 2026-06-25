<?php

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Documents\Models\Document;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\PayrollPeriod;
use App\Modules\HR\Models\PayrollRun;
use App\Modules\HR\Models\Payslip;
use App\Modules\HR\Models\SalaryStructure;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Projects\Models\InstallationCertificate;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;

return [
    'models' => [
        Invoice::class,
        InvoicePayment::class,
        JournalEntry::class,
        PurchaseOrder::class,
        VendorBill::class,
        Document::class,
        InstallationCertificate::class,
        Employee::class,
        LeaveRequest::class,
        SalaryStructure::class,
        PayrollPeriod::class,
        PayrollRun::class,
        Payslip::class,
    ],

    'modules' => [
        Invoice::class => 'sales',
        InvoicePayment::class => 'sales',
        JournalEntry::class => 'accounting',
        PurchaseOrder::class => 'procurement',
        VendorBill::class => 'procurement',
        Document::class => 'documents',
        InstallationCertificate::class => 'projects',
        Employee::class => 'hr',
        LeaveRequest::class => 'hr',
        SalaryStructure::class => 'hr',
        PayrollPeriod::class => 'hr',
        PayrollRun::class => 'hr',
        Payslip::class => 'hr',
    ],
];
