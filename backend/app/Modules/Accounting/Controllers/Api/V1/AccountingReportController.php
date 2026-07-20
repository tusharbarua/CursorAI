<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingExportService;
use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\InventoryControlService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Accounting\Services\VatRegisterService;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountingReportController extends ApiController
{
    public function __construct(
        protected FinancialReportService $reports,
        protected GeneralLedgerService $ledger,
        protected AccountMappingService $mappings,
        protected CustomerLedgerService $customerLedgers,
        protected SupplierLedgerService $supplierLedgers,
        protected InventoryControlService $inventoryControl,
        protected VatRegisterService $vatRegisters,
        protected AccountingExportService $exports
    ) {}

    public function profitAndLoss(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return $this->success(
            $this->reports->profitAndLoss($request->user()->organization_id, $data['from'], $data['to'])
        );
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        $data = $request->validate([
            'as_of' => ['required', 'date'],
        ]);

        return $this->success(
            $this->reports->balanceSheet($request->user()->organization_id, $data['as_of'])
        );
    }

    public function cashFlow(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return $this->success(
            $this->reports->cashFlow($request->user()->organization_id, $data['from'], $data['to'])
        );
    }

    /**
     * Compare GL AR/AP control accounts vs customer/supplier subledger totals.
     */
    public function controlArAp(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $asOf = $request->query('as_of', now()->toDateString());

        $arAccount = $this->mappings->find($orgId, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);
        $apAccount = $this->mappings->find($orgId, AccountMapping::KEY_ACCOUNTS_PAYABLE);

        $tb = $this->ledger->trialBalance($orgId, $asOf)->keyBy('account_id');

        $glAr = $arAccount ? $this->signedFromTb($tb->get($arAccount->id), $arAccount) : 0.0;
        $glAp = $apAccount ? $this->signedFromTb($tb->get($apAccount->id), $apAccount) : 0.0;

        $subledgerAr = 0.0;
        $customers = Customer::query()->where('organization_id', $orgId)->limit(500)->get();
        foreach ($customers as $customer) {
            $ledger = $this->customerLedgers->build(
                $customer,
                now()->startOfYear()->toDateString(),
                $asOf
            );
            if ($ledger['closing_nature'] === 'Dr') {
                $subledgerAr = round($subledgerAr + $ledger['closing_balance'], 4);
            }
        }

        $subledgerAp = 0.0;
        $suppliers = Supplier::query()->where('organization_id', $orgId)->limit(500)->get();
        foreach ($suppliers as $supplier) {
            $ledger = $this->supplierLedgers->build(
                $supplier,
                now()->startOfYear()->toDateString(),
                $asOf
            );
            if ($ledger['closing_nature'] === 'Cr') {
                $subledgerAp = round($subledgerAp + $ledger['closing_balance'], 4);
            }
        }

        return $this->success([
            'as_of' => $asOf,
            'accounts_receivable' => [
                'gl_balance' => $glAr,
                'subledger_balance' => $subledgerAr,
                'difference' => round($glAr - $subledgerAr, 4),
                'account' => $arAccount ? [
                    'id' => $arAccount->id,
                    'code' => $arAccount->code,
                    'name' => $arAccount->name,
                ] : null,
            ],
            'accounts_payable' => [
                'gl_balance' => $glAp,
                'subledger_balance' => $subledgerAp,
                'difference' => round($glAp - $subledgerAp, 4),
                'account' => $apAccount ? [
                    'id' => $apAccount->id,
                    'code' => $apAccount->code,
                    'name' => $apAccount->name,
                ] : null,
            ],
        ]);
    }

    public function controlInventory(Request $request): JsonResponse
    {
        $asOf = $request->query('as_of', now()->toDateString());

        return $this->success(
            $this->inventoryControl->build($request->user()->organization_id, $asOf)
        );
    }

    public function vatSalesRegister(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->salesRegister(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatPurchaseRegister(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->purchaseRegister(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatOutputSummary(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->outputVatSummary(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatInputSummary(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->inputVatSummary(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatLiabilitySummary(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->liabilitySummary(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatZeroRated(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->zeroRated(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatExempt(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->exempt(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function vatOutOfScope(Request $request): JsonResponse
    {
        return $this->success(
            $this->vatRegisters->outOfScope(
                $request->user()->organization_id,
                $this->registerFilters($request)
            )
        );
    }

    public function exportTrialBalanceCsv(Request $request): Response
    {
        $orgId = $request->user()->organization_id;
        $asOf = $request->query('as_of', now()->toDateString());
        $rows = $this->ledger->trialBalance($orgId, $asOf);

        return $this->exports->csvResponse(
            "trial-balance-{$asOf}.csv",
            ['Account Code', 'Account Name', 'Debit BDT', 'Credit BDT'],
            $rows->map(fn ($r) => [$r['code'], $r['name'], $r['debit'], $r['credit']])->all()
        );
    }

    public function exportInventoryControlCsv(Request $request): Response
    {
        $orgId = $request->user()->organization_id;
        $asOf = $request->query('as_of', now()->toDateString());
        $report = $this->inventoryControl->build($orgId, $asOf);

        return $this->exports->csvResponse(
            "inventory-control-{$asOf}.csv",
            ['Product SKU', 'Product', 'Warehouse', 'Qty', 'Avg Cost BDT', 'Valuation BDT'],
            $this->exports->mapRows(
                $report['valuation_by_item_and_warehouse'],
                ['product_sku', 'product_name', 'warehouse_code', 'quantity_on_hand', 'average_cost', 'valuation']
            )
        );
    }

    public function exportVatSalesCsv(Request $request): Response
    {
        $report = $this->vatRegisters->salesRegister(
            $request->user()->organization_id,
            $this->registerFilters($request)
        );

        return $this->exports->csvResponse(
            'vat-sales-register.csv',
            ['Document', 'Date', 'Party', 'Treatment', 'Subtotal BDT', 'VAT BDT', 'Total BDT', 'Posted'],
            $this->exports->mapRows(
                $report['rows'],
                ['document_number', 'document_date', 'party_name', 'tax_treatment', 'subtotal', 'vat_amount', 'total_amount', 'posted']
            )
        );
    }

    public function exportVatPurchaseCsv(Request $request): Response
    {
        $report = $this->vatRegisters->purchaseRegister(
            $request->user()->organization_id,
            $this->registerFilters($request)
        );

        return $this->exports->csvResponse(
            'vat-purchase-register.csv',
            ['Document', 'Date', 'Party', 'Subtotal BDT', 'VAT BDT', 'Total BDT', 'Posted'],
            $this->exports->mapRows(
                $report['rows'],
                ['document_number', 'document_date', 'party_name', 'subtotal', 'vat_amount', 'total_amount', 'posted']
            )
        );
    }

    public function exportCustomerLedgerCsv(Request $request): Response
    {
        $orgId = $request->user()->organization_id;
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());
        $customerId = $request->integer('customer_id');

        $customer = Customer::query()->where('organization_id', $orgId)->findOrFail($customerId);
        $ledger = $this->customerLedgers->build($customer, $from, $to);

        return $this->exports->csvResponse(
            "customer-ledger-{$customer->code}-{$from}-{$to}.csv",
            ['Date', 'Document', 'Description', 'Debit BDT', 'Credit BDT', 'Balance BDT', 'Currency'],
            array_map(fn ($row) => [
                $row['date'] ?? '',
                $row['document_number'] ?? '',
                $row['description'] ?? '',
                $row['debit'] ?? 0,
                $row['credit'] ?? 0,
                $row['running_balance'] ?? 0,
                'BDT',
            ], $ledger['movements'])
        );
    }

    public function exportSupplierLedgerCsv(Request $request): Response
    {
        $orgId = $request->user()->organization_id;
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());
        $supplierId = $request->integer('supplier_id');

        $supplier = Supplier::query()->where('organization_id', $orgId)->findOrFail($supplierId);
        $ledger = $this->supplierLedgers->build($supplier, $from, $to);

        return $this->exports->csvResponse(
            "supplier-ledger-{$supplier->code}-{$from}-{$to}.csv",
            ['Date', 'Document', 'Description', 'Debit BDT', 'Credit BDT', 'Balance BDT', 'Currency'],
            array_map(fn ($row) => [
                $row['date'] ?? '',
                $row['document_number'] ?? '',
                $row['description'] ?? '',
                $row['debit'] ?? 0,
                $row['credit'] ?? 0,
                $row['running_balance'] ?? 0,
                'BDT',
            ], $ledger['movements'])
        );
    }

    public function exportArAgeingCsv(Request $request): Response
    {
        $orgId = $request->user()->organization_id;
        $asOf = $request->query('as_of', now()->toDateString());
        $customers = Customer::query()->where('organization_id', $orgId)->orderBy('name')->limit(500)->get();

        $rows = [];
        foreach ($customers as $customer) {
            $ageing = $this->customerLedgers->ageing($customer);
            $total = array_sum($ageing);
            if ($total <= 0) {
                continue;
            }
            $rows[] = [
                $customer->code,
                $customer->name,
                $ageing['current'] ?? 0,
                $ageing['1_30'] ?? 0,
                $ageing['31_60'] ?? 0,
                $ageing['61_90'] ?? 0,
                $ageing['90_plus'] ?? 0,
                $total,
                'BDT',
            ];
        }

        return $this->exports->csvResponse(
            "ar-ageing-{$asOf}.csv",
            ['Customer Code', 'Customer', 'Current BDT', '1-30 BDT', '31-60 BDT', '61-90 BDT', '90+ BDT', 'Total BDT', 'Currency'],
            $rows
        );
    }

    public function exportApAgeingCsv(Request $request): Response
    {
        $orgId = $request->user()->organization_id;
        $asOf = $request->query('as_of', now()->toDateString());
        $suppliers = Supplier::query()->where('organization_id', $orgId)->orderBy('name')->limit(500)->get();

        $rows = [];
        foreach ($suppliers as $supplier) {
            $ageing = $this->supplierLedgers->ageing($supplier);
            $total = array_sum($ageing);
            if ($total <= 0) {
                continue;
            }
            $rows[] = [
                $supplier->code,
                $supplier->name,
                $ageing['current'] ?? 0,
                $ageing['1_30'] ?? 0,
                $ageing['31_60'] ?? 0,
                $ageing['61_90'] ?? 0,
                $ageing['90_plus'] ?? 0,
                $total,
                'BDT',
            ];
        }

        return $this->exports->csvResponse(
            "ap-ageing-{$asOf}.csv",
            ['Supplier Code', 'Supplier', 'Current BDT', '1-30 BDT', '31-60 BDT', '61-90 BDT', '90+ BDT', 'Total BDT', 'Currency'],
            $rows
        );
    }

    public function exportProfitAndLossCsv(Request $request): Response
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $report = $this->reports->profitAndLoss($request->user()->organization_id, $data['from'], $data['to']);
        $rows = [];
        foreach (['income' => 'Income', 'expense' => 'Expense'] as $key => $label) {
            foreach ($report[$key] ?? [] as $line) {
                $rows[] = [$label, $line['code'] ?? '', $line['name'] ?? '', $line['amount'] ?? 0, 'BDT'];
            }
        }
        $rows[] = ['Summary', '', 'Total Income', $report['total_income'] ?? 0, 'BDT'];
        $rows[] = ['Summary', '', 'Total Expense', $report['total_expense'] ?? 0, 'BDT'];
        $rows[] = ['Summary', '', 'Net Profit', $report['net_profit'] ?? 0, 'BDT'];

        return $this->exports->csvResponse(
            "profit-and-loss-{$data['from']}-{$data['to']}.csv",
            ['Section', 'Account Code', 'Account Name', 'Amount BDT', 'Currency'],
            $rows
        );
    }

    public function exportBalanceSheetCsv(Request $request): Response
    {
        $data = $request->validate([
            'as_of' => ['required', 'date'],
        ]);

        $report = $this->reports->balanceSheet($request->user()->organization_id, $data['as_of']);
        $rows = [];
        foreach (['assets' => 'Assets', 'liabilities' => 'Liabilities', 'equity' => 'Equity'] as $key => $label) {
            foreach ($report[$key] ?? [] as $line) {
                $rows[] = [$label, $line['code'] ?? '', $line['name'] ?? '', $line['amount'] ?? 0, 'BDT'];
            }
        }

        return $this->exports->csvResponse(
            "balance-sheet-{$data['as_of']}.csv",
            ['Section', 'Account Code', 'Account Name', 'Amount BDT', 'Currency'],
            $rows
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function registerFilters(Request $request): array
    {
        return $request->only([
            'from', 'to', 'customer_id', 'supplier_id', 'project_id',
            'document_number', 'posted', 'tax_treatment', 'tax_code',
        ]);
    }

    /**
     * @param  array{debit?:float,credit?:float}|null  $row
     */
    protected function signedFromTb(?array $row, ChartOfAccount $account): float
    {
        if (! $row) {
            return (float) $account->current_balance;
        }

        return $account->isDebitNormal()
            ? round((float) $row['debit'] - (float) $row['credit'], 4)
            : round((float) $row['credit'] - (float) $row['debit'], 4);
    }
}
