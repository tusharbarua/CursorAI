<?php

namespace App\Console\Commands;

use App\Modules\Accounting\Services\CustomerLedgerService;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * READ-ONLY diagnosis of quotation ↔ invoice ↔ AR journal consistency.
 *
 * Customer and project name filters are resolved independently (project names
 * are not assumed to contain customer tokens). Never writes or repairs.
 */
class DiagnoseQuotationBillingCommand extends Command
{
    protected $signature = 'invoices:diagnose-quotation-billing
                            {--organization= : Limit to organization ID}
                            {--customer= : Limit to customer ID}
                            {--customer-name= : Customer name (exact or partial, case-insensitive)}
                            {--project= : Limit to project ID}
                            {--project-name= : Project name (exact or partial, case-insensitive)}
                            {--quotation= : Limit to quotation ID}
                            {--repair : REJECTED — this command never repairs data}';

    protected $description = 'READ-ONLY: diagnose quotation billing vs invoices and AR. Never writes or repairs.';

    public function handle(): int
    {
        if ($this->option('repair')) {
            $this->error('REFUSED: invoices:diagnose-quotation-billing is read-only and never repairs data.');
            $this->line('Do not pass --repair. Present a separate remediation plan and obtain explicit approval before any write.');

            return self::FAILURE;
        }

        if (! Schema::hasTable('quotations') || ! Schema::hasTable('invoices')) {
            $this->error('Required tables missing (quotations / invoices).');

            return self::FAILURE;
        }

        $this->info('MODE: READ-ONLY (SELECT only). No invoices, journals, statuses, or balances will be modified.');
        $this->printCaseDefinitions();
        $this->newLine();

        $orgId = $this->option('organization') !== null && $this->option('organization') !== ''
            ? (int) $this->option('organization')
            : null;
        $customerId = $this->option('customer') !== null && $this->option('customer') !== ''
            ? (int) $this->option('customer')
            : null;
        $projectId = $this->option('project') !== null && $this->option('project') !== ''
            ? (int) $this->option('project')
            : null;
        $quotationId = $this->option('quotation') !== null && $this->option('quotation') !== ''
            ? (int) $this->option('quotation')
            : null;
        $customerName = trim((string) ($this->option('customer-name') ?? ''));
        $projectName = trim((string) ($this->option('project-name') ?? ''));

        if ($customerName !== '' || $projectName !== '') {
            $this->line('Name filters (resolved independently; project name is NOT assumed to contain customer tokens):');
            if ($customerName !== '') {
                $this->line("  --customer-name=\"{$customerName}\"");
            }
            if ($projectName !== '') {
                $this->line("  --project-name=\"{$projectName}\"");
            }
            $this->newLine();
        }

        if ($customerId === null && $customerName === '' && $projectId === null && $projectName === '' && $quotationId === null) {
            $this->error('Provide at least one filter: --customer / --customer-name / --project / --project-name / --quotation.');

            return self::FAILURE;
        }

        $customers = $this->resolveCustomers($orgId, $customerId, $customerName);
        if ($customerName !== '' || $customerId !== null) {
            if ($customers->isEmpty()) {
                $this->error($customerId
                    ? "No customer matched --customer={$customerId}."
                    : "No customer matched --customer-name=\"{$customerName}\".");

                return self::FAILURE;
            }
            if ($customers->count() > 1) {
                $this->error('Ambiguous customer match — refusing to select silently. Narrow with --customer=<id> or a more exact --customer-name.');
                foreach ($customers as $c) {
                    $this->line("  #{$c->id} {$c->name} org={$c->organization_id}");
                }

                return self::FAILURE;
            }
        }

        $customer = $customers->first();

        $projects = $this->resolveProjects(
            $customer?->id,
            $orgId ?? ($customer?->organization_id ? (int) $customer->organization_id : null),
            $projectId,
            $projectName
        );

        if ($projectName !== '' || $projectId !== null) {
            if ($projects->isEmpty()) {
                $this->error($projectId
                    ? "No project matched --project={$projectId}."
                    : "No project matched --project-name=\"{$projectName}\".");
                if ($customer) {
                    $related = Project::query()
                        ->where('customer_id', $customer->id)
                        ->orderBy('id')
                        ->limit(20)
                        ->get(['id', 'name', 'status']);
                    $this->line("Related projects for customer #{$customer->id}:");
                    foreach ($related as $p) {
                        $this->line("  #{$p->id} {$p->name} [{$p->status}]");
                    }
                }

                return self::FAILURE;
            }
            if ($projects->count() > 1) {
                $this->error('Ambiguous project match — refusing to select silently. Narrow with --project=<id> or a more exact --project-name.');
                foreach ($projects as $p) {
                    $this->line("  #{$p->id} {$p->name} customer_id={$p->customer_id}");
                }

                return self::FAILURE;
            }
        }

        if (! $customer && $projects->isNotEmpty()) {
            $project = $projects->first();
            $customer = Customer::query()->find($project->customer_id);
            if (! $customer) {
                $this->error("Project #{$project->id} has no resolvable customer (customer_id={$project->customer_id}).");

                return self::FAILURE;
            }
        }

        if (! $customer) {
            $this->error('Unable to resolve a customer from the given filters.');

            return self::FAILURE;
        }

        if ($projects->isEmpty()) {
            $this->error("Customer #{$customer->id} \"{$customer->name}\" has no matching project for the given filters.");

            return self::FAILURE;
        }

        $project = $projects->first();
        $this->reportCase($customer, $project, $quotationId);

        $this->newLine();
        $this->info('Diagnosis complete. No data was modified. No repair was applied.');

        return self::SUCCESS;
    }

    protected function printCaseDefinitions(): void
    {
        $this->line('Case definitions:');
        $this->line('  Case A — Approved or sold deal with no posted invoice: AR = 0 is correct.');
        $this->line('  Case B — Draft, submitted, approved-unposted, or otherwise unposted invoice exists: AR = 0 remains correct until posting.');
        $this->line('  Case C — Posted path is defective, including zero invoice total, missing journal, or AR line without customer ID: AR = 0 may be incorrect and requires controlled remediation.');
    }

    /**
     * @return Collection<int, Customer>
     */
    protected function resolveCustomers(?int $orgId, ?int $customerId, string $customerName): Collection
    {
        if ($customerId !== null) {
            return Customer::query()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->where('id', $customerId)
                ->get();
        }

        if ($customerName === '') {
            return collect();
        }

        $normalized = mb_strtolower(preg_replace('/\s+/', ' ', $customerName) ?? $customerName);
        $compact = str_replace(' ', '', $normalized);

        return Customer::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) use ($normalized, $compact) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.$normalized.'%'])
                    ->orWhereRaw("LOWER(REPLACE(name, ' ', '')) LIKE ?", ['%'.$compact.'%']);
                foreach (['code', 'company_name', 'institution_name', 'legal_name', 'display_name'] as $col) {
                    if (Schema::hasColumn('customers', $col)) {
                        $q->orWhereRaw("LOWER({$col}) LIKE ?", ['%'.$normalized.'%']);
                    }
                }
            })
            ->orderBy('id')
            ->limit(25)
            ->get();
    }

    /**
     * @return Collection<int, Project>
     */
    protected function resolveProjects(?int $customerId, ?int $orgId, ?int $projectId, string $projectName): Collection
    {
        $query = Project::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId));

        // Prefer projects under the resolved customer when both filters are present.
        if ($customerId !== null && ($projectName !== '' || $projectId !== null)) {
            $query->where('customer_id', $customerId);
        } elseif ($customerId !== null && $projectName === '' && $projectId === null) {
            $query->where('customer_id', $customerId);
        }

        if ($projectId !== null) {
            return $query->where('id', $projectId)->get();
        }

        if ($projectName !== '') {
            $normalized = mb_strtolower(preg_replace('/\s+/', ' ', $projectName) ?? $projectName);
            $compact = str_replace(' ', '', $normalized);

            return $query->where(function ($q) use ($normalized, $compact) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.$normalized.'%'])
                    ->orWhereRaw("LOWER(REPLACE(name, ' ', '')) LIKE ?", ['%'.$compact.'%']);
            })->orderBy('id')->limit(25)->get();
        }

        if ($customerId !== null) {
            return $query->orderBy('id')->limit(50)->get();
        }

        return collect();
    }

    protected function reportCase(Customer $customer, Project $project, ?int $quotationId): void
    {
        $ledgerBalance = $this->customerLedgerBalance($customer);

        $this->info('=== CUSTOMER ===');
        $this->line("Matched customer ID: {$customer->id}");
        $this->line("Matched customer name: {$customer->name}");
        $this->line("Organization ID: {$customer->organization_id}");
        $this->line('Customer ledger balance (posted AR / advance heuristic): '.number_format($ledgerBalance['signed'], 2, '.', ','));
        $this->line('Customer ledger nature: '.$ledgerBalance['nature']);

        $this->newLine();
        $this->info('=== PROJECT ===');
        $this->line("Matched project ID: {$project->id}");
        $this->line("Matched project name: {$project->name}");
        $this->line("Project customer_id: {$project->customer_id}");
        $this->line('Project status: '.($project->status ?? '—'));
        if ((int) $project->customer_id !== (int) $customer->id) {
            $this->error("INCONSISTENT customer-to-project relationship: project.customer_id={$project->customer_id} != customer.id={$customer->id}");
        } else {
            $this->line('Customer-to-project relationship: consistent');
        }

        $quotations = Quotation::query()
            ->where('organization_id', $customer->organization_id)
            ->where(function ($q) use ($customer, $project) {
                $q->where('customer_id', $customer->id)
                    ->orWhere('project_id', $project->id);
                if (Schema::hasColumn('quotations', 'converted_project_id')) {
                    $q->orWhere('converted_project_id', $project->id);
                }
            })
            ->when($quotationId, fn ($q) => $q->where('id', $quotationId))
            ->with('lines')
            ->orderByDesc('id')
            ->get();

        $this->newLine();
        $this->info('=== RELATED QUOTATIONS ===');
        $this->line('Count: '.$quotations->count());
        if ($quotations->isEmpty()) {
            $this->warn('No quotations connected to this customer and/or project.');
        }
        foreach ($quotations as $quotation) {
            $this->line(sprintf(
                '  qtn=#%d %s status=%s outcome=%s approved_at=%s total=%.2f customer_id=%s project_id=%s converted_project_id=%s',
                $quotation->id,
                $quotation->quotation_number,
                $quotation->status,
                $quotation->outcome_status ?: '—',
                $quotation->approved_at?->toDateTimeString() ?: '—',
                (float) $quotation->total_amount,
                $quotation->customer_id,
                $quotation->project_id ?: '—',
                $quotation->converted_project_id ?: '—'
            ));
        }

        $invoices = Invoice::query()
            ->where('organization_id', $customer->organization_id)
            ->where(function ($q) use ($customer, $project, $quotations) {
                $q->where(function ($inner) use ($customer, $project) {
                    $inner->where('customer_id', $customer->id)
                        ->where('project_id', $project->id);
                });
                if ($quotations->isNotEmpty() && Schema::hasColumn('invoices', 'quotation_id')) {
                    $q->orWhereIn('quotation_id', $quotations->pluck('id')->all());
                }
            })
            ->with('lines')
            ->orderBy('id')
            ->get();

        $this->newLine();
        $this->info('=== RELATED INVOICES ===');
        $this->line('Count: '.$invoices->count());
        $hasPosted = false;
        $hasZeroTotal = false;
        $hasMissingJournal = false;
        $hasArMissingCustomer = false;
        $hasUnposted = false;

        if ($invoices->isEmpty()) {
            $this->line('(none)');
        }

        foreach ($invoices as $invoice) {
            $docStatus = Schema::hasColumn('invoices', 'document_status')
                ? ($invoice->document_status ?: '—')
                : 'n/a';
            $isPosted = $this->invoiceLooksPosted($invoice);
            $isUnposted = ! $isPosted && ! in_array($invoice->status, ['cancelled'], true);
            if ($isPosted) {
                $hasPosted = true;
            }
            if ($isUnposted) {
                $hasUnposted = true;
            }
            if ((float) $invoice->total_amount <= 0.0001) {
                $hasZeroTotal = true;
            }

            $this->line(sprintf(
                '  inv=#%d %s status=%s document_status=%s total=%.2f paid=%.2f outstanding=%.2f journal_entry_id=%s quotation_id=%s',
                $invoice->id,
                $invoice->invoice_number,
                $invoice->status,
                $docStatus,
                (float) $invoice->total_amount,
                (float) $invoice->paid_amount,
                (float) $invoice->balance_amount,
                $invoice->journal_entry_id ?: 'none',
                Schema::hasColumn('invoices', 'quotation_id') ? ($invoice->quotation_id ?: 'none') : 'n/a'
            ));

            $this->reportInvoiceLineLinkage($quotations, $invoice);
            $journalReport = $this->reportInvoiceJournal($invoice);
            if ($isPosted && $journalReport['missing_journal']) {
                $hasMissingJournal = true;
            }
            if ($journalReport['ar_missing_customer']) {
                $hasArMissingCustomer = true;
            }
            if ((float) $invoice->total_amount <= 0.0001) {
                $this->warn('    ZERO TOTAL invoice detected.');
            }
        }

        $primaryQuotation = $quotations->first(fn (Quotation $q) => $this->isApprovedOrSold($q))
            ?? $quotations->first();

        $case = $this->classifyCase(
            $primaryQuotation,
            $hasPosted,
            $hasUnposted,
            $hasZeroTotal,
            $hasMissingJournal,
            $hasArMissingCustomer,
            $invoices
        );

        $this->newLine();
        $this->info('=== CLASSIFICATION ===');
        $this->line("Posted invoice exists: ".($hasPosted ? 'yes' : 'no'));
        $this->line('Zero-total invoice exists: '.($hasZeroTotal ? 'yes' : 'no'));
        $this->line('Missing journal on posted path: '.($hasMissingJournal ? 'yes' : 'no'));
        $this->line('AR journal line missing customer_id: '.($hasArMissingCustomer ? 'yes' : 'no'));
        $this->line("CLASSIFICATION: {$case}");
        $this->line($this->caseExplanation($case));
        $this->line('AR = 0 assessment: '.$this->arZeroAssessment($case));
        $this->line('Recommended next action (NOT applied): '.$this->recommendedAction($case));
    }

    /**
     * @param  Collection<int, Quotation>  $quotations
     */
    protected function reportInvoiceLineLinkage(Collection $quotations, Invoice $invoice): void
    {
        $hasQuotationLineFk = Schema::hasColumn('invoice_lines', 'quotation_line_id');
        $linkedQuotation = null;
        if (Schema::hasColumn('invoices', 'quotation_id') && $invoice->quotation_id) {
            $linkedQuotation = $quotations->firstWhere('id', (int) $invoice->quotation_id)
                ?? Quotation::query()->with('lines')->find($invoice->quotation_id);
        }

        if ($linkedQuotation) {
            $this->line("    Invoice.quotation_id links to quotation #{$linkedQuotation->id}: yes");
            $qLineCount = $linkedQuotation->relationLoaded('lines')
                ? $linkedQuotation->lines->count()
                : $linkedQuotation->lines()->count();
            $this->line(sprintf(
                '    Quotation lines=%d; invoice lines=%d; per-line FK quotation_line_id: %s',
                $qLineCount,
                $invoice->lines->count(),
                $hasQuotationLineFk ? 'present' : 'not present in schema'
            ));
            if ($hasQuotationLineFk) {
                $linked = $invoice->lines->filter(fn ($l) => ! empty($l->quotation_line_id))->count();
                $this->line("    Invoice lines with quotation_line_id set: {$linked}/{$invoice->lines->count()}");
            }
        } else {
            $this->warn('    Invoice is not linked via quotation_id to a related quotation (project/customer match only).');
            $this->line(sprintf(
                '    Invoice lines=%d; per-line FK quotation_line_id: %s',
                $invoice->lines->count(),
                $hasQuotationLineFk ? 'present' : 'not present in schema'
            ));
        }
    }

    /**
     * @return array{missing_journal: bool, ar_missing_customer: bool}
     */
    protected function reportInvoiceJournal(Invoice $invoice): array
    {
        $missing = false;
        $arMissingCustomer = false;

        if (! $invoice->journal_entry_id) {
            if ($this->invoiceLooksPosted($invoice)) {
                $this->warn('    Accounting journal: MISSING (posted-looking invoice has no journal_entry_id)');
                $missing = true;
            } else {
                $this->line('    Accounting journal: none (unposted document)');
            }

            return ['missing_journal' => $missing, 'ar_missing_customer' => false];
        }

        if (! Schema::hasTable('journal_entries')) {
            $this->warn('    Accounting journal: journal_entries table missing');

            return ['missing_journal' => true, 'ar_missing_customer' => false];
        }

        $journal = DB::table('journal_entries')->where('id', $invoice->journal_entry_id)->first();
        if (! $journal) {
            $this->warn("    Accounting journal: journal_entry_id={$invoice->journal_entry_id} but row missing");

            return ['missing_journal' => true, 'ar_missing_customer' => false];
        }

        $this->line('    Accounting journal exists: yes (id='.$journal->id.', status='.($journal->status ?? '—').')');

        if (! Schema::hasTable('journal_entry_lines') || ! Schema::hasColumn('journal_entry_lines', 'customer_id')) {
            $this->line('    AR customer_id check: skipped (journal_entry_lines.customer_id not available)');

            return ['missing_journal' => false, 'ar_missing_customer' => false];
        }

        $debitLines = DB::table('journal_entry_lines')
            ->where('journal_entry_id', $journal->id)
            ->where('debit', '>', 0)
            ->get();

        $arCandidates = $debitLines->filter(function ($line) {
            $desc = (string) ($line->description ?? '');

            return stripos($desc, 'receivable') !== false
                || stripos($desc, 'Accounts Receivable') !== false
                || ! empty($line->customer_id);
        });

        if ($arCandidates->isEmpty()) {
            $arCandidates = $debitLines;
        }

        $withCustomer = $arCandidates->filter(fn ($l) => ! empty($l->customer_id));
        $withoutCustomer = $arCandidates->filter(fn ($l) => empty($l->customer_id));

        if ($withoutCustomer->isNotEmpty() && $withCustomer->isEmpty()) {
            $this->warn('    AR journal line customer_id: MISSING on debit/AR candidate line(s)');
            $arMissingCustomer = true;
        } elseif ($withCustomer->isNotEmpty()) {
            $ids = $withCustomer->pluck('customer_id')->unique()->implode(',');
            $this->line("    AR journal line customer_id: {$ids}");
            if ($withCustomer->contains(fn ($l) => (int) $l->customer_id !== (int) $invoice->customer_id)) {
                $this->warn('    AR journal line customer_id does not match invoice.customer_id');
                $arMissingCustomer = true;
            }
        } else {
            $this->warn('    AR journal line customer_id: no debit lines found on journal');
            $arMissingCustomer = true;
        }

        return ['missing_journal' => false, 'ar_missing_customer' => $arMissingCustomer];
    }

    protected function invoiceLooksPosted(Invoice $invoice): bool
    {
        if (! empty($invoice->journal_entry_id)) {
            return true;
        }

        if (Schema::hasColumn('invoices', 'document_status') && $invoice->document_status === 'posted') {
            return true;
        }

        return in_array($invoice->status, ['posted', 'unpaid', 'partial', 'paid', 'overdue'], true);
    }

    protected function isApprovedOrSold(Quotation $quotation): bool
    {
        $approvedStatuses = ['approved', 'accepted', 'won', 'sold'];

        return in_array($quotation->status, $approvedStatuses, true)
            || $quotation->outcome_status === 'sold'
            || $quotation->approved_at !== null;
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    protected function classifyCase(
        ?Quotation $primaryQuotation,
        bool $hasPosted,
        bool $hasUnposted,
        bool $hasZeroTotal,
        bool $hasMissingJournal,
        bool $hasArMissingCustomer,
        Collection $invoices
    ): string {
        if ($hasZeroTotal || $hasMissingJournal || $hasArMissingCustomer) {
            return 'Case C';
        }

        if ($hasPosted) {
            $postedZero = $invoices->contains(fn (Invoice $i) => $this->invoiceLooksPosted($i) && (float) $i->total_amount <= 0.0001);
            if ($postedZero) {
                return 'Case C';
            }

            return $hasUnposted ? 'Case B+posted' : 'Healthy posted';
        }

        if ($hasUnposted) {
            return 'Case B';
        }

        if ($primaryQuotation && $this->isApprovedOrSold($primaryQuotation)) {
            return 'Case A';
        }

        return 'incomplete/broken';
    }

    protected function caseExplanation(string $case): string
    {
        return match ($case) {
            'Case A' => 'Approved or sold deal with no posted invoice: AR = 0 is correct.',
            'Case B' => 'Draft, submitted, approved-unposted, or otherwise unposted invoice exists: AR = 0 remains correct until posting.',
            'Case B+posted' => 'Posted invoices exist and unposted documents also remain. Inspect billing separately from AR.',
            'Case C' => 'Posted path is defective (zero invoice total, missing journal, or AR line without customer ID): AR = 0 may be incorrect and requires controlled remediation.',
            'Healthy posted' => 'Posted invoice(s) exist with linked journal(s).',
            default => 'Customer/project/quotation relationship incomplete or not billable.',
        };
    }

    protected function arZeroAssessment(string $case): string
    {
        return match ($case) {
            'Case A', 'Case B' => 'If posted AR balance is 0, that is EXPECTED / correct for this case.',
            'Case C' => 'If posted AR balance is 0, that is SUSPICIOUS — investigate before any repair.',
            'Healthy posted', 'Case B+posted' => 'AR should reflect posted invoice outstanding balances; zero may or may not be correct depending on payments.',
            default => 'Insufficient relationship to judge AR = 0.',
        };
    }

    protected function recommendedAction(string $case): string
    {
        return match ($case) {
            'Case A' => 'No accounting repair. Create and post a quotation-backed invoice through the normal UI/API when ready. AR stays 0 until post.',
            'Case B' => 'No AR repair. Review the unposted invoice, complete approval workflow if required, then post. Do not backfill historical journals for drafts.',
            'Case C' => 'Do NOT auto-repair. Capture invoice IDs, journal_entry_id, AR line customer_id, and totals; propose a controlled credit/reversal or replacement invoice plan for explicit approval.',
            'Healthy posted' => 'No diagnostic repair indicated for posting integrity.',
            'Case B+posted' => 'Reconcile unposted drafts against remaining commercial value; keep posted journals immutable.',
            default => 'Resolve missing customer/project/quotation links manually after review; do not guess historical links.',
        };
    }

    /**
     * @return array{signed: float, nature: string}
     */
    protected function customerLedgerBalance(Customer $customer): array
    {
        try {
            $ledger = app(CustomerLedgerService::class)->build(
                $customer,
                now()->startOfYear()->toDateString(),
                now()->toDateString()
            );
            $signed = (float) ($ledger['closing_balance'] ?? 0);
            $nature = (string) ($ledger['closing_nature'] ?? ($ledger['closing_label'] ?? '—'));
            if (($ledger['closing_nature'] ?? null) === 'Cr') {
                $signed = -abs($signed);
            } elseif (($ledger['closing_nature'] ?? null) === 'Dr') {
                $signed = abs($signed);
            }

            return ['signed' => round($signed, 4), 'nature' => $nature];
        } catch (\Throwable $e) {
            $ar = round((float) Invoice::query()
                ->where('organization_id', $customer->organization_id)
                ->where('customer_id', $customer->id)
                ->whereNotNull('journal_entry_id')
                ->whereNotIn('status', ['cancelled', 'draft'])
                ->sum('balance_amount'), 4);

            return ['signed' => $ar, 'nature' => 'invoice-balance fallback'];
        }
    }
}
