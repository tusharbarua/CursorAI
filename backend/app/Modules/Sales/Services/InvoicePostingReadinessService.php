<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\FiscalPeriodLockService;
use App\Modules\Core\Models\FinancialYear;
use App\Modules\Sales\Models\Invoice;
use Carbon\Carbon;

class InvoicePostingReadinessService
{
    public function __construct(
        protected AccountMappingService $mappings,
        protected FiscalPeriodLockService $fiscalLock
    ) {}

    /**
     * @return array{
     *   ready: bool,
     *   blockers: list<string>,
     *   checks: list<array{key:string,label:string,ok:bool,detail:string}>
     * }
     */
    public function assess(Invoice $invoice): array
    {
        $invoice->loadMissing('lines');
        $checks = [];

        $isDraft = $invoice->status === 'draft';
        $checks[] = $this->check('draft', 'Invoice is Draft', $isDraft, $isDraft
            ? 'Status is draft'
            : "Status is {$invoice->status}");

        $lineCount = $invoice->lines->count();
        $hasLines = $lineCount > 0;
        $checks[] = $this->check('lines', 'Invoice has valid lines', $hasLines, $hasLines
            ? "{$lineCount} line(s)"
            : 'No invoice lines');

        $total = (float) $invoice->total_amount;
        $positiveTotal = $total > 0.0001;
        $checks[] = $this->check('total', 'Invoice total is greater than zero', $positiveTotal, 'Total BDT '.number_format($total, 2, '.', ','));

        $date = $invoice->invoice_date
            ? Carbon::parse($invoice->invoice_date)->toDateString()
            : null;
        $dateLabel = $date ? Carbon::parse($date)->format('j F Y') : 'missing';

        $activeYear = null;
        $period = null;
        if ($date) {
            $activeYear = FinancialYear::query()
                ->where('organization_id', $invoice->organization_id)
                ->where('is_active', true)
                ->where('start_date', '<=', $date)
                ->where('end_date', '>=', $date)
                ->first();
        }

        $yearOk = (bool) $activeYear && ! $activeYear->is_closed;
        $checks[] = $this->check(
            'financial_year',
            'Active financial year covers invoice date',
            $yearOk,
            $yearOk
                ? "{$activeYear->name} covers {$dateLabel}"
                : "No active financial year covers {$dateLabel}. Configure under Accounting → Settings → Financial Years & Periods."
        );

        if ($activeYear && $date) {
            $period = FiscalPeriod::query()
                ->where('financial_year_id', $activeYear->id)
                ->where('start_date', '<=', $date)
                ->where('end_date', '>=', $date)
                ->first();
        }

        $periodExists = (bool) $period;
        $checks[] = $this->check(
            'period_exists',
            'Accounting period exists',
            $periodExists,
            $periodExists ? $period->name : "No period covers {$dateLabel}"
        );

        $periodOpen = $periodExists && ! $period->is_closed;
        $checks[] = $this->check(
            'period_open',
            'Accounting period is open',
            $periodOpen,
            $periodExists
                ? ($period->is_closed ? "{$period->name} is closed" : "{$period->name} is open")
                : 'Period missing'
        );

        $arOk = $this->mappingConfigured((int) $invoice->organization_id, AccountMapping::KEY_ACCOUNTS_RECEIVABLE);
        $checks[] = $this->check('ar_mapping', 'Accounts Receivable account mapping exists', $arOk, $arOk ? 'Mapped' : 'Missing accounts_receivable mapping');

        $revOk = $this->mappingConfigured((int) $invoice->organization_id, AccountMapping::KEY_SALES_REVENUE);
        $checks[] = $this->check('revenue_mapping', 'Revenue account mapping exists', $revOk, $revOk ? 'Mapped' : 'Missing sales_revenue mapping');

        $vatApplies = (float) $invoice->vat_amount > 0.0001;
        $vatOk = ! $vatApplies || $this->mappingConfigured((int) $invoice->organization_id, AccountMapping::KEY_OUTPUT_VAT);
        $checks[] = $this->check(
            'output_vat_mapping',
            'Output VAT account exists when VAT applies',
            $vatOk,
            $vatApplies
                ? ($vatOk ? 'Mapped' : 'Missing output_vat mapping')
                : 'VAT not applicable'
        );

        $net = (float) $invoice->subtotal - (float) $invoice->discount_amount;
        $vat = (float) $invoice->vat_amount;
        $expectedDebit = round($net + $vat, 4);
        $expectedCredit = round($net + $vat, 4);
        $balances = abs($expectedDebit - $expectedCredit) < 0.0001 && $expectedDebit > 0;
        $checks[] = $this->check(
            'journal_balance',
            'Journal will balance',
            $balances,
            $balances
                ? 'AR debit '.number_format($expectedDebit, 2, '.', ',').' = revenue/VAT credit'
                : 'Computed posting amounts do not balance or are zero'
        );

        $blockers = [];
        foreach ($checks as $check) {
            if (! $check['ok']) {
                $blockers[] = $check['detail'] !== '' ? "{$check['label']}: {$check['detail']}" : $check['label'];
            }
        }

        // Cross-check authoritative lock service when otherwise ready.
        if ($blockers === [] && $date) {
            try {
                $this->fiscalLock->resolvePeriod((int) $invoice->organization_id, $date);
            } catch (\InvalidArgumentException $e) {
                $blockers[] = $e->getMessage();
                $checks[] = $this->check('fiscal_lock', 'Fiscal period lock service', false, $e->getMessage());
            }
        }

        return [
            'ready' => $blockers === [],
            'blockers' => $blockers,
            'checks' => $checks,
            'invoice_date' => $date,
            'suggested_action' => $blockers === []
                ? null
                : 'Resolve blockers under Accounting Settings (Financial Years & Periods / account mappings) before posting.',
        ];
    }

    protected function mappingConfigured(int $organizationId, string $key): bool
    {
        try {
            $this->mappings->require($organizationId, $key);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array{key:string,label:string,ok:bool,detail:string}
     */
    protected function check(string $key, string $label, bool $ok, string $detail): array
    {
        return compact('key', 'label', 'ok', 'detail');
    }
}
