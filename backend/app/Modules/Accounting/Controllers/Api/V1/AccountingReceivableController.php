<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Accounting\Services\ReceivablesQueryService;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountingReceivableController extends ApiController
{
    public function __construct(
        protected CustomerLedgerService $ledgers,
        protected ReceivablesQueryService $receivables
    ) {}

    public function customers(Request $request): JsonResponse
    {
        $orgId = (int) $request->user()->organization_id;
        $filter = (string) $request->query('filter', 'open_active');
        $search = trim((string) $request->query('search', ''));

        $allowed = [
            'open_active', 'overdue', 'credit', 'unapplied', 'zero_history',
            'all_active', 'all_customers', 'pending_billing',
        ];
        if (! in_array($filter, $allowed, true)) {
            $filter = 'open_active';
        }

        return $this->success([
            'filter' => $filter,
            'rows' => $this->receivables->listCustomers($orgId, $filter, $search),
        ]);
    }

    public function customerProfile(Customer $customer): JsonResponse
    {
        $this->authorizeCustomer($customer);
        $ledger = $this->ledgers->build(
            $customer,
            now()->startOfYear()->toDateString(),
            now()->toDateString()
        );
        $row = $this->receivables->customerAccountingRow($customer);

        return $this->success([
            'customer' => $customer,
            'summary' => [
                'opening_balance' => (float) $customer->opening_balance,
                'closing_balance' => $ledger['closing_balance'],
                'closing_nature' => $ledger['closing_nature'],
                'closing_label' => $ledger['closing_label'],
                'total_invoiced' => $ledger['total_debit'],
                'total_receipts' => $ledger['total_credit'],
                'ageing' => $ledger['ageing'],
                'debit_balance' => $row['debit_balance'],
                'credit_balance' => $row['credit_balance'],
                'net_balance' => $row['net_balance'],
                'unapplied' => $row['unapplied'],
            ],
        ]);
    }

    public function customerLedger(Request $request, Customer $customer): JsonResponse
    {
        $this->authorizeCustomer($customer);
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return $this->success($this->ledgers->build($customer, $from, $to));
    }

    public function classicLedgerPdf(Request $request, Customer $customer): Response|JsonResponse
    {
        $this->authorizeCustomer($customer);
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return $this->ledgers->downloadClassicPdf($customer, $from, $to, $request->user()->id);
    }

    public function modernStatementPdf(Request $request, Customer $customer): Response|JsonResponse
    {
        $this->authorizeCustomer($customer);
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return $this->ledgers->downloadModernPdf($customer, $from, $to, $request->user()->id);
    }

    public function dashboard(Request $request): JsonResponse
    {
        return $this->success(
            $this->receivables->dashboard((int) $request->user()->organization_id)
        );
    }

    public function ageingReceivable(Request $request): JsonResponse
    {
        $orgId = (int) $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));
        $rows = $this->receivables->listCustomers($orgId, 'overdue', $search);

        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            '90_plus' => 0.0,
        ];

        $detailed = $rows->map(function (array $row) use (&$buckets) {
            $customer = Customer::query()->find($row['id']);
            if (! $customer) {
                return null;
            }
            $ageing = $this->ledgers->ageing($customer);
            foreach ($buckets as $key => $_) {
                $buckets[$key] = round($buckets[$key] + ($ageing[$key] ?? 0), 4);
            }

            return [
                'id' => $row['id'],
                'code' => $row['code'],
                'name' => $row['name'],
                'current' => round($ageing['current'] ?? 0, 2),
                '1_30' => round($ageing['1_30'] ?? 0, 2),
                '31_60' => round($ageing['31_60'] ?? 0, 2),
                '61_90' => round($ageing['61_90'] ?? 0, 2),
                '90_plus' => round($ageing['90_plus'] ?? 0, 2),
                'total' => round(array_sum($ageing), 2),
            ];
        })->filter()->values();

        return $this->success([
            'rows' => $detailed,
            'totals' => array_map(fn ($v) => round($v, 2), $buckets),
            'grand_total' => round(array_sum($buckets), 2),
        ]);
    }

    protected function authorizeCustomer(Customer $customer): void
    {
        if ((int) $customer->organization_id !== (int) request()->user()->organization_id) {
            abort(404);
        }
    }
}
