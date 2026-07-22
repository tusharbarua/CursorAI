<?php

namespace App\Console\Commands;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationBillingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only diagnosis of quotation billing vs invoices and AR journals.
 */
class DiagnoseQuotationBillingCommand extends Command
{
    protected $signature = 'invoices:diagnose-quotation-billing
                            {--organization= : Limit to organization ID}
                            {--customer= : Limit to customer ID}
                            {--project= : Limit to project ID}
                            {--quotation= : Limit to quotation ID}';

    protected $description = 'Report quotation contract/invoiced/unbilled values and invoice-AR inconsistencies (read-only)';

    public function handle(QuotationBillingService $billing): int
    {
        if (! Schema::hasTable('quotations') || ! Schema::hasTable('invoices')) {
            $this->error('Required tables missing.');

            return self::FAILURE;
        }

        $orgId = $this->option('organization');
        $customerId = $this->option('customer');
        $projectId = $this->option('project');
        $quotationId = $this->option('quotation');

        $this->info('Quotation billing diagnosis (read-only)');
        $this->newLine();

        $quotations = Quotation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when($projectId, fn ($q) => $q->where(function ($inner) use ($projectId) {
                $inner->where('project_id', $projectId)->orWhere('converted_project_id', $projectId);
            }))
            ->when($quotationId, fn ($q) => $q->where('id', $quotationId))
            ->where(function ($q) {
                $q->whereIn('status', QuotationBillingService::BILLABLE_STATUSES)
                    ->orWhere('outcome_status', 'sold');
            })
            ->with(['project', 'convertedProject'])
            ->orderBy('organization_id')
            ->orderBy('id')
            ->limit(100)
            ->get();

        $this->line('Approved/sold quotations (sample up to 100): '.$quotations->count());
        foreach ($quotations as $quotation) {
            $summary = $billing->billingSummary($quotation);
            $this->line(sprintf(
                '  org=%d qtn=%s contract=%.2f posted=%.2f draft=%.2f remaining=%.2f',
                $quotation->organization_id,
                $quotation->quotation_number,
                $summary['contract_value'],
                $summary['posted_invoiced'],
                $summary['draft_invoiced'],
                $summary['remaining_billable']
            ));
        }

        $postedNoJournal = Invoice::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when($quotationId, fn ($q) => $q->where('quotation_id', $quotationId))
            ->where('document_status', 'posted')
            ->whereNull('journal_entry_id')
            ->limit(50)
            ->get(['id', 'invoice_number', 'organization_id', 'total_amount']);

        $this->newLine();
        $this->line('Posted invoices without journals: '.$postedNoJournal->count());
        foreach ($postedNoJournal as $row) {
            $this->line("  inv={$row->invoice_number} id={$row->id} total={$row->total_amount}");
        }

        $zeroPosted = Invoice::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->whereNotNull('journal_entry_id')
            ->where('total_amount', '<=', 0)
            ->limit(50)
            ->get(['id', 'invoice_number', 'organization_id', 'total_amount']);

        $this->newLine();
        $this->line('Posted invoices with zero amount: '.$zeroPosted->count());
        foreach ($zeroPosted as $row) {
            $this->line("  inv={$row->invoice_number} id={$row->id}");
        }

        $mismatchCustomer = Invoice::query()
            ->from('invoices as i')
            ->join('quotations as q', 'q.id', '=', 'i.quotation_id')
            ->when($orgId, fn ($q) => $q->where('i.organization_id', $orgId))
            ->whereColumn('i.customer_id', '!=', 'q.customer_id')
            ->limit(50)
            ->get(['i.id', 'i.invoice_number', 'i.customer_id', 'q.customer_id as quotation_customer_id']);

        $this->newLine();
        $this->line('Invoice/customer mismatches vs quotation: '.$mismatchCustomer->count());
        foreach ($mismatchCustomer as $row) {
            $this->line("  inv={$row->invoice_number} invoice_customer={$row->customer_id} quotation_customer={$row->quotation_customer_id}");
        }

        $arMissingCustomer = 0;
        if (Schema::hasTable('journal_entry_lines')) {
            $arMissingCustomer = DB::table('journal_entry_lines as jel')
                ->join('journal_entries as je', 'je.id', '=', 'jel.journal_entry_id')
                ->join('invoices as i', function ($join) {
                    $join->on('i.journal_entry_id', '=', 'je.id');
                })
                ->when($orgId, fn ($q) => $q->where('i.organization_id', $orgId))
                ->where('jel.debit', '>', 0)
                ->whereNull('jel.customer_id')
                ->where('jel.description', 'ilike', '%receivable%')
                ->count();
        }

        $this->newLine();
        $this->line("AR journal lines missing customer_id (heuristic): {$arMissingCustomer}");

        $journalsWithoutInvoice = 0;
        if (Schema::hasTable('journal_entries')) {
            $journalsWithoutInvoice = DB::table('journal_entries as je')
                ->when($orgId, fn ($q) => $q->where('je.organization_id', $orgId))
                ->where('je.source_type', 'like', '%Invoice%')
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('invoices as i')
                        ->whereColumn('i.journal_entry_id', 'je.id');
                })
                ->count();
        }
        $this->line("Journals referencing invoice source without linked invoice: {$journalsWithoutInvoice}");

        $projectMismatch = Invoice::query()
            ->from('invoices as i')
            ->join('quotations as q', 'q.id', '=', 'i.quotation_id')
            ->when($orgId, fn ($q) => $q->where('i.organization_id', $orgId))
            ->when($customerId, fn ($q) => $q->where('i.customer_id', $customerId))
            ->whereNotNull('i.project_id')
            ->where(function ($q) {
                $q->where(function ($inner) {
                    $inner->whereNotNull('q.project_id')
                        ->whereColumn('i.project_id', '!=', 'q.project_id');
                })->orWhere(function ($inner) {
                    $inner->whereNotNull('q.converted_project_id')
                        ->whereNull('q.project_id')
                        ->whereColumn('i.project_id', '!=', 'q.converted_project_id');
                });
            })
            ->limit(50)
            ->get(['i.id', 'i.invoice_number', 'i.project_id', 'q.project_id as quotation_project_id', 'q.converted_project_id']);

        $this->newLine();
        $this->line('Invoice/project mismatches vs quotation: '.$projectMismatch->count());
        foreach ($projectMismatch as $row) {
            $this->line("  inv={$row->invoice_number} invoice_project={$row->project_id} quotation_project={$row->quotation_project_id}/{$row->converted_project_id}");
        }

        $fullyInvoicedStillListed = $quotations->filter(
            fn (Quotation $q) => $billing->remainingBillable($q) <= 0.0001
        )->count();
        $this->line("Fully invoiced quotations in approved/sold set: {$fullyInvoicedStillListed}");

        $this->newLine();
        $this->info('Diagnosis complete. No data was modified.');

        return self::SUCCESS;
    }
}
