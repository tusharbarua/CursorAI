<?php

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Documents\Models\Document;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDocument;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\PayrollPeriod;
use App\Modules\HR\Models\PayrollRun;
use App\Modules\HR\Models\Payslip;
use App\Modules\HR\Models\SalaryStructure;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Projects\Models\InstallationCertificate;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Models\ProjectExpenseNote;
use App\Modules\Projects\Models\ProjectExpenseReport;
use App\Modules\Projects\Models\ProjectProgressEntry;
use App\Modules\Projects\Models\ProjectReceivedEntry;
use App\Modules\Reporting\Models\DailyConveyanceDaySummary;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Modules\Reporting\Models\DailyConveyanceMonthlyReport;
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
        ProjectExpenseEntry::class,
        ProjectReceivedEntry::class,
        ProjectProgressEntry::class,
        ProjectExpenseNote::class,
        ProjectExpenseReport::class,
        DailyConveyanceEntry::class,
        DailyConveyanceDaySummary::class,
        DailyConveyanceMonthlyReport::class,
        Employee::class,
        EmployeeDocument::class,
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
        ProjectExpenseEntry::class => 'projects',
        ProjectReceivedEntry::class => 'projects',
        ProjectProgressEntry::class => 'projects',
        ProjectExpenseNote::class => 'projects',
        ProjectExpenseReport::class => 'projects',
        DailyConveyanceEntry::class => 'reporting',
        DailyConveyanceDaySummary::class => 'reporting',
        DailyConveyanceMonthlyReport::class => 'reporting',
        Employee::class => 'hr',
        EmployeeDocument::class => 'hr',
        LeaveRequest::class => 'hr',
        SalaryStructure::class => 'hr',
        PayrollPeriod::class => 'hr',
        PayrollRun::class => 'hr',
        Payslip::class => 'hr',
    ],
];
