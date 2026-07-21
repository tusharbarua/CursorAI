<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Accounting\Services\SupplierLedgerService;
use App\Modules\Procurement\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountingPayableController extends ApiController
{
    public function __construct(
        protected SupplierLedgerService $ledgers
    ) {}

    public function suppliers(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));

        $query = Supplier::query()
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

        $rows = $query->limit(50)->get()->map(function (Supplier $supplier) {
            $ledger = $this->ledgers->build(
                $supplier,
                now()->startOfYear()->toDateString(),
                now()->toDateString()
            );

            return [
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'tin_number' => $supplier->tin_number,
                'bin_number' => $supplier->bin_number,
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

    public function supplierProfile(Supplier $supplier): JsonResponse
    {
        $this->authorizeSupplier($supplier);
        $ledger = $this->ledgers->build(
            $supplier,
            now()->startOfYear()->toDateString(),
            now()->toDateString()
        );

        return $this->success([
            'supplier' => $supplier,
            'summary' => [
                'opening_balance' => (float) $supplier->opening_balance,
                'closing_balance' => $ledger['closing_balance'],
                'closing_nature' => $ledger['closing_nature'],
                'closing_label' => $ledger['closing_label'],
                'total_billed' => $ledger['total_credit'],
                'total_payments' => $ledger['total_debit'],
                'ageing' => $ledger['ageing'],
            ],
        ]);
    }

    public function supplierLedger(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorizeSupplier($supplier);
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return $this->success($this->ledgers->build($supplier, $from, $to));
    }

    public function classicLedgerPdf(Request $request, Supplier $supplier): Response|JsonResponse
    {
        $this->authorizeSupplier($supplier);
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return $this->ledgers->downloadClassicPdf($supplier, $from, $to, $request->user()->id);
    }

    public function modernStatementPdf(Request $request, Supplier $supplier): Response|JsonResponse
    {
        $this->authorizeSupplier($supplier);
        $from = $request->query('from', now()->startOfYear()->toDateString());
        $to = $request->query('to', now()->toDateString());

        return $this->ledgers->downloadModernPdf($supplier, $from, $to, $request->user()->id);
    }

    public function summary(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $suppliers = Supplier::query()->where('organization_id', $orgId)->limit(200)->get();

        $apTotal = 0.0;
        $overdue = 0.0;
        $advances = 0.0;

        foreach ($suppliers as $supplier) {
            $ledger = $this->ledgers->build($supplier, now()->startOfYear()->toDateString(), now()->toDateString());
            if ($ledger['closing_nature'] === 'Cr') {
                $apTotal += $ledger['closing_balance'];
            } elseif ($ledger['closing_nature'] === 'Dr') {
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
            'accounts_payable' => round($apTotal, 2),
            'overdue_payable' => round($overdue, 2),
            'supplier_advances' => round($advances, 2),
            'financial_year' => now()->year,
            'open_period' => now()->format('Y-m'),
        ]);
    }

    public function ageingPayable(Request $request): JsonResponse
    {
        $orgId = $request->user()->organization_id;
        $search = trim((string) $request->query('search', ''));

        $query = Supplier::query()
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

        $rows = $query->limit(200)->get()->map(function (Supplier $supplier) use (&$buckets) {
            $ageing = $this->ledgers->ageing($supplier);
            foreach ($buckets as $key => $_) {
                $buckets[$key] = round($buckets[$key] + ($ageing[$key] ?? 0), 4);
            }
            $total = array_sum($ageing);

            return [
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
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

    protected function authorizeSupplier(Supplier $supplier): void
    {
        if ((int) $supplier->organization_id !== (int) request()->user()->organization_id) {
            abort(404);
        }
    }
}
