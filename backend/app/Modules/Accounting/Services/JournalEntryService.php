<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class JournalEntryService
{
    public function __construct(
        protected GeneralLedgerService $ledger,
        protected FiscalPeriodLockService $fiscalLock,
        protected AccountMappingService $mappings
    ) {}

    public function create(int $organizationId, int $userId, array $data): JournalEntry
    {
        $entryType = $data['entry_type'] ?? 'manual';
        $this->validateLines(
            $data['lines'],
            $organizationId,
            $entryType === 'manual'
        );

        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $period = $this->fiscalLock->resolvePeriod($organizationId, $data['entry_date']);
            $totals = $this->calculateTotals($data['lines']);

            $entry = JournalEntry::create([
                'organization_id' => $organizationId,
                'financial_year_id' => $period['financial_year_id'],
                'fiscal_period_id' => $period['fiscal_period_id'],
                'entry_number' => $this->nextEntryNumber($organizationId),
                'entry_date' => $data['entry_date'],
                'posting_date' => $data['posting_date'] ?? $data['entry_date'],
                'entry_type' => $data['entry_type'] ?? 'manual',
                'status' => 'draft',
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'source_document_number' => $data['source_document_number'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'narration' => $data['narration'] ?? null,
                'total_debit' => $totals['debit'],
                'total_credit' => $totals['credit'],
                'currency' => $data['currency'] ?? 'BDT',
                'created_by' => $userId,
            ]);

            $this->syncLines($entry, $data['lines']);

            return $entry->load('lines.account');
        });
    }

    public function update(JournalEntry $entry, array $data): JournalEntry
    {
        if (! $entry->isDraft()) {
            throw new InvalidArgumentException('Only draft journal entries can be updated.');
        }

        if (isset($data['lines'])) {
            $this->validateLines(
                $data['lines'],
                (int) $entry->organization_id,
                ($data['entry_type'] ?? $entry->entry_type ?? 'manual') === 'manual'
            );
        }

        return DB::transaction(function () use ($entry, $data) {
            if (isset($data['entry_date'])) {
                $period = $this->fiscalLock->resolvePeriod($entry->organization_id, $data['entry_date']);
                $entry->financial_year_id = $period['financial_year_id'];
                $entry->fiscal_period_id = $period['fiscal_period_id'];
            }

            $entry->fill(collect($data)->only([
                'entry_date', 'narration', 'entry_type', 'reference_type', 'reference_id',
            ])->filter()->all());

            if (isset($data['lines'])) {
                $totals = $this->calculateTotals($data['lines']);
                $entry->total_debit = $totals['debit'];
                $entry->total_credit = $totals['credit'];
                $entry->lines()->forceDelete();
                $this->syncLines($entry, $data['lines']);
            }

            $entry->save();

            return $entry->fresh(['lines.account']);
        });
    }

    public function post(JournalEntry $entry, int $userId): JournalEntry
    {
        if (! $entry->isDraft()) {
            throw new InvalidArgumentException('Only draft entries can be posted.');
        }

        $entry->load('lines');
        $this->validateLines($entry->lines->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => $l->debit,
            'credit' => $l->credit,
            'customer_id' => $l->customer_id,
            'supplier_id' => $l->supplier_id,
            'project_id' => $l->project_id,
        ])->all(), (int) $entry->organization_id, $entry->entry_type === 'manual');

        return DB::transaction(function () use ($entry, $userId) {
            $this->ledger->postEntry($entry);

            $entry->update([
                'status' => 'posted',
                'posted_by' => $userId,
                'posted_at' => now(),
            ]);

            AuditLog::create([
                'organization_id' => $entry->organization_id,
                'user_id' => $userId,
                'event' => 'journal.posted',
                'module' => 'accounting',
                'auditable_type' => JournalEntry::class,
                'auditable_id' => $entry->id,
                'old_values' => ['status' => 'draft'],
                'new_values' => ['status' => 'posted', 'entry_number' => $entry->entry_number],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $entry->fresh(['lines.account', 'creator', 'poster']);
        });
    }

    public function reverse(JournalEntry $entry, int $userId, ?string $narration = null): JournalEntry
    {
        if ($entry->status !== 'posted') {
            throw new InvalidArgumentException('Only posted entries can be reversed.');
        }

        return DB::transaction(function () use ($entry, $userId, $narration) {
            $reversal = JournalEntry::create([
                'organization_id' => $entry->organization_id,
                'financial_year_id' => $entry->financial_year_id,
                'fiscal_period_id' => $entry->fiscal_period_id,
                'entry_number' => $this->nextEntryNumber($entry->organization_id),
                'entry_date' => now()->toDateString(),
                'entry_type' => 'adjustment',
                'status' => 'draft',
                'reference_type' => JournalEntry::class,
                'reference_id' => $entry->id,
                'narration' => $narration ?? "Reversal of {$entry->entry_number}",
                'total_debit' => $entry->total_credit,
                'total_credit' => $entry->total_debit,
                'currency' => $entry->currency,
                'created_by' => $userId,
            ]);

            foreach ($entry->lines as $line) {
                JournalEntryLine::create([
                    'organization_id' => $entry->organization_id,
                    'journal_entry_id' => $reversal->id,
                    'account_id' => $line->account_id,
                    'line_number' => $line->line_number,
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                    'description' => "Reversal: {$line->description}",
                    'cost_center' => $line->cost_center,
                    'project_code' => $line->project_code,
                ]);
            }

            $reversal = $this->post($reversal->fresh(['lines']), $userId);

            $entry->update([
                'status' => 'reversed',
                'reversed_journal_entry_id' => $reversal->id,
            ]);

            return $reversal->load('lines.account');
        });
    }

    /**
     * Auto-post invoice: DR Accounts Receivable, CR Revenue, CR VAT Payable.
     */
    public function postInvoice(
        int $organizationId,
        int $userId,
        float $subtotal,
        float $vatAmount,
        string $referenceType,
        int $referenceId,
        string $entryDate,
        ?string $narration = null
    ): JournalEntry {
        $ar = $this->ledger->findSystemAccount($organizationId, 'receivable');
        $revenue = $this->ledger->findSystemAccount($organizationId, 'other');
        $vatPayable = $this->ledger->findSystemAccount($organizationId, 'vat_output');

        $revenueAccount = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('code', '4100')
            ->first() ?? $revenue;

        $total = $subtotal + $vatAmount;
        $lines = [
            ['account_id' => $ar->id, 'debit' => $total, 'credit' => 0, 'description' => 'Accounts Receivable'],
            ['account_id' => $revenueAccount->id, 'debit' => 0, 'credit' => $subtotal, 'description' => 'Revenue'],
        ];

        if ($vatAmount > 0) {
            $lines[] = ['account_id' => $vatPayable->id, 'debit' => 0, 'credit' => $vatAmount, 'description' => 'VAT Payable (15%)'];
        }

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $entryDate,
            'entry_type' => 'auto',
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'narration' => $narration ?? 'Invoice posting',
            'lines' => $lines,
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Auto-post vendor bill: DR Inventory/Expense, CR Accounts Payable (+ VAT input).
     */
    public function postVendorBill(
        int $organizationId,
        int $userId,
        float $subtotal,
        float $vatAmount,
        string $referenceType,
        int $referenceId,
        string $entryDate,
        bool $toInventory = true
    ): JournalEntry {
        $debitAccount = $toInventory
            ? $this->ledger->findSystemAccount($organizationId, 'inventory')
            : $this->ledger->findSystemAccount($organizationId, 'cogs');

        $ap = $this->ledger->findSystemAccount($organizationId, 'payable');
        $total = $subtotal + $vatAmount;

        $lines = [
            ['account_id' => $debitAccount->id, 'debit' => $subtotal, 'credit' => 0, 'description' => 'Purchase / Inventory'],
            ['account_id' => $ap->id, 'debit' => 0, 'credit' => $total, 'description' => 'Accounts Payable'],
        ];

        if ($vatAmount > 0) {
            $vatInput = $this->ledger->findSystemAccount($organizationId, 'vat_input');
            $lines[0]['debit'] = $subtotal;
            $lines[] = ['account_id' => $vatInput->id, 'debit' => $vatAmount, 'credit' => 0, 'description' => 'VAT Input'];
            $lines[1]['credit'] = $total;
        }

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $entryDate,
            'entry_type' => 'auto',
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'narration' => 'Vendor bill posting',
            'lines' => $lines,
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Customer payment: DR Bank/Cash, CR Accounts Receivable.
     */
    public function postCustomerPayment(
        int $organizationId,
        int $userId,
        float $amount,
        int $bankAccountId,
        string $referenceType,
        int $referenceId,
        string $entryDate
    ): JournalEntry {
        $bank = ChartOfAccount::findOrFail($bankAccountId);
        $ar = $this->ledger->findSystemAccount($organizationId, 'receivable');

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $entryDate,
            'entry_type' => 'auto',
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'narration' => 'Customer payment received',
            'lines' => [
                ['account_id' => $bank->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Bank receipt'],
                ['account_id' => $ar->id, 'debit' => 0, 'credit' => $amount, 'description' => 'AR settlement'],
            ],
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Customer advance receipt: DR Bank, CR Customer Advance (2150).
     */
    public function postCustomerAdvance(
        int $organizationId,
        int $userId,
        float $amount,
        int $bankAccountId,
        string $refType,
        int $refId,
        string $date
    ): JournalEntry {
        $bank = ChartOfAccount::findOrFail($bankAccountId);
        $advance = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('code', '2150')
            ->firstOrFail();

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $date,
            'entry_type' => 'auto',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'narration' => 'Customer advance received',
            'lines' => [
                ['account_id' => $bank->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Bank receipt (advance)'],
                ['account_id' => $advance->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Customer Advance Liability'],
            ],
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Apply customer advance to AR: DR Customer Advance (2150), CR Accounts Receivable.
     */
    public function postAdvanceSettlement(
        int $organizationId,
        int $userId,
        float $amount,
        int $customerId,
        string $refType,
        int $refId,
        string $date
    ): JournalEntry {
        $advance = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('code', '2150')
            ->firstOrFail();
        $ar = $this->ledger->findSystemAccount($organizationId, 'receivable');

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $date,
            'entry_type' => 'auto',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'narration' => "Advance settlement for customer #{$customerId}",
            'lines' => [
                ['account_id' => $advance->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Customer Advance applied'],
                ['account_id' => $ar->id, 'debit' => 0, 'credit' => $amount, 'description' => 'AR settlement from advance'],
            ],
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Vendor payment: DR Accounts Payable, CR Bank/Cash.
     */
    public function postVendorPayment(
        int $organizationId,
        int $userId,
        float $amount,
        int $bankAccountId,
        string $refType,
        int $refId,
        string $date
    ): JournalEntry {
        $bank = ChartOfAccount::findOrFail($bankAccountId);
        $ap = $this->ledger->findSystemAccount($organizationId, 'payable');

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $date,
            'entry_type' => 'auto',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'narration' => 'Vendor payment',
            'lines' => [
                ['account_id' => $ap->id, 'debit' => $amount, 'credit' => 0, 'description' => 'AP settlement'],
                ['account_id' => $bank->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Bank payment'],
            ],
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Supplier advance payment: DR Supplier Advance (2160), CR Bank.
     */
    public function postSupplierAdvance(
        int $organizationId,
        int $userId,
        float $amount,
        int $bankAccountId,
        string $refType,
        int $refId,
        string $date
    ): JournalEntry {
        $bank = ChartOfAccount::findOrFail($bankAccountId);
        $advance = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('code', '2160')
            ->firstOrFail();

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $date,
            'entry_type' => 'auto',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'narration' => 'Supplier advance payment',
            'lines' => [
                ['account_id' => $advance->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Supplier Advance Asset'],
                ['account_id' => $bank->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Bank payment (advance)'],
            ],
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Apply supplier advance to AP: DR AP, CR Supplier Advance (2160).
     */
    public function postSupplierAdvanceSettlement(
        int $organizationId,
        int $userId,
        float $amount,
        string $refType,
        int $refId,
        string $date
    ): JournalEntry {
        $advance = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('code', '2160')
            ->firstOrFail();
        $ap = $this->ledger->findSystemAccount($organizationId, 'payable');

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $date,
            'entry_type' => 'auto',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'narration' => 'Supplier advance settlement',
            'lines' => [
                ['account_id' => $ap->id, 'debit' => $amount, 'credit' => 0, 'description' => 'AP settlement from advance'],
                ['account_id' => $advance->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Supplier Advance applied'],
            ],
        ]);

        return $this->post($entry, $userId);
    }

    /**
     * Reverse invoice posting: DR Revenue, DR VAT Payable, CR Accounts Receivable.
     */
    public function postCreditNoteReversal(
        int $organizationId,
        int $userId,
        float $subtotal,
        float $vatAmount,
        string $refType,
        int $refId,
        string $date
    ): JournalEntry {
        $ar = $this->ledger->findSystemAccount($organizationId, 'receivable');
        $revenue = ChartOfAccount::query()
            ->where('organization_id', $organizationId)
            ->where('code', '4100')
            ->first() ?? $this->ledger->findSystemAccount($organizationId, 'other');
        $vatPayable = $this->ledger->findSystemAccount($organizationId, 'vat_output');

        $total = $subtotal + $vatAmount;
        $lines = [
            ['account_id' => $revenue->id, 'debit' => $subtotal, 'credit' => 0, 'description' => 'Revenue reversal'],
            ['account_id' => $ar->id, 'debit' => 0, 'credit' => $total, 'description' => 'AR reversal'],
        ];

        if ($vatAmount > 0) {
            $lines[] = ['account_id' => $vatPayable->id, 'debit' => $vatAmount, 'credit' => 0, 'description' => 'VAT Payable reversal'];
        }

        $entry = $this->create($organizationId, $userId, [
            'entry_date' => $date,
            'entry_type' => 'auto',
            'reference_type' => $refType,
            'reference_id' => $refId,
            'narration' => 'Credit note reversal',
            'lines' => $lines,
        ]);

        return $this->post($entry, $userId);
    }

    protected function validateLines(array $lines, ?int $organizationId = null, bool $enforcePartyRequirements = false): void
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal entry requires at least two lines.');
        }

        $totals = $this->calculateTotals($lines);

        if (bccomp((string) $totals['debit'], (string) $totals['credit'], 4) !== 0) {
            throw new InvalidArgumentException(
                "Debits ({$totals['debit']}) must equal credits ({$totals['credit']})."
            );
        }

        $arAccountId = null;
        $apAccountId = null;
        $advanceAccountId = null;
        if ($organizationId && $enforcePartyRequirements) {
            $arAccountId = $this->mappings->find($organizationId, AccountMapping::KEY_ACCOUNTS_RECEIVABLE)?->id;
            $apAccountId = $this->mappings->find($organizationId, AccountMapping::KEY_ACCOUNTS_PAYABLE)?->id;
            $advanceAccountId = $this->mappings->find($organizationId, AccountMapping::KEY_CUSTOMER_ADVANCES)?->id;
        }

        foreach ($lines as $index => $line) {
            $debit = (float) ($line['debit'] ?? 0);
            $credit = (float) ($line['credit'] ?? 0);

            if ($debit > 0 && $credit > 0) {
                throw new InvalidArgumentException('A line cannot have both debit and credit amounts.');
            }
            if ($debit <= 0 && $credit <= 0) {
                throw new InvalidArgumentException('Each line must have a debit or credit amount.');
            }

            if (! $organizationId || ! $enforcePartyRequirements) {
                continue;
            }

            $accountId = (int) ($line['account_id'] ?? 0);
            $account = ChartOfAccount::query()
                ->where('organization_id', $organizationId)
                ->whereKey($accountId)
                ->first();
            if (! $account) {
                throw new InvalidArgumentException('Journal line '.($index + 1).' references an unknown account.');
            }

            $requiresCustomer = $account->account_type === 'receivable'
                || ($arAccountId && $accountId === (int) $arAccountId)
                || ($advanceAccountId && $accountId === (int) $advanceAccountId);
            $requiresSupplier = $account->account_type === 'payable'
                || ($apAccountId && $accountId === (int) $apAccountId);

            if ($requiresCustomer && empty($line['customer_id'])) {
                throw new InvalidArgumentException(
                    'Customer is required on AR / Customer Advance journal lines (line '.($index + 1).').'
                );
            }
            if ($requiresSupplier && empty($line['supplier_id'])) {
                throw new InvalidArgumentException(
                    'Supplier is required on AP journal lines (line '.($index + 1).').'
                );
            }
        }
    }

    protected function calculateTotals(array $lines): array
    {
        $debit = 0;
        $credit = 0;

        foreach ($lines as $line) {
            $debit += (float) ($line['debit'] ?? 0);
            $credit += (float) ($line['credit'] ?? 0);
        }

        return ['debit' => round($debit, 4), 'credit' => round($credit, 4)];
    }

    protected function syncLines(JournalEntry $entry, array $lines): void
    {
        foreach ($lines as $index => $line) {
            JournalEntryLine::create([
                'organization_id' => $entry->organization_id,
                'journal_entry_id' => $entry->id,
                'account_id' => $line['account_id'],
                'line_number' => $index + 1,
                'debit' => $line['debit'] ?? 0,
                'credit' => $line['credit'] ?? 0,
                'description' => $line['description'] ?? null,
                'cost_center' => $line['cost_center'] ?? null,
                'project_code' => $line['project_code'] ?? null,
                'customer_id' => $line['customer_id'] ?? null,
                'supplier_id' => $line['supplier_id'] ?? null,
                'project_id' => $line['project_id'] ?? null,
                'tax_code_id' => $line['tax_code_id'] ?? null,
                'tax_treatment' => $line['tax_treatment'] ?? null,
                'tax_rate' => $line['tax_rate'] ?? null,
                'taxable_amount' => $line['taxable_amount'] ?? null,
                'tax_amount' => $line['tax_amount'] ?? null,
            ]);
        }
    }

    protected function nextEntryNumber(int $organizationId): string
    {
        $count = JournalEntry::withTrashed()
            ->where('organization_id', $organizationId)
            ->count() + 1;

        return 'JE-' . now()->format('Y') . '-' . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }
}
