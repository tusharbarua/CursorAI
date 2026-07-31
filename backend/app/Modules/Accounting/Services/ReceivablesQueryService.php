<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Models\Quotation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReceivablesQueryService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function listCustomers(int $organizationId, string $filter = 'open_active', string $search = ''): Collection
    {
        if ($filter === 'pending_billing') {
            return $this->pendingBillingRows($organizationId, $search);
        }

        $customerIds = $this->accountingActiveCustomerIds($organizationId);
        $query = Customer::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name');

        if ($filter !== 'all_customers') {
            if ($customerIds->isEmpty()) {
                return collect();
            }
            $query->whereIn('id', $customerIds);
        }

        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$term]);
            });
        }

        return $query->limit(200)->get()->map(function (Customer $customer) use ($filter) {
            $row = $this->customerAccountingRow($customer);

            return match ($filter) {
                'open_active' => ($row['debit_balance'] > 0.0001 || $row['credit_balance'] > 0.0001) ? $row : null,
                'overdue' => $row['overdue'] > 0.0001 ? $row : null,
                'credit' => $row['credit_balance'] > 0.0001 ? $row : null,
                'unapplied' => $row['unapplied'] > 0.0001 ? $row : null,
                'zero_history' => (abs($row['net_balance']) <= 0.0001 && $row['has_activity']) ? $row : null,
                'all_active', 'all_customers' => $row,
                default => $row,
            };
        })->filter()->values();
    }

    /**
     * @return Collection<int, int>
     */
    public function accountingActiveCustomerIds(int $organizationId): Collection
    {
        $ids = collect();

        $ids = $ids->merge(
            Invoice::query()
                ->where('organization_id', $organizationId)
                ->whereNotNull('journal_entry_id')
                ->pluck('customer_id')
        );

        $ids = $ids->merge(
            InvoicePayment::query()
                ->where('organization_id', $organizationId)
                ->whereNotNull('journal_entry_id')
                ->whereNotNull('customer_id')
                ->pluck('customer_id')
        );

        // Payments linked only via invoice.
        $ids = $ids->merge(
            InvoicePayment::query()
                ->where('invoice_payments.organization_id', $organizationId)
                ->whereNotNull('invoice_payments.journal_entry_id')
                ->whereNotNull('invoice_payments.invoice_id')
                ->whereNull('invoice_payments.customer_id')
                ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
                ->pluck('invoices.customer_id')
        );

        if (Schema::hasTable('credit_notes')) {
            $ids = $ids->merge(
                DB::table('credit_notes')
                    ->where('organization_id', $organizationId)
                    ->whereNull('deleted_at')
                    ->pluck('customer_id')
            );
        }

        return $ids->filter()->map(fn ($id) => (int) $id)->unique()->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function customerAccountingRow(Customer $customer): array
    {
        $orgId = (int) $customer->organization_id;
        $postedInvoices = Invoice::query()
            ->where('organization_id', $orgId)
            ->where('customer_id', $customer->id)
            ->whereNotNull('journal_entry_id')
            ->whereNotIn('status', ['cancelled']);

        $postedInvoiced = (float) (clone $postedInvoices)->sum('total_amount');
        $debitBalance = (float) (clone $postedInvoices)->sum('balance_amount');
        $paymentsReceived = (float) InvoicePayment::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                    ->orWhereHas('invoice', fn ($iq) => $iq->where('customer_id', $customer->id));
            })
            ->where('allocated_from_advance', false)
            ->where(function ($q) {
                $q->where('is_advance', false)
                    ->orWhere(function ($inner) {
                        $inner->where('is_advance', true)->where('unallocated_amount', '>', 0);
                    });
            })
            ->whereNotNull('journal_entry_id')
            ->sum('amount');

        $unapplied = (float) InvoicePayment::query()
            ->where('organization_id', $orgId)
            ->where('customer_id', $customer->id)
            ->where('is_advance', true)
            ->where('allocated_from_advance', false)
            ->where('unallocated_amount', '>', 0)
            ->sum('unallocated_amount');

        $creditNotes = 0.0;
        if (Schema::hasTable('credit_notes')) {
            $creditNotes = (float) DB::table('credit_notes')
                ->where('organization_id', $orgId)
                ->where('customer_id', $customer->id)
                ->whereNull('deleted_at')
                ->where('status', 'posted')
                ->sum('total_amount');
        }

        $oldestDue = (clone $postedInvoices)
            ->where('balance_amount', '>', 0)
            ->orderBy('due_date')
            ->value('due_date');

        $overdue = (float) (clone $postedInvoices)
            ->where('balance_amount', '>', 0)
            ->whereDate('due_date', '<', now()->toDateString())
            ->sum('balance_amount');

        $lastActivity = InvoicePayment::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                    ->orWhereHas('invoice', fn ($iq) => $iq->where('customer_id', $customer->id));
            })
            ->max('payment_date');

        $invoiceLast = (clone $postedInvoices)->max('invoice_date');
        $last = collect([$lastActivity, $invoiceLast])->filter()->max();

        $creditBalance = $unapplied;
        $net = round($debitBalance - $creditBalance, 4);
        $hasActivity = $postedInvoiced > 0 || $paymentsReceived > 0 || $unapplied > 0 || $creditNotes > 0;

        return [
            'id' => $customer->id,
            'code' => $customer->code,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'posted_invoiced' => round($postedInvoiced, 2),
            'payments_received' => round($paymentsReceived, 2),
            'advances' => round($unapplied, 2),
            'unapplied' => round($unapplied, 2),
            'credit_notes' => round($creditNotes, 2),
            'debit_balance' => round($debitBalance, 2),
            'credit_balance' => round($creditBalance, 2),
            'net_balance' => round($net, 2),
            'balance' => round(abs($net), 2),
            'balance_nature' => $net > 0.0001 ? 'Dr' : ($net < -0.0001 ? 'Cr' : '—'),
            'balance_label' => $net > 0.0001 ? 'Customer owes' : ($net < -0.0001 ? 'Customer advance' : 'Settled'),
            'overdue' => round($overdue, 2),
            'oldest_due_date' => $oldestDue,
            'ageing_status' => $overdue > 0.0001 ? 'overdue' : ($debitBalance > 0.0001 ? 'current' : ($creditBalance > 0.0001 ? 'credit' : 'settled')),
            'last_activity_at' => $last,
            'has_activity' => $hasActivity,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function pendingBillingRows(int $organizationId, string $search): Collection
    {
        $query = Quotation::query()
            ->where('organization_id', $organizationId)
            ->where(function ($q) {
                $q->whereIn('status', ['approved', 'accepted', 'converted'])
                    ->orWhere('outcome_status', 'sold');
            })
            ->whereNull('verification_revoked_at')
            ->whereNull('superseded_at')
            ->with(['customer', 'project', 'convertedProject']);

        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(quotation_number) LIKE ?', [$term])
                    ->orWhereHas('customer', fn ($cq) => $cq->whereRaw('LOWER(name) LIKE ?', [$term]));
            });
        }

        return $query->orderByDesc('id')->limit(100)->get()->filter(function (Quotation $q) {
            $posted = Invoice::query()
                ->where('organization_id', $q->organization_id)
                ->where('quotation_id', $q->id)
                ->whereNotNull('journal_entry_id')
                ->exists();

            return ! $posted;
        })->map(function (Quotation $q) {
            $project = $q->project ?? $q->convertedProject;

            return [
                'id' => $q->customer_id,
                'quotation_id' => $q->id,
                'quotation_number' => $q->quotation_number,
                'code' => $q->customer?->code,
                'name' => $q->customer?->name,
                'project_name' => $project?->name,
                'contract_value' => round((float) $q->total_amount, 2),
                'status' => $q->status,
                'outcome_status' => $q->outcome_status,
                'pending_billing' => true,
                'debit_balance' => 0,
                'credit_balance' => 0,
                'net_balance' => 0,
                'posted_invoiced' => 0,
                'ageing_status' => 'pending_billing',
            ];
        })->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(int $organizationId): array
    {
        $rows = $this->listCustomers($organizationId, 'all_active');
        $arTotal = round($rows->sum('debit_balance'), 2);
        $overdue = round($rows->sum('overdue'), 2);
        $current = round(max(0, $arTotal - $overdue), 2);
        $advances = round($rows->sum('credit_balance'), 2);
        $openCustomers = $rows->where('debit_balance', '>', 0)->count();

        $draftInvoices = Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'draft')
            ->whereNull('journal_entry_id')
            ->count();

        $pendingBilling = $this->pendingBillingRows($organizationId, '')->count();

        $draftVendorBills = Schema::hasTable('vendor_bills')
            ? VendorBill::query()->where('organization_id', $organizationId)->where('status', 'draft')->count()
            : 0;

        $unappliedReceipts = InvoicePayment::query()
            ->where('organization_id', $organizationId)
            ->where('is_advance', true)
            ->where('unallocated_amount', '>', 0)
            ->count();

        $missingMappings = 0;
        foreach ([AccountMapping::KEY_ACCOUNTS_RECEIVABLE, AccountMapping::KEY_SALES_REVENUE, AccountMapping::KEY_CUSTOMER_ADVANCES] as $key) {
            $exists = AccountMapping::query()
                ->where('organization_id', $organizationId)
                ->where('mapping_key', $key)
                ->whereNotNull('chart_of_account_id')
                ->exists();
            if (! $exists) {
                $missingMappings++;
            }
        }

        $activeFy = FinancialYear::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', now())
            ->whereDate('end_date', '>=', now())
            ->first();

        $openPeriod = null;
        if ($activeFy) {
            $period = FiscalPeriod::query()
                ->where('financial_year_id', $activeFy->id)
                ->whereDate('start_date', '<=', now())
                ->whereDate('end_date', '>=', now())
                ->first();
            $openPeriod = $period?->name;
        }

        $workQueue = array_values(array_filter([
            ['key' => 'draft_invoices', 'label' => 'Draft sales invoices', 'count' => $draftInvoices, 'href' => '/sales/invoices?status=draft'],
            ['key' => 'pending_billing', 'label' => 'Quotations awaiting invoicing', 'count' => $pendingBilling, 'href' => '/accounting/customers?filter=pending_billing'],
            ['key' => 'unapplied_advances', 'label' => 'Customer advances awaiting allocation', 'count' => $unappliedReceipts, 'href' => '/accounting/advances'],
            ['key' => 'draft_vendor_bills', 'label' => 'Draft vendor bills', 'count' => $draftVendorBills, 'href' => '/procurement/vendor-bills?status=draft'],
            ['key' => 'missing_mappings', 'label' => 'Missing accounting mappings', 'count' => $missingMappings, 'href' => '/accounting/settings'],
            ['key' => 'fiscal', 'label' => $activeFy ? 'Active financial year' : 'No active financial year covering today', 'count' => $activeFy ? 0 : 1, 'href' => '/accounting/settings/financial-years'],
        ], fn ($item) => ($item['count'] ?? 0) > 0 || in_array($item['key'], ['fiscal'], true) && ! $activeFy));

        return [
            'accounts_receivable' => $arTotal,
            'current_receivable' => $current,
            'overdue_receivable' => $overdue,
            'customer_advances' => $advances,
            'open_ar_customers' => $openCustomers,
            'draft_invoices' => $draftInvoices,
            'pending_billing' => $pendingBilling,
            'financial_year' => $activeFy?->name,
            'open_period' => $openPeriod ?? '—',
            'cards' => [
                ['key' => 'ar_total', 'label' => 'Total posted AR', 'amount' => $arTotal, 'href' => '/accounting/customers?filter=open_active'],
                ['key' => 'ar_current', 'label' => 'Current receivables', 'amount' => $current, 'href' => '/accounting/customers?filter=open_active'],
                ['key' => 'ar_overdue', 'label' => 'Overdue receivables', 'amount' => $overdue, 'href' => '/accounting/ageing?tab=receivable'],
                ['key' => 'advances', 'label' => 'Customer advances', 'amount' => $advances, 'href' => '/accounting/customers?filter=credit'],
                ['key' => 'draft_invoices', 'label' => 'Draft invoices', 'count' => $draftInvoices, 'href' => '/sales/invoices?status=draft'],
                ['key' => 'pending_billing', 'label' => 'Pending billing (not AR)', 'count' => $pendingBilling, 'href' => '/accounting/customers?filter=pending_billing'],
            ],
            'work_queue' => $workQueue,
        ];
    }
}
