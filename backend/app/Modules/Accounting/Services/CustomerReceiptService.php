<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\PaymentAllocation;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Services\InvoicePaymentService;
use App\Modules\Sales\Services\InvoicePdfService;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Customer receipts: invoice payments, pre-invoice advances, allocations, and reversals.
 */
class CustomerReceiptService
{
    public function __construct(
        protected AccountingPostingService $posting,
        protected InvoicePaymentService $invoicePayments,
        protected JournalEntryService $journals,
        protected FiscalPeriodLockService $periodLocks
    ) {}

    /**
     * Scenario B — payment against a posted invoice (credits AR).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordInvoicePayment(Invoice $invoice, int $userId, array $data): InvoicePayment
    {
        if ($invoice->status === 'draft' || empty($invoice->journal_entry_id)) {
            throw new InvalidArgumentException(
                'Cannot allocate a bank receipt directly to a Draft/unposted invoice. Record a Customer Advance instead, then apply it after posting.'
            );
        }

        $data['is_advance'] = false;
        $data['allocated_from_advance'] = false;

        $clientRequestId = trim((string) ($data['client_request_id'] ?? ''));
        if ($clientRequestId !== '') {
            $existing = InvoicePayment::query()
                ->where('organization_id', $invoice->organization_id)
                ->where('client_request_id', $clientRequestId)
                ->first();
            if ($existing) {
                return $existing->load(['invoice', 'customer', 'journalEntry', 'receivedBy', 'depositAccount']);
            }
        }

        $this->periodLocks->resolvePeriod(
            (int) $invoice->organization_id,
            (string) ($data['payment_date'] ?? now()->toDateString())
        );

        $payment = $this->invoicePayments->recordPayment($invoice, $userId, $data);

        AuditService::logSensitiveAction(
            event: 'accounting.customer_receipt.created',
            module: 'accounting',
            model: $payment,
            newValues: [
                'type' => 'invoice_payment',
                'invoice_id' => $invoice->id,
                'amount' => (float) $payment->amount,
                'deposit_account_id' => $payment->deposit_account_id,
            ],
            description: "Customer receipt {$payment->receipt_number} against invoice {$invoice->invoice_number}",
        );

        return $payment;
    }

    /**
     * Scenario A — money received before invoice posting (credits Customer Advance liability).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordAdvance(Customer $customer, int $userId, array $data): InvoicePayment
    {
        $amount = (float) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Advance amount must be greater than zero.');
        }

        $method = $data['payment_method'] ?? 'bank_transfer';
        $allowedMethods = ['cash', 'bank_transfer', 'cheque', 'bkash', 'nagad', 'card', 'other', 'mfs'];
        if ($method === 'mfs') {
            $method = 'bkash';
        }
        if (! in_array($method, $allowedMethods, true)) {
            throw new InvalidArgumentException('Invalid payment method.');
        }

        $clientRequestId = trim((string) ($data['client_request_id'] ?? ''));
        if ($clientRequestId !== '') {
            $existing = InvoicePayment::query()
                ->where('organization_id', $customer->organization_id)
                ->where('client_request_id', $clientRequestId)
                ->first();
            if ($existing) {
                return $existing->load(['customer', 'project', 'journalEntry', 'receivedBy', 'depositAccount']);
            }
        }

        $projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;
        if ($projectId) {
            $project = Project::query()->find($projectId);
            if (! $project || (int) $project->organization_id !== (int) $customer->organization_id) {
                throw new InvalidArgumentException('Project not found for this organization.');
            }
            if ((int) $project->customer_id !== (int) $customer->id) {
                throw new InvalidArgumentException('Project does not belong to the selected customer.');
            }
        }

        return DB::transaction(function () use ($customer, $userId, $data, $amount, $method, $clientRequestId, $projectId) {
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $this->periodLocks->resolvePeriod((int) $customer->organization_id, (string) $paymentDate);

            $depositAccountId = $this->resolveDepositAccountId(
                (int) $customer->organization_id,
                $method,
                isset($data['deposit_account_id']) ? (int) $data['deposit_account_id'] : null
            );
            $bankAccountId = $this->resolveOptionalBankAccountId(
                (int) $customer->organization_id,
                isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null,
                $depositAccountId
            );

            $payment = InvoicePayment::query()->create([
                'organization_id' => $customer->organization_id,
                'customer_id' => $customer->id,
                'project_id' => $projectId,
                'invoice_id' => null,
                'payment_number' => $this->invoicePayments->generatePaymentNumber((int) $customer->organization_id),
                'receipt_number' => $this->invoicePayments->generateReceiptNumber((int) $customer->organization_id),
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'unallocated_amount' => $amount,
                'is_advance' => true,
                'allocated_from_advance' => false,
                'payment_method' => $method,
                'reference_no' => $data['reference_no'] ?? null,
                'bank_account_id' => $bankAccountId,
                'deposit_account_id' => $depositAccountId,
                'notes' => $data['notes'] ?? null,
                'client_request_id' => $clientRequestId !== '' ? $clientRequestId : null,
                'received_by' => $userId,
            ]);

            $journal = $this->posting->postCustomerReceipt(
                (int) $customer->organization_id,
                $userId,
                $payment->id,
                $payment->payment_number,
                $paymentDate,
                $amount,
                $depositAccountId,
                true,
                (int) $customer->id
            );

            $payment->update(['journal_entry_id' => $journal->id]);

            AuditService::logSensitiveAction(
                event: 'accounting.customer_advance.created',
                module: 'accounting',
                model: $payment,
                newValues: [
                    'customer_id' => $customer->id,
                    'project_id' => $projectId,
                    'amount' => $amount,
                    'deposit_account_id' => $depositAccountId,
                ],
                description: "Customer advance {$payment->receipt_number} for {$customer->name}",
            );

            return $payment->load(['customer', 'project', 'journalEntry', 'receivedBy', 'depositAccount']);
        });
    }

    /**
     * Apply unallocated customer advance to a posted invoice (no second bank receipt).
     *
     * @param  array<string, mixed>  $data
     */
    public function allocateAdvance(InvoicePayment $advance, Invoice $invoice, int $userId, array $data): InvoicePayment
    {
        if ($advance->isReversed()) {
            throw new InvalidArgumentException('Cannot allocate a reversed receipt.');
        }

        if (! $advance->is_advance || $advance->allocated_from_advance) {
            throw new InvalidArgumentException('Only unapplied customer advances can be allocated.');
        }

        if ((int) $advance->organization_id !== (int) $invoice->organization_id) {
            throw new InvalidArgumentException('Advance and invoice must belong to the same organization.');
        }

        $advanceCustomerId = (int) ($advance->customer_id ?: $advance->invoice?->customer_id);
        if ($advanceCustomerId !== (int) $invoice->customer_id) {
            throw new InvalidArgumentException('Advance customer must match the invoice customer.');
        }

        if ($invoice->status === 'draft' || empty($invoice->journal_entry_id)) {
            throw new InvalidArgumentException('Advances can only be applied to posted invoices.');
        }

        if (in_array($invoice->status, ['cancelled', 'refunded'], true)) {
            throw new InvalidArgumentException('Cannot allocate to a cancelled or refunded invoice.');
        }

        $amount = (float) ($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Allocation amount must be greater than zero.');
        }

        $available = (float) ($advance->unallocated_amount ?? $advance->amount);
        if ($amount - $available > 0.0001) {
            throw new InvalidArgumentException('Allocation exceeds available advance balance.');
        }

        if ($amount - (float) $invoice->balance_amount > 0.0001) {
            throw new InvalidArgumentException('Allocation exceeds invoice outstanding balance.');
        }

        $clientRequestId = trim((string) ($data['client_request_id'] ?? ''));
        if ($clientRequestId !== '') {
            $existing = InvoicePayment::query()
                ->where('organization_id', $invoice->organization_id)
                ->where('client_request_id', $clientRequestId)
                ->first();
            if ($existing) {
                return $existing->load(['invoice', 'customer', 'journalEntry', 'receivedBy', 'parentPayment']);
            }
        }

        return DB::transaction(function () use ($advance, $invoice, $userId, $data, $amount, $clientRequestId, $advanceCustomerId) {
            $advance = InvoicePayment::query()->lockForUpdate()->findOrFail($advance->id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($advance->isReversed()) {
                throw new InvalidArgumentException('Cannot allocate a reversed receipt.');
            }

            $available = (float) ($advance->unallocated_amount ?? $advance->amount);
            if ($amount - $available > 0.0001) {
                throw new InvalidArgumentException('Allocation exceeds available advance balance.');
            }
            if ($amount - (float) $invoice->balance_amount > 0.0001) {
                throw new InvalidArgumentException('Allocation exceeds invoice outstanding balance.');
            }

            $allocationDate = $data['allocation_date'] ?? now()->toDateString();
            $this->periodLocks->resolvePeriod((int) $invoice->organization_id, (string) $allocationDate);

            $settlement = InvoicePayment::query()->create([
                'organization_id' => $invoice->organization_id,
                'customer_id' => $invoice->customer_id,
                'project_id' => $invoice->project_id ?? $advance->project_id,
                'invoice_id' => $invoice->id,
                'parent_payment_id' => $advance->id,
                'payment_number' => $this->invoicePayments->generatePaymentNumber((int) $invoice->organization_id),
                'receipt_number' => $this->invoicePayments->generateReceiptNumber((int) $invoice->organization_id),
                'payment_date' => $allocationDate,
                'amount' => $amount,
                'unallocated_amount' => 0,
                'is_advance' => false,
                'allocated_from_advance' => true,
                'payment_method' => $advance->payment_method,
                'reference_no' => $advance->reference_no,
                'bank_account_id' => null,
                'deposit_account_id' => null,
                'notes' => $data['notes'] ?? ('Allocated from '.$advance->receipt_number),
                'client_request_id' => $clientRequestId !== '' ? $clientRequestId : null,
                'received_by' => $userId,
            ]);

            $journal = $this->posting->postAdvanceSettlement(
                (int) $invoice->organization_id,
                $userId,
                $settlement->id,
                $settlement->payment_number,
                $allocationDate,
                $amount,
                $advanceCustomerId
            );

            $settlement->update(['journal_entry_id' => $journal->id]);

            PaymentAllocation::query()->create([
                'organization_id' => $invoice->organization_id,
                'source_type' => InvoicePayment::class,
                'source_id' => $advance->id,
                'target_type' => Invoice::class,
                'target_id' => $invoice->id,
                'allocated_amount' => $amount,
                'reversed_amount' => 0,
                'allocation_date' => $allocationDate,
                'currency' => $invoice->currency ?? 'BDT',
                'exchange_rate' => 1,
                'allocated_by' => $userId,
            ]);

            $advance->update([
                'unallocated_amount' => round($available - $amount, 4),
            ]);

            $invoice->update([
                'paid_amount' => round((float) $invoice->paid_amount + $amount, 4),
            ]);
            $invoice->refreshStatus();
            InvoicePdfService::invalidateCache($invoice);

            AuditService::logSensitiveAction(
                event: 'accounting.customer_advance.allocated',
                module: 'accounting',
                model: $settlement,
                newValues: [
                    'advance_id' => $advance->id,
                    'invoice_id' => $invoice->id,
                    'amount' => $amount,
                ],
                description: "Allocated {$amount} from {$advance->receipt_number} to {$invoice->invoice_number}",
            );

            return $settlement->load(['invoice', 'customer', 'journalEntry', 'receivedBy', 'parentPayment']);
        });
    }

    /**
     * Reverse a bank-backed receipt (advance or direct invoice payment). Never deletes the original.
     *
     * @param  array<string, mixed>  $data
     */
    public function reverseReceipt(InvoicePayment $payment, int $userId, array $data): InvoicePayment
    {
        $reason = trim((string) ($data['reason'] ?? ''));
        if (strlen($reason) < 5) {
            throw new InvalidArgumentException('A meaningful reversal reason is required (min 5 characters).');
        }

        return DB::transaction(function () use ($payment, $userId, $data, $reason) {
            $payment = InvoicePayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->isReversed()) {
                throw new InvalidArgumentException('This receipt has already been reversed.');
            }

            if ($payment->allocated_from_advance) {
                throw new InvalidArgumentException(
                    'Use allocation reversal for advance settlements. Do not reverse allocations via receipt reverse.'
                );
            }

            // Reverse child allocations first (controlled sequence).
            $childSettlements = InvoicePayment::query()
                ->where('parent_payment_id', $payment->id)
                ->whereNull('reversed_at')
                ->lockForUpdate()
                ->get();

            foreach ($childSettlements as $child) {
                $this->reverseAllocation($child, $userId, [
                    'reason' => 'Auto-reversed with parent receipt: '.$reason,
                    'reversal_date' => $data['reversal_date'] ?? null,
                ], false);
            }

            $payment->refresh();

            if ($payment->is_advance) {
                $available = (float) ($payment->unallocated_amount ?? 0);
                if (abs($available - (float) $payment->amount) > 0.0001) {
                    throw new InvalidArgumentException(
                        'Advance still has open allocations. Reverse allocations first.'
                    );
                }
            }

            $reversalDate = $data['reversal_date'] ?? now()->toDateString();
            $this->periodLocks->resolvePeriod((int) $payment->organization_id, (string) $reversalDate);

            if (! $payment->journal_entry_id) {
                throw new InvalidArgumentException('Receipt has no journal entry to reverse.');
            }

            $journal = $payment->journalEntry()->lockForUpdate()->first();
            if (! $journal || $journal->status === 'reversed') {
                throw new InvalidArgumentException('Original journal is missing or already reversed.');
            }

            $reversal = $this->journals->reverse(
                $journal,
                $userId,
                "Reversal of receipt {$payment->receipt_number}: {$reason}"
            );

            if (! $payment->is_advance && $payment->invoice_id) {
                $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
                $newPaid = round(max(0, (float) $invoice->paid_amount - (float) $payment->amount), 4);
                $invoice->update(['paid_amount' => $newPaid]);
                $invoice->refreshStatus();
                InvoicePdfService::invalidateCache($invoice);

                PaymentAllocation::query()
                    ->where('source_type', InvoicePayment::class)
                    ->where('source_id', $payment->id)
                    ->whereNull('reversed_at')
                    ->lockForUpdate()
                    ->get()
                    ->each(function (PaymentAllocation $alloc) use ($userId, $payment) {
                        $alloc->update([
                            'reversed_amount' => $alloc->allocated_amount,
                            'reversed_at' => now(),
                            'reversed_by' => $userId,
                        ]);
                    });
            }

            $payment->update([
                'reversed_at' => now(),
                'reversed_by' => $userId,
                'reversal_reason' => $reason,
                'reversal_journal_entry_id' => $reversal->id,
                'unallocated_amount' => $payment->is_advance ? 0 : $payment->unallocated_amount,
            ]);

            AuditService::logSensitiveAction(
                event: 'accounting.customer_receipt.reversed',
                module: 'accounting',
                model: $payment,
                newValues: [
                    'reversal_journal_entry_id' => $reversal->id,
                    'reason' => $reason,
                ],
                description: "Reversed receipt {$payment->receipt_number}",
            );

            return $payment->fresh([
                'invoice', 'customer', 'journalEntry', 'reversalJournalEntry', 'receivedBy', 'reversedBy',
            ]);
        });
    }

    /**
     * Reverse an advance allocation settlement (Dr AR / Cr Customer Advances). No bank movement.
     *
     * @param  array<string, mixed>  $data
     */
    public function reverseAllocation(
        InvoicePayment $settlement,
        int $userId,
        array $data,
        bool $wrapTransaction = true
    ): InvoicePayment {
        $runner = function () use ($settlement, $userId, $data) {
            $settlement = InvoicePayment::query()->lockForUpdate()->findOrFail($settlement->id);

            if ($settlement->isReversed()) {
                throw new InvalidArgumentException('This allocation has already been reversed.');
            }

            if (! $settlement->allocated_from_advance) {
                throw new InvalidArgumentException('Only advance allocations can be reversed via allocation reverse.');
            }

            $reason = trim((string) ($data['reason'] ?? ''));
            if (strlen($reason) < 5) {
                throw new InvalidArgumentException('A meaningful reversal reason is required (min 5 characters).');
            }

            $reversalDate = $data['reversal_date'] ?? now()->toDateString();
            $this->periodLocks->resolvePeriod((int) $settlement->organization_id, (string) $reversalDate);

            if (! $settlement->journal_entry_id) {
                throw new InvalidArgumentException('Allocation has no journal entry to reverse.');
            }

            $journal = $settlement->journalEntry()->lockForUpdate()->first();
            if (! $journal || $journal->status === 'reversed') {
                throw new InvalidArgumentException('Original allocation journal is missing or already reversed.');
            }

            $reversal = $this->journals->reverse(
                $journal,
                $userId,
                "Reversal of allocation {$settlement->receipt_number}: {$reason}"
            );

            $amount = (float) $settlement->amount;

            if ($settlement->invoice_id) {
                $invoice = Invoice::query()->lockForUpdate()->findOrFail($settlement->invoice_id);
                $invoice->update([
                    'paid_amount' => round(max(0, (float) $invoice->paid_amount - $amount), 4),
                ]);
                $invoice->refreshStatus();
                InvoicePdfService::invalidateCache($invoice);
            }

            if ($settlement->parent_payment_id) {
                $advance = InvoicePayment::query()->lockForUpdate()->findOrFail($settlement->parent_payment_id);
                if ($advance->isReversed()) {
                    throw new InvalidArgumentException('Parent advance is already reversed.');
                }
                $advance->update([
                    'unallocated_amount' => round((float) ($advance->unallocated_amount ?? 0) + $amount, 4),
                ]);
            }

            PaymentAllocation::query()
                ->where('source_type', InvoicePayment::class)
                ->where('source_id', $settlement->parent_payment_id)
                ->where('target_type', Invoice::class)
                ->where('target_id', $settlement->invoice_id)
                ->where('allocated_amount', $amount)
                ->whereNull('reversed_at')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->limit(1)
                ->get()
                ->each(function (PaymentAllocation $alloc) use ($userId, $amount) {
                    $alloc->update([
                        'reversed_amount' => $amount,
                        'reversed_at' => now(),
                        'reversed_by' => $userId,
                    ]);
                });

            $settlement->update([
                'reversed_at' => now(),
                'reversed_by' => $userId,
                'reversal_reason' => $reason,
                'reversal_journal_entry_id' => $reversal->id,
            ]);

            AuditService::logSensitiveAction(
                event: 'accounting.customer_advance.allocation_reversed',
                module: 'accounting',
                model: $settlement,
                newValues: [
                    'reversal_journal_entry_id' => $reversal->id,
                    'reason' => $reason,
                    'amount' => $amount,
                ],
                description: "Reversed allocation {$settlement->receipt_number}",
            );

            return $settlement->fresh([
                'invoice', 'customer', 'journalEntry', 'reversalJournalEntry', 'parentPayment', 'reversedBy',
            ]);
        };

        return $wrapTransaction ? DB::transaction($runner) : $runner();
    }

    /**
     * @return list<InvoicePayment>
     */
    public function unallocatedAdvances(int $organizationId, ?int $customerId = null): array
    {
        return InvoicePayment::query()
            ->where('organization_id', $organizationId)
            ->where('is_advance', true)
            ->where('allocated_from_advance', false)
            ->whereNull('reversed_at')
            ->where('unallocated_amount', '>', 0)
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->with(['customer', 'project', 'depositAccount'])
            ->orderByDesc('payment_date')
            ->get()
            ->all();
    }

    protected function resolveDepositAccountId(int $organizationId, string $method, ?int $depositAccountId): int
    {
        if ($depositAccountId) {
            $account = ChartOfAccount::query()
                ->where('organization_id', $organizationId)
                ->whereKey($depositAccountId)
                ->where('is_group', false)
                ->whereIn('account_type', ['bank', 'cash'])
                ->first();
            if (! $account) {
                throw new InvalidArgumentException(
                    'Selected deposit account was not found or is not an eligible Bank/Cash ledger account.'
                );
            }

            return (int) $account->id;
        }

        $code = $method === 'cash' ? '1110' : '1100';
        $account = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where(function ($q) use ($method, $code) {
                $q->where('code', $code)
                    ->orWhere('account_type', $method === 'cash' ? 'cash' : 'bank');
            })
            ->where('is_group', false)
            ->whereIn('account_type', ['bank', 'cash'])
            ->orderBy('id')
            ->first();

        if (! $account) {
            throw new InvalidArgumentException(
                'No Bank/Cash deposit account configured. Provide deposit_account_id or map a Bank/Cash CoA account.'
            );
        }

        return (int) $account->id;
    }

    protected function resolveOptionalBankAccountId(
        int $organizationId,
        ?int $bankAccountId,
        int $depositAccountId
    ): ?int {
        if ($bankAccountId) {
            $bank = BankAccount::query()
                ->where('organization_id', $organizationId)
                ->whereKey($bankAccountId)
                ->first();
            if (! $bank) {
                throw new InvalidArgumentException('Selected bank account was not found for this organization.');
            }

            return (int) $bank->id;
        }

        // Soft-link banking module row when CoA matches a bank_accounts.chart_of_account_id / account_id.
        $linked = BankAccount::query()
            ->where('organization_id', $organizationId)
            ->where(function ($q) use ($depositAccountId) {
                $q->where('chart_of_account_id', $depositAccountId)
                    ->orWhere('account_id', $depositAccountId);
            })
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();

        return $linked ? (int) $linked->id : null;
    }
}
