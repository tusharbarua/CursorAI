<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\JournalEntryService;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VendorBillPaymentService
{
    public function __construct(
        protected JournalEntryService $journalEntries
    ) {}

    public function recordPayment(VendorBill $bill, int $userId, array $data): VendorBillPayment
    {
        if (! in_array($bill->status, ['posted', 'partial'], true)) {
            throw new InvalidArgumentException('Payments can only be recorded against posted vendor bills.');
        }

        $amount = (float) $data['amount'];
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        if ($amount > (float) $bill->balance_amount) {
            throw new InvalidArgumentException('Payment amount exceeds bill balance.');
        }

        $method = $data['payment_method'] ?? 'bank_transfer';
        $allowedMethods = ['cash', 'bank_transfer', 'cheque', 'other'];
        if (! in_array($method, $allowedMethods, true)) {
            throw new InvalidArgumentException('Invalid payment method.');
        }

        return DB::transaction(function () use ($bill, $userId, $data, $amount, $method) {
            $isAdvance = (bool) ($data['is_advance'] ?? false);
            $allocatedFromAdvance = (bool) ($data['allocated_from_advance'] ?? false);
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $bankAccountId = $this->resolveBankAccountId($bill->organization_id, $method, $data['bank_account_id'] ?? null);

            $payment = VendorBillPayment::create([
                'organization_id' => $bill->organization_id,
                'vendor_bill_id' => $bill->id,
                'supplier_id' => $bill->supplier_id,
                'payment_number' => $this->generatePaymentNumber($bill->organization_id),
                'receipt_number' => $this->generateReceiptNumber($bill->organization_id),
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'is_advance' => $isAdvance,
                'allocated_from_advance' => $allocatedFromAdvance,
                'payment_method' => $method,
                'reference_no' => $data['reference_no'] ?? null,
                'bank_account_id' => $bankAccountId,
                'paid_by' => $userId,
            ]);

            if ($allocatedFromAdvance) {
                $journal = $this->journalEntries->postSupplierAdvanceSettlement(
                    $bill->organization_id,
                    $userId,
                    $amount,
                    VendorBillPayment::class,
                    $payment->id,
                    $paymentDate
                );
            } elseif ($isAdvance) {
                $journal = $this->journalEntries->postSupplierAdvance(
                    $bill->organization_id,
                    $userId,
                    $amount,
                    $bankAccountId,
                    VendorBillPayment::class,
                    $payment->id,
                    $paymentDate
                );
            } else {
                $journal = $this->journalEntries->postVendorPayment(
                    $bill->organization_id,
                    $userId,
                    $amount,
                    $bankAccountId,
                    VendorBillPayment::class,
                    $payment->id,
                    $paymentDate
                );
            }

            $payment->update(['journal_entry_id' => $journal->id]);

            if (! $isAdvance) {
                $bill->update([
                    'paid_amount' => round((float) $bill->paid_amount + $amount, 4),
                ]);
                $bill->refreshStatus();
            }

            return $payment->load(['vendorBill', 'journalEntry', 'paidBy', 'supplier']);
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
        $prefix = "VPAY-{$year}-";

        $last = VendorBillPayment::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('payment_number', 'like', "{$prefix}%")
            ->orderByDesc('payment_number')
            ->value('payment_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function generateReceiptNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "VRCPT-{$year}-";

        $last = VendorBillPayment::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('receipt_number', 'like', "{$prefix}%")
            ->orderByDesc('receipt_number')
            ->value('receipt_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
