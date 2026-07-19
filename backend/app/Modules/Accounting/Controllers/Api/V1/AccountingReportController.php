<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountingReportController extends ApiController
{
    public function __construct(
        protected FinancialReportService $reports,
        protected GeneralLedgerService $ledger,
        protected AccountMappingService $mappings,
        protected CustomerLedgerService $customerLedgers,
        protected SupplierLedgerService $supplierLedgers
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
