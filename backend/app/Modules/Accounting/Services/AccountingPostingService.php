<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Procurement\Models\PurchaseReturn;
use App\Modules\Sales\Models\CreditNote;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Central posting facade — all source modules should post through here.
 */
class AccountingPostingService
{
    public function __construct(
        protected JournalEntryService $journals,
        protected AccountMappingService $mappings,
        protected TaxCalculationService $tax
    ) {}

    public function findByIdempotency(int $organizationId, string $key): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $key)
            ->first();
    }

    /**
     * @param  list<array{account_id:int,debit:float|int|string,credit:float|int|string,description?:string,customer_id?:int|null,supplier_id?:int|null,project_id?:int|null}>  $lines
     */
    public function postBalancedJournal(
        int $organizationId,
        int $userId,
        string $idempotencyKey,
        string $entryDate,
        array $lines,
        string $narration,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $sourceDocumentNumber = null,
        string $entryType = 'auto',
        ?string $currency = null
    ): JournalEntry {
        $this->assertSupportedCurrency($currency);

        if ($existing = $this->findByIdempotency($organizationId, $idempotencyKey)) {
            return $existing;
        }

        return DB::transaction(function () use (
            $organizationId,
            $userId,
            $idempotencyKey,
            $entryDate,
            $lines,
            $narration,
            $sourceType,
            $sourceId,
            $sourceDocumentNumber,
            $entryType
        ) {
            if ($again = $this->findByIdempotency($organizationId, $idempotencyKey)) {
                return $again;
            }

            $entry = $this->journals->create($organizationId, $userId, [
                'entry_date' => $entryDate,
                'posting_date' => $entryDate,
                'entry_type' => $entryType,
                'narration' => $narration,
                'reference_type' => $sourceType,
                'reference_id' => $sourceId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_document_number' => $sourceDocumentNumber,
                'idempotency_key' => $idempotencyKey,
                'lines' => $lines,
            ]);

            $posted = $this->journals->post($entry, $userId);

            AuditService::logSensitiveAction(
                event: 'accounting.journal.posted',
                module: 'accounting',
                model: $posted,
                newValues: [
                    'idempotency_key' => $idempotencyKey,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'total_debit' => (float) $posted->total_debit,
                    'total_credit' => (float) $posted->total_credit,
                ],
            );

            return $posted;
        });
    }

    /**
     * Multi-currency GL posting is not enabled; only BDT (or unset) is accepted.
     */
    protected function assertSupportedCurrency(?string $currency): void
    {
        if ($currency === null || $currency === '') {
            return;
        }

        if (strtoupper(trim($currency)) !== 'BDT') {
            throw new InvalidArgumentException(
                "Only BDT currency posting is supported. Received: {$currency}"
            );
        }
    }

    public function postSalesInvoice(
        int $organizationId,
        int $userId,
        int $invoiceId,
        string $invoiceNumber,
        string $entryDate,
        float $taxableAmount,
        float $vatAmount,
        string $taxTreatment = 'standard',
        ?int $customerId = null,
        ?int $projectId = null,
        ?string $currency = 'BDT'
    ): JournalEntry {
        $this->assertSupportedCurrency($currency);

        $key = "invoice:{$organizationId}:{$invoiceId}:post";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $ar = $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);
        $revenue = $this->mappings->require($organizationId, AccountMapping::KEY_SALES_REVENUE);
        $total = round($taxableAmount + $vatAmount, 4);

        $lines = [
            [
                'account_id' => $ar->id,
                'debit' => $total,
                'credit' => 0,
                'description' => 'Accounts Receivable',
                'customer_id' => $customerId,
                'project_id' => $projectId,
            ],
            [
                'account_id' => $revenue->id,
                'debit' => 0,
                'credit' => $taxableAmount,
                'description' => 'Sales Revenue ('.$taxTreatment.')',
                'customer_id' => $customerId,
                'project_id' => $projectId,
            ],
        ];

        if ($vatAmount > 0) {
            $outputVat = $this->mappings->require($organizationId, AccountMapping::KEY_OUTPUT_VAT);
            $lines[] = [
                'account_id' => $outputVat->id,
                'debit' => 0,
                'credit' => $vatAmount,
                'description' => 'Output VAT',
                'customer_id' => $customerId,
            ];
        }

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            "Sales invoice {$invoiceNumber}",
            'invoice',
            $invoiceId,
            $invoiceNumber,
            'auto',
            $currency
        );
    }

    public function postCustomerReceipt(
        int $organizationId,
        int $userId,
        int $paymentId,
        string $paymentNumber,
        string $entryDate,
        float $amount,
        int $bankOrCashAccountId,
        bool $isAdvance = false,
        ?int $customerId = null
    ): JournalEntry {
        $key = "invoice_payment:{$organizationId}:{$paymentId}:post";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $creditAccount = $isAdvance
            ? $this->mappings->require($organizationId, AccountMapping::KEY_CUSTOMER_ADVANCES)
            : $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);

        $lines = [
            [
                'account_id' => $bankOrCashAccountId,
                'debit' => $amount,
                'credit' => 0,
                'description' => $isAdvance ? 'Customer advance received' : 'Customer receipt',
                'customer_id' => $customerId,
            ],
            [
                'account_id' => $creditAccount->id,
                'debit' => 0,
                'credit' => $amount,
                'description' => $isAdvance ? 'Customer Advances' : 'Accounts Receivable',
                'customer_id' => $customerId,
            ],
        ];

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            ($isAdvance ? 'Customer advance ' : 'Customer receipt ').$paymentNumber,
            'invoice_payment',
            $paymentId,
            $paymentNumber
        );
    }

    public function postVendorBill(
        int $organizationId,
        int $userId,
        int $billId,
        string $billNumber,
        string $entryDate,
        float $taxableAmount,
        float $vatAmount,
        bool $toInventory = true,
        ?int $supplierId = null,
        ?int $projectId = null,
        ?string $currency = 'BDT',
        ?float $inventoryAtGrnCost = null
    ): JournalEntry {
        $this->assertSupportedCurrency($currency);

        $key = "vendor_bill:{$organizationId}:{$billId}:post";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $debitKey = $toInventory ? AccountMapping::KEY_INVENTORY : AccountMapping::KEY_OPERATING_EXPENSES;
        $debitAccount = $this->mappings->require($organizationId, $debitKey);
        $ap = $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $total = round($taxableAmount + $vatAmount, 4);

        $inventoryDebit = $toInventory && $inventoryAtGrnCost !== null
            ? round($inventoryAtGrnCost, 4)
            : round($taxableAmount, 4);

        $lines = [
            [
                'account_id' => $debitAccount->id,
                'debit' => $inventoryDebit,
                'credit' => 0,
                'description' => $toInventory ? 'Inventory at GRN valuation' : 'Expense / Purchase',
                'supplier_id' => $supplierId,
                'project_id' => $projectId,
            ],
            [
                'account_id' => $ap->id,
                'debit' => 0,
                'credit' => $total,
                'description' => 'Accounts Payable',
                'supplier_id' => $supplierId,
            ],
        ];

        if ($toInventory && $inventoryAtGrnCost !== null) {
            $variance = round($taxableAmount - $inventoryAtGrnCost, 4);
            if (abs($variance) >= 0.0001) {
                $ppv = $this->mappings->require($organizationId, AccountMapping::KEY_PURCHASE_PRICE_VARIANCE);
                if ($variance > 0) {
                    $lines[] = [
                        'account_id' => $ppv->id,
                        'debit' => $variance,
                        'credit' => 0,
                        'description' => 'Purchase price variance (unfavorable)',
                        'supplier_id' => $supplierId,
                    ];
                } else {
                    $lines[] = [
                        'account_id' => $ppv->id,
                        'debit' => 0,
                        'credit' => abs($variance),
                        'description' => 'Purchase price variance (favorable)',
                        'supplier_id' => $supplierId,
                    ];
                }
            }
        } elseif (! $toInventory) {
            $lines[0]['debit'] = round($taxableAmount, 4);
        }

        if ($vatAmount > 0) {
            $inputVat = $this->mappings->require($organizationId, AccountMapping::KEY_INPUT_VAT);
            $lines[] = [
                'account_id' => $inputVat->id,
                'debit' => $vatAmount,
                'credit' => 0,
                'description' => 'Input VAT',
                'supplier_id' => $supplierId,
            ];
        }

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            "Vendor bill {$billNumber}",
            'vendor_bill',
            $billId,
            $billNumber,
            'auto',
            $currency
        );
    }

    public function postSupplierPayment(
        int $organizationId,
        int $userId,
        int $paymentId,
        string $paymentNumber,
        string $entryDate,
        float $amount,
        int $bankOrCashAccountId,
        bool $isAdvance = false,
        ?int $supplierId = null
    ): JournalEntry {
        $key = "vendor_payment:{$organizationId}:{$paymentId}:post";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $debitAccount = $isAdvance
            ? $this->mappings->require($organizationId, AccountMapping::KEY_SUPPLIER_ADVANCES)
            : $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_PAYABLE);

        $lines = [
            [
                'account_id' => $debitAccount->id,
                'debit' => $amount,
                'credit' => 0,
                'description' => $isAdvance ? 'Supplier Advances' : 'Accounts Payable',
                'supplier_id' => $supplierId,
            ],
            [
                'account_id' => $bankOrCashAccountId,
                'debit' => 0,
                'credit' => $amount,
                'description' => $isAdvance ? 'Supplier advance paid' : 'Supplier payment',
                'supplier_id' => $supplierId,
            ],
        ];

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            ($isAdvance ? 'Supplier advance ' : 'Supplier payment ').$paymentNumber,
            'vendor_payment',
            $paymentId,
            $paymentNumber
        );
    }

    public function postAdvanceSettlement(
        int $organizationId,
        int $userId,
        int $paymentId,
        string $paymentNumber,
        string $entryDate,
        float $amount,
        ?int $customerId = null
    ): JournalEntry {
        $key = "invoice_payment:{$organizationId}:{$paymentId}:advance_settle";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $advance = $this->mappings->require($organizationId, AccountMapping::KEY_CUSTOMER_ADVANCES);
        $ar = $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            [
                [
                    'account_id' => $advance->id,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => 'Customer Advance applied',
                    'customer_id' => $customerId,
                ],
                [
                    'account_id' => $ar->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => 'AR settlement from advance',
                    'customer_id' => $customerId,
                ],
            ],
            "Advance settlement {$paymentNumber}",
            'invoice_payment',
            $paymentId,
            $paymentNumber
        );
    }

    public function postSupplierAdvanceSettlement(
        int $organizationId,
        int $userId,
        int $paymentId,
        string $paymentNumber,
        string $entryDate,
        float $amount,
        ?int $supplierId = null
    ): JournalEntry {
        $key = "vendor_payment:{$organizationId}:{$paymentId}:advance_settle";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $ap = $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_PAYABLE);
        $advance = $this->mappings->require($organizationId, AccountMapping::KEY_SUPPLIER_ADVANCES);

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            [
                [
                    'account_id' => $ap->id,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => 'AP settlement from advance',
                    'supplier_id' => $supplierId,
                ],
                [
                    'account_id' => $advance->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => 'Supplier Advance applied',
                    'supplier_id' => $supplierId,
                ],
            ],
            "Supplier advance settlement {$paymentNumber}",
            'vendor_payment',
            $paymentId,
            $paymentNumber
        );
    }

    public function postDirectExpense(
        int $organizationId,
        int $userId,
        string $sourceType,
        int $sourceId,
        string $documentNumber,
        string $entryDate,
        float $amount,
        int $expenseAccountId,
        int $creditAccountId,
        ?int $projectId = null,
        ?float $vatAmount = 0
    ): JournalEntry {
        $key = "expense:{$organizationId}:{$sourceType}:{$sourceId}";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $lines = [
            [
                'account_id' => $expenseAccountId,
                'debit' => $amount,
                'credit' => 0,
                'description' => 'Direct expense',
                'project_id' => $projectId,
            ],
        ];

        if ($vatAmount > 0) {
            $inputVat = $this->mappings->require($organizationId, AccountMapping::KEY_INPUT_VAT);
            $lines[] = [
                'account_id' => $inputVat->id,
                'debit' => $vatAmount,
                'credit' => 0,
                'description' => 'Input VAT',
                'project_id' => $projectId,
            ];
        }

        $lines[] = [
            'account_id' => $creditAccountId,
            'debit' => 0,
            'credit' => round($amount + $vatAmount, 4),
            'description' => 'Expense payment / AP',
            'project_id' => $projectId,
        ];

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            "Expense {$documentNumber}",
            $sourceType,
            $sourceId,
            $documentNumber
        );
    }

    public function postCogs(
        int $organizationId,
        int $userId,
        string $sourceType,
        int $sourceId,
        string $documentNumber,
        string $entryDate,
        float $cogsAmount,
        ?int $projectId = null
    ): JournalEntry {
        if ($cogsAmount <= 0) {
            throw new InvalidArgumentException('COGS amount must be greater than zero.');
        }

        $key = "cogs:{$organizationId}:{$sourceType}:{$sourceId}";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $cogs = $this->mappings->require($organizationId, AccountMapping::KEY_COGS);
        $inventory = $this->mappings->require($organizationId, AccountMapping::KEY_INVENTORY);

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            [
                [
                    'account_id' => $cogs->id,
                    'debit' => $cogsAmount,
                    'credit' => 0,
                    'description' => 'Cost of Goods Sold',
                    'project_id' => $projectId,
                ],
                [
                    'account_id' => $inventory->id,
                    'debit' => 0,
                    'credit' => $cogsAmount,
                    'description' => 'Inventory',
                    'project_id' => $projectId,
                ],
            ],
            "COGS for {$documentNumber}",
            $sourceType,
            $sourceId,
            $documentNumber
        );
    }

    public function postSalesReturn(
        int $organizationId,
        int $userId,
        int $creditNoteId,
        string $creditNoteNumber,
        string $entryDate,
        float $subtotal,
        float $vatAmount,
        string $settlement,
        ?int $customerId = null,
        ?int $projectId = null
    ): JournalEntry {
        $key = "sales_return:{$organizationId}:{$creditNoteId}:financial";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $salesReturns = $this->mappings->require($organizationId, AccountMapping::KEY_SALES_RETURNS);
        $creditAccount = match ($settlement) {
            'customer_credit' => $this->mappings->require($organizationId, AccountMapping::KEY_CUSTOMER_ADVANCES),
            default => $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_RECEIVABLE),
        };

        $total = round($subtotal + $vatAmount, 4);
        $lines = [
            [
                'account_id' => $salesReturns->id,
                'debit' => $subtotal,
                'credit' => 0,
                'description' => 'Sales return / revenue adjustment',
                'customer_id' => $customerId,
                'project_id' => $projectId,
            ],
            [
                'account_id' => $creditAccount->id,
                'debit' => 0,
                'credit' => $total,
                'description' => $settlement === 'customer_credit' ? 'Customer credit' : 'Accounts Receivable reduction',
                'customer_id' => $customerId,
            ],
        ];

        if ($vatAmount > 0) {
            $outputVat = $this->mappings->require($organizationId, AccountMapping::KEY_OUTPUT_VAT);
            $lines[] = [
                'account_id' => $outputVat->id,
                'debit' => $vatAmount,
                'credit' => 0,
                'description' => 'Output VAT reversal',
                'customer_id' => $customerId,
            ];
        }

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            "Sales return {$creditNoteNumber}",
            CreditNote::class,
            $creditNoteId,
            $creditNoteNumber
        );
    }

    public function postCogsReversal(
        int $organizationId,
        int $userId,
        int $creditNoteId,
        string $creditNoteNumber,
        string $entryDate,
        float $cogsAmount,
        ?int $projectId = null
    ): JournalEntry {
        if ($cogsAmount <= 0) {
            throw new InvalidArgumentException('COGS reversal amount must be greater than zero.');
        }

        $key = "sales_return:{$organizationId}:{$creditNoteId}:cogs";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $inventory = $this->mappings->require($organizationId, AccountMapping::KEY_INVENTORY);
        $cogs = $this->mappings->require($organizationId, AccountMapping::KEY_COGS);

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            [
                [
                    'account_id' => $inventory->id,
                    'debit' => $cogsAmount,
                    'credit' => 0,
                    'description' => 'Inventory restoration',
                    'project_id' => $projectId,
                ],
                [
                    'account_id' => $cogs->id,
                    'debit' => 0,
                    'credit' => $cogsAmount,
                    'description' => 'COGS reversal',
                    'project_id' => $projectId,
                ],
            ],
            "COGS reversal for return {$creditNoteNumber}",
            CreditNote::class,
            $creditNoteId,
            $creditNoteNumber
        );
    }

    public function postPurchaseReturn(
        int $organizationId,
        int $userId,
        int $purchaseReturnId,
        string $returnNumber,
        string $entryDate,
        float $subtotal,
        float $vatAmount,
        string $settlement,
        ?int $supplierId = null,
        ?int $projectId = null
    ): JournalEntry {
        $key = "purchase_return:{$organizationId}:{$purchaseReturnId}:financial";
        if ($existing = $this->findByIdempotency($organizationId, $key)) {
            return $existing;
        }

        $inventory = $this->mappings->require($organizationId, AccountMapping::KEY_INVENTORY);
        $debitAccount = match ($settlement) {
            'supplier_credit' => $this->mappings->require($organizationId, AccountMapping::KEY_SUPPLIER_ADVANCES),
            default => $this->mappings->require($organizationId, AccountMapping::KEY_ACCOUNTS_PAYABLE),
        };

        $total = round($subtotal + $vatAmount, 4);
        $lines = [
            [
                'account_id' => $debitAccount->id,
                'debit' => $total,
                'credit' => 0,
                'description' => $settlement === 'supplier_credit' ? 'Supplier credit' : 'Accounts Payable reduction',
                'supplier_id' => $supplierId,
            ],
            [
                'account_id' => $inventory->id,
                'debit' => 0,
                'credit' => $subtotal,
                'description' => 'Inventory reduction',
                'supplier_id' => $supplierId,
                'project_id' => $projectId,
            ],
        ];

        if ($vatAmount > 0) {
            $inputVat = $this->mappings->require($organizationId, AccountMapping::KEY_INPUT_VAT);
            $lines[] = [
                'account_id' => $inputVat->id,
                'debit' => 0,
                'credit' => $vatAmount,
                'description' => 'Input VAT reversal',
                'supplier_id' => $supplierId,
            ];
        }

        return $this->postBalancedJournal(
            $organizationId,
            $userId,
            $key,
            $entryDate,
            $lines,
            "Purchase return {$returnNumber}",
            PurchaseReturn::class,
            $purchaseReturnId,
            $returnNumber
        );
    }
}
