<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Models\TaxCode;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\JournalEntryService;
use App\Modules\Accounting\Services\SalesReturnService;
use App\Modules\Accounting\Services\TaxCalculationService;
use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\DebitNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\InvoiceVersion;
use App\Modules\Sales\Models\Quotation;
use App\Services\AuditService;
use App\Support\DocumentSequenceService;
use App\Support\FinancialDataPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(
        protected QuotationCalculationService $calculator,
        protected QuotationTemplateService $templates,
        protected QuotationBillingService $billing,
        protected JournalEntryService $journalEntries,
        protected AccountingPostingService $accountingPosting,
        protected SalesReturnService $salesReturns,
        protected TaxCalculationService $taxCodes,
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
            $billingType = $data['invoice_billing_type'] ?? 'full';
            $isAdhoc = $billingType === 'adhoc';
            $quotation = null;

            if ($isAdhoc) {
                $actor = User::query()->find($userId);
                if (! FinancialDataPolicy::canCreateAdhocInvoice($actor)) {
                    throw ValidationException::withMessages([
                        'invoice_billing_type' => ['Ad-hoc invoices are restricted to Accounts and Super Admin.'],
                    ]);
                }
            }

            if (! $isAdhoc) {
                if (empty($data['quotation_id'])) {
                    throw ValidationException::withMessages([
                        'quotation_id' => ['Select an approved quotation for this customer.'],
                    ]);
                }

                $quotation = Quotation::query()
                    ->where('organization_id', $organizationId)
                    ->with(['project', 'convertedProject', 'lines'])
                    ->findOrFail((int) $data['quotation_id']);

                $this->billing->assertBillableForCustomer($quotation, (int) $data['customer_id']);
                $this->billing->assertNotFullyInvoiced($quotation);

                $data['project_id'] = $data['project_id']
                    ?? $quotation->project_id
                    ?? $quotation->converted_project_id;
                $data['approved_quotation_version_id'] = $data['approved_quotation_version_id']
                    ?? $this->billing->latestVersionId($quotation);
                $data['approved_quotation_reference'] = $quotation->quotation_number;
                $project = $quotation->project ?? $quotation->convertedProject;
                $data['approved_project_name'] = $project?->name;
                $data['approved_quotation_date'] = $quotation->approved_at?->toDateString()
                    ?? $quotation->quotation_date?->toDateString();
                $data['approved_contract_value'] = $this->billing->contractValue($quotation);
                $data['previously_invoiced_at_creation'] = $this->billing->postedInvoicedTotal($quotation);
                $data['remaining_billable_at_creation'] = $this->billing->remainingBillable($quotation);

                $data = $this->applyVatModeFromQuotation($data, $quotation);
            } else {
                if (empty($data['lines'])) {
                    throw ValidationException::withMessages([
                        'lines' => ['Invoice must contain at least one line.'],
                    ]);
                }
            }

            $data = $this->normalizeVatPricingMode($organizationId, $data);

            if ($quotation && empty($data['lines'])) {
                $data['lines'] = $billingType === 'detailed'
                    ? $this->billing->buildDetailedLines($quotation)
                    : [$this->billing->buildLumpSumLine(
                        $quotation,
                        null,
                        (string) ($data['vat_pricing_mode'] ?? 'exclusive')
                    )];
            }

            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'lines' => ['Invoice must contain at least one line.'],
                ]);
            }
            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            $data['invoice_number'] = $data['invoice_number'] ?? $this->generateNumber($organizationId);
            $data['mushak_challan_no'] = $data['mushak_challan_no'] ?? $this->generateMushakChallanNo($organizationId);
            $data['verification_code'] = $data['verification_code'] ?? Str::upper(Str::random(12));
            $data['status'] = $data['status'] ?? 'draft';
            $data['document_status'] = $data['document_status'] ?? 'draft';
            $data['payment_status'] = $data['payment_status'] ?? 'unpaid';
            $data['revision_number'] = $data['revision_number'] ?? 1;
            $data['paid_amount'] = $data['paid_amount'] ?? 0;
            $data['invoice_billing_type'] = $billingType;
            $data['invoice_type'] = $data['invoice_type'] ?? match ($billingType) {
                'partial' => 'progress',
                'final' => 'final',
                'adhoc' => 'standard',
                default => 'standard',
            };

            if (empty($data['quotation_template_id'])) {
                $defaultTemplate = $this->templates->getDefault($organizationId);
                $data['quotation_template_id'] = $defaultTemplate?->id;
            }

            $totals = $this->recalculateFromLines($lines, $data);
            $data = array_merge($data, $totals);
            $data['balance_amount'] = $data['total_amount'];

            if ((float) $data['total_amount'] <= 0) {
                throw ValidationException::withMessages([
                    'total_amount' => ['Invoice total must be greater than zero.'],
                ]);
            }

            if (! empty($data['vat_mode_override_reason'])) {
                $actor = User::query()->find($userId);
                if (! FinancialDataPolicy::canOverrideInvoiceControls($actor)) {
                    throw ValidationException::withMessages([
                        'vat_mode_override_reason' => ['Only Accounts or Super Admin may change VAT treatment from the approved quotation.'],
                    ]);
                }
            }

            if ($quotation) {
                $allowOverride = ! empty($data['over_invoice_override_reason']);
                if ($allowOverride) {
                    $actor = User::query()->find($userId);
                    if (! FinancialDataPolicy::canOverrideInvoiceControls($actor)) {
                        throw ValidationException::withMessages([
                            'over_invoice_override_reason' => ['Only Accounts or Super Admin may override remaining billable limits.'],
                        ]);
                    }
                }
                $this->billing->assertWithinRemaining(
                    $quotation,
                    (float) $data['total_amount'],
                    null,
                    $allowOverride,
                    $data['over_invoice_override_reason'] ?? null
                );
                if ($allowOverride) {
                    $data['over_invoice_override_by'] = $userId;
                    $data['over_invoice_override_at'] = now();
                }
            }

            $invoice = Invoice::create($data);
            $this->syncLines($invoice, $lines, $userId);

            if (! empty($data['over_invoice_override_reason'])) {
                AuditService::logSensitiveAction(
                    event: 'invoice.over_invoice_override',
                    module: 'sales',
                    model: $invoice,
                    newValues: [
                        'total_amount' => $invoice->total_amount,
                        'reason' => $data['over_invoice_override_reason'],
                    ],
                    description: 'Over-invoice override allowed'
                );
            }

            if (! empty($data['vat_mode_override_reason'])) {
                AuditService::logSensitiveAction(
                    event: 'invoice.vat_mode_override',
                    module: 'sales',
                    model: $invoice,
                    newValues: [
                        'vat_pricing_mode' => $data['vat_pricing_mode'] ?? null,
                        'reason' => $data['vat_mode_override_reason'],
                    ],
                    description: 'Invoice VAT treatment differs from approved quotation'
                );
            }

            if ($quotation && empty($quotation->converted_invoice_id)) {
                $quotation->update(['converted_invoice_id' => $invoice->id]);
            }

            return $this->loadFull($invoice);
        });
    }

    public function update(Invoice $invoice, array $data, ?int $userId = null): Invoice
    {
        if ($invoice->isPosted()) {
            throw new InvalidArgumentException('Posted invoices cannot be edited.');
        }

        if (! $invoice->isEditable()) {
            throw new InvalidArgumentException('Only draft or unposted invoices can be updated.');
        }

        return DB::transaction(function () use ($invoice, $data, $userId) {
            $wasApproved = $invoice->document_status === 'approved';
            $lines = $data['lines'] ?? null;
            unset($data['lines']);

            $data = $this->normalizeVatPricingMode((int) $invoice->organization_id, array_merge($invoice->toArray(), $data));

            if ($lines !== null) {
                if ($lines === []) {
                    throw ValidationException::withMessages([
                        'lines' => ['Invoice must contain at least one line.'],
                    ]);
                }
                $totals = $this->recalculateFromLines($lines, array_merge($invoice->toArray(), $data));
                $data = array_merge($data, $totals);
                $data['balance_amount'] = max(0, round((float) $data['total_amount'] - (float) $invoice->paid_amount, 4));
            }

            $financialKeys = ['customer_id', 'quotation_id', 'project_id', 'vat_pricing_mode', 'vat_rate', 'vat_inclusive', 'discount_amount', 'lines'];
            $financialChanged = $lines !== null || collect($financialKeys)->contains(fn ($k) => array_key_exists($k, $data));

            if ($wasApproved && $financialChanged) {
                $data['document_status'] = 'draft';
                $data['status'] = 'draft';
                $data['approved_by'] = null;
                $data['approved_at'] = null;
                $data['submitted_by'] = null;
                $data['submitted_at'] = null;
                AuditService::logSensitiveAction(
                    event: 'invoice.approval_reset',
                    module: 'sales',
                    model: $invoice,
                    oldValues: ['document_status' => 'approved'],
                    newValues: ['document_status' => 'draft'],
                    description: 'Financial edit reset invoice approval'
                );
            }

            if ($invoice->quotation_id || ! empty($data['quotation_id'])) {
                $quotationId = (int) ($data['quotation_id'] ?? $invoice->quotation_id);
                $quotation = Quotation::query()->find($quotationId);
                if ($quotation) {
                    $total = (float) ($data['total_amount'] ?? $invoice->total_amount);
                    $allowOverride = ! empty($data['over_invoice_override_reason'] ?? $invoice->over_invoice_override_reason);
                    $this->billing->assertWithinRemaining(
                        $quotation,
                        $total,
                        (int) $invoice->id,
                        $allowOverride,
                        $data['over_invoice_override_reason'] ?? $invoice->over_invoice_override_reason
                    );
                }
            }

            if ((isset($data['total_amount']) && (float) $data['total_amount'] <= 0)
                || ($lines !== null && (float) ($data['total_amount'] ?? 0) <= 0)) {
                throw ValidationException::withMessages([
                    'total_amount' => ['Invoice total must be greater than zero.'],
                ]);
            }

            $invoice->update($data);

            if ($lines !== null) {
                $this->syncLines($invoice->fresh(), $lines, $userId);
            }

            return $this->loadFull($invoice->fresh());
        });
    }

    public function delete(Invoice $invoice, ?int $userId = null, ?string $reason = null): void
    {
        if ($invoice->isPosted()) {
            throw new InvalidArgumentException('Posted invoices cannot be deleted.');
        }

        if (! in_array($invoice->status, ['draft'], true) && $invoice->document_status !== 'draft') {
            throw new InvalidArgumentException('Only draft invoices can be deleted.');
        }

        $invoice->update([
            'document_status' => 'cancelled',
            'status' => 'cancelled',
            'cancelled_reason' => $reason,
            'cancelled_by' => $userId,
            'cancelled_at' => now(),
        ]);

        $invoice->delete();
    }

    public function postInvoice(Invoice $invoice, int $userId): Invoice
    {
        if ($invoice->journal_entry_id) {
            throw new InvalidArgumentException('This invoice has already been posted.');
        }

        if ($invoice->isPosted()) {
            throw new InvalidArgumentException('This invoice has already been posted.');
        }

        if (! in_array($invoice->status, ['draft'], true)
            && ! in_array($invoice->document_status, ['draft', 'submitted', 'approved', null], true)) {
            throw new InvalidArgumentException('Only unposted invoices can be posted.');
        }

        return DB::transaction(function () use ($invoice, $userId) {
            $invoice = $this->loadFull($invoice);

            if ($invoice->lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'lines' => ['Invoice must contain at least one line.'],
                ]);
            }

            if ((float) $invoice->total_amount <= 0) {
                throw ValidationException::withMessages([
                    'total_amount' => ['Invoice total must be greater than zero.'],
                ]);
            }

            $currency = strtoupper((string) ($invoice->currency ?: 'BDT'));
            if ($currency !== 'BDT') {
                throw new InvalidArgumentException(
                    "Only BDT invoices can be posted to the ledger until FX posting is enabled. Invoice currency: {$currency}"
                );
            }

            $billingType = $invoice->invoice_billing_type;
            if (in_array($billingType, ['full', 'partial', 'final', 'detailed'], true)) {
                if (! $invoice->quotation_id) {
                    throw ValidationException::withMessages([
                        'quotation_id' => ['Select an approved quotation for this customer.'],
                    ]);
                }
                $quotation = Quotation::query()->find($invoice->quotation_id);
                if (! $quotation) {
                    throw ValidationException::withMessages([
                        'quotation_id' => ['Select an approved quotation for this customer.'],
                    ]);
                }
                $this->billing->assertBillableForCustomer($quotation, (int) $invoice->customer_id);
                $this->billing->assertWithinRemaining(
                    $quotation,
                    (float) $invoice->total_amount,
                    (int) $invoice->id,
                    filled($invoice->over_invoice_override_reason),
                    $invoice->over_invoice_override_reason
                );
            }

            $mode = $invoice->vat_pricing_mode ?? ($invoice->vat_inclusive ? 'inclusive' : 'exclusive');
            if ($mode === 'zero' || (float) $invoice->vat_amount <= 0) {
                $this->taxCodes->ensureDefaultTaxCodes((int) $invoice->organization_id);
                $zeroCode = TaxCode::query()
                    ->where('organization_id', $invoice->organization_id)
                    ->where('treatment', TaxCode::TREATMENT_ZERO_RATED)
                    ->where('is_active', true)
                    ->where('rate', 0)
                    ->first();
                if (! $zeroCode) {
                    throw ValidationException::withMessages([
                        'vat_pricing_mode' => ['A zero-rate tax code has not been configured.'],
                    ]);
                }
                $invoice->update([
                    'tax_code_id' => $zeroCode->id,
                    'tax_treatment' => TaxCode::TREATMENT_ZERO_RATED,
                    'vat_pricing_mode' => 'zero',
                    'vat_rate' => 0,
                    'vat_amount' => 0,
                ]);
                $invoice->refresh();
            }

            $netSubtotal = (float) $invoice->subtotal - (float) $invoice->discount_amount;
            $vatAmount = (float) $invoice->vat_amount;
            $taxTreatment = $invoice->tax_treatment
                ?? ($mode === 'zero' ? TaxCode::TREATMENT_ZERO_RATED : 'standard');

            try {
                $journal = $this->accountingPosting->postSalesInvoice(
                    $invoice->organization_id,
                    $userId,
                    $invoice->id,
                    $invoice->invoice_number,
                    $invoice->invoice_date->format('Y-m-d'),
                    $netSubtotal,
                    $vatAmount,
                    $taxTreatment,
                    $invoice->customer_id,
                    $invoice->project_id,
                    $currency
                );
            } catch (InvalidArgumentException $e) {
                if (str_contains(strtolower($e->getMessage()), 'mapping')
                    || str_contains(strtolower($e->getMessage()), 'account')) {
                    throw ValidationException::withMessages([
                        'accounting' => ['Accounts Receivable mapping is missing.'],
                    ]);
                }
                throw $e;
            }

            $invoice->update([
                'journal_entry_id' => $journal->id,
                'posted_at' => now(),
                'posted_by' => $userId,
                'status' => 'unpaid',
                'document_status' => 'posted',
                'payment_status' => 'unpaid',
                'balance_amount' => $invoice->total_amount,
            ]);

            return $this->loadFull($invoice->fresh());
        });
    }

    public function submit(Invoice $invoice, int $userId): Invoice
    {
        if ($invoice->isPosted()) {
            throw new InvalidArgumentException('Posted invoices cannot be submitted.');
        }
        if (! in_array($invoice->document_status ?? 'draft', ['draft', 'rejected', null], true)
            && $invoice->status !== 'draft') {
            throw new InvalidArgumentException('Only draft or rejected invoices can be submitted.');
        }
        if ($invoice->lines()->count() === 0) {
            throw ValidationException::withMessages(['lines' => ['Invoice must contain at least one line.']]);
        }
        if ((float) $invoice->total_amount <= 0) {
            throw ValidationException::withMessages(['total_amount' => ['Invoice total must be greater than zero.']]);
        }
        if ($invoice->quotation_id) {
            $quotation = Quotation::query()->find($invoice->quotation_id);
            if ($quotation) {
                $this->billing->assertWithinRemaining(
                    $quotation,
                    (float) $invoice->total_amount,
                    (int) $invoice->id,
                    filled($invoice->over_invoice_override_reason),
                    $invoice->over_invoice_override_reason
                );
            }
        }

        $invoice->update([
            'document_status' => 'submitted',
            'status' => 'draft',
            'submitted_by' => $userId,
            'submitted_at' => now(),
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);

        AuditService::logSensitiveAction(
            event: 'invoice.submitted',
            module: 'sales',
            model: $invoice,
            newValues: ['document_status' => 'submitted'],
            description: "Submitted invoice {$invoice->invoice_number}"
        );

        return $this->loadFull($invoice->fresh());
    }

    public function approve(Invoice $invoice, int $userId): Invoice
    {
        if ($invoice->isPosted()) {
            throw new InvalidArgumentException('Posted invoices cannot be approved again.');
        }
        if (($invoice->document_status ?? '') !== 'submitted' && ($invoice->document_status ?? '') !== 'draft') {
            throw new InvalidArgumentException('Only submitted or draft invoices can be approved.');
        }

        $invoice->update([
            'document_status' => 'approved',
            'status' => 'draft',
            'approved_by' => $userId,
            'approved_at' => now(),
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);

        AuditService::logSensitiveAction(
            event: 'invoice.approved',
            module: 'sales',
            model: $invoice,
            newValues: ['document_status' => 'approved'],
            description: "Approved invoice {$invoice->invoice_number} (no journal created)"
        );

        return $this->loadFull($invoice->fresh());
    }

    public function reject(Invoice $invoice, int $userId, string $reason): Invoice
    {
        if ($invoice->isPosted()) {
            throw new InvalidArgumentException('Posted invoices cannot be rejected.');
        }
        if (! filled($reason)) {
            throw ValidationException::withMessages(['reason' => ['A rejection reason is required.']]);
        }

        $invoice->update([
            'document_status' => 'rejected',
            'status' => 'draft',
            'rejected_by' => $userId,
            'rejected_at' => now(),
            'rejection_reason' => $reason,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        AuditService::logSensitiveAction(
            event: 'invoice.rejected',
            module: 'sales',
            model: $invoice,
            newValues: ['document_status' => 'rejected', 'reason' => $reason],
            description: "Rejected invoice {$invoice->invoice_number}"
        );

        return $this->loadFull($invoice->fresh());
    }

    public function createFromQuotation(
        Quotation $quotation,
        int $userId,
        bool $postJournal = false,
        ?string $dueDate = null
    ): Invoice {
        if (! $quotation->isConvertible() && $quotation->outcome_status !== 'sold') {
            throw new InvalidArgumentException('Only approved or sent quotations can be converted to invoice.');
        }

        $invoice = $this->create($quotation->organization_id, $userId, [
            'customer_id' => $quotation->customer_id,
            'quotation_id' => $quotation->id,
            'project_id' => $quotation->project_id ?? $quotation->converted_project_id,
            'quotation_template_id' => $quotation->quotation_template_id,
            'invoice_billing_type' => 'detailed',
            'invoice_date' => now()->toDateString(),
            'due_date' => $dueDate ?? now()->addDays($quotation->customer?->payment_terms_days ?? 30)->toDateString(),
            'notes' => $quotation->customer_notes,
            'lines' => $this->billing->buildDetailedLines($quotation),
        ]);

        if ($postJournal) {
            $invoice = $this->postInvoice($invoice, $userId);
        }

        return $this->loadFull($invoice);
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
        if ($invoice->isPosted() && in_array($invoice->status, ['paid', 'refunded'], true)) {
            throw new InvalidArgumentException('Invoice cannot be cancelled in current status.');
        }

        if (in_array($invoice->status, ['cancelled', 'refunded'], true)
            || $invoice->document_status === 'cancelled') {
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
                $invoice->update(['document_status' => 'voided']);
            }

            $invoice->update([
                'status' => 'cancelled',
                'document_status' => $invoice->journal_entry_id ? 'voided' : 'cancelled',
                'cancelled_reason' => $reason,
                'cancelled_by' => $userId,
                'cancelled_at' => now(),
                'notes' => trim(($invoice->notes ?? '').($reason ? "\nCancelled: {$reason}" : '')),
            ]);

            AuditService::logSensitiveAction(
                event: 'invoice.cancelled',
                module: 'sales',
                model: $invoice,
                oldValues: ['status' => $invoice->getOriginal('status')],
                newValues: ['status' => 'cancelled', 'reason' => $reason],
                description: "Cancelled invoice {$invoice->invoice_number}"
            );

            return $this->loadFull($invoice->fresh());
        });
    }

    public function createCreditNote(Invoice $invoice, int $userId, array $data): CreditNote
    {
        return $this->salesReturns->processReturnIdempotent(
            $invoice,
            $userId,
            $data,
            $data['idempotency_key'] ?? null
        );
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

    protected function syncLines(Invoice $invoice, array $lines, ?int $userId = null): void
    {
        $invoice->lines()->forceDelete();

        $mode = $invoice->vat_pricing_mode ?? ($invoice->vat_inclusive ? 'inclusive' : 'exclusive');
        $vatInclusive = $mode === 'inclusive';
        $vatEnabled = $mode !== 'zero';
        $defaultVatRate = $mode === 'zero' ? 0.0 : (float) $invoice->vat_rate;

        $prepared = [];
        foreach ($lines as $index => $line) {
            if ($mode === 'zero') {
                $line['vat_rate'] = 0;
            }
            $prepared[$index] = $line;
        }

        $totals = $this->calculator->calculateQuotationTotals(
            $prepared,
            (float) $invoice->discount_amount,
            $vatInclusive,
            $defaultVatRate,
            $vatEnabled
        );

        foreach ($prepared as $index => $line) {
            $calculated = $totals['lines'][$index] ?? $line;
            $calculatedTotal = (float) ($calculated['line_total'] ?? 0);
            $manual = (bool) ($line['manual_amount_override'] ?? false);
            $overrideTotal = isset($line['override_line_total']) ? (float) $line['override_line_total'] : null;
            $lineTotal = $manual && $overrideTotal !== null ? $overrideTotal : $calculatedTotal;

            if ($manual && $overrideTotal !== null) {
                $qty = max(0.0001, (float) ($line['quantity'] ?? 1));
                // Keep stored unit_price consistent with authoritative override total (ex-VAT basis for exclusive).
                if ($mode === 'inclusive' || $mode === 'zero') {
                    $line['unit_price'] = round($overrideTotal / $qty, 4);
                    $vatAmount = 0;
                    if ($mode === 'inclusive' && $defaultVatRate > 0) {
                        $net = round($overrideTotal / (1 + ($defaultVatRate / 100)), 4);
                        $vatAmount = round($overrideTotal - $net, 4);
                    }
                } else {
                    $vatRate = (float) ($line['vat_rate'] ?? $defaultVatRate);
                    $net = round($overrideTotal / (1 + ($vatRate / 100)), 4);
                    $vatAmount = round($overrideTotal - $net, 4);
                    $line['unit_price'] = round($net / $qty, 4);
                }
            } else {
                $vatAmount = (float) ($calculated['vat_amount'] ?? 0);
            }

            InvoiceLine::create([
                'organization_id' => $invoice->organization_id,
                'invoice_id' => $invoice->id,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'sort_order' => $line['sort_order'] ?? $line['line_number'] ?? ($index + 1),
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'] ?? 1,
                'unit' => $line['unit'] ?? 'pcs',
                'unit_price' => $line['unit_price'] ?? 0,
                'discount_amount' => $line['discount_amount'] ?? 0,
                'vat_rate' => $mode === 'zero' ? 0 : ($line['vat_rate'] ?? $invoice->vat_rate),
                'vat_amount' => $vatAmount,
                'line_total' => $lineTotal,
                'billing_category' => $line['billing_category'] ?? null,
                'manual_amount_override' => $manual,
                'calculated_line_total' => $calculatedTotal,
                'override_line_total' => $manual ? $overrideTotal : null,
                'override_reason' => $manual ? ($line['override_reason'] ?? null) : null,
                'override_by' => $manual ? ($line['override_by'] ?? $userId) : null,
                'override_at' => $manual ? now() : null,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float}
     */
    protected function recalculateFromLines(array $lines, array $invoiceData): array
    {
        $mode = $invoiceData['vat_pricing_mode']
            ?? ((bool) ($invoiceData['vat_inclusive'] ?? false) ? 'inclusive' : 'exclusive');
        $vatInclusive = $mode === 'inclusive';
        $vatEnabled = $mode !== 'zero';
        $defaultVatRate = $mode === 'zero' ? 0.0 : (float) ($invoiceData['vat_rate'] ?? 15);

        $prepared = [];
        $overrideGrand = 0.0;
        $hasManual = false;

        foreach ($lines as $index => $line) {
            if ($mode === 'zero') {
                $line['vat_rate'] = 0;
            }
            if (! empty($line['manual_amount_override']) && isset($line['override_line_total'])) {
                $hasManual = true;
                $overrideGrand += (float) $line['override_line_total'];
            }
            $prepared[$index] = $line;
        }

        $totals = $this->calculator->calculateQuotationTotals(
            $prepared,
            (float) ($invoiceData['discount_amount'] ?? 0),
            $vatInclusive,
            $defaultVatRate,
            $vatEnabled
        );

        if ($hasManual) {
            // Rebuild totals respecting per-line overrides.
            $subtotal = 0.0;
            $vatTotal = 0.0;
            $grand = 0.0;
            foreach ($prepared as $index => $line) {
                $calc = $totals['lines'][$index] ?? $line;
                if (! empty($line['manual_amount_override']) && isset($line['override_line_total'])) {
                    $lineTotal = (float) $line['override_line_total'];
                    if ($mode === 'exclusive' && $defaultVatRate > 0) {
                        $net = round($lineTotal / (1 + ($defaultVatRate / 100)), 4);
                        $vat = round($lineTotal - $net, 4);
                    } elseif ($mode === 'inclusive' && $defaultVatRate > 0) {
                        $net = round($lineTotal / (1 + ($defaultVatRate / 100)), 4);
                        $vat = round($lineTotal - $net, 4);
                    } else {
                        $net = $lineTotal;
                        $vat = 0.0;
                    }
                    $subtotal += $net;
                    $vatTotal += $vat;
                    $grand += $lineTotal;
                } else {
                    $subtotal += (float) ($calc['net_amount'] ?? 0);
                    $vatTotal += (float) ($calc['vat_amount'] ?? 0);
                    $grand += (float) ($calc['line_total'] ?? 0);
                }
            }

            return [
                'subtotal' => round($subtotal, 4),
                'vat_amount' => round($vatTotal, 4),
                'total_amount' => round($grand - (float) ($invoiceData['discount_amount'] ?? 0), 4),
                'lines' => $totals['lines'],
            ];
        }

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeVatPricingMode(int $organizationId, array $data): array
    {
        $mode = $data['vat_pricing_mode'] ?? null;
        if ($mode === null) {
            $mode = ! empty($data['vat_inclusive']) ? 'inclusive' : 'exclusive';
        }

        if (! in_array($mode, ['exclusive', 'inclusive', 'zero'], true)) {
            throw ValidationException::withMessages([
                'vat_pricing_mode' => ['VAT pricing mode must be exclusive, inclusive, or zero.'],
            ]);
        }

        $data['vat_pricing_mode'] = $mode;
        $data['vat_inclusive'] = $mode === 'inclusive';

        if ($mode === 'zero') {
            $this->taxCodes->ensureDefaultTaxCodes($organizationId);
            $zeroCode = TaxCode::query()
                ->where('organization_id', $organizationId)
                ->where('treatment', TaxCode::TREATMENT_ZERO_RATED)
                ->where('is_active', true)
                ->where('rate', 0)
                ->first();
            if (! $zeroCode) {
                throw ValidationException::withMessages([
                    'vat_pricing_mode' => ['A zero-rate tax code has not been configured.'],
                ]);
            }
            $data['vat_rate'] = 0;
            $data['vat_type'] = 'zero';
            $data['tax_treatment'] = TaxCode::TREATMENT_ZERO_RATED;
            $data['tax_code_id'] = $zeroCode->id;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyVatModeFromQuotation(array $data, Quotation $quotation): array
    {
        if (! empty($data['vat_pricing_mode'])) {
            return $data;
        }

        if (! ($quotation->vat_enabled ?? true) || (float) $quotation->vat_rate <= 0) {
            $data['vat_pricing_mode'] = 'zero';
            $data['vat_rate'] = 0;
        } elseif ($quotation->vat_inclusive) {
            $data['vat_pricing_mode'] = 'inclusive';
            $data['vat_rate'] = (float) $quotation->vat_rate;
            $data['vat_inclusive'] = true;
        } else {
            $data['vat_pricing_mode'] = 'exclusive';
            $data['vat_rate'] = (float) $quotation->vat_rate;
            $data['vat_inclusive'] = false;
        }

        $data['vat_type'] = $quotation->vat_type;

        return $data;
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
