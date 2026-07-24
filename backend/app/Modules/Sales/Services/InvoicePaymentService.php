<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\PaymentAllocation;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoicePaymentService
{
    public function __construct(
        protected AccountingPostingService $posting
    ) {}

    public function recordPayment(Invoice $invoice, int $userId, array $data): InvoicePayment
    {
        if (! in_array($invoice->status, ['unpaid', 'partial', 'partially_paid', 'posted', 'overdue'], true)) {
            throw new InvalidArgumentException('Payments can only be recorded against open invoices.');
        }

        $amount = (float) $data['amount'];
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        if ($amount > (float) $invoice->balance_amount) {
            throw new InvalidArgumentException('Payment amount exceeds invoice balance.');
        }

        $method = $data['payment_method'] ?? 'bank_transfer';
        $allowedMethods = ['cash', 'bank_transfer', 'cheque', 'bkash', 'nagad', 'card', 'other'];
        if ($method === 'mfs') {
            $method = 'bkash';
        }
        if (! in_array($method, $allowedMethods, true)) {
            throw new InvalidArgumentException('Invalid payment method.');
        }

        return DB::transaction(function () use ($invoice, $userId, $data, $amount, $method) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            $isAdvance = (bool) ($data['is_advance'] ?? false);
            $allocatedFromAdvance = (bool) ($data['allocated_from_advance'] ?? false);
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $bankAccountId = $this->resolveBankAccountId($invoice->organization_id, $method, $data['bank_account_id'] ?? null);

            $payment = InvoicePayment::create([
                'organization_id' => $invoice->organization_id,
                'customer_id' => $invoice->customer_id,
                'project_id' => $invoice->project_id,
                'invoice_id' => $invoice->id,
                'payment_number' => $this->generatePaymentNumber($invoice->organization_id),
                'receipt_number' => $this->generateReceiptNumber($invoice->organization_id),
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'unallocated_amount' => $isAdvance ? $amount : 0,
                'is_advance' => $isAdvance,
                'allocated_from_advance' => $allocatedFromAdvance,
                'payment_method' => $method,
                'reference_no' => $data['reference_no'] ?? null,
                'bank_account_id' => $bankAccountId,
                'notes' => $data['notes'] ?? null,
                'client_request_id' => $data['client_request_id'] ?? null,
                'received_by' => $userId,
            ]);

            if ($allocatedFromAdvance) {
                $journal = $this->posting->postAdvanceSettlement(
                    $invoice->organization_id,
                    $userId,
                    $payment->id,
                    $payment->payment_number,
                    $paymentDate,
                    $amount,
                    $invoice->customer_id
                );
            } else {
                $journal = $this->posting->postCustomerReceipt(
                    $invoice->organization_id,
                    $userId,
                    $payment->id,
                    $payment->payment_number,
                    $paymentDate,
                    $amount,
                    $bankAccountId,
                    $isAdvance,
                    $invoice->customer_id
                );
            }

            $payment->update(['journal_entry_id' => $journal->id]);

            if (! $isAdvance) {
                PaymentAllocation::create([
                    'organization_id' => $invoice->organization_id,
                    'source_type' => InvoicePayment::class,
                    'source_id' => $payment->id,
                    'target_type' => Invoice::class,
                    'target_id' => $invoice->id,
                    'allocated_amount' => $amount,
                    'reversed_amount' => 0,
                    'allocation_date' => $paymentDate,
                    'currency' => $invoice->currency ?? 'BDT',
                    'exchange_rate' => 1,
                    'allocated_by' => $userId,
                ]);

                $invoice->update([
                    'paid_amount' => round((float) $invoice->paid_amount + $amount, 4),
                ]);
                $invoice->refreshStatus();
                InvoicePdfService::invalidateCache($invoice);
            }

            return $payment->load(['invoice', 'journalEntry', 'receivedBy']);
        });
    }

    protected function resolveBankAccountId(int $organizationId, string $method, ?int $bankAccountId): int
    {
        if ($bankAccountId) {
            return $bankAccountId;
        }

        $accountType = $method === 'cash' ? 'cash' : 'bank';
        $code = $method === 'cash' ? '1110' : '1100';

        $account = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where(function ($q) use ($accountType, $code) {
                $q->where('account_type', $accountType)->orWhere('code', $code);
            })
            ->where('is_group', false)
            ->first();

        if (! $account) {
            throw new InvalidArgumentException('No bank/cash account configured. Provide bank_account_id.');
        }

        return $account->id;
    }

    public function generatePaymentNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "PAY-{$year}-";

        $last = InvoicePayment::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('payment_number', 'like', "{$prefix}%")
            ->orderByDesc('payment_number')
            ->value('payment_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function generateReceiptNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "RCT-{$year}-";

        $last = InvoicePayment::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('receipt_number', 'like', "{$prefix}%")
            ->orderByDesc('receipt_number')
            ->value('receipt_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
