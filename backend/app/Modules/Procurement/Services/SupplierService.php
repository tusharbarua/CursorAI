<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Models\SupplierLedgerEntry;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillPayment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SupplierService
{
    public function generateCode(int $organizationId): string
    {
        $count = Supplier::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'SUP-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }

    public function create(int $organizationId, array $data): Supplier
    {
        return DB::transaction(function () use ($organizationId, $data) {
            if (empty($data['code'])) {
                $data['code'] = $this->generateCode($organizationId);
            }

            $data['organization_id'] = $organizationId;

            return Supplier::create($data);
        });
    }

    public function update(Supplier $supplier, array $data): Supplier
    {
        $supplier->update($data);

        return $supplier->fresh(['accountPayable']);
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Supplier::query()
            ->where('organization_id', $organizationId);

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

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function ledger(Supplier $supplier, ?string $from = null, ?string $to = null): array
    {
        $entries = collect();

        $manualEntries = SupplierLedgerEntry::query()
            ->where('supplier_id', $supplier->id)
            ->when($from, fn ($q) => $q->where('transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('transaction_date', '<=', $to))
            ->with(['createdBy:id,name', 'updatedBy:id,name'])
            ->orderBy('transaction_date')
            ->get();

        foreach ($manualEntries as $entry) {
            $entries->push($this->formatManualLedgerMovement($entry));
        }

        $bills = VendorBill::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', ['posted', 'partial', 'paid'])
            ->when($from, fn ($q) => $q->where('bill_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('bill_date', '<=', $to))
            ->orderBy('bill_date')
            ->get();

        foreach ($bills as $bill) {
            $entries->push([
                'id' => 'vendor-bill-' . $bill->id,
                'date' => $bill->bill_date->format('Y-m-d'),
                'entry_type' => SupplierLedgerEntry::ENTRY_SUPPLIER_DUE,
                'source_type' => 'VENDOR_BILL',
                'source_id' => $bill->id,
                'reference' => $bill->bill_number,
                'reference_id' => $bill->id,
                'debit' => (float) $bill->total_amount,
                'credit' => 0,
                'description' => 'Vendor bill ' . $bill->bill_number,
                'notes' => null,
                'is_editable' => false,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => null,
                'updated_at' => null,
            ]);
        }

        $payments = VendorBillPayment::query()
            ->whereHas('vendorBill', fn ($q) => $q->where('supplier_id', $supplier->id))
            ->when($from, fn ($q) => $q->where('payment_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('payment_date', '<=', $to))
            ->orderBy('payment_date')
            ->get();

        foreach ($payments as $payment) {
            $entries->push([
                'id' => 'vendor-payment-' . $payment->id,
                'date' => $payment->payment_date->format('Y-m-d'),
                'entry_type' => SupplierLedgerEntry::ENTRY_PAYMENT_MADE,
                'source_type' => SupplierLedgerEntry::SOURCE_PAYMENT,
                'source_id' => $payment->id,
                'reference' => $payment->payment_number,
                'reference_id' => $payment->id,
                'debit' => 0,
                'credit' => (float) $payment->amount,
                'description' => 'Payment ' . $payment->payment_number,
                'notes' => null,
                'is_editable' => false,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => null,
                'updated_at' => null,
            ]);
        }

        $sorted = $entries
            ->sortBy(fn (array $entry) => sprintf('%s-%s', $entry['date'], $entry['id']))
            ->values();

        $running = -(float) $supplier->opening_balance;
        $openingNetBalance = round($running, 4);
        $movements = [];

        foreach ($sorted as $entry) {
            $running += $entry['credit'] - $entry['debit'];
            $movements[] = array_merge($entry, ['balance' => round($running, 4)]);
        }

        $netBalance = round($running, 4);

        return [
            'supplier_id' => $supplier->id,
            'supplier_code' => $supplier->code,
            'supplier_name' => $supplier->name,
            'opening_balance' => (float) $supplier->opening_balance,
            'opening_net_balance' => $openingNetBalance,
            'closing_balance' => $netBalance,
            'summary' => [
                'amount_we_owe' => round(max(0, -$netBalance), 4),
                'advance_balance' => round(max(0, $netBalance), 4),
                'net_balance' => $netBalance,
            ],
            'movements' => $movements,
        ];
    }

    protected function formatManualLedgerMovement(SupplierLedgerEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'date' => $entry->transaction_date->format('Y-m-d'),
            'entry_type' => $entry->entry_type,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'reference' => $entry->reference,
            'reference_id' => $entry->id,
            'debit' => (float) $entry->debit,
            'credit' => (float) $entry->credit,
            'description' => $entry->description,
            'notes' => $entry->notes,
            'is_editable' => $entry->source_type === SupplierLedgerEntry::SOURCE_MANUAL,
            'created_by' => $entry->createdBy?->name,
            'updated_by' => $entry->updatedBy?->name,
            'created_at' => $entry->created_at?->toIso8601String(),
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ];
    }

    public function aging(Supplier $supplier): array
    {
        $bills = VendorBill::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', ['posted', 'partial'])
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

        foreach ($bills as $bill) {
            $balance = (float) $bill->balance_amount;
            $days = $bill->daysOverdue();
            $bucket = $this->resolveAgingBucket($days);

            $buckets[$bucket] += $balance;
            $details[] = [
                'bill_id' => $bill->id,
                'bill_number' => $bill->bill_number,
                'bill_date' => $bill->bill_date->format('Y-m-d'),
                'due_date' => $bill->due_date?->format('Y-m-d'),
                'balance_amount' => $balance,
                'days_overdue' => $days,
                'bucket' => $bucket,
            ];
        }

        return [
            'supplier_id' => $supplier->id,
            'supplier_code' => $supplier->code,
            'supplier_name' => $supplier->name,
            'total_outstanding' => round(array_sum($buckets), 4),
            'buckets' => array_map(fn ($v) => round($v, 4), $buckets),
            'bills' => $details,
        ];
    }

    public function transactions(Supplier $supplier, ?string $from = null, ?string $to = null): array
    {
        $bills = VendorBill::query()
            ->where('supplier_id', $supplier->id)
            ->when($from, fn ($q) => $q->where('bill_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('bill_date', '<=', $to))
            ->with('payments')
            ->orderByDesc('bill_date')
            ->get();

        return $bills->map(fn (VendorBill $bill) => [
            'id' => $bill->id,
            'bill_number' => $bill->bill_number,
            'bill_date' => $bill->bill_date->format('Y-m-d'),
            'due_date' => $bill->due_date?->format('Y-m-d'),
            'status' => $bill->status,
            'total_amount' => (float) $bill->total_amount,
            'paid_amount' => (float) $bill->paid_amount,
            'balance_amount' => (float) $bill->balance_amount,
            'payments' => $bill->payments->map(fn ($p) => [
                'payment_number' => $p->payment_number,
                'payment_date' => $p->payment_date->format('Y-m-d'),
                'amount' => (float) $p->amount,
                'payment_method' => $p->payment_method,
            ]),
        ])->all();
    }

    public function export(int $organizationId, array $filters = []): array
    {
        $suppliers = Supplier::query()
            ->where('organization_id', $organizationId)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('code')
            ->get();

        return $suppliers->map(fn (Supplier $s) => [
            'code' => $s->code,
            'name' => $s->name,
            'contact_person' => $s->contact_person,
            'email' => $s->email,
            'phone' => $s->phone,
            'address' => $s->address,
            'payment_terms_days' => $s->payment_terms_days,
            'opening_balance' => (float) $s->opening_balance,
            'status' => $s->status,
            'is_active' => $s->is_active,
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
