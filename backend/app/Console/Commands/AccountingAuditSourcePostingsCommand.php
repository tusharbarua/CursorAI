<?php

namespace App\Console\Commands;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class AccountingAuditSourcePostingsCommand extends Command
{
    protected $signature = 'accounting:audit-source-postings
        {--organization= : Limit to organization ID}
        {--from= : Start date Y-m-d}
        {--to= : End date Y-m-d}
        {--apply : Backfill missing invoice journals when combined with --confirm=YES}
        {--confirm= : Must be YES together with --apply to execute backfill}';

    protected $description = 'Audit source documents vs accounting journals (default dry-run). Use --apply --confirm=YES to backfill missing invoice journals.';

    public function handle(AccountingPostingService $posting): int
    {
        $apply = (bool) $this->option('apply');
        $confirm = (string) $this->option('confirm');

        if ($apply && $confirm !== 'YES') {
            $this->warn('--apply requires --confirm=YES to backfill. Running dry-run only.');
            $this->warn('Example: php artisan accounting:audit-source-postings --apply --confirm=YES');
        }

        $doApply = $apply && $confirm === 'YES';

        $orgId = $this->option('organization');
        $from = $this->option('from');
        $to = $this->option('to');

        $issues = [];
        $applied = 0;
        $failed = 0;

        $invoiceQuery = Invoice::query()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereNull('journal_entry_id');
        if ($orgId) {
            $invoiceQuery->where('organization_id', $orgId);
        }
        if ($from) {
            $invoiceQuery->whereDate('invoice_date', '>=', $from);
        }
        if ($to) {
            $invoiceQuery->whereDate('invoice_date', '<=', $to);
        }

        foreach ($invoiceQuery->limit(500)->get() as $invoice) {
            $issue = [
                'type' => 'invoice_missing_journal',
                'id' => $invoice->id,
                'number' => $invoice->invoice_number,
                'org' => $invoice->organization_id,
                'amount' => (float) $invoice->total_amount,
            ];

            if ($doApply) {
                try {
                    $netSubtotal = round((float) $invoice->subtotal - (float) $invoice->discount_amount, 4);
                    $journal = DB::transaction(function () use ($posting, $invoice, $netSubtotal) {
                        $journal = $posting->postSalesInvoice(
                            (int) $invoice->organization_id,
                            (int) ($invoice->created_by ?: 1),
                            (int) $invoice->id,
                            (string) $invoice->invoice_number,
                            $invoice->invoice_date->format('Y-m-d'),
                            $netSubtotal,
                            (float) $invoice->vat_amount,
                            $invoice->tax_treatment ?? 'standard',
                            $invoice->customer_id ? (int) $invoice->customer_id : null,
                            $invoice->project_id ? (int) $invoice->project_id : null
                        );

                        $invoice->update([
                            'journal_entry_id' => $journal->id,
                            'posted_at' => $invoice->posted_at ?? now(),
                        ]);

                        return $journal;
                    });
                    $issue['applied'] = true;
                    $issue['journal_id'] = $journal->id;
                    $applied++;
                } catch (Throwable $e) {
                    $issue['applied'] = false;
                    $issue['error'] = $e->getMessage();
                    $failed++;
                }
            }

            $issues[] = $issue;
        }

        $billQuery = VendorBill::query()
            ->whereIn('status', ['posted', 'partial', 'paid'])
            ->whereNull('journal_entry_id');
        if ($orgId) {
            $billQuery->where('organization_id', $orgId);
        }
        foreach ($billQuery->limit(500)->get(['id', 'bill_number', 'organization_id', 'total_amount']) as $bill) {
            $issues[] = [
                'type' => 'vendor_bill_missing_journal',
                'id' => $bill->id,
                'number' => $bill->bill_number ?? (string) $bill->id,
                'org' => $bill->organization_id,
                'amount' => (float) ($bill->total_amount ?? 0),
            ];
        }

        $paymentQuery = InvoicePayment::query()->whereNull('journal_entry_id');
        if ($orgId) {
            $paymentQuery->where('organization_id', $orgId);
        }
        foreach ($paymentQuery->limit(500)->get(['id', 'payment_number', 'organization_id', 'amount']) as $payment) {
            $issues[] = [
                'type' => 'receipt_missing_journal',
                'id' => $payment->id,
                'number' => $payment->payment_number,
                'org' => $payment->organization_id,
                'amount' => (float) $payment->amount,
            ];
        }

        $unbalanced = JournalEntry::query()
            ->where('status', 'posted')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get()
            ->filter(fn (JournalEntry $e) => bccomp((string) $e->total_debit, (string) $e->total_credit, 4) !== 0);

        foreach ($unbalanced as $entry) {
            $issues[] = [
                'type' => 'unbalanced_journal',
                'id' => $entry->id,
                'number' => $entry->entry_number,
                'org' => $entry->organization_id,
                'amount' => (float) $entry->total_debit,
            ];
        }

        $mode = $doApply ? 'APPLY' : 'dry-run';
        $this->info("Accounting source posting audit ({$mode})");
        $this->info('Issues found: '.count($issues));
        if ($doApply) {
            $this->info("Backfilled invoices: {$applied}; failed: {$failed}");
        }

        foreach (array_slice($issues, 0, 100) as $issue) {
            $suffix = '';
            if (isset($issue['applied'])) {
                $suffix = $issue['applied']
                    ? ' → applied journal #'.($issue['journal_id'] ?? '?')
                    : ' → FAILED: '.($issue['error'] ?? 'unknown');
            }
            $this->line(sprintf(
                '- [%s] #%s %s org=%s amount=%s%s',
                $issue['type'],
                $issue['id'],
                $issue['number'],
                $issue['org'],
                number_format($issue['amount'], 2),
                $suffix
            ));
        }
        if (count($issues) > 100) {
            $this->line('... truncated; '.count($issues).' total');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
