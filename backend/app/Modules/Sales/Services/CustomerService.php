<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Models\Quotation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function generateCode(int $organizationId): string
    {
        $count = Customer::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'CUST-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }

    public function create(int $organizationId, array $data): Customer
    {
        return DB::transaction(function () use ($organizationId, $data) {
            if (empty($data['code'])) {
                $data['code'] = $this->generateCode($organizationId);
            }

            $data['organization_id'] = $organizationId;

            return Customer::create($data);
        });
    }

    public function update(Customer $customer, array $data): Customer
    {
        $customer->update($data);

        return $customer->fresh([
            'assignedSalesEngineer', 'accountReceivable',
        ]);
    }

    /**
     * @return array{linked_quotations: int}
     */
    public function delete(Customer $customer): array
    {
        $linkedQuotations = Quotation::query()
            ->where('customer_id', $customer->id)
            ->count();

        $customer->delete();

        return ['linked_quotations' => $linkedQuotations];
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Customer::query()
            ->where('organization_id', $organizationId)
            ->with(['assignedSalesEngineer']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('code', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%");
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($type = $filters['customer_type'] ?? null) {
            $query->where('customer_type', $type);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function ledger(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'posted', 'partial', 'paid', 'overdue'])
            ->when($from, fn ($q) => $q->where('invoice_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('invoice_date', '<=', $to))
            ->orderBy('invoice_date')
            ->get();

        $payments = InvoicePayment::query()
            ->whereHas('invoice', fn ($q) => $q->where('customer_id', $customer->id))
            ->when($from, fn ($q) => $q->where('payment_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('payment_date', '<=', $to))
            ->orderBy('payment_date')
            ->get();

        $entries = collect();

        foreach ($invoices as $invoice) {
            $entries->push([
                'date' => $invoice->invoice_date->format('Y-m-d'),
                'type' => 'invoice',
                'reference' => $invoice->invoice_number,
                'reference_id' => $invoice->id,
                'debit' => (float) $invoice->total_amount,
                'credit' => 0,
                'description' => 'Invoice ' . $invoice->invoice_number,
            ]);
        }

        foreach ($payments as $payment) {
            $entries->push([
                'date' => $payment->payment_date->format('Y-m-d'),
                'type' => 'payment',
                'reference' => $payment->payment_number,
                'reference_id' => $payment->id,
                'debit' => 0,
                'credit' => (float) $payment->amount,
                'description' => 'Payment ' . $payment->payment_number,
            ]);
        }

        $sorted = $entries->sortBy('date')->values();
        $running = (float) $customer->opening_balance;
        $movements = [];

        foreach ($sorted as $entry) {
            $running += $entry['debit'] - $entry['credit'];
            $movements[] = array_merge($entry, ['balance' => round($running, 4)]);
        }

        return [
            'customer_id' => $customer->id,
            'customer_code' => $customer->code,
            'customer_name' => $customer->name,
            'opening_balance' => (float) $customer->opening_balance,
            'closing_balance' => round($running, 4),
            'movements' => $movements,
        ];
    }

    public function aging(Customer $customer): array
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'posted', 'partial', 'overdue'])
            ->where('balance_amount', '>', 0)
            ->get();

        $buckets = [
            'current' => 0,
            '1_30' => 0,
            '31_60' => 0,
            '61_90' => 0,
            '90_plus' => 0,
        ];

        $details = [];

        foreach ($invoices as $invoice) {
            $balance = (float) $invoice->balance_amount;
            $days = $invoice->daysOverdue();
            $bucket = $this->resolveAgingBucket($days);

            $buckets[$bucket] += $balance;
            $details[] = [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'balance_amount' => $balance,
                'days_overdue' => $days,
                'bucket' => $bucket,
            ];
        }

        return [
            'customer_id' => $customer->id,
            'customer_code' => $customer->code,
            'customer_name' => $customer->name,
            'total_outstanding' => round(array_sum($buckets), 4),
            'buckets' => array_map(fn ($v) => round($v, 4), $buckets),
            'invoices' => $details,
        ];
    }

    public function transactions(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->when($from, fn ($q) => $q->where('invoice_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('invoice_date', '<=', $to))
            ->with('payments')
            ->orderByDesc('invoice_date')
            ->get();

        return $invoices->map(fn (Invoice $invoice) => [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'status' => $invoice->status,
            'total_amount' => (float) $invoice->total_amount,
            'paid_amount' => (float) $invoice->paid_amount,
            'balance_amount' => (float) $invoice->balance_amount,
            'payments' => $invoice->payments->map(fn ($p) => [
                'payment_number' => $p->payment_number,
                'payment_date' => $p->payment_date->format('Y-m-d'),
                'amount' => (float) $p->amount,
                'payment_method' => $p->payment_method,
            ]),
        ])->all();
    }

    public function export(int $organizationId, array $filters = []): array
    {
        $customers = Customer::query()
            ->where('organization_id', $organizationId)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('code')
            ->get();

        return $customers->map(fn (Customer $c) => [
            'code' => $c->code,
            'name' => $c->name,
            'contact_person' => $c->contact_person,
            'customer_type' => $c->customer_type,
            'email' => $c->email,
            'phone' => $c->phone,
            'district' => $c->district,
            'credit_limit' => (float) $c->credit_limit,
            'opening_balance' => (float) $c->opening_balance,
            'status' => $c->status,
            'is_active' => $c->is_active,
        ])->all();
    }

    protected function resolveAgingBucket(int $daysOverdue): string
    {
        if ($daysOverdue <= 0) {
            return 'current';
        }
        if ($daysOverdue <= 30) {
            return '1_30';
        }
        if ($daysOverdue <= 60) {
            return '31_60';
        }
        if ($daysOverdue <= 90) {
            return '61_90';
        }

        return '90_plus';
    }
}
