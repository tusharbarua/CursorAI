<?php

namespace App\Console\Commands;

use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\QuotationBillingService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only diagnosis of quotation billing vs invoices and AR journals.
 * Resolves customer and project independently (names are not assumed equal).
 */
class DiagnoseQuotationBillingCommand extends Command
{
    protected $signature = 'invoices:diagnose-quotation-billing
                            {--organization= : Limit to organization ID}
                            {--customer= : Limit to customer ID}
                            {--customer-name= : Customer name (exact or partial, case-insensitive)}
                            {--project= : Limit to project ID}
                            {--project-name= : Project name (exact or partial, case-insensitive)}
                            {--quotation= : Limit to quotation ID}';

    protected $description = 'Report quotation contract/invoiced/unbilled values and invoice-AR inconsistencies (read-only)';

    public function handle(QuotationBillingService $billing): int
    {
        if (! Schema::hasTable('quotations') || ! Schema::hasTable('invoices')) {
            $this->error('Required tables missing.');

            return self::FAILURE;
        }

        $this->info('Quotation billing diagnosis (read-only)');
        $this->newLine();

        $orgId = $this->option('organization') ? (int) $this->option('organization') : null;
        $customerId = $this->option('customer') ? (int) $this->option('customer') : null;
        $projectId = $this->option('project') ? (int) $this->option('project') : null;
        $quotationId = $this->option('quotation') ? (int) $this->option('quotation') : null;
        $customerName = trim((string) ($this->option('customer-name') ?? ''));
        $projectName = trim((string) ($this->option('project-name') ?? ''));

        $customers = $this->resolveCustomers($orgId, $customerId, $customerName);
        if ($customerName !== '' && $customers->isEmpty()) {
            $this->warn("No customer matched --customer-name=\"{$customerName}\".");
        }

        if ($customers->isNotEmpty() || $customerName !== '' || $projectName !== '' || $projectId || $quotationId) {
            $this->diagnoseRelationships($billing, $customers, $orgId, $projectId, $projectName, $quotationId);
        } else {
            $this->diagnoseGlobalSample($billing, $orgId);
        }

        $this->diagnoseAnomalies($orgId, $customerId ?? $customers->first()?->id, $projectId, $quotationId);

        $this->newLine();
        $this->info('Diagnosis complete. No data was modified.');

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Customer>
     */
    protected function resolveCustomers(?int $orgId, ?int $customerId, string $customerName): Collection
    {
        if ($customerId) {
            return Customer::query()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->where('id', $customerId)
                ->get();
        }

        if ($customerName === '') {
            return collect();
        }

        $normalized = mb_strtolower(preg_replace('/\s+/', ' ', $customerName) ?? $customerName);

        return Customer::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(function ($q) use ($normalized, $customerName) {
                $like = '%'.$normalized.'%';
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like]);
                foreach (['company_name', 'institution_name', 'legal_name', 'display_name'] as $col) {
                    if (Schema::hasColumn('customers', $col)) {
                        $q->orWhereRaw("LOWER({$col}) LIKE ?", [$like]);
                    }
                }
                $q->orWhereRaw("LOWER(REPLACE(name, ' ', '')) LIKE ?", ['%'.str_replace(' ', '', $normalized).'%']);
            })
            ->orderBy('id')
            ->limit(25)
            ->get();
    }

    /**
     * @param  Collection<int, Customer>  $customers
     */
    protected function diagnoseRelationships(
        QuotationBillingService $billing,
        Collection $customers,
        ?int $orgId,
        ?int $projectId,
        string $projectName,
        ?int $quotationId
    ): void {
        if ($customers->isEmpty() && ($projectId || $projectName !== '' || $quotationId)) {
            $this->line('No customer filter matched; resolving via project/quotation only.');
            $projects = $this->resolveProjects(null, $orgId, $projectId, $projectName);
            foreach ($projects as $project) {
                $customer = Customer::query()->find($project->customer_id);
                if ($customer) {
                    $this->reportCustomerProjectCase($billing, $customer, collect([$project]), $quotationId);
                } else {
                    $this->warn("Project {$project->id} has no resolvable customer.");
                }
            }

            return;
        }

        foreach ($customers as $customer) {
            $projects = $this->resolveProjects((int) $customer->id, $orgId, $projectId, $projectName);
            if ($projectName !== '' && $projects->isEmpty()) {
                $this->warn("Customer #{$customer->id} \"{$customer->name}\" has no project matching --project-name=\"{$projectName}\".");
                $all = Project::query()->where('customer_id', $customer->id)->limit(20)->get(['id', 'name', 'status']);
                $this->line('  Related projects for this customer:');
                foreach ($all as $p) {
                    $this->line("    #{$p->id} {$p->name} [{$p->status}]");
                }
            }
            $this->reportCustomerProjectCase($billing, $customer, $projects, $quotationId);
        }
    }

    /**
     * @return Collection<int, Project>
     */
    protected function resolveProjects(?int $customerId, ?int $orgId, ?int $projectId, string $projectName): Collection
    {
        $query = Project::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId));

        if ($projectId) {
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

        if ($customerId) {
            return $query->orderBy('id')->limit(50)->get();
        }

        return collect();
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    protected function reportCustomerProjectCase(
        QuotationBillingService $billing,
        Customer $customer,
        Collection $projects,
        ?int $quotationId
    ): void {
        $overview = $billing->customerBillingOverview((int) $customer->organization_id, (int) $customer->id);

        $this->newLine();
        $this->info('=== CUSTOMER ===');
        $this->line("ID: {$customer->id}");
        $this->line("Name: {$customer->name}");
        $this->line('Institution/legal: '.$this->customerInstitution($customer));
        $this->line("Organization ID: {$customer->organization_id}");
        $this->line('Posted AR balance: '.number_format((float) $overview['accounting']['accounts_receivable'], 2, '.', ','));
        $this->line('Customer advance balance: '.number_format((float) $overview['accounting']['customer_advance'], 2, '.', ','));

        if ($projects->isEmpty()) {
            $this->warn('No matching project under this customer for the given filters.');
            $this->line('CLASSIFICATION: incomplete/broken relationship (customer found, project missing)');

            return;
        }

        foreach ($projects as $project) {
            $this->newLine();
            $this->info('=== PROJECT ===');
            $this->line("ID: {$project->id}");
            $this->line("Name: {$project->name}");
            $this->line("Customer ID: {$project->customer_id}");
            $this->line('Status: '.($project->status ?? '—'));
            $this->line('Sold/won: '.$this->projectSoldLabel($project));
            $deal = $this->projectDealValue($project);
            $this->line('Contract/deal value: '.($deal !== null ? number_format($deal, 2, '.', ',') : 'n/a'));

            $quotations = Quotation::query()
                ->where('organization_id', $customer->organization_id)
                ->where('customer_id', $customer->id)
                ->where(function ($q) use ($project) {
                    $q->where('project_id', $project->id)
                        ->orWhere('converted_project_id', $project->id);
                })
                ->when($quotationId, fn ($q) => $q->where('id', $quotationId))
                ->with(['project', 'convertedProject'])
                ->orderByDesc('id')
                ->get();

            if ($quotations->isEmpty()) {
                $this->warn('No quotation linked to this customer+project.');
                $this->line('CLASSIFICATION: incomplete/broken relationship (project found, quotation missing)');
                $this->reportInvoicesForProject($customer, $project);

                continue;
            }

            foreach ($quotations as $quotation) {
                $this->reportQuotationCase($billing, $customer, $project, $quotation);
            }
        }
    }

    protected function reportQuotationCase(
        QuotationBillingService $billing,
        Customer $customer,
        Project $project,
        Quotation $quotation
    ): void {
        $summary = $billing->billingSummary($quotation);
        $versionId = $billing->latestVersionId($quotation);

        $this->newLine();
        $this->info('=== QUOTATION ===');
        $this->line("ID: {$quotation->id}");
        $this->line('Reference: '.$quotation->quotation_number);
        $this->line('Title: '.($quotation->title ?: '—'));
        $this->line("Project ID: ".($quotation->project_id ?? $quotation->converted_project_id ?? '—'));
        $this->line("Customer ID: {$quotation->customer_id}");
        $this->line('Status: '.$quotation->status);
        $this->line('Outcome: '.($quotation->outcome_status ?: '—'));
        $this->line('Approved at: '.($quotation->approved_at?->toDateTimeString() ?: '—'));
        $this->line('Approved/issued version ID: '.($versionId ?: '—'));
        $this->line('Approved total: '.number_format((float) $summary['contract_value'], 2, '.', ','));
        $this->line('VAT enabled: '.((bool) ($quotation->vat_enabled ?? true) ? 'yes' : 'no'));
        $this->line('VAT inclusive: '.((bool) $quotation->vat_inclusive ? 'yes' : 'no'));
        $this->line('VAT rate: '.(float) $quotation->vat_rate);
        $this->line('Revoked: '.($quotation->verification_revoked_at ? 'yes @ '.$quotation->verification_revoked_at : 'no'));
        $this->line('Superseded: '.($quotation->superseded_at ? 'yes @ '.$quotation->superseded_at : 'no'));
        $this->line('Cancelled: '.(in_array($quotation->status, ['cancelled'], true) ? 'yes' : 'no'));

        $invoices = Invoice::query()
            ->where('organization_id', $customer->organization_id)
            ->where(function ($q) use ($quotation, $project, $customer) {
                $q->where('quotation_id', $quotation->id)
                    ->orWhere(function ($inner) use ($project, $customer) {
                        $inner->where('customer_id', $customer->id)
                            ->where('project_id', $project->id);
                    });
            })
            ->orderBy('id')
            ->get();

        $draft = $invoices->filter(fn (Invoice $i) => ($i->document_status ?? $i->status) === 'draft' && ! $i->journal_entry_id);
        $submitted = $invoices->filter(fn (Invoice $i) => ($i->document_status ?? '') === 'submitted' && ! $i->journal_entry_id);
        $approvedUnposted = $invoices->filter(fn (Invoice $i) => ($i->document_status ?? '') === 'approved' && ! $i->journal_entry_id);
        $posted = $invoices->filter(fn (Invoice $i) => $i->journal_entry_id || ($i->document_status ?? '') === 'posted' || in_array($i->status, ['posted', 'unpaid', 'partial', 'paid', 'overdue'], true));

        $draftTotal = round((float) $draft->sum('total_amount'), 4);
        $submittedTotal = round((float) $submitted->sum('total_amount'), 4);
        $approvedUnpostedTotal = round((float) $approvedUnposted->sum('total_amount'), 4);
        $postedTotal = (float) $summary['posted_invoiced'];
        $creditTotal = (float) $summary['credit_notes'];
        $remaining = (float) $summary['remaining_billable'];

        $this->newLine();
        $this->info('=== BILLING ===');
        $this->line('Draft invoice total: '.number_format($draftTotal, 2, '.', ','));
        $this->line('Submitted invoice total: '.number_format($submittedTotal, 2, '.', ','));
        $this->line('Approved unposted invoice total: '.number_format($approvedUnpostedTotal, 2, '.', ','));
        $this->line('Posted invoice total: '.number_format($postedTotal, 2, '.', ','));
        $this->line('Credit-note total: '.number_format($creditTotal, 2, '.', ','));
        $this->line('Remaining billable: '.number_format($remaining, 2, '.', ','));
        $this->line('Fully invoiced: '.($remaining <= 0.0001 ? 'yes' : 'no'));

        $this->newLine();
        $this->info('=== INVOICES ===');
        if ($invoices->isEmpty()) {
            $this->line('(none)');
        }
        foreach ($invoices as $invoice) {
            $this->line(sprintf(
                '  #%d %s doc=%s pay=%s status=%s total=%.2f journal=%s quotation_id=%s',
                $invoice->id,
                $invoice->invoice_number,
                $invoice->document_status ?? '—',
                $invoice->payment_status ?? '—',
                $invoice->status,
                (float) $invoice->total_amount,
                $invoice->journal_entry_id ?: 'none',
                $invoice->quotation_id ?: 'none'
            ));
            $this->reportInvoiceAccounting($invoice);
        }

        $case = $this->classifyCase($posted, $draft->merge($submitted)->merge($approvedUnposted), $postedTotal);
        $this->newLine();
        $this->info("CLASSIFICATION: {$case}");
        $this->line($this->caseExplanation($case));
    }

    protected function reportInvoicesForProject(Customer $customer, Project $project): void
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->where('project_id', $project->id)
            ->orderBy('id')
            ->get();
        $this->line('Related invoices by customer+project: '.$invoices->count());
        foreach ($invoices as $invoice) {
            $this->line("  #{$invoice->id} {$invoice->invoice_number} total={$invoice->total_amount} journal=".($invoice->journal_entry_id ?: 'none'));
        }
    }

    protected function reportInvoiceAccounting(Invoice $invoice): void
    {
        if (! $invoice->journal_entry_id || ! Schema::hasTable('journal_entries')) {
            $this->line('    Accounting: no journal linked');

            return;
        }

        $journal = DB::table('journal_entries')->where('id', $invoice->journal_entry_id)->first();
        if (! $journal) {
            $this->line('    Accounting: journal_entry_id set but journal row missing');

            return;
        }

        $lines = Schema::hasTable('journal_entry_lines')
            ? DB::table('journal_entry_lines')->where('journal_entry_id', $journal->id)->get()
            : collect();

        $arDebit = (float) $lines->filter(fn ($l) => (float) $l->debit > 0 && (
            stripos((string) ($l->description ?? ''), 'receivable') !== false
            || (isset($l->customer_id) && $l->customer_id)
        ))->sum('debit');
        $revenueCredit = (float) $lines->filter(fn ($l) => (float) $l->credit > 0 && stripos((string) ($l->description ?? ''), 'revenue') !== false)->sum('credit');
        $vatCredit = (float) $lines->filter(fn ($l) => (float) $l->credit > 0 && stripos((string) ($l->description ?? ''), 'vat') !== false)->sum('credit');
        $arCustomerIds = $lines->filter(fn ($l) => (float) $l->debit > 0)->pluck('customer_id')->filter()->unique()->values()->all();
        $projectIds = $lines->pluck('project_id')->filter()->unique()->values()->all();

        $this->line('    Journal ID: '.$journal->id.' status='.($journal->status ?? '—'));
        $this->line('    AR journal amount (heuristic): '.number_format($arDebit, 2, '.', ','));
        $this->line('    Revenue amount (heuristic): '.number_format($revenueCredit, 2, '.', ','));
        $this->line('    Output VAT amount (heuristic): '.number_format($vatCredit, 2, '.', ','));
        $this->line('    Customer ID on AR lines: '.(empty($arCustomerIds) ? 'MISSING' : implode(',', $arCustomerIds)));
        $this->line('    Project ID on journal lines: '.(empty($projectIds) ? '—' : implode(',', $projectIds)));
        $this->line('    Source linkage: invoice.journal_entry_id='.$invoice->journal_entry_id);
    }

    /**
     * @param  Collection<int, Invoice>  $posted
     * @param  Collection<int, Invoice>  $unposted
     */
    protected function classifyCase(Collection $posted, Collection $unposted, float $postedTotal): string
    {
        if ($posted->isEmpty() && $unposted->isEmpty()) {
            return 'Case A';
        }

        if ($posted->isEmpty() && $unposted->isNotEmpty()) {
            return 'Case B';
        }

        $hasPostedZero = $posted->contains(fn (Invoice $i) => (float) $i->total_amount <= 0.0001);
        $missingJournal = $posted->contains(fn (Invoice $i) => empty($i->journal_entry_id));
        if ($hasPostedZero || $missingJournal || $postedTotal <= 0.0001) {
            return 'Case C';
        }

        foreach ($posted as $invoice) {
            if (! $invoice->journal_entry_id || ! Schema::hasTable('journal_entry_lines')) {
                continue;
            }
            $arWithoutCustomer = DB::table('journal_entry_lines')
                ->where('journal_entry_id', $invoice->journal_entry_id)
                ->where('debit', '>', 0)
                ->whereNull('customer_id')
                ->where(function ($q) {
                    $q->where('description', 'ilike', '%receivable%')
                        ->orWhere('description', 'ilike', '%Accounts Receivable%');
                })
                ->exists();
            if ($arWithoutCustomer) {
                return 'Case C';
            }
        }

        if ($unposted->isNotEmpty()) {
            return 'Case B+posted'; // unposted docs remain while posted invoices also exist
        }

        return 'Healthy posted';
    }

    protected function caseExplanation(string $case): string
    {
        return match ($case) {
            'Case A' => 'Approved/sold commercial backlog with no posted invoice. AR correctly remains 0.',
            'Case B' => 'Unposted invoice document(s) exist. AR correctly remains 0 until post.',
            'Case B+posted' => 'Posted invoices exist and unposted documents also remain. Inspect billing separately from AR.',
            'Case C' => 'Posted invoice path looks defective (zero amount, missing journal, or AR line without customer). Prepare controlled remediation — do not auto-repair.',
            'Healthy posted' => 'Posted invoice(s) exist with linked journals. Commercial backlog may still have remaining billable value.',
            default => 'Relationship incomplete or broken.',
        };
    }

    protected function diagnoseGlobalSample(QuotationBillingService $billing, ?int $orgId): void
    {
        $quotations = Quotation::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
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
    }

    protected function diagnoseAnomalies(?int $orgId, ?int $customerId, ?int $projectId, ?int $quotationId): void
    {
        $this->newLine();
        $this->info('=== ANOMALIES ===');

        $postedNoJournal = Invoice::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->when($quotationId, fn ($q) => $q->where('quotation_id', $quotationId))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->where(function ($q) {
                $q->where('document_status', 'posted')
                    ->orWhereIn('status', ['posted', 'unpaid', 'partial', 'paid', 'overdue']);
            })
            ->whereNull('journal_entry_id')
            ->limit(50)
            ->get(['id', 'invoice_number', 'total_amount']);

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
            ->get(['id', 'invoice_number']);
        $this->line('Posted invoices with zero amount: '.$zeroPosted->count());
    }

    protected function customerInstitution(Customer $customer): string
    {
        foreach (['company_name', 'institution_name', 'legal_name', 'display_name'] as $col) {
            if (isset($customer->{$col}) && filled($customer->{$col})) {
                return (string) $customer->{$col};
            }
        }

        return $customer->name;
    }

    protected function projectSoldLabel(Project $project): string
    {
        foreach (['deal_status', 'outcome_status', 'sales_status', 'won_status'] as $col) {
            if (isset($project->{$col}) && filled($project->{$col})) {
                return (string) $project->{$col};
            }
        }

        return $project->status ?? '—';
    }

    protected function projectDealValue(Project $project): ?float
    {
        foreach (['contract_value', 'deal_value', 'sold_value', 'project_value'] as $col) {
            if (isset($project->{$col}) && is_numeric($project->{$col})) {
                return (float) $project->{$col};
            }
        }

        return null;
    }
}
