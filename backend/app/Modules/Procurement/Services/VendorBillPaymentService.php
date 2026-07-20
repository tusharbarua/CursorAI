<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\PaymentAllocation;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VendorBillPaymentService
{
    public function __construct(
        protected AccountingPostingService $posting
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
            $bill = VendorBill::query()->lockForUpdate()->findOrFail($bill->id);

            $isAdvance = (bool) ($data['is_advance'] ?? false);
            $allocatedFromAdvance = (bool) ($data['allocated_from_advance'] ?? false);
            $paymentDate = $data['payment_date'] ?? now()->toDateString();
            $bankAccountId = $data['bank_account_id'] ?? null;
            $coaAccountId = $this->resolvePaymentCoaAccountId($bill->organization_id, $method, $bankAccountId);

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
                $journal = $this->posting->postSupplierAdvanceSettlement(
                    $bill->organization_id,
                    $userId,
                    $payment->id,
                    $payment->payment_number,
                    $paymentDate,
                    $amount,
                    $bill->supplier_id
                );
            } else {
                $journal = $this->posting->postSupplierPayment(
                    $bill->organization_id,
                    $userId,
                    $payment->id,
                    $payment->payment_number,
                    $paymentDate,
                    $amount,
                    $coaAccountId,
                    $isAdvance,
                    $bill->supplier_id
                );
            }

            $payment->update(['journal_entry_id' => $journal->id]);

            if (! $isAdvance) {
                PaymentAllocation::create([
                    'organization_id' => $bill->organization_id,
                    'source_type' => VendorBillPayment::class,
                    'source_id' => $payment->id,
                    'target_type' => VendorBill::class,
                    'target_id' => $bill->id,
                    'allocated_amount' => $amount,
                    'reversed_amount' => 0,
                    'allocation_date' => $paymentDate,
                    'currency' => 'BDT',
                    'exchange_rate' => 1,
                    'allocated_by' => $userId,
                ]);

                $bill->update([
                    'paid_amount' => round((float) $bill->paid_amount + $amount, 4),
                ]);
                $bill->refreshStatus();
            }

            return $payment->load(['vendorBill', 'journalEntry', 'paidBy', 'supplier']);
        });
    }

    protected function resolvePaymentCoaAccountId(int $organizationId, string $method, ?int $bankAccountId): int
    {
        if ($bankAccountId) {
            $bank = BankAccount::query()
                ->where('organization_id', $organizationId)
                ->findOrFail($bankAccountId);
            $coaId = $bank->resolvedChartOfAccountId();
            if (! $coaId) {
                throw new InvalidArgumentException('Selected bank account is not linked to the chart of accounts.');
            }

            return $coaId;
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

    /** @deprecated Use resolvePaymentCoaAccountId for GL posting. */
    protected function resolveBankAccountId(int $organizationId, string $method, ?int $bankAccountId): int
    {
        return $this->resolvePaymentCoaAccountId($organizationId, $method, $bankAccountId);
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

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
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

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
