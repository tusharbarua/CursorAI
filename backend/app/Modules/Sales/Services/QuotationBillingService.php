<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationVersion;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Commercial billing against approved quotations.
 * Uses approved commercial grand total (after VAT as stored on quotation).
 * Does not create AR — only tracks contract / invoiced / unbilled.
 */
class QuotationBillingService
{
    public const BILLABLE_STATUSES = ['approved', 'sent'];

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function listBillableQuotations(int $organizationId, int $customerId, bool $includeFullyInvoiced = false): Collection
    {
        $quotations = Quotation::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where(function ($q) {
                $q->whereIn('status', self::BILLABLE_STATUSES)
                    ->orWhere('outcome_status', 'sold');
            })
            ->whereNotIn('status', ['draft', 'rejected', 'cancelled'])
            ->where(function ($q) {
                $q->whereNull('outcome_status')
                    ->orWhereNotIn('outcome_status', ['archived', 'unsold']);
            })
            ->whereNull('verification_revoked_at')
            ->whereNull('superseded_at')
            ->with(['project', 'convertedProject'])
            ->orderByDesc('approved_at')
            ->orderByDesc('quotation_date')
            ->get();

        return $quotations
            ->map(fn (Quotation $quotation) => $this->billingSummary($quotation))
            ->filter(function (array $row) use ($includeFullyInvoiced) {
                if ($includeFullyInvoiced) {
                    return true;
                }

                return (float) $row['remaining_billable'] > 0.0001;
            })
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function billingSummary(Quotation $quotation): array
    {
        $contract = $this->contractValue($quotation);
        $posted = $this->postedInvoicedTotal($quotation);
        $draft = $this->draftInvoicedTotal($quotation);
        $credits = $this->postedCreditNoteTotal($quotation);
        $remaining = round(max(0, $contract - $posted + $credits), 4);
        $project = $quotation->project ?? $quotation->convertedProject;

        return [
            'quotation_id' => $quotation->id,
            'quotation_number' => $quotation->quotation_number,
            'title' => $quotation->title,
            'project_id' => $project?->id ?? $quotation->project_id ?? $quotation->converted_project_id,
            'project_name' => $project?->name,
            'status' => $quotation->status,
            'outcome_status' => $quotation->outcome_status,
            'approved_at' => $quotation->approved_at?->toIso8601String(),
            'quotation_date' => $quotation->quotation_date?->format('Y-m-d'),
            'capacity_kw' => $quotation->capacity_kw !== null ? (float) $quotation->capacity_kw : null,
            'vat_enabled' => (bool) ($quotation->vat_enabled ?? true),
            'vat_inclusive' => (bool) $quotation->vat_inclusive,
            'vat_rate' => (float) $quotation->vat_rate,
            'vat_type' => $quotation->vat_type,
            'contract_value' => $contract,
            'posted_invoiced' => $posted,
            'draft_invoiced' => $draft,
            'credit_notes' => $credits,
            'remaining_billable' => $remaining,
            'label' => sprintf(
                '%s — %s — Contract BDT %s — Remaining BDT %s',
                $quotation->quotation_number,
                $project?->name ?: ($quotation->title ?: 'Project'),
                number_format($contract, 2, '.', ','),
                number_format($remaining, 2, '.', ',')
            ),
        ];
    }

    public function contractValue(Quotation $quotation): float
    {
        // Prefer latest non-superseded version snapshot total when available.
        $version = QuotationVersion::query()
            ->where('quotation_id', $quotation->id)
            ->orderByDesc('version_number')
            ->first();

        if ($version && is_array($version->snapshot)) {
            $snapTotal = data_get($version->snapshot, 'quotation.total_amount')
                ?? data_get($version->snapshot, 'total_amount');
            if ($snapTotal !== null && is_numeric($snapTotal)) {
                return round((float) $snapTotal, 4);
            }
        }

        return round((float) $quotation->total_amount, 4);
    }

    public function postedInvoicedTotal(Quotation $quotation, ?int $excludeInvoiceId = null): float
    {
        $query = Invoice::query()
            ->where('organization_id', $quotation->organization_id)
            ->where('quotation_id', $quotation->id)
            ->whereNotNull('journal_entry_id')
            ->where(function ($q) {
                $q->whereNull('document_status')
                    ->orWhereNotIn('document_status', ['voided', 'reversed', 'cancelled']);
            })
            ->whereNotIn('status', ['cancelled', 'draft']);

        if ($excludeInvoiceId) {
            $query->where('id', '!=', $excludeInvoiceId);
        }

        return round((float) $query->sum('total_amount'), 4);
    }

    public function draftInvoicedTotal(Quotation $quotation, ?int $excludeInvoiceId = null): float
    {
        $query = Invoice::query()
            ->where('organization_id', $quotation->organization_id)
            ->where('quotation_id', $quotation->id)
            ->whereNull('journal_entry_id')
            ->where(function ($q) {
                $q->whereNull('document_status')
                    ->orWhereIn('document_status', ['draft', 'submitted', 'approved']);
            })
            ->whereIn('status', ['draft']);

        if ($excludeInvoiceId) {
            $query->where('id', '!=', $excludeInvoiceId);
        }

        return round((float) $query->sum('total_amount'), 4);
    }

    public function postedCreditNoteTotal(Quotation $quotation): float
    {
        $invoiceIds = Invoice::query()
            ->where('organization_id', $quotation->organization_id)
            ->where('quotation_id', $quotation->id)
            ->pluck('id');

        if ($invoiceIds->isEmpty()) {
            return 0.0;
        }

        return round((float) CreditNote::query()
            ->whereIn('invoice_id', $invoiceIds)
            ->where('status', 'posted')
            ->sum('total_amount'), 4);
    }

    public function remainingBillable(Quotation $quotation, ?int $excludeInvoiceId = null): float
    {
        $contract = $this->contractValue($quotation);
        $posted = $this->postedInvoicedTotal($quotation, $excludeInvoiceId);
        $credits = $this->postedCreditNoteTotal($quotation);

        return round(max(0, $contract - $posted + $credits), 4);
    }

    public function assertBillableForCustomer(Quotation $quotation, int $customerId): void
    {
        if ((int) $quotation->customer_id !== $customerId) {
            throw ValidationException::withMessages([
                'quotation_id' => ['This quotation does not belong to the selected customer.'],
            ]);
        }

        $billable = in_array($quotation->status, self::BILLABLE_STATUSES, true)
            || $quotation->outcome_status === 'sold';

        if (! $billable || in_array($quotation->status, ['draft', 'rejected', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'quotation_id' => ['This quotation is not approved.'],
            ]);
        }

        if ($quotation->verification_revoked_at || $quotation->superseded_at) {
            throw ValidationException::withMessages([
                'quotation_id' => ['This quotation is not approved.'],
            ]);
        }

        if (in_array($quotation->outcome_status, ['archived', 'unsold'], true)) {
            throw ValidationException::withMessages([
                'quotation_id' => ['This quotation is not approved.'],
            ]);
        }
    }

    public function assertNotFullyInvoiced(Quotation $quotation, ?int $excludeInvoiceId = null): void
    {
        if ($this->remainingBillable($quotation, $excludeInvoiceId) <= 0.0001) {
            throw ValidationException::withMessages([
                'quotation_id' => ['This quotation has already been fully invoiced.'],
            ]);
        }
    }

    public function assertWithinRemaining(
        Quotation $quotation,
        float $invoiceTotal,
        ?int $excludeInvoiceId = null,
        bool $allowOverride = false,
        ?string $overrideReason = null
    ): void {
        $remaining = $this->remainingBillable($quotation, $excludeInvoiceId);
        $excess = round($invoiceTotal - $remaining, 4);

        if ($excess <= 0.0001) {
            return;
        }

        if ($allowOverride && filled($overrideReason)) {
            return;
        }

        throw ValidationException::withMessages([
            'total_amount' => [
                'The invoice exceeds the remaining billable value by BDT '.number_format($excess, 2, '.', ',').'.',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Build a single lump-sum line whose grand total equals $grandTotal (remaining billable by default).
     * Exclusive VAT: unit_price is net so VAT-on-top reaches the commercial remaining.
     * Inclusive / zero: unit_price equals the grand total contribution.
     *
     * @return array<string, mixed>
     */
    public function buildLumpSumLine(
        Quotation $quotation,
        ?float $grandTotal = null,
        string $vatPricingMode = 'exclusive'
    ): array {
        $remaining = $grandTotal ?? $this->remainingBillable($quotation);
        $project = $quotation->relationLoaded('project') || $quotation->relationLoaded('convertedProject')
            ? ($quotation->project ?? $quotation->convertedProject)
            : null;

        $parts = array_filter([
            $project?->name,
            $quotation->title,
            $quotation->capacity_kw ? (rtrim(rtrim(number_format((float) $quotation->capacity_kw, 2, '.', ''), '0'), '.').' kW') : null,
        ]);

        if ($project?->name) {
            $description = rtrim((string) $project->name);
            if (! str_ends_with(mb_strtolower($description), ' project')) {
                $description .= ' Project';
            }
        } else {
            $description = $parts !== []
                ? implode(' — ', array_unique($parts))
                : ('Approved quotation '.$quotation->quotation_number);
        }

        $vatRate = $vatPricingMode === 'zero'
            ? 0.0
            : ((bool) ($quotation->vat_enabled ?? true) ? (float) $quotation->vat_rate : 0.0);

        if ($vatPricingMode === 'exclusive' && $vatRate > 0) {
            $unitPrice = round($remaining / (1 + ($vatRate / 100)), 4);
        } else {
            $unitPrice = round($remaining, 4);
        }

        return [
            'description' => $description,
            'quantity' => 1,
            'unit' => 'Job',
            'unit_price' => $unitPrice,
            'discount_amount' => 0,
            'vat_rate' => $vatRate,
            'billing_category' => 'milestone',
            'line_number' => 1,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function buildDetailedLines(Quotation $quotation): array
    {
        $quotation->loadMissing(['lines' => fn ($q) => $q->where('is_optional', false)->orderBy('sort_order')]);

        return $quotation->lines->values()->map(function ($line, $index) {
            return [
                'product_id' => $line->product_id,
                'description' => $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit ?: 'pcs',
                'unit_price' => (float) $line->unit_price,
                'discount_amount' => (float) ($line->discount_amount ?? 0),
                'vat_rate' => (float) $line->vat_rate,
                'billing_category' => $line->item_type,
                'line_number' => $index + 1,
            ];
        })->all();
    }

    public function latestVersionId(Quotation $quotation): ?int
    {
        return QuotationVersion::query()
            ->where('quotation_id', $quotation->id)
            ->orderByDesc('version_number')
            ->value('id');
    }

    /**
     * Customer-level commercial + accounting split (no AR from unposted contract).
     *
     * @return array{commercial: array<string, mixed>, accounting: array<string, mixed>}
     */
    public function customerBillingOverview(int $organizationId, int $customerId): array
    {
        $quotations = Quotation::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where(function ($q) {
                $q->whereIn('status', self::BILLABLE_STATUSES)
                    ->orWhere('outcome_status', 'sold');
            })
            ->get();

        $approvedContract = round($quotations->sum(fn (Quotation $q) => $this->contractValue($q)), 4);
        $postedInvoiced = round((float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->whereNotNull('journal_entry_id')
            ->whereNotIn('status', ['cancelled'])
            ->sum('total_amount'), 4);
        $draftInvoiced = round((float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->whereNull('journal_entry_id')
            ->where('status', 'draft')
            ->sum('total_amount'), 4);
        $received = round((float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->whereNotNull('journal_entry_id')
            ->sum('paid_amount'), 4);
        $arBalance = round((float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->whereNotNull('journal_entry_id')
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->sum('balance_amount'), 4);
        $overdue = round((float) Invoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where('status', 'overdue')
            ->sum('balance_amount'), 4);
        $creditNotes = round((float) CreditNote::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where('status', 'posted')
            ->sum('total_amount'), 4);

        $customerAdvance = 0.0;
        $customer = Customer::query()
            ->where('organization_id', $organizationId)
            ->where('id', $customerId)
            ->first();
        if ($customer) {
            try {
                $ledger = app(\App\Modules\Accounting\Services\CustomerLedgerService::class)
                    ->build($customer, now()->startOfYear()->toDateString(), now()->toDateString());
                if (($ledger['closing_nature'] ?? null) === 'Cr') {
                    $customerAdvance = round((float) ($ledger['closing_balance'] ?? 0), 4);
                }
            } catch (\Throwable) {
                $customerAdvance = 0.0;
            }
        }

        $unbilled = round(max(0, $approvedContract - $postedInvoiced + $creditNotes), 4);

        return [
            'commercial' => [
                'approved_quotation_value' => $approvedContract,
                'sold_contract_value' => $approvedContract,
                'previously_invoiced' => $postedInvoiced,
                'current_draft_invoices' => $draftInvoiced,
                'unbilled_contract_value' => $unbilled,
            ],
            'accounting' => [
                'posted_invoice_value' => $postedInvoiced,
                'accounts_receivable' => $arBalance,
                'amount_received' => $received,
                'customer_advance' => $customerAdvance,
                'credit_notes' => $creditNotes,
                'balance_due' => $arBalance,
                'overdue_amount' => $overdue,
            ],
        ];
    }
}
