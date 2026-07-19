<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\JournalEntryService;
use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\DebitNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\InvoiceVersion;
use App\Modules\Sales\Models\Quotation;
use App\Support\DocumentSequenceService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(
        protected QuotationCalculationService $calculator,
        protected QuotationTemplateService $templates,
        protected JournalEntryService $journalEntries,
        protected AccountingPostingService $accountingPosting,
        protected DocumentSequenceService $sequences
    ) {}

    public function generateNumber(int $organizationId, ?User $generatedBy = null): string
    {
        return $this->sequences->next(
            $organizationId,
            DocumentSequenceService::TYPE_INVOICE,
            null,
            $generatedBy
        );
    }

    public function generateMushakChallanNo(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "MC-{$year}-";

        $last = Invoice::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('mushak_challan_no', 'like', "{$prefix}%")
            ->orderByDesc('mushak_challan_no')
            ->value('mushak_challan_no');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Invoice::query()
            ->where('organization_id', $organizationId)
            ->with(['customer', 'creator']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'ilike', "%{$search}%")
                    ->orWhere('mushak_challan_no', 'ilike', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($customerId = $filters['customer_id'] ?? null) {
            $query->where('customer_id', $customerId);
        }

        if ($invoiceType = $filters['invoice_type'] ?? null) {
            $query->where('invoice_type', $invoiceType);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): Invoice
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            $data['invoice_number'] = $data['invoice_number'] ?? $this->generateNumber($organizationId);
            $data['mushak_challan_no'] = $data['mushak_challan_no'] ?? $this->generateMushakChallanNo($organizationId);
            $data['verification_code'] = $data['verification_code'] ?? Str::upper(Str::random(12));
            $data['status'] = $data['status'] ?? 'draft';
            $data['revision_number'] = $data['revision_number'] ?? 1;
            $data['paid_amount'] = $data['paid_amount'] ?? 0;
            $data['balance_amount'] = $data['balance_amount'] ?? 0;

            if (empty($data['quotation_template_id'])) {
                $defaultTemplate = $this->templates->getDefault($organizationId);
                $data['quotation_template_id'] = $defaultTemplate?->id;
            }

            $totals = $this->recalculateFromLines($lines, $data);
            $data = array_merge($data, $totals);
            $data['balance_amount'] = $data['total_amount'];

            $invoice = Invoice::create($data);
            $this->syncLines($invoice, $lines);

            return $this->loadFull($invoice);
        });
    }

    public function update(Invoice $invoice, array $data): Invoice
    {
        if (! $invoice->isEditable()) {
            throw new InvalidArgumentException('Only draft invoices can be updated.');
        }

        return DB::transaction(function () use ($invoice, $data) {
            $lines = $data['lines'] ?? null;
            unset($data['lines']);

            if ($lines !== null) {
                $totals = $this->recalculateFromLines($lines, array_merge($invoice->toArray(), $data));
                $data = array_merge($data, $totals);
                $data['balance_amount'] = $data['total_amount'] - (float) $invoice->paid_amount;
            }

            $invoice->update($data);

            if ($lines !== null) {
                $this->syncLines($invoice, $lines);
            }

            return $this->loadFull($invoice->fresh());
        });
    }

    public function delete(Invoice $invoice): void
    {
        if ($invoice->status !== 'draft') {
            throw new InvalidArgumentException('Only draft invoices can be deleted.');
        }

        $invoice->delete();
    }

    public function postInvoice(Invoice $invoice, int $userId): Invoice
    {
        if ($invoice->journal_entry_id) {
            throw new InvalidArgumentException('Invoice has already been posted.');
        }

        if (! in_array($invoice->status, ['draft'], true)) {
            throw new InvalidArgumentException('Only draft invoices can be posted.');
        }

        return DB::transaction(function () use ($invoice, $userId) {
            $invoice = $this->loadFull($invoice);
            $currency = strtoupper((string) ($invoice->currency ?: 'BDT'));
            if ($currency !== 'BDT') {
                throw new InvalidArgumentException(
                    "Only BDT invoices can be posted to the ledger until FX posting is enabled. Invoice currency: {$currency}"
                );
            }
            $netSubtotal = (float) $invoice->subtotal - (float) $invoice->discount_amount;

            $journal = $this->accountingPosting->postSalesInvoice(
                $invoice->organization_id,
                $userId,
                $invoice->id,
                $invoice->invoice_number,
                $invoice->invoice_date->format('Y-m-d'),
                $netSubtotal,
                (float) $invoice->vat_amount,
                $invoice->tax_treatment ?? 'standard',
                $invoice->customer_id,
                $invoice->project_id,
                $currency
            );

            $invoice->update([
                'journal_entry_id' => $journal->id,
                'posted_at' => now(),
                'status' => 'unpaid',
                'document_status' => 'posted',
                'payment_status' => 'unpaid',
                'balance_amount' => $invoice->total_amount,
            ]);

            return $this->loadFull($invoice->fresh());
        });
    }

    public function createFromQuotation(
        Quotation $quotation,
        int $userId,
        bool $postJournal = false,
        ?string $dueDate = null
    ): Invoice {
        if (! $quotation->isConvertible()) {
            throw new InvalidArgumentException('Only approved or sent quotations can be converted to invoice.');
        }

        if ($quotation->converted_invoice_id) {
            throw new InvalidArgumentException('Quotation has already been converted to an invoice.');
        }

        return DB::transaction(function () use ($quotation, $userId, $postJournal, $dueDate) {
            $quotation->load(['customer', 'lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order')]);

            $paymentTerms = $quotation->customer?->payment_terms_days ?? 30;
            $lines = $quotation->lines->map(fn ($line) => [
                'product_id' => $line->product_id,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'unit_price' => $line->unit_price,
                'discount_amount' => $line->discount_amount,
                'vat_rate' => $line->vat_rate,
                'billing_category' => $line->item_type,
            ])->all();

            $invoice = $this->create($quotation->organization_id, $userId, [
                'customer_id' => $quotation->customer_id,
                'quotation_id' => $quotation->id,
                'project_id' => $quotation->project_id ?? $quotation->converted_project_id,
                'quotation_template_id' => $quotation->quotation_template_id,
                'invoice_date' => now()->toDateString(),
                'due_date' => $dueDate ?? now()->addDays($paymentTerms)->toDateString(),
                'subtotal' => $quotation->subtotal,
                'discount_amount' => $quotation->discount_amount,
                'vat_rate' => $quotation->vat_rate,
                'vat_amount' => $quotation->vat_amount,
                'vat_type' => $quotation->vat_type,
                'vat_inclusive' => $quotation->vat_inclusive,
                'total_amount' => $quotation->total_amount,
                'currency' => $quotation->currency,
                'notes' => $quotation->customer_notes,
                'lines' => $lines,
            ]);

            if ($postJournal) {
                $invoice = $this->postInvoice($invoice, $userId);
            }

            $quotation->update([
                'status' => 'converted',
                'converted_invoice_id' => $invoice->id,
            ]);

            return $this->loadFull($invoice);
        });
    }

    public function createRevision(Invoice $invoice, int $userId, ?string $changeSummary = null): InvoiceVersion
    {
        $invoice = $this->loadFull($invoice);
        $versionNumber = ($invoice->versions()->max('version_number') ?? 0) + 1;

        $snapshot = [
            'invoice' => $invoice->toArray(),
            'lines' => $invoice->lines->toArray(),
            'customer' => $invoice->customer?->toArray(),
        ];

        $version = InvoiceVersion::create([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'version_number' => $versionNumber,
            'snapshot' => $snapshot,
            'created_by' => $userId,
            'change_summary' => $changeSummary,
        ]);

        $invoice->update([
            'revision_number' => $invoice->revision_number + 1,
        ]);

        return $version->load('creator');
    }

    public function cancel(Invoice $invoice, int $userId, ?string $reason = null): Invoice
    {
        if (in_array($invoice->status, ['cancelled', 'paid', 'refunded'], true)) {
            throw new InvalidArgumentException('Invoice cannot be cancelled in current status.');
        }

        return DB::transaction(function () use ($invoice, $userId, $reason) {
            if ($invoice->journal_entry_id && (float) $invoice->paid_amount <= 0) {
                $netSubtotal = (float) $invoice->subtotal - (float) $invoice->discount_amount;
                $this->journalEntries->postCreditNoteReversal(
                    $invoice->organization_id,
                    $userId,
                    $netSubtotal,
                    (float) $invoice->vat_amount,
                    Invoice::class,
                    $invoice->id,
                    now()->toDateString()
                );
            }

            $invoice->update([
                'status' => 'cancelled',
                'notes' => trim(($invoice->notes ?? '') . ($reason ? "\nCancelled: {$reason}" : '')),
            ]);

            return $this->loadFull($invoice->fresh());
        });
    }

    public function createCreditNote(Invoice $invoice, int $userId, array $data): CreditNote
    {
        if (! $invoice->journal_entry_id) {
            throw new InvalidArgumentException('Invoice must be posted before issuing a credit note.');
        }

        return DB::transaction(function () use ($invoice, $userId, $data) {
            $subtotal = (float) ($data['subtotal'] ?? $invoice->subtotal);
            $vatAmount = (float) ($data['vat_amount'] ?? $invoice->vat_amount);
            $totalAmount = round($subtotal + $vatAmount, 4);

            $creditNote = CreditNote::create([
                'organization_id' => $invoice->organization_id,
                'credit_note_number' => $this->generateCreditNoteNumber($invoice->organization_id),
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'credit_date' => $data['credit_date'] ?? now()->toDateString(),
                'subtotal' => $subtotal,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'reason' => $data['reason'] ?? null,
                'status' => 'posted',
                'created_by' => $userId,
            ]);

            $journal = $this->journalEntries->postCreditNoteReversal(
                $invoice->organization_id,
                $userId,
                $subtotal,
                $vatAmount,
                CreditNote::class,
                $creditNote->id,
                $creditNote->credit_date->format('Y-m-d')
            );

            $creditNote->update(['journal_entry_id' => $journal->id]);

            $newBalance = max(0, round((float) $invoice->balance_amount - $totalAmount, 4));
            $invoice->update([
                'credit_note_id' => $creditNote->id,
                'balance_amount' => $newBalance,
                'status' => $newBalance <= 0 ? 'refunded' : $invoice->status,
            ]);

            return $creditNote->load(['invoice', 'customer', 'journalEntry']);
        });
    }

    public function createDebitNote(Invoice $invoice, int $userId, array $data): DebitNote
    {
        if (! $invoice->journal_entry_id) {
            throw new InvalidArgumentException('Invoice must be posted before issuing a debit note.');
        }

        return DB::transaction(function () use ($invoice, $userId, $data) {
            $subtotal = (float) ($data['subtotal'] ?? 0);
            $vatAmount = (float) ($data['vat_amount'] ?? 0);
            $totalAmount = round($subtotal + $vatAmount, 4);

            if ($totalAmount <= 0) {
                throw new InvalidArgumentException('Debit note total must be greater than zero.');
            }

            $debitNote = DebitNote::create([
                'organization_id' => $invoice->organization_id,
                'debit_note_number' => $this->generateDebitNoteNumber($invoice->organization_id),
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'debit_date' => $data['debit_date'] ?? now()->toDateString(),
                'subtotal' => $subtotal,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'reason' => $data['reason'] ?? null,
                'status' => 'posted',
                'created_by' => $userId,
            ]);

            $journal = $this->journalEntries->postInvoice(
                $invoice->organization_id,
                $userId,
                $subtotal,
                $vatAmount,
                DebitNote::class,
                $debitNote->id,
                $debitNote->debit_date->format('Y-m-d'),
                "Debit note {$debitNote->debit_note_number} for invoice {$invoice->invoice_number}"
            );

            $debitNote->update(['journal_entry_id' => $journal->id]);

            $invoice->update([
                'debit_note_id' => $debitNote->id,
                'total_amount' => round((float) $invoice->total_amount + $totalAmount, 4),
                'balance_amount' => round((float) $invoice->balance_amount + $totalAmount, 4),
            ]);

            $invoice->refreshStatus();

            return $debitNote->load(['invoice', 'customer', 'journalEntry']);
        });
    }

    public function refreshAgingStatuses(int $organizationId): int
    {
        $today = now()->startOfDay();

        return Invoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['unpaid', 'partial', 'posted'])
            ->where('balance_amount', '>', 0)
            ->whereNotNull('due_date')
            ->where('due_date', '<', $today)
            ->update(['status' => 'overdue']);
    }

    public function dashboardStats(int $organizationId): array
    {
        $this->refreshAgingStatuses($organizationId);

        $today = now()->startOfDay();
        $dueSoonDate = now()->addDays(7)->startOfDay();

        $dueCount = Invoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['unpaid', 'partial', 'posted', 'overdue'])
            ->where('balance_amount', '>', 0)
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$today, $dueSoonDate])
            ->count();

        $overdueAmount = (float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'overdue')
            ->sum('balance_amount');

        $totalOutstanding = (float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['unpaid', 'partial', 'posted', 'overdue'])
            ->where('balance_amount', '>', 0)
            ->sum('balance_amount');

        return [
            'due_count' => $dueCount,
            'overdue_amount' => round($overdueAmount, 4),
            'total_outstanding' => round($totalOutstanding, 4),
        ];
    }

    public function agingSummary(int $organizationId): array
    {
        $this->refreshAgingStatuses($organizationId);

        $invoices = Invoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['unpaid', 'partial', 'posted', 'overdue'])
            ->where('balance_amount', '>', 0)
            ->with('customer')
            ->get();

        $buckets = [
            'current' => 0,
            '1_30' => 0,
            '31_60' => 0,
            '61_90' => 0,
            '90_plus' => 0,
        ];

        foreach ($invoices as $invoice) {
            $balance = (float) $invoice->balance_amount;
            $days = $invoice->daysOverdue();
            $bucket = $this->resolveAgingBucket($days);
            $buckets[$bucket] += $balance;
        }

        return [
            'total_outstanding' => round(array_sum($buckets), 4),
            'buckets' => array_map(fn ($v) => round($v, 4), $buckets),
            'invoice_count' => $invoices->count(),
        ];
    }

    public function loadFull(Invoice $invoice): Invoice
    {
        return $invoice->load([
            'customer', 'quotation', 'project', 'template', 'parentInvoice',
            'lines.product', 'payments.receivedBy', 'versions.creator',
            'creditNotes', 'debitNotes', 'journalEntry', 'creator', 'deliveryChallan',
        ]);
    }

    protected function syncLines(Invoice $invoice, array $lines): void
    {
        $invoice->lines()->forceDelete();

        $vatInclusive = (bool) $invoice->vat_inclusive;
        $totals = $this->calculator->calculateQuotationTotals(
            $lines,
            (float) $invoice->discount_amount,
            $vatInclusive,
            (float) $invoice->vat_rate
        );

        foreach ($lines as $index => $line) {
            $calculated = $totals['lines'][$index] ?? $line;

            InvoiceLine::create([
                'organization_id' => $invoice->organization_id,
                'invoice_id' => $invoice->id,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'] ?? 1,
                'unit' => $line['unit'] ?? 'pcs',
                'unit_price' => $line['unit_price'] ?? 0,
                'discount_amount' => $line['discount_amount'] ?? 0,
                'vat_rate' => $line['vat_rate'] ?? $invoice->vat_rate,
                'vat_amount' => $calculated['vat_amount'] ?? 0,
                'line_total' => $calculated['line_total'] ?? 0,
                'billing_category' => $line['billing_category'] ?? null,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float}
     */
    protected function recalculateFromLines(array $lines, array $invoiceData): array
    {
        return $this->calculator->calculateQuotationTotals(
            $lines,
            (float) ($invoiceData['discount_amount'] ?? 0),
            (bool) ($invoiceData['vat_inclusive'] ?? false),
            (float) ($invoiceData['vat_rate'] ?? 15)
        );
    }

    protected function generateCreditNoteNumber(int $organizationId, ?User $generatedBy = null): string
    {
        return $this->sequences->next(
            $organizationId,
            DocumentSequenceService::TYPE_CREDIT_NOTE,
            null,
            $generatedBy
        );
    }

    protected function generateDebitNoteNumber(int $organizationId, ?User $generatedBy = null): string
    {
        return $this->sequences->next(
            $organizationId,
            DocumentSequenceService::TYPE_DEBIT_NOTE,
            null,
            $generatedBy
        );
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
