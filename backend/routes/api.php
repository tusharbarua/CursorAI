<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\FieldSyncController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PublicCertificateVerifyController;
use App\Http\Controllers\Api\V1\PublicQuotationVerifyController;
use App\Http\Controllers\Api\V1\SystemController;
use App\Modules\Accounting\Controllers\Api\V1\AccountingPayableController;
use App\Modules\Accounting\Controllers\Api\V1\AccountingReceivableController;
use App\Modules\Accounting\Controllers\Api\V1\AccountingReportController;
use App\Modules\Accounting\Controllers\Api\V1\AccountingSettingsController;
use App\Modules\Accounting\Controllers\Api\V1\BankAccountController;
use App\Modules\Accounting\Controllers\Api\V1\ChartOfAccountController;
use App\Modules\Accounting\Controllers\Api\V1\CustomerReceiptController;
use App\Modules\Accounting\Controllers\Api\V1\FixedAssetController;
use App\Modules\Accounting\Controllers\Api\V1\JournalEntryController;
use App\Modules\Core\Controllers\Api\V1\ActivityLogController;
use App\Modules\Core\Controllers\Api\V1\CompanySettingsController;
use App\Modules\Core\Controllers\Api\V1\FinancialYearController;
use App\Modules\Core\Controllers\Api\V1\NotificationController;
use App\Modules\Core\Controllers\Api\V1\RoleController;
use App\Modules\Core\Controllers\Api\V1\UserController;
use App\Modules\Documents\Controllers\Api\V1\DocumentBundleController;
use App\Modules\Documents\Controllers\Api\V1\DocumentChecklistController;
use App\Modules\Documents\Controllers\Api\V1\DocumentCommentController;
use App\Modules\Documents\Controllers\Api\V1\DocumentFolderController;
use App\Modules\Documents\Controllers\Api\V1\DocumentSearchController;
use App\Modules\Documents\Controllers\Api\V1\DocumentVersionController;
use App\Modules\Documents\Controllers\Api\V1\MediaAlbumController;
use App\Modules\Documents\Controllers\Api\V1\ProjectDocumentController;
use App\Modules\HR\Controllers\Api\V1\AppraisalController;
use App\Modules\HR\Controllers\Api\V1\AttendanceController;
use App\Modules\HR\Controllers\Api\V1\DepartmentController;
use App\Modules\HR\Controllers\Api\V1\DesignationController;
use App\Modules\HR\Controllers\Api\V1\EmployeeController;
use App\Modules\HR\Controllers\Api\V1\EmployeeDocumentController;
use App\Modules\HR\Controllers\Api\V1\HrDashboardController;
use App\Modules\HR\Controllers\Api\V1\LeaveController;
use App\Modules\HR\Controllers\Api\V1\PayrollController;
use App\Modules\HR\Controllers\Api\V1\PayslipController;
use App\Modules\HR\Controllers\Api\V1\ShiftController;
use App\Modules\Inventory\Controllers\Api\V1\InventoryReportController;
use App\Modules\Inventory\Controllers\Api\V1\ProductCategoryController;
use App\Modules\Inventory\Controllers\Api\V1\ProductController;
use App\Modules\Inventory\Controllers\Api\V1\StockMovementController;
use App\Modules\Inventory\Controllers\Api\V1\StockTransferController;
use App\Modules\Inventory\Controllers\Api\V1\WarehouseController;
use App\Modules\Procurement\Controllers\Api\V1\GoodsReceivedNoteController;
use App\Modules\Procurement\Controllers\Api\V1\ProcurementSettingsController;
use App\Modules\Procurement\Controllers\Api\V1\PurchaseOrderController;
use App\Modules\Procurement\Controllers\Api\V1\SupplierController;
use App\Modules\Procurement\Controllers\Api\V1\SupplierLedgerEntryController;
use App\Modules\Procurement\Controllers\Api\V1\SupplierQuotationController;
use App\Modules\Procurement\Controllers\Api\V1\VendorBillController;
use App\Modules\Projects\Controllers\Api\V1\InstallationCertificateController;
use App\Modules\Projects\Controllers\Api\V1\NetMeteringTrackerController;
use App\Modules\Projects\Controllers\Api\V1\ProjectBomController;
use App\Modules\Projects\Controllers\Api\V1\ProjectController;
use App\Modules\Projects\Controllers\Api\V1\ProjectExpenseTrackingController;
use App\Modules\Projects\Controllers\Api\V1\ProjectMaterialDispatchController;
use App\Modules\Projects\Controllers\Api\V1\ProjectSiteReportController;
use App\Modules\Projects\Controllers\Api\V1\ProjectStageController;
use App\Modules\Projects\Controllers\Api\V1\ProjectTaskController;
use App\Modules\Reporting\Controllers\Api\V1\DailyConveyanceController;
use App\Modules\Reporting\Controllers\Api\V1\DashboardController;
use App\Modules\Sales\Controllers\Api\V1\CustomerController;
use App\Modules\Sales\Controllers\Api\V1\DeliveryChallanController;
use App\Modules\Sales\Controllers\Api\V1\InvoiceController;
use App\Modules\Sales\Controllers\Api\V1\LeadController;
use App\Modules\Sales\Controllers\Api\V1\QuotationController;
use App\Modules\Sales\Controllers\Api\V1\QuotationCostingController;
use App\Modules\Sales\Controllers\Api\V1\QuotationTemplateController;
use App\Modules\Sales\Controllers\Api\V1\QuotationTermsController;
use App\Modules\Solar\Controllers\Api\V1\CalculatorController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('health', [HealthController::class, 'health'])
        ->middleware('throttle:30,1')
        ->name('system.health');
    Route::get('public/certificate/verify/{certificateNumber}', [PublicCertificateVerifyController::class, 'show'])
        ->name('public.certificate.verify');
    Route::get('public/quotations/verify/{token}', [PublicQuotationVerifyController::class, 'show'])
        ->middleware('throttle:30,1')
        ->name('public.quotations.verify');
    Route::get('public/quotations/verify/{token}/pdf', [PublicQuotationVerifyController::class, 'pdf'])
        ->middleware('throttle:20,1')
        ->name('public.quotations.verify.pdf');

    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
        Route::get('verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware('signed')
            ->name('verification.verify');

        Route::middleware(['auth:sanctum', 'org'])->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
            Route::get('me', [AuthController::class, 'me'])->name('auth.me');
            Route::post('refresh', [AuthController::class, 'refresh'])->name('auth.refresh');
            Route::put('password', [AuthController::class, 'updatePassword'])->name('auth.password');
            Route::post('email/verification-notification', [AuthController::class, 'sendVerification']);
        });
    });

    Route::get('documents/{document}/signed-download', [ProjectDocumentController::class, 'signedDownload'])
        ->middleware('signed')
        ->name('documents.signed-download');
    Route::get('hr/employees/{employee}/photo/signed', [EmployeeController::class, 'signedPhoto'])
        ->middleware('signed')
        ->name('hr.employee-photo.signed');

    Route::middleware(['auth:sanctum', 'org', 'password.changed', 'rbac', 'financial.routes', 'throttle:60,1'])->group(function () {
        Route::get('health/queue', [HealthController::class, 'queueStatus'])->name('system.health.detailed');
        Route::get('system/storage', [SystemController::class, 'storageUsage'])->name('system.storage');

        Route::prefix('field')->name('field.')->group(function () {
            Route::post('sync/photos', [FieldSyncController::class, 'uploadPhotos'])->name('sync.photos');
            Route::get('sync/{token}', [FieldSyncController::class, 'syncStatus'])->name('sync.status');
            Route::get('sync-conflicts', [FieldSyncController::class, 'syncConflicts'])->name('sync.conflicts');
        });

        Route::prefix('core')->name('core.')->group(function () {
            Route::get('company', [CompanySettingsController::class, 'show'])->name('company.show');
            Route::put('company/organization', [CompanySettingsController::class, 'updateOrganization'])->name('company.updateOrganization');
            Route::put('company/settings', [CompanySettingsController::class, 'updateSettings'])->name('company.updateSettings');
            Route::apiResource('users', UserController::class);
            Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('roles/permission-matrix', [RoleController::class, 'permissionMatrix'])->name('roles.permission-matrix');
            Route::put('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->name('roles.sync');
            Route::get('financial-years', [FinancialYearController::class, 'index'])->name('financial-years.index');
            Route::post('financial-years', [FinancialYearController::class, 'store'])->name('financial-years.store');
            Route::get('financial-years/{financialYear}', [FinancialYearController::class, 'show'])->name('financial-years.show');
            Route::post('financial-years/{financialYear}/activate', [FinancialYearController::class, 'activate'])->name('financial-years.activate');
            Route::post('financial-years/{financialYear}/deactivate', [FinancialYearController::class, 'deactivate'])->name('financial-years.deactivate');
            Route::post('financial-years/{financialYear}/close', [FinancialYearController::class, 'close'])->name('financial-years.close');
            Route::post('financial-years/{financialYear}/generate-periods', [FinancialYearController::class, 'generatePeriods'])->name('financial-years.generatePeriods');
            Route::post('fiscal-periods/{fiscalPeriod}/close', [FinancialYearController::class, 'closePeriod'])->name('fiscal-periods.closePeriod');
            Route::post('fiscal-periods/{fiscalPeriod}/reopen', [FinancialYearController::class, 'reopenPeriod'])->name('fiscal-periods.reopenPeriod');
            Route::get('audit-logs', [ActivityLogController::class, 'auditLogs'])->name('audit-logs.index');
            Route::get('sessions', [ActivityLogController::class, 'sessions'])->name('sessions.index');
            Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
            Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        });

        Route::prefix('accounting')->name('accounting.')->group(function () {
            Route::apiResource('chart-of-accounts', ChartOfAccountController::class);
            Route::apiResource('journal-entries', JournalEntryController::class);
            Route::post('journal-entries/{journal_entry}/post', [JournalEntryController::class, 'post'])->name('journal-entries.post');
            Route::post('journal-entries/{journal_entry}/reverse', [JournalEntryController::class, 'reverse'])->name('journal-entries.reverse');
            Route::get('reports/trial-balance', [JournalEntryController::class, 'trialBalance'])->name('reports.trial-balance');
            Route::get('reports/ledger/{accountId}', [JournalEntryController::class, 'ledger'])->name('reports.ledger');
            Route::get('reports/profit-and-loss', [AccountingReportController::class, 'profitAndLoss'])->name('reports.profit-and-loss');
            Route::get('reports/balance-sheet', [AccountingReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
            Route::get('reports/cash-flow', [AccountingReportController::class, 'cashFlow'])->name('reports.cash-flow');
            Route::get('reports/control-ar-ap', [AccountingReportController::class, 'controlArAp'])->name('reports.control-ar-ap');
            Route::get('reports/control-inventory', [AccountingReportController::class, 'controlInventory'])->name('reports.control-inventory');
            Route::get('reports/vat-sales', [AccountingReportController::class, 'vatSalesRegister'])->name('reports.vat-sales');
            Route::get('reports/vat-purchases', [AccountingReportController::class, 'vatPurchaseRegister'])->name('reports.vat-purchases');
            Route::get('reports/vat-output-summary', [AccountingReportController::class, 'vatOutputSummary'])->name('reports.vat-output-summary');
            Route::get('reports/vat-input-summary', [AccountingReportController::class, 'vatInputSummary'])->name('reports.vat-input-summary');
            Route::get('reports/vat-liability-summary', [AccountingReportController::class, 'vatLiabilitySummary'])->name('reports.vat-liability-summary');
            Route::get('reports/vat-zero-rated', [AccountingReportController::class, 'vatZeroRated'])->name('reports.vat-zero-rated');
            Route::get('reports/vat-exempt', [AccountingReportController::class, 'vatExempt'])->name('reports.vat-exempt');
            Route::get('reports/vat-out-of-scope', [AccountingReportController::class, 'vatOutOfScope'])->name('reports.vat-out-of-scope');
            Route::get('reports/export/trial-balance', [AccountingReportController::class, 'exportTrialBalanceCsv'])->name('reports.export.trial-balance');
            Route::get('reports/export/inventory-control', [AccountingReportController::class, 'exportInventoryControlCsv'])->name('reports.export.inventory-control');
            Route::get('reports/export/vat-sales', [AccountingReportController::class, 'exportVatSalesCsv'])->name('reports.export.vat-sales');
            Route::get('reports/export/vat-purchases', [AccountingReportController::class, 'exportVatPurchaseCsv'])->name('reports.export.vat-purchases');
            Route::get('reports/export/customer-ledger', [AccountingReportController::class, 'exportCustomerLedgerCsv'])->name('reports.export.customer-ledger');
            Route::get('reports/export/supplier-ledger', [AccountingReportController::class, 'exportSupplierLedgerCsv'])->name('reports.export.supplier-ledger');
            Route::get('reports/export/ar-ageing', [AccountingReportController::class, 'exportArAgeingCsv'])->name('reports.export.ar-ageing');
            Route::get('reports/export/ap-ageing', [AccountingReportController::class, 'exportApAgeingCsv'])->name('reports.export.ap-ageing');
            Route::get('reports/export/profit-and-loss', [AccountingReportController::class, 'exportProfitAndLossCsv'])->name('reports.export.profit-and-loss');
            Route::get('reports/export/balance-sheet', [AccountingReportController::class, 'exportBalanceSheetCsv'])->name('reports.export.balance-sheet');

            Route::get('dashboard', [AccountingReceivableController::class, 'dashboard'])->name('dashboard');
            Route::get('customers', [AccountingReceivableController::class, 'customers'])->name('customers.index');
            Route::get('customers/{customer}', [AccountingReceivableController::class, 'customerProfile'])->name('customers.show');
            Route::get('customers/{customer}/ledger', [AccountingReceivableController::class, 'customerLedger'])->name('customers.ledger');
            Route::get('customers/{customer}/ledger/classic-pdf', [AccountingReceivableController::class, 'classicLedgerPdf'])->name('customers.ledger.classic-pdf');
            Route::get('customers/{customer}/ledger/statement-pdf', [AccountingReceivableController::class, 'modernStatementPdf'])->name('customers.ledger.statement-pdf');

            Route::post('customer-receipts', [CustomerReceiptController::class, 'store'])->name('customer-receipts.store');
            Route::post('customer-receipts/{payment}/reverse', [CustomerReceiptController::class, 'reverse'])->name('customer-receipts.reverse');
            Route::get('customer-receipts/{payment}/pdf', [CustomerReceiptController::class, 'pdf'])->name('customer-receipts.pdf');
            Route::get('customer-advances', [CustomerReceiptController::class, 'advances'])->name('customer-advances.index');
            Route::post('customer-advances/{payment}/allocate', [CustomerReceiptController::class, 'allocate'])->name('customer-advances.allocate');
            Route::post('customer-advances/{payment}/reverse', [CustomerReceiptController::class, 'reverse'])->name('customer-advances.reverse');

            Route::get('suppliers', [AccountingPayableController::class, 'suppliers'])->name('suppliers.index');
            Route::get('suppliers/{supplier}', [AccountingPayableController::class, 'supplierProfile'])->name('suppliers.show');
            Route::get('suppliers/{supplier}/ledger', [AccountingPayableController::class, 'supplierLedger'])->name('suppliers.ledger');
            Route::get('suppliers/{supplier}/ledger/classic-pdf', [AccountingPayableController::class, 'classicLedgerPdf'])->name('suppliers.ledger.classic-pdf');
            Route::get('suppliers/{supplier}/ledger/statement-pdf', [AccountingPayableController::class, 'modernStatementPdf'])->name('suppliers.ledger.statement-pdf');
            Route::get('payable/summary', [AccountingPayableController::class, 'summary'])->name('payable.summary');
            Route::get('ageing/receivable', [AccountingReceivableController::class, 'ageingReceivable'])->name('ageing.receivable');
            Route::get('ageing/payable', [AccountingPayableController::class, 'ageingPayable'])->name('ageing.payable');

            Route::get('bank-accounts', [BankAccountController::class, 'index'])->name('bank-accounts.index');
            Route::post('bank-accounts', [BankAccountController::class, 'store'])->name('bank-accounts.store');
            Route::put('bank-accounts/{bankAccount}', [BankAccountController::class, 'update'])->name('bank-accounts.update');
            Route::get('bank-accounts/{bankAccount}/transactions', [BankAccountController::class, 'transactions'])->name('bank-accounts.transactions');
            Route::post('bank-accounts/transfer', [BankAccountController::class, 'transfer'])->name('bank-accounts.transfer');
            Route::post('bank-accounts/{bankAccount}/reconcile', [BankAccountController::class, 'reconcile'])->name('bank-accounts.reconcile');
            Route::get('bank-accounts/{bankAccount}/reconciliations', [BankAccountController::class, 'reconciliations'])->name('bank-accounts.reconciliations.index');
            Route::post('bank-accounts/{bankAccount}/reconciliations/{bankReconciliation}/reopen', [BankAccountController::class, 'reopenReconciliation'])->name('bank-accounts.reconciliations.reopen');

            Route::get('fixed-assets', [FixedAssetController::class, 'index'])->name('fixed-assets.index');
            Route::post('fixed-assets', [FixedAssetController::class, 'store'])->name('fixed-assets.store');
            Route::get('fixed-assets/{fixedAsset}', [FixedAssetController::class, 'show'])->name('fixed-assets.show');
            Route::put('fixed-assets/{fixedAsset}', [FixedAssetController::class, 'update'])->name('fixed-assets.update');
            Route::post('fixed-assets/{fixedAsset}/activate', [FixedAssetController::class, 'activate'])->name('fixed-assets.activate');
            Route::post('fixed-assets/{fixedAsset}/dispose', [FixedAssetController::class, 'dispose'])->name('fixed-assets.dispose');

            Route::get('settings/mappings', [AccountingSettingsController::class, 'mappings'])->name('settings.mappings');
            Route::put('settings/mappings', [AccountingSettingsController::class, 'updateMapping'])->name('settings.mappings.update');
            Route::get('settings/tax-codes', [AccountingSettingsController::class, 'taxCodes'])->name('settings.tax-codes');
            Route::post('settings/tax-codes', [AccountingSettingsController::class, 'storeTaxCode'])->name('settings.tax-codes.store');
        });

        Route::prefix('sales')->name('sales.')->group(function () {
            Route::get('customers/export', [CustomerController::class, 'export'])->name('customers.export');
            Route::apiResource('customers', CustomerController::class);
            Route::get('customers/{customer}/ledger', [CustomerController::class, 'ledger'])->name('customers.ledger');
            Route::get('customers/{customer}/aging', [CustomerController::class, 'aging'])->name('customers.aging');
            Route::get('customers/{customer}/transactions', [CustomerController::class, 'transactions'])->name('customers.transactions');
            Route::apiResource('leads', LeadController::class);
            Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');

            Route::get('quotations/products/lookup', [QuotationController::class, 'productLookup'])->name('quotations.products.lookup');
            Route::get('quotations/products/categories', [QuotationController::class, 'productCategories'])->name('quotations.products.categories');
            Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
            Route::get('quotations/{quotation}/preview', [QuotationController::class, 'preview'])->name('quotations.preview');
            Route::post('quotations/{quotation}/email', [QuotationController::class, 'email'])->name('quotations.email');
            Route::post('quotations/{quotation}/submit', [QuotationController::class, 'submit'])->name('quotations.submit');
            Route::post('quotations/{quotation}/approve', [QuotationController::class, 'approve'])->name('quotations.approve');
            Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
            Route::post('quotations/{quotation}/revision', [QuotationController::class, 'revision'])->name('quotations.revision');
            Route::post('quotations/{quotation}/convert-invoice', [QuotationController::class, 'convertInvoice'])->name('quotations.convert-invoice');
            Route::post('quotations/{quotation}/convert-project', [QuotationController::class, 'convertProject'])->name('quotations.convert-project');
            Route::post('quotations/{quotation}/outcome/pending-decision', [QuotationController::class, 'markPendingDecision'])->name('quotations.outcome.pending-decision');
            Route::post('quotations/{quotation}/outcome/unsold', [QuotationController::class, 'markUnsold'])->name('quotations.outcome.unsold');
            Route::post('quotations/{quotation}/outcome/sold', [QuotationController::class, 'markSold'])->name('quotations.outcome.sold');
            Route::post('quotations/{quotation}/outcome/archive', [QuotationController::class, 'archive'])->name('quotations.outcome.archive');
            Route::post('quotations/{quotation}/verification/revoke', [QuotationController::class, 'revokeVerification'])->name('quotations.verification.revoke');
            Route::get('quotations/{quotation}/versions', [QuotationController::class, 'versions'])->name('quotations.versions');
            Route::get('quotations/{quotation}/costing', [QuotationCostingController::class, 'show'])->name('quotations.costing.show');
            Route::put('quotations/{quotation}/costing', [QuotationCostingController::class, 'update'])->name('quotations.costing.update');
            Route::apiResource('quotations', QuotationController::class);

            Route::post('quotation-templates/{quotation_template}/logo', [QuotationTemplateController::class, 'uploadLogo'])->name('quotation-templates.logo');
            Route::post('quotation-templates/{quotation_template}/cover', [QuotationTemplateController::class, 'uploadCover'])->name('quotation-templates.cover');
            Route::post('quotation-templates/{quotation_template}/signature', [QuotationTemplateController::class, 'uploadSignature'])->name('quotation-templates.signature');
            Route::post('quotation-templates/{quotation_template}/proposal-signature', [QuotationTemplateController::class, 'uploadProposalSignature'])->name('quotation-templates.proposal-signature');
            Route::delete('quotation-templates/{quotation_template}/proposal-signature', [QuotationTemplateController::class, 'removeProposalSignature'])->name('quotation-templates.proposal-signature.remove');
            Route::put('quotation-templates/{quotation_template}/proposal-signature-settings', [QuotationTemplateController::class, 'updateProposalSignatureSettings'])->name('quotation-templates.proposal-signature-settings');
            Route::post('quotation-templates/{quotation_template}/watermark', [QuotationTemplateController::class, 'uploadWatermark'])->name('quotation-templates.watermark');
            Route::apiResource('quotation-templates', QuotationTemplateController::class);

            Route::put('quotation-terms/{quotation_term}/clauses', [QuotationTermsController::class, 'syncClauses'])->name('quotation-terms.clauses.sync');
            Route::post('quotation-terms/{quotation_term}/clauses/reorder', [QuotationTermsController::class, 'reorderClauses'])->name('quotation-terms.clauses.reorder');
            Route::apiResource('quotation-terms', QuotationTermsController::class);

            Route::get('invoices/aging-summary', [InvoiceController::class, 'agingSummary'])->name('invoices.aging-summary');
            Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
            Route::get('invoices/{invoice}/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
            Route::get('invoices/{invoice}/posting-readiness', [InvoiceController::class, 'postingReadiness'])->name('invoices.postingReadiness');
            Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email'])->name('invoices.email');
            Route::post('invoices/{invoice}/post', [InvoiceController::class, 'post'])->name('invoices.post');
            Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->name('invoices.payments');
            Route::post('invoices/{invoice}/credit-note', [InvoiceController::class, 'creditNote'])->name('invoices.credit-note');
            Route::post('invoices/{invoice}/debit-note', [InvoiceController::class, 'debitNote'])->name('invoices.debit-note');
            Route::post('invoices/{invoice}/revision', [InvoiceController::class, 'revision'])->name('invoices.revision');
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
            Route::apiResource('invoices', InvoiceController::class);

            Route::get('delivery-challans/{delivery_challan}/pdf', [DeliveryChallanController::class, 'pdf'])->name('delivery-challans.pdf');
            Route::post('delivery-challans/{delivery_challan}/dispatch', [DeliveryChallanController::class, 'dispatch'])->name('delivery-challans.dispatch');
            Route::post('delivery-challans/{delivery_challan}/deliver', [DeliveryChallanController::class, 'deliver'])->name('delivery-challans.deliver');
            Route::apiResource('delivery-challans', DeliveryChallanController::class);
        });

        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::apiResource('warehouses', WarehouseController::class);
            Route::apiResource('product-categories', ProductCategoryController::class);
            Route::post('products/{product}/image', [ProductController::class, 'uploadImage'])->name('products.image');
            Route::post('products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');
            Route::apiResource('products', ProductController::class);
            Route::apiResource('stock-movements', StockMovementController::class)->only(['index', 'store']);
            Route::apiResource('stock-transfers', StockTransferController::class);
            Route::post('stock-transfers/{stock_transfer}/approve', [StockTransferController::class, 'approve'])->name('stock-transfers.approve');
            Route::post('stock-transfers/{stock_transfer}/complete', [StockTransferController::class, 'complete'])->name('stock-transfers.complete');
            Route::get('reports/low-stock', [InventoryReportController::class, 'lowStock'])->name('reports.low-stock');
            Route::get('reports/warehouse-summary', [InventoryReportController::class, 'warehouseSummary'])->name('reports.warehouse-summary');
        });

        Route::prefix('procurement')->name('procurement.')->group(function () {
            Route::get('suppliers/export', [SupplierController::class, 'export'])->name('suppliers.export');
            Route::apiResource('suppliers', SupplierController::class);
            Route::get('suppliers/{supplier}/ledger', [SupplierController::class, 'ledger'])->name('suppliers.ledger');
            Route::post('suppliers/{supplier}/ledger-entries', [SupplierLedgerEntryController::class, 'store'])->name('suppliers.ledger-entries.store');
            Route::put('suppliers/{supplier}/ledger-entries/{ledger_entry}', [SupplierLedgerEntryController::class, 'update'])->name('suppliers.ledger-entries.update');
            Route::delete('suppliers/{supplier}/ledger-entries/{ledger_entry}', [SupplierLedgerEntryController::class, 'destroy'])->name('suppliers.ledger-entries.destroy');
            Route::get('suppliers/{supplier}/aging', [SupplierController::class, 'aging'])->name('suppliers.aging');
            Route::get('suppliers/{supplier}/transactions', [SupplierController::class, 'transactions'])->name('suppliers.transactions');

            Route::get('purchase-orders/dashboard-stats', [PurchaseOrderController::class, 'dashboardStats'])->name('purchase-orders.dashboard-stats');
            Route::get('purchase-orders/products/lookup', [PurchaseOrderController::class, 'productLookup'])->name('purchase-orders.products.lookup');
            Route::get('purchase-orders/products/categories', [PurchaseOrderController::class, 'productCategories'])->name('purchase-orders.products.categories');
            Route::get('settings', [ProcurementSettingsController::class, 'show'])->name('settings.show');
            Route::put('settings/po-terms', [ProcurementSettingsController::class, 'updatePoTerms'])->name('settings.po-terms');
            Route::get('purchase-orders/{purchase_order}/pdf', [PurchaseOrderController::class, 'pdf'])->name('purchase-orders.pdf');
            Route::get('purchase-orders/{purchase_order}/preview', [PurchaseOrderController::class, 'preview'])->name('purchase-orders.preview');
            Route::post('purchase-orders/{purchase_order}/email', [PurchaseOrderController::class, 'email'])->name('purchase-orders.email');
            Route::post('purchase-orders/{purchase_order}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
            Route::post('purchase-orders/{purchase_order}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
            Route::post('purchase-orders/{purchase_order}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
            Route::post('purchase-orders/{purchase_order}/revision', [PurchaseOrderController::class, 'revision'])->name('purchase-orders.revision');
            Route::post('purchase-orders/{purchase_order}/send', [PurchaseOrderController::class, 'send'])->name('purchase-orders.send');
            Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
            Route::get('purchase-orders/{purchase_order}/versions', [PurchaseOrderController::class, 'versions'])->name('purchase-orders.versions');
            Route::post('purchase-orders/from-quotation/{supplier_quotation}', [PurchaseOrderController::class, 'createFromQuotation'])->name('purchase-orders.from-quotation');
            Route::apiResource('purchase-orders', PurchaseOrderController::class);

            Route::post('supplier-quotations/compare', [SupplierQuotationController::class, 'compare'])->name('supplier-quotations.compare');
            Route::post('supplier-quotations/{supplier_quotation}/select', [SupplierQuotationController::class, 'select'])->name('supplier-quotations.select');
            Route::apiResource('supplier-quotations', SupplierQuotationController::class);

            Route::post('goods-received-notes/from-po/{purchase_order}', [GoodsReceivedNoteController::class, 'createFromPo'])->name('goods-received-notes.from-po');
            Route::post('goods-received-notes/{goods_received_note}/post', [GoodsReceivedNoteController::class, 'post'])->name('goods-received-notes.post');
            Route::apiResource('goods-received-notes', GoodsReceivedNoteController::class)->only(['index', 'store', 'show']);

            Route::post('vendor-bills/from-grn/{goods_received_note}', [VendorBillController::class, 'createFromGrn'])->name('vendor-bills.from-grn');
            Route::post('vendor-bills/{vendor_bill}/post', [VendorBillController::class, 'post'])->name('vendor-bills.post');
            Route::post('vendor-bills/{vendor_bill}/purchase-return', [VendorBillController::class, 'purchaseReturn'])->name('vendor-bills.purchase-return');
            Route::post('vendor-bills/{vendor_bill}/payments', [VendorBillController::class, 'recordPayment'])->name('vendor-bills.payments');
            Route::apiResource('vendor-bills', VendorBillController::class)->only(['index', 'store', 'show']);
        });

        Route::prefix('projects')->name('projects.')->group(function () {
            Route::get('installation-certificates/stats', [InstallationCertificateController::class, 'stats'])->name('installation-certificates.stats');
            Route::get('installation-certificates/{installation_certificate}/pdf', [InstallationCertificateController::class, 'pdf'])->name('installation-certificates.pdf');
            Route::apiResource('installation-certificates', InstallationCertificateController::class);

            Route::get('dashboard', [ProjectController::class, 'dashboard'])->name('dashboard');
            Route::get('', [ProjectController::class, 'index'])->name('index');
            Route::post('', [ProjectController::class, 'store'])->name('store');

            Route::get('{project}/financials', [ProjectController::class, 'financials'])->name('financials');
            Route::get('{project}/dashboard-summary', [ProjectController::class, 'dashboardSummary'])->name('dashboard-summary');
            Route::get('{project}/profitability', [ProjectController::class, 'profitability'])->name('profitability');
            Route::post('{project}/complete', [ProjectController::class, 'complete'])->name('complete');
            Route::post('{project}/advance-stage', [ProjectController::class, 'advanceStage'])->name('advance-stage');
            Route::get('{project}/activity', [ProjectController::class, 'activityTimeline'])->name('activity');

            Route::match(['put', 'patch'], '{project}/stages/{stage}', [ProjectStageController::class, 'update'])->name('stages.update');
            Route::post('{project}/stages/{stage}/assign', [ProjectStageController::class, 'assign'])->name('stages.assign');
            Route::post('{project}/stages/{stage}/comments', [ProjectStageController::class, 'comment'])->name('stages.comment');
            Route::post('{project}/stages/{stage}/submit', [ProjectStageController::class, 'submit'])->name('stages.submit');
            Route::post('{project}/stages/{stage}/approve', [ProjectStageController::class, 'approve'])->name('stages.approve');
            Route::post('{project}/stages/{stage}/complete', [ProjectStageController::class, 'complete'])->name('stages.complete');
            Route::post('{project}/stages/{stage}/reject', [ProjectStageController::class, 'reject'])->name('stages.reject');

            Route::get('{project}/tasks/kanban', [ProjectTaskController::class, 'kanban'])->name('tasks.kanban');
            Route::post('{project}/tasks/{task}/assign', [ProjectTaskController::class, 'assign'])->name('tasks.assign');
            Route::post('{project}/tasks/{task}/done', [ProjectTaskController::class, 'markDone'])->name('tasks.done');
            Route::apiResource('{project}/tasks', ProjectTaskController::class);

            Route::post('{project}/boms/{bom}/approve', [ProjectBomController::class, 'approve'])->name('boms.approve');
            Route::post('{project}/boms/{bom}/submit', [ProjectBomController::class, 'submit'])->name('boms.submit');
            Route::post('{project}/boms/{bom}/reject', [ProjectBomController::class, 'reject'])->name('boms.reject');
            Route::post('{project}/boms/{bom}/reopen', [ProjectBomController::class, 'reopen'])->name('boms.reopen');
            Route::put('{project}/boms/{bom}/items', [ProjectBomController::class, 'syncItems'])->name('boms.items');
            Route::get('{project}/boms/{bom}/costing', [ProjectBomController::class, 'costing'])->name('boms.costing.show');
            Route::put('{project}/boms/{bom}/costing', [ProjectBomController::class, 'saveCosting'])->name('boms.costing.update');
            Route::post('{project}/boms/{bom}/finalize-costing', [ProjectBomController::class, 'finalizeCosting'])->name('boms.costing.finalize');
            Route::post('{project}/boms/{bom}/reserve', [ProjectBomController::class, 'reserve'])->name('boms.reserve');
            Route::apiResource('{project}/boms', ProjectBomController::class)->only(['index', 'store']);

            Route::post('{project}/dispatches/{dispatch}/dispatch', [ProjectMaterialDispatchController::class, 'dispatch'])->name('dispatches.dispatch');
            Route::post('{project}/dispatches/{dispatch}/receive', [ProjectMaterialDispatchController::class, 'receive'])->name('dispatches.receive');
            Route::apiResource('{project}/dispatches', ProjectMaterialDispatchController::class)->only(['index', 'store']);

            Route::apiResource('{project}/site-reports', ProjectSiteReportController::class)->only(['index', 'store', 'show']);

            Route::prefix('{project}/expense-tracking')->name('expense-tracking.')->group(function () {
                Route::get('dashboard', [ProjectExpenseTrackingController::class, 'dashboard'])->name('dashboard');
                Route::get('daily', [ProjectExpenseTrackingController::class, 'daily'])->name('daily');
                Route::get('daily/{date}/expenses', [ProjectExpenseTrackingController::class, 'expenseDetails'])->name('daily.expenses');
                Route::get('daily/{date}/received', [ProjectExpenseTrackingController::class, 'receivedDetails'])->name('daily.received');
                Route::post('expenses', [ProjectExpenseTrackingController::class, 'storeExpense'])->name('expenses.store');
                Route::match(['put', 'patch'], 'expenses/{expense}', [ProjectExpenseTrackingController::class, 'updateExpense'])->name('expenses.update');
                Route::delete('expenses/{expense}', [ProjectExpenseTrackingController::class, 'destroyExpense'])->name('expenses.destroy');
                Route::post('expenses/{expense}/verify', [ProjectExpenseTrackingController::class, 'verifyExpense'])->name('expenses.verify');
                Route::post('expenses/{expense}/reject', [ProjectExpenseTrackingController::class, 'rejectExpense'])->name('expenses.reject');
                Route::post('received', [ProjectExpenseTrackingController::class, 'storeReceived'])->name('received.store');
                Route::match(['put', 'patch'], 'received/{received}', [ProjectExpenseTrackingController::class, 'updateReceived'])->name('received.update');
                Route::delete('received/{received}', [ProjectExpenseTrackingController::class, 'destroyReceived'])->name('received.destroy');
                Route::post('progress', [ProjectExpenseTrackingController::class, 'upsertProgress'])->name('progress.update');
                Route::post('notes', [ProjectExpenseTrackingController::class, 'storeNote'])->name('notes.store');
                Route::match(['put', 'patch'], 'notes/{note}', [ProjectExpenseTrackingController::class, 'updateNote'])->name('notes.update');
                Route::delete('notes/{note}', [ProjectExpenseTrackingController::class, 'destroyNote'])->name('notes.destroy');
                Route::get('export', [ProjectExpenseTrackingController::class, 'exportCsv'])->name('export');
                Route::post('reports', [ProjectExpenseTrackingController::class, 'generatePdf'])->name('reports.store');
                Route::get('reports/{report}/pdf', [ProjectExpenseTrackingController::class, 'downloadPdf'])->name('reports.pdf');
                Route::get('attachments/{attachment}/preview', [ProjectExpenseTrackingController::class, 'previewAttachment'])->name('attachments.preview');
                Route::get('attachments/{attachment}/download', [ProjectExpenseTrackingController::class, 'downloadAttachment'])->name('attachments.download');
            });

            Route::get('{project}/net-metering', [NetMeteringTrackerController::class, 'show'])->name('net-metering.show');
            Route::match(['put', 'patch'], '{project}/net-metering', [NetMeteringTrackerController::class, 'update'])->name('net-metering.update');

            Route::get('{project}/documents', [ProjectDocumentController::class, 'index'])->name('documents.index');
            Route::post('{project}/documents', [ProjectDocumentController::class, 'upload'])->name('documents.upload');
            Route::get('{project}/documents/{document}', [ProjectDocumentController::class, 'show'])->name('documents.show');
            Route::get('{project}/documents/{document}/download', [ProjectDocumentController::class, 'download'])->name('documents.download');
            Route::get('{project}/documents/{document}/preview', [ProjectDocumentController::class, 'preview'])->name('documents.preview');
            Route::post('{project}/documents/{document}/archive', [ProjectDocumentController::class, 'archive'])->name('documents.archive');
            Route::post('{project}/documents/{document}/restore', [ProjectDocumentController::class, 'restore'])->name('documents.restore');
            Route::delete('{project}/documents/{document}', [ProjectDocumentController::class, 'destroy'])->name('documents.destroy');

            Route::get('{project}/document-folders', [DocumentFolderController::class, 'index'])->name('document-folders.index');
            Route::post('{project}/document-folders', [DocumentFolderController::class, 'store'])->name('document-folders.store');

            Route::get('{project}/documents/{document}/versions', [DocumentVersionController::class, 'index'])->name('documents.versions.index');
            Route::post('{project}/documents/{document}/versions', [DocumentVersionController::class, 'store'])->name('documents.versions.store');
            Route::post('{project}/documents/{document}/versions/{version}/restore', [DocumentVersionController::class, 'restore'])->name('documents.versions.restore');

            Route::get('{project}/documents/{document}/comments', [DocumentCommentController::class, 'index'])->name('documents.comments.index');
            Route::post('{project}/documents/{document}/comments', [DocumentCommentController::class, 'store'])->name('documents.comments.store');

            Route::get('{project}/checklists/net-metering', [DocumentChecklistController::class, 'netMetering'])->name('checklists.net-metering');
            Route::match(['put', 'patch'], '{project}/checklists/{checklist}', [DocumentChecklistController::class, 'updateItem'])->name('checklists.update');

            Route::get('{project}/media-albums', [MediaAlbumController::class, 'index'])->name('media-albums.index');
            Route::post('{project}/media-albums', [MediaAlbumController::class, 'store'])->name('media-albums.store');
            Route::get('{project}/media-albums/{album}', [MediaAlbumController::class, 'show'])->name('media-albums.show');
            Route::post('{project}/media-albums/{album}/items', [MediaAlbumController::class, 'addItems'])->name('media-albums.items');

            Route::post('{project}/document-bundles/generate', [DocumentBundleController::class, 'generate'])->name('document-bundles.generate');
            Route::get('{project}/document-bundles/jobs/{jobToken}', [DocumentBundleController::class, 'status'])->name('document-bundles.status');
            Route::get('{project}/document-bundles/{token}/download', [DocumentBundleController::class, 'download'])->name('document-bundles.download');

            Route::get('{project}', [ProjectController::class, 'show'])->name('show');
            Route::match(['put', 'patch'], '{project}', [ProjectController::class, 'update'])->name('update');
            Route::delete('{project}', [ProjectController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('documents')->name('documents.')->group(function () {
            Route::get('search', [DocumentSearchController::class, 'index'])->name('search');
        });

        Route::prefix('solar')->name('solar.')->group(function () {
            Route::post('calculators/roi', [CalculatorController::class, 'roi'])->name('calculators.roi');
        });

        Route::prefix('hr')->name('hr.')->group(function () {
            Route::get('dashboard', [HrDashboardController::class, 'index'])->name('dashboard');

            Route::get('employees/linkable-users', [EmployeeController::class, 'linkableUsers'])->name('employees.linkable-users');
            Route::apiResource('employees', EmployeeController::class);
            Route::get('employees/{employee}/documents', [EmployeeDocumentController::class, 'index'])->name('employee-documents.index');
            Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])->name('employee-documents.store');
            Route::get('employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])->name('employee-documents.download');
            Route::delete('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('employee-documents.destroy');
            Route::apiResource('departments', DepartmentController::class);
            Route::apiResource('designations', DesignationController::class);
            Route::apiResource('shifts', ShiftController::class);

            Route::get('attendance', [AttendanceController::class, 'index'])->name('attendances.index');
            Route::post('attendance', [AttendanceController::class, 'store'])->name('attendances.store');
            Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendances.check-in');
            Route::post('attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendances.check-out');
            Route::post('attendance/corrections', [AttendanceController::class, 'corrections'])->name('attendances.corrections');
            Route::post('attendance/corrections/{correction}/approve', [AttendanceController::class, 'approveCorrection'])->name('attendances.corrections.approve');
            Route::post('attendance/corrections/{correction}/reject', [AttendanceController::class, 'rejectCorrection'])->name('attendances.corrections.reject');

            Route::get('leave/types', [LeaveController::class, 'types'])->name('leave-types.index');
            Route::get('leave/balances', [LeaveController::class, 'balances'])->name('leave-balances.index');
            Route::get('leave/requests', [LeaveController::class, 'requests'])->name('leave-requests.index');
            Route::post('leave/requests', [LeaveController::class, 'storeRequest'])->name('leave-requests.store');
            Route::post('leave/requests/{leave_request}/approve', [LeaveController::class, 'approve'])->name('leave-requests.approve');
            Route::post('leave/requests/{leave_request}/reject', [LeaveController::class, 'reject'])->name('leave-requests.reject');

            Route::get('payroll/periods', [PayrollController::class, 'periods'])->name('payroll-periods.index');
            Route::post('payroll/periods', [PayrollController::class, 'storePeriod'])->name('payroll-periods.store');
            Route::post('payroll/periods/{payroll_period}/run', [PayrollController::class, 'run'])->name('payroll-runs.store');
            Route::post('payroll/periods/{payroll_period}/approve', [PayrollController::class, 'approve'])->name('payroll-periods.approve');
            Route::get('payroll/runs/{payroll_run}/items', [PayrollController::class, 'items'])->name('payroll-runs.items');

            Route::get('payslips', [PayslipController::class, 'index'])->name('payslips.index');
            Route::get('payslips/{payslip}', [PayslipController::class, 'show'])->name('payslips.show');
            Route::get('payslips/{payslip}/pdf', [PayslipController::class, 'pdf'])->name('payslips.pdf');

            Route::get('appraisal/cycles', [AppraisalController::class, 'index'])->name('appraisal-cycles.index');
            Route::post('appraisal/cycles', [AppraisalController::class, 'store'])->name('appraisal-cycles.store');
            Route::get('appraisal/cycles/{appraisal_cycle}', [AppraisalController::class, 'show'])->name('appraisal-cycles.show');
            Route::match(['put', 'patch'], 'appraisal/cycles/{appraisal_cycle}', [AppraisalController::class, 'update'])->name('appraisal-cycles.update');
            Route::delete('appraisal/cycles/{appraisal_cycle}', [AppraisalController::class, 'destroy'])->name('appraisal-cycles.destroy');
            Route::get('appraisal/cycles/{appraisal_cycle}/kpis', [AppraisalController::class, 'kpis'])->name('employee-kpis.index');
            Route::post('appraisal/kpis', [AppraisalController::class, 'storeKpi'])->name('employee-kpis.store');
        });

        Route::get('dashboard/overview', [DashboardController::class, 'overview'])->name('reporting.dashboard.overview');

        Route::prefix('reporting/daily-conveyance')->name('reporting.daily-conveyance.')->group(function () {
            Route::get('dashboard', [DailyConveyanceController::class, 'dashboard'])->name('dashboard');
            Route::get('entries', [DailyConveyanceController::class, 'entries'])->name('entries');
            Route::get('employee-summaries', [DailyConveyanceController::class, 'employeeSummaries'])->name('employee-summaries');
            Route::get('employees', [DailyConveyanceController::class, 'employees'])->name('employees');
            Route::post('entries', [DailyConveyanceController::class, 'storeEntries'])->name('entries.store');
            Route::match(['put', 'patch'], 'entries/{entry}', [DailyConveyanceController::class, 'updateEntry'])->name('entries.update');
            Route::delete('entries/{entry}', [DailyConveyanceController::class, 'destroyEntry'])->name('entries.destroy');
            Route::post('day-summaries', [DailyConveyanceController::class, 'upsertDaySummary'])->name('day-summaries.upsert');
            Route::post('submit', [DailyConveyanceController::class, 'submit'])->name('submit');
            Route::post('reports/{report}/approve', [DailyConveyanceController::class, 'approve'])->name('approve');
            Route::post('reports/{report}/reject', [DailyConveyanceController::class, 'reject'])->name('reject');
            Route::post('reports/{report}/lock', [DailyConveyanceController::class, 'lock'])->name('lock');
            Route::post('reports/{report}/unlock', [DailyConveyanceController::class, 'unlock'])->name('unlock');
            Route::get('pdf', [DailyConveyanceController::class, 'pdf'])->name('pdf');
        });
    });
});
