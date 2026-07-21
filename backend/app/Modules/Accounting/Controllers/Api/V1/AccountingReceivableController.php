<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountingReceivableController extends ApiController
{
    public function __construct(
        protected CustomerLedgerService $ledgers
    ) {}

    public function customers(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));

        $query = Customer::query()
            ->where('organization_id', $orgId)
            ->orderBy('name');

        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(tin_number, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(bin_number, \'\')) LIKE ?', [$term]);
            });
        }

        $rows = $query->limit(50)->get()->map(function (Customer $customer) {
            $ledger = $this->ledgers->build(
                $customer,
                now()->startOfYear()->toDateString(),
                now()->toDateString()
            );

            return [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'tin_number' => $customer->tin_number,
                'bin_number' => $customer->bin_number,
                'balance' => $ledger['closing_balance'],
                'balance_nature' => $ledger['closing_nature'],
                'balance_label' => $ledger['closing_label'],
                'overdue' => array_sum([
                    $ledger['ageing']['1_30'],
                    $ledger['ageing']['31_60'],
                    $ledger['ageing']['61_90'],
                    $ledger['ageing']['90_plus'],
                ]),
            ];
        });

        return $this->success($rows);
    }

    public function customerProfile(Customer $customer): JsonResponse
    {
        $this->authorizeCustomer($customer);
        $ledger = $this->ledgers->build(
            $customer,
            now()->startOfYear()->toDateString(),
            now()->toDateString()
        );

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
        $orgId = $request->user()->organization_id;
        $customers = Customer::query()->where('organization_id', $orgId)->where('status', 'active')->limit(200)->get();

        $arTotal = 0.0;
        $overdue = 0.0;
        $advances = 0.0;

        foreach ($customers as $customer) {
            $ledger = $this->ledgers->build($customer, now()->startOfYear()->toDateString(), now()->toDateString());
            if ($ledger['closing_nature'] === 'Dr') {
                $arTotal += $ledger['closing_balance'];
            } elseif ($ledger['closing_nature'] === 'Cr') {
                $advances += $ledger['closing_balance'];
            }
            $overdue += array_sum([
                $ledger['ageing']['1_30'],
                $ledger['ageing']['31_60'],
                $ledger['ageing']['61_90'],
                $ledger['ageing']['90_plus'],
            ]);
        }

        return $this->success([
            'accounts_receivable' => round($arTotal, 2),
            'overdue_receivable' => round($overdue, 2),
            'customer_advances' => round($advances, 2),
            'financial_year' => now()->year,
            'open_period' => now()->format('Y-m'),
        ]);
    }

    public function ageingReceivable(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));

        $query = Customer::query()
            ->where('organization_id', $orgId)
            ->orderBy('name');

        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$term]);
            });
        }

        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            '90_plus' => 0.0,
        ];

        $rows = $query->limit(200)->get()->map(function (Customer $customer) use (&$buckets) {
            $ageing = $this->ledgers->ageing($customer);
            foreach ($buckets as $key => $_) {
                $buckets[$key] = round($buckets[$key] + ($ageing[$key] ?? 0), 4);
            }
            $total = array_sum($ageing);

            return [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'current' => round($ageing['current'] ?? 0, 2),
                '1_30' => round($ageing['1_30'] ?? 0, 2),
                '31_60' => round($ageing['31_60'] ?? 0, 2),
                '61_90' => round($ageing['61_90'] ?? 0, 2),
                '90_plus' => round($ageing['90_plus'] ?? 0, 2),
                'total' => round($total, 2),
            ];
        })->filter(fn (array $row) => $row['total'] > 0)->values();

        return $this->success([
            'rows' => $rows,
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
