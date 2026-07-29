<?php

namespace App\Console\Commands;

use App\Modules\Sales\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * READ-ONLY comparison of invoices (default IDs 4 and 5) for duplicate diagnosis.
 */
class CompareInvoicesCommand extends Command
{
    protected $signature = 'accounting:compare-invoices
                            {ids?* : Invoice IDs to compare (default: 4 5)}
                            {--numbers= : Comma-separated invoice numbers instead of IDs}';

    protected $description = 'READ-ONLY: compare invoices by ID/number (duplicate-of-same-quotation heuristic)';

    public function handle(): int
    {
        if (! Schema::hasTable('invoices')) {
            $this->error('invoices table missing.');

            return self::FAILURE;
        }

        $this->info('MODE: READ-ONLY. No invoices will be posted, voided, deleted, or altered.');
        $this->newLine();

        $query = Invoice::query()->with(['customer', 'project', 'quotation', 'journalEntry']);

        $numbers = trim((string) $this->option('numbers'));
        if ($numbers !== '') {
            $list = array_values(array_filter(array_map('trim', explode(',', $numbers))));
            $invoices = $query->whereIn('invoice_number', $list)->orderBy('id')->get();
        } else {
            $ids = $this->argument('ids');
            if (empty($ids)) {
                $ids = [4, 5];
            }
            $ids = array_map('intval', $ids);
            $invoices = $query->whereIn('id', $ids)->orderBy('id')->get();
        }

        if ($invoices->isEmpty()) {
            $this->warn('No matching invoices found.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($invoices as $invoice) {
            $rows[] = [
                'id' => $invoice->id,
                'number' => $invoice->invoice_number,
                'customer' => $invoice->customer?->name ?? ('#'.$invoice->customer_id),
                'project' => $invoice->project?->name ?? ('#'.$invoice->project_id),
                'quotation' => $invoice->quotation?->quotation_number ?? ('#'.$invoice->quotation_id),
                'status' => $invoice->status,
                'document_status' => $invoice->document_status,
                'payment_status' => $invoice->payment_status,
                'total' => number_format((float) $invoice->total_amount, 2, '.', ''),
                'paid' => number_format((float) $invoice->paid_amount, 2, '.', ''),
                'balance' => number_format((float) $invoice->balance_amount, 2, '.', ''),
                'journal' => $invoice->journal_entry_id
                    ? '#'.$invoice->journal_entry_id.($invoice->journalEntry?->entry_number ? ' '.$invoice->journalEntry->entry_number : '')
                    : 'none',
                'created_at' => optional($invoice->created_at)?->toDateTimeString(),
            ];
        }

        $this->table(
            ['ID', 'Number', 'Customer', 'Project', 'Quotation', 'Status', 'Doc', 'Pay', 'Total', 'Paid', 'Balance', 'Journal', 'Created'],
            array_map(fn ($r) => [
                $r['id'], $r['number'], $r['customer'], $r['project'], $r['quotation'],
                $r['status'], $r['document_status'], $r['payment_status'],
                $r['total'], $r['paid'], $r['balance'], $r['journal'], $r['created_at'],
            ], $rows)
        );

        if ($invoices->count() >= 2) {
            $this->newLine();
            $this->info('=== DUPLICATE-OF-SAME-QUOTATION HEURISTIC ===');
            $byQuotation = $invoices->groupBy(fn (Invoice $i) => (string) ($i->quotation_id ?: 'none'));
            foreach ($byQuotation as $quotationId => $group) {
                if ($quotationId === 'none') {
                    $this->line('Quotation: none — cannot evaluate quotation-billing duplicate.');
                    continue;
                }
                if ($group->count() < 2) {
                    $this->line("Quotation #{$quotationId}: only one invoice in the selected set.");
                    continue;
                }
                $totals = $group->map(fn (Invoice $i) => round((float) $i->total_amount, 2))->unique()->values();
                $customers = $group->pluck('customer_id')->unique()->values();
                $projects = $group->pluck('project_id')->unique()->values();
                $likely = $totals->count() === 1 && $customers->count() === 1;

                $this->line(sprintf(
                    'Quotation #%s → invoices [%s]; same customer=%s; same project=%s; same total=%s; likely_duplicate=%s',
                    $quotationId,
                    $group->pluck('id')->implode(', '),
                    $customers->count() === 1 ? 'yes' : 'no',
                    $projects->count() === 1 ? 'yes' : 'no',
                    $totals->count() === 1 ? 'yes' : 'no',
                    $likely ? 'YES' : 'no'
                ));

                if ($likely) {
                    $this->warn('Recommended next step (NOT executed): use the normal void/cancel workflow on the accidental duplicate after explicit approval. Do not delete posted journals casually.');
                }
            }
        }

        return self::SUCCESS;
    }
}
