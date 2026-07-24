<?php

namespace App\Modules\Accounting\Services;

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
 * Customer receipts: invoice payments, pre-invoice advances, and advance allocations.
 */
class CustomerReceiptService
{
    public function __construct(
        protected AccountingPostingService $posting,
        protected InvoicePaymentService $invoicePayments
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
                return $existing->load(['invoice', 'customer', 'journalEntry', 'receivedBy']);
            }
        }

        $payment = $this->invoicePayments->recordPayment($invoice, $userId, $data);

        AuditService::logSensitiveAction(
            event: 'accounting.customer_receipt.created',
            module: 'accounting',
            model: $payment,
            newValues: [
                'type' => 'invoice_payment',
                'invoice_id' => $invoice->id,
                'amount' => (float) $payment->amount,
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
                return $existing->load(['customer', 'project', 'journalEntry', 'receivedBy']);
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
            $bankAccountId = $this->resolveBankAccountId(
                (int) $customer->organization_id,
                $method,
                isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null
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
                $bankAccountId,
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
                ],
                description: "Customer advance {$payment->receipt_number} for {$customer->name}",
            );

            return $payment->load(['customer', 'project', 'journalEntry', 'receivedBy']);
        });
    }

    /**
     * Apply unallocated customer advance to a posted invoice (no second bank receipt).
     *
     * @param  array<string, mixed>  $data
     */
    public function allocateAdvance(InvoicePayment $advance, Invoice $invoice, int $userId, array $data): InvoicePayment
    {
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

            $available = (float) ($advance->unallocated_amount ?? $advance->amount);
            if ($amount - $available > 0.0001) {
                throw new InvalidArgumentException('Allocation exceeds available advance balance.');
            }
            if ($amount - (float) $invoice->balance_amount > 0.0001) {
                throw new InvalidArgumentException('Allocation exceeds invoice outstanding balance.');
            }

            $allocationDate = $data['allocation_date'] ?? now()->toDateString();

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
     * @return list<InvoicePayment>
     */
    public function unallocatedAdvances(int $organizationId, ?int $customerId = null): array
    {
        return InvoicePayment::query()
            ->where('organization_id', $organizationId)
            ->where('is_advance', true)
            ->where('allocated_from_advance', false)
            ->where('unallocated_amount', '>', 0)
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->with(['customer', 'project'])
            ->orderByDesc('payment_date')
            ->get()
            ->all();
    }

    protected function resolveBankAccountId(int $organizationId, string $method, ?int $bankAccountId): int
    {
        if ($bankAccountId) {
            $account = ChartOfAccount::query()
                ->where('organization_id', $organizationId)
                ->whereKey($bankAccountId)
                ->where('is_group', false)
                ->first();
            if (! $account) {
                throw new InvalidArgumentException('Selected bank/cash account was not found.');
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
            ->orderBy('id')
            ->first();

        if (! $account) {
            throw new InvalidArgumentException('No bank/cash account configured. Provide bank_account_id.');
        }

        return (int) $account->id;
    }
}
