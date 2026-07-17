<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Services\JournalEntryService;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\ProjectService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationApproval;
use App\Modules\Sales\Models\QuotationItemGroup;
use App\Modules\Sales\Models\QuotationLine;
use App\Modules\Sales\Models\QuotationVersion;
use App\Support\BatteryProductSpecs;
use App\Support\DocumentSequenceService;
use App\Support\QuotationTermsSnapshot;
use App\Support\QuotationValidity;
use App\Support\QuotationVerification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

class QuotationService
{
    public function __construct(
        protected QuotationCalculationService $calculator,
        protected QuotationTemplateService $templates,
        protected InstallationPricingService $installationPricing,
        protected JournalEntryService $journalEntries,
        protected InvoiceService $invoices,
        protected ProjectService $projectService,
        protected CustomerService $customers,
        protected DocumentSequenceService $sequences,
        protected NotificationService $notifications
    ) {}

    public function generateNumber(int $organizationId, ?User $generatedBy = null): string
    {
        return $this->sequences->next(
            $organizationId,
            DocumentSequenceService::TYPE_QUOTATION,
            null,
            $generatedBy
        );
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Quotation::query()
            ->where('organization_id', $organizationId)
            ->with([
                'customer' => fn ($query) => $query->withTrashed(),
                'creator',
            ]);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('quotation_number', 'ilike', "%{$search}%")
                    ->orWhere('title', 'ilike', "%{$search}%")
                    ->orWhere('guest_name', 'ilike', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        $includeArchived = filter_var($filters['include_archived'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $outcome = $filters['outcome_status'] ?? null;

        if ($outcome === 'archived') {
            $query->where('outcome_status', 'archived');
        } elseif ($outcome) {
            $query->where('outcome_status', $outcome);
        } elseif (! $includeArchived) {
            $query->where(function ($q) {
                $q->whereNull('outcome_status')->orWhere('outcome_status', '!=', 'archived');
            });
        }

        if ($customerId = $filters['customer_id'] ?? null) {
            $query->where('customer_id', $customerId);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): Quotation
    {
        return DB::transaction(function () use ($organizationId, $userId, $data) {
            $lines = $data['lines'] ?? [];
            $groups = $data['groups'] ?? [];
            unset($data['lines'], $data['groups']);

            $data = $this->resolveCustomerForCreate($organizationId, $data);
            $data = $this->applyValidityDates($data);
            $data = $this->prepareQuotationPersistence($organizationId, $data);
            $data = $this->normalizeVatSettings($data);

            if (($data['vat_enabled'] ?? true) === false || ($data['vat_type'] ?? null) === 'exempt') {
                $data['vat_enabled'] = false;
                $data['vat_type'] = 'exempt';
                $data['vat_rate'] = 0;
            }

            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            unset($data['quotation_number']);
            $data['verification_code'] = $data['verification_code'] ?? Str::upper(Str::random(12));
            $data['verification_token'] = $data['verification_token'] ?? Str::lower(bin2hex(random_bytes(32)));
            $data['status'] = $data['status'] ?? 'draft';
            $data['revision_number'] = $data['revision_number'] ?? 1;

            if (empty($data['quotation_template_id'])) {
                $defaultTemplate = $this->templates->getDefault($organizationId);
                $data['quotation_template_id'] = $defaultTemplate?->id;
            }

            if (empty($data['terms_snapshot']) && ! empty($data['quotation_terms_id'])) {
                $terms = \App\Modules\Sales\Models\QuotationTerm::query()->find($data['quotation_terms_id']);
                $data['terms_snapshot'] = QuotationTermsSnapshot::capture($terms);
            }

            $lines = $this->mergeInventoryLines($lines);
            $capacityKw = isset($data['capacity_kw']) ? (float) $data['capacity_kw'] : null;
            $lines = $this->installationPricing->applyToLines($lines, $organizationId, $capacityKw);
            $systemWatts = $this->installationPricing->computeSystemWatts($lines, $organizationId, $capacityKw);

            $totals = $this->recalculateFromLines($lines, $data);
            unset($totals['lines']);
            $data = array_merge($data, $totals);
            if ($systemWatts > 0) {
                $data['capacity_kw'] = $systemWatts / 1000;
            }

            $creator = User::query()->find($userId);

            $quotation = null;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $data['quotation_number'] = $this->generateNumber($organizationId, $creator);

                try {
                    $quotation = Quotation::create($data);
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt === 4) {
                        throw $e;
                    }
                }
            }

            if (! $quotation) {
                throw new InvalidArgumentException('Could not allocate a unique quotation number.');
            }

            $this->syncGroupsAndLines($quotation, $groups, $lines);

            $quotation = $this->loadFull($quotation);

            $this->notifications->notifyQuotationCreated(
                $organizationId,
                [
                    'reference' => $quotation->quotation_number,
                    'created_by' => $creator?->name ?? 'Unknown user',
                    'customer' => $quotation->customer?->name ?? $quotation->guest_name ?? 'Walk-in customer',
                    'quotation_value' => 'BDT ' . number_format((float) $quotation->total_amount, 2),
                    'date' => $quotation->created_at?->format('d-M-Y') ?? now()->format('d-M-Y'),
                    'quotation_id' => $quotation->id,
                    'href' => '/sales/quotations/' . $quotation->id,
                ]
            );

            return $quotation;
        });
    }

    public function update(Quotation $quotation, array $data): Quotation
    {
        if (! $quotation->isEditable()) {
            throw new InvalidArgumentException('Only draft or rejected quotations can be updated.');
        }

        return DB::transaction(function () use ($quotation, $data) {
            $lines = $data['lines'] ?? null;
            $groups = $data['groups'] ?? null;
            unset($data['lines'], $data['groups']);

            $data = $this->applyValidityDates(array_merge($quotation->toArray(), $data));
            $data = $this->normalizeVatSettings($data);

            if ($lines !== null) {
                $lines = $this->mergeInventoryLines($lines);
                $capacityKw = isset($data['capacity_kw'])
                    ? (float) $data['capacity_kw']
                    : (float) ($quotation->capacity_kw ?? 0);
                $capacityKw = $capacityKw > 0 ? $capacityKw : null;
                $lines = $this->installationPricing->applyToLines($lines, $quotation->organization_id, $capacityKw);
                $systemWatts = $this->installationPricing->computeSystemWatts($lines, $quotation->organization_id, $capacityKw);
                $totals = $this->recalculateFromLines($lines, $data);
                unset($totals['lines']);
                $data = array_merge($data, $totals);
                if ($systemWatts > 0) {
                    $data['capacity_kw'] = $systemWatts / 1000;
                }
            }

            if (array_key_exists('quotation_terms_id', $data) || empty($quotation->terms_snapshot)) {
                $termsId = $data['quotation_terms_id'] ?? $quotation->quotation_terms_id;
                if ($termsId) {
                    $terms = \App\Modules\Sales\Models\QuotationTerm::query()->find($termsId);
                    $data['terms_snapshot'] = QuotationTermsSnapshot::capture($terms);
                }
            }

            // Invalidate cached checksum so next download regenerates and supersedes the issued PDF.
            // Keep issued_pdf_* so existing QR links remain resolvable until the new PDF is issued.
            $data['content_checksum'] = null;

            $quotation->update($data);

            if ($lines !== null) {
                $this->syncGroupsAndLines($quotation, $groups ?? [], $lines);
            }

            return $this->loadFull($quotation->fresh());
        });
    }

    public function delete(Quotation $quotation): void
    {
        if (! in_array($quotation->status, ['draft', 'rejected'], true)) {
            throw new InvalidArgumentException('Only draft or rejected quotations can be deleted.');
        }

        $quotation->delete();
    }

    public function createRevision(Quotation $quotation, int $userId, ?string $changeSummary = null): QuotationVersion
    {
        $quotation = $this->loadFull($quotation);

        $versionNumber = ($quotation->versions()->max('version_number') ?? 0) + 1;

        $snapshot = [
            'quotation' => $quotation->toArray(),
            'lines' => $quotation->lines->toArray(),
            'groups' => $quotation->itemGroups->toArray(),
            'customer' => $quotation->customer?->toArray(),
        ];

        $version = QuotationVersion::create([
            'organization_id' => $quotation->organization_id,
            'quotation_id' => $quotation->id,
            'version_number' => $versionNumber,
            'snapshot' => $snapshot,
            'created_by' => $userId,
            'change_summary' => $changeSummary,
        ]);

        $quotation->update([
            'revision_number' => $quotation->revision_number + 1,
            'content_checksum' => null,
            // Keep issued_pdf_* + verification_token until the new PDF is successfully issued.
        ]);

        return $version->load('creator');
    }

    public function submitForReview(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        if ($quotation->status !== 'draft') {
            throw new InvalidArgumentException('Only draft quotations can be submitted for review.');
        }

        $quotation->update(['status' => 'under_review']);

        $this->recordApproval($quotation, $userId, 'submitted', $comments);

        return $this->loadFull($quotation->fresh());
    }

    public function approve(Quotation $quotation, int $userId, ?string $comments = null, string $level = 'internal'): Quotation
    {
        if (! in_array($quotation->status, ['under_review', 'sent'], true)) {
            throw new InvalidArgumentException('Quotation must be under review or sent to approve.');
        }

        $quotation->update([
            'status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $userId,
            'rejected_at' => null,
        ]);

        $this->recordApproval($quotation, $userId, 'approved', $comments, $level);

        return $this->loadFull($quotation->fresh());
    }

    public function reject(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        if (! in_array($quotation->status, ['under_review', 'sent'], true)) {
            throw new InvalidArgumentException('Quotation must be under review or sent to reject.');
        }

        $quotation->update([
            'status' => 'rejected',
            'rejected_at' => now(),
            'approved_at' => null,
            'approved_by' => null,
        ]);

        $this->recordApproval($quotation, $userId, 'rejected', $comments);

        return $this->loadFull($quotation->fresh());
    }

    public function requestRevision(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        if (! in_array($quotation->status, ['under_review', 'sent', 'approved'], true)) {
            throw new InvalidArgumentException('Quotation cannot be sent back for revision in current status.');
        }

        $quotation->update([
            'status' => 'draft',
            'approved_at' => null,
            'approved_by' => null,
            'rejected_at' => null,
        ]);

        $this->recordApproval($quotation, $userId, 'revision_requested', $comments);

        return $this->loadFull($quotation->fresh());
    }

    public function markSent(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        if (! in_array($quotation->status, ['draft', 'approved', 'under_review'], true)) {
            throw new InvalidArgumentException('Quotation cannot be marked as sent in current status.');
        }

        $quotation->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->recordApproval($quotation, $userId, 'sent', $comments);

        return $this->loadFull($quotation->fresh());
    }

    public function convertToInvoice(
        Quotation $quotation,
        int $userId,
        bool $postJournal = false,
        ?string $dueDate = null
    ): Invoice {
        return $this->invoices->createFromQuotation($quotation, $userId, $postJournal, $dueDate);
    }

    public function convertToProject(Quotation $quotation, int $userId, array $overrides = []): Project
    {
        if ($quotation->converted_project_id) {
            return $this->projectService->loadFull(
                Project::query()->findOrFail($quotation->converted_project_id)
            );
        }

        if (! $quotation->isConvertible() && $quotation->outcome_status !== 'sold') {
            throw new InvalidArgumentException('Only approved or sent quotations can be converted to project.');
        }

        return DB::transaction(function () use ($quotation, $userId, $overrides) {
            $quotation = $this->ensureCustomerForProjectConversion($quotation);
            $project = $this->projectService->createFromQuotation($quotation, $userId, $overrides);

            $quotation->update([
                'project_id' => $project->id,
                'converted_project_id' => $project->id,
                'outcome_status' => 'sold',
                'outcome_at' => now(),
                'outcome_by' => $userId,
            ]);

            $this->recordApproval($quotation, $userId, 'sold');

            return $project;
        });
    }

    public function markPendingDecision(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        if ($quotation->converted_project_id) {
            throw new InvalidArgumentException('Sold quotations cannot be marked pending decision.');
        }

        return DB::transaction(function () use ($quotation, $userId, $comments) {
            $quotation->update([
                'outcome_status' => 'pending_decision',
                'outcome_at' => now(),
                'outcome_by' => $userId,
            ]);

            $this->recordApproval($quotation, $userId, 'pending_decision', $comments);

            return $this->loadFull($quotation->fresh());
        });
    }

    public function markUnsold(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        if ($quotation->converted_project_id) {
            throw new InvalidArgumentException('Sold quotations cannot be marked unsold.');
        }

        return DB::transaction(function () use ($quotation, $userId, $comments) {
            $quotation->update([
                'outcome_status' => 'unsold',
                'outcome_at' => now(),
                'outcome_by' => $userId,
            ]);

            $this->recordApproval($quotation, $userId, 'unsold', $comments);

            return $this->loadFull($quotation->fresh());
        });
    }

    public function markSold(Quotation $quotation, int $userId, array $overrides = []): array
    {
        if ($quotation->converted_project_id) {
            $project = $this->projectService->loadFull(
                Project::query()->findOrFail($quotation->converted_project_id)
            );

            return [
                'quotation' => $this->loadFull($quotation->fresh()),
                'project' => $project,
                'created' => false,
            ];
        }

        if (! in_array($quotation->status, ['approved', 'sent'], true)) {
            throw new InvalidArgumentException('Only approved or sent quotations can be marked as sold.');
        }

        $project = $this->convertToProject($quotation, $userId, $overrides);

        $this->notifications->notifyProjectCreatedFromQuotation(
            $quotation->organization_id,
            [
                'project_id' => $project->id,
                'project_code' => $project->project_code,
                'quotation_number' => $quotation->quotation_number,
                'customer' => $quotation->customer?->name ?? $quotation->guest_name,
                'href' => "/projects/{$project->id}",
            ],
            $userId
        );

        return [
            'quotation' => $this->loadFull($quotation->fresh()),
            'project' => $project,
            'created' => true,
        ];
    }

    public function archive(Quotation $quotation, int $userId, ?string $comments = null): Quotation
    {
        return DB::transaction(function () use ($quotation, $userId, $comments) {
            $quotation->update([
                'outcome_status' => 'archived',
                'outcome_at' => now(),
                'outcome_by' => $userId,
                'archived_at' => now(),
            ]);

            $this->recordApproval($quotation, $userId, 'archived', $comments);

            return $this->loadFull($quotation->fresh());
        });
    }

    public function loadFull(Quotation $quotation): Quotation
    {
        return $quotation->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'lead', 'project', 'template', 'termsSet.clauses',
            'lines.product', 'lines.group', 'itemGroups.lines',
            'versions.creator', 'approvals.user', 'creator', 'approver', 'outcomeByUser',
            'convertedInvoice', 'convertedProject',
        ]);
    }

    protected function syncGroupsAndLines(Quotation $quotation, array $groups, array $lines): void
    {
        $quotation->lines()->forceDelete();
        $quotation->itemGroups()->delete();

        $groupMap = [];

        foreach ($groups as $index => $group) {
            $created = QuotationItemGroup::create([
                'organization_id' => $quotation->organization_id,
                'quotation_id' => $quotation->id,
                'name' => $group['name'],
                'sort_order' => $group['sort_order'] ?? $index,
            ]);
            $groupMap[$group['id'] ?? $group['temp_id'] ?? $index] = $created->id;
        }

        $vatInclusive = (bool) $quotation->vat_inclusive;
        $vatEnabled = (bool) ($quotation->vat_enabled ?? true);
        $defaultVatRate = $vatEnabled ? (float) $quotation->vat_rate : 0.0;

        $totals = $this->calculator->calculateQuotationTotals(
            $lines,
            (float) $quotation->discount_amount,
            $vatInclusive,
            $defaultVatRate,
            $vatEnabled
        );

        foreach ($lines as $index => $line) {
            $calculated = $totals['lines'][$index] ?? $line;
            $groupKey = $line['group_id'] ?? $line['temp_group_id'] ?? null;

            QuotationLine::create([
                'organization_id' => $quotation->organization_id,
                'quotation_id' => $quotation->id,
                'group_id' => $groupKey !== null ? ($groupMap[$groupKey] ?? null) : null,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'sort_order' => $line['sort_order'] ?? $index,
                'item_type' => $line['item_type'] ?? 'product',
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'specifications' => $line['specifications'] ?? null,
                'is_optional' => $line['is_optional'] ?? false,
                'image_path' => $line['image_path'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'unit' => BatteryProductSpecs::resolveQuotationUnit(
                    is_array($line['specifications'] ?? null) ? $line['specifications'] : null,
                    $line['unit'] ?? 'pcs'
                ),
                'unit_price' => $line['unit_price'] ?? 0,
                'discount_amount' => $line['discount_amount'] ?? 0,
                'vat_rate' => $vatEnabled ? ($line['vat_rate'] ?? $quotation->vat_rate) : 0,
                'vat_amount' => $calculated['vat_amount'] ?? 0,
                'line_total' => $calculated['line_total'] ?? 0,
            ]);
        }

        $quotation->update([
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat_amount'],
            'total_amount' => $totals['total_amount'],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float}
     */
    protected function recalculateFromLines(array $lines, array $quotationData): array
    {
        $vatEnabled = (bool) ($quotationData['vat_enabled'] ?? true);
        $vatRate = $vatEnabled ? (float) ($quotationData['vat_rate'] ?? 15) : 0.0;

        return $this->calculator->calculateQuotationTotals(
            $lines,
            (float) ($quotationData['discount_amount'] ?? 0),
            (bool) ($quotationData['vat_inclusive'] ?? false),
            $vatRate,
            $vatEnabled
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function resolveCustomerForCreate(int $organizationId, array $data): array
    {
        $saveToCrm = $this->shouldSaveGuestToCrm($data);
        unset($data['save_to_crm']);

        if (! empty($data['customer_id'])) {
            $customer = Customer::query()
                ->where('organization_id', $organizationId)
                ->find($data['customer_id']);

            if (! $customer) {
                throw new InvalidArgumentException('Selected customer was not found in your organization.');
            }

            $data['is_guest_customer'] = false;

            return $data;
        }

        if (empty($data['guest_name'])) {
            throw new InvalidArgumentException('Select an existing customer or enter a guest customer name.');
        }

        if ($saveToCrm) {
            $customer = $this->customers->create($organizationId, [
                'name' => $data['guest_name'],
                'contact_person' => $data['contact_person'] ?? $data['guest_name'],
                'email' => $data['guest_email'] ?? null,
                'phone' => $data['guest_phone'] ?? null,
                'billing_address' => $data['guest_address'] ?? null,
                'customer_type' => 'commercial',
                'status' => 'prospect',
            ]);
            $data['customer_id'] = $customer->id;
            $data['is_guest_customer'] = false;

            return $data;
        }

        $data['customer_id'] = null;
        $data['is_guest_customer'] = true;

        return $data;
    }

    protected function shouldSaveGuestToCrm(array $data): bool
    {
        return filter_var($data['save_to_crm'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareQuotationPersistence(int $organizationId, array $data): array
    {
        unset($data['save_to_crm']);

        $data['currency'] = $data['currency'] ?? 'BDT';
        $data['vat_type'] = $data['vat_type'] ?? 'standard';
        $data['vat_rate'] = $data['vat_rate'] ?? 15;
        $data['vat_enabled'] = array_key_exists('vat_enabled', $data)
            ? filter_var($data['vat_enabled'], FILTER_VALIDATE_BOOLEAN)
            : true;
        $data['vat_inclusive'] = filter_var($data['vat_inclusive'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['discount_amount'] = (float) ($data['discount_amount'] ?? 0);

        if (empty($data['quotation_terms_id'])) {
            $defaultTerms = app(QuotationTermsService::class)->getDefault($organizationId);
            if ($defaultTerms) {
                $data['quotation_terms_id'] = $defaultTerms->id;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeVatSettings(array $data): array
    {
        $vatEnabled = filter_var($data['vat_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (! $vatEnabled || ($data['vat_type'] ?? null) === 'exempt') {
            $data['vat_enabled'] = false;
            $data['vat_type'] = 'exempt';
            $data['vat_rate'] = 0;

            return $data;
        }

        $data['vat_enabled'] = true;
        $data['vat_type'] = $data['vat_type'] ?? 'standard';
        $data['vat_rate'] = (float) ($data['vat_rate'] ?? 15);

        return $data;
    }

    public function displayCustomerName(Quotation $quotation): string
    {
        return $quotation->customer?->name
            ?? $quotation->guest_name
            ?? 'Valued Customer';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyValidityDates(array $data): array
    {
        $days = QuotationValidity::normalize(isset($data['validity_days']) ? (int) $data['validity_days'] : null);
        $data['validity_days'] = $days;

        if (! empty($data['quotation_date'])) {
            $data['valid_until'] = \Carbon\Carbon::parse($data['quotation_date'])
                ->addDays($days)
                ->format('Y-m-d');
        }

        return $data;
    }

    /**
     * Merge duplicate inventory-linked lines by product_id.
     * Custom/manual lines without product_id remain separate.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function mergeInventoryLines(array $lines): array
    {
        $merged = [];
        $indexByProduct = [];

        foreach ($lines as $line) {
            $productId = $line['product_id'] ?? null;
            if (! $productId || ($line['item_type'] ?? 'product') === 'custom') {
                $merged[] = $line;
                continue;
            }

            $specs = $line['specifications'] ?? [];
            $isPerWatt = is_array($specs)
                && (($specs['pricing_mode'] ?? null) === 'per_watt_tiered');

            if (isset($indexByProduct[$productId])) {
                $existingIndex = $indexByProduct[$productId];
                $existing = $merged[$existingIndex];

                if ($isPerWatt) {
                    $merged[$existingIndex] = array_merge($existing, $line, [
                        'quantity' => $existing['quantity'] ?? 1,
                    ]);
                } else {
                    $merged[$existingIndex] = array_merge($existing, [
                        'quantity' => (float) ($existing['quantity'] ?? 0) + (float) ($line['quantity'] ?? 1),
                        'discount_amount' => (float) ($existing['discount_amount'] ?? 0) + (float) ($line['discount_amount'] ?? 0),
                    ]);
                }

                continue;
            }

            $indexByProduct[$productId] = count($merged);
            $merged[] = $line;
        }

        return $merged;
    }

    protected function ensureCustomerForProjectConversion(Quotation $quotation): Quotation
    {
        if ($quotation->customer_id) {
            return $quotation;
        }

        $guestName = trim((string) ($quotation->guest_name ?? ''));
        if ($guestName === '') {
            throw new InvalidArgumentException(
                'Link a customer or enter guest details before marking this quotation as sold.'
            );
        }

        $customer = $this->customers->create($quotation->organization_id, [
            'name' => $guestName,
            'contact_person' => $quotation->contact_person ?? $guestName,
            'email' => $quotation->guest_email,
            'phone' => $quotation->guest_phone,
            'billing_address' => $quotation->guest_address,
            'site_address' => $quotation->project_location ?? $quotation->guest_address,
            'customer_type' => 'commercial',
            'status' => 'active',
        ]);

        $quotation->update([
            'customer_id' => $customer->id,
            'is_guest_customer' => false,
        ]);

        return $quotation->fresh(['customer']);
    }

    protected function recordApproval(
        Quotation $quotation,
        int $userId,
        string $action,
        ?string $comments = null,
        string $level = 'internal'
    ): QuotationApproval {
        return QuotationApproval::create([
            'organization_id' => $quotation->organization_id,
            'quotation_id' => $quotation->id,
            'user_id' => $userId,
            'action' => $action,
            'approval_level' => $level,
            'comments' => $comments,
        ]);
    }
}
