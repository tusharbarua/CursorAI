<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Services\JournalEntryService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Services\ProjectService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\QuotationApproval;
use App\Modules\Sales\Models\QuotationItemGroup;
use App\Modules\Sales\Models\QuotationLine;
use App\Modules\Sales\Models\QuotationVersion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class QuotationService
{
    public function __construct(
        protected QuotationCalculationService $calculator,
        protected QuotationTemplateService $templates,
        protected JournalEntryService $journalEntries,
        protected InvoiceService $invoices,
        protected ProjectService $projectService
    ) {}

    public function generateNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "QT-{$year}-";

        $last = Quotation::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('quotation_number', 'like', "{$prefix}%")
            ->orderByDesc('quotation_number')
            ->value('quotation_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Quotation::query()
            ->where('organization_id', $organizationId)
            ->with(['customer', 'creator']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('quotation_number', 'ilike', "%{$search}%")
                    ->orWhere('title', 'ilike', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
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

            $data['organization_id'] = $organizationId;
            $data['created_by'] = $userId;
            $data['quotation_number'] = $data['quotation_number'] ?? $this->generateNumber($organizationId);
            $data['verification_code'] = $data['verification_code'] ?? Str::upper(Str::random(12));
            $data['status'] = $data['status'] ?? 'draft';
            $data['revision_number'] = $data['revision_number'] ?? 1;

            if (empty($data['quotation_template_id'])) {
                $defaultTemplate = $this->templates->getDefault($organizationId);
                $data['quotation_template_id'] = $defaultTemplate?->id;
            }

            $totals = $this->recalculateFromLines($lines, $data);
            $data = array_merge($data, $totals);

            $quotation = Quotation::create($data);

            $this->syncGroupsAndLines($quotation, $groups, $lines);

            return $this->loadFull($quotation);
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

            if ($lines !== null) {
                $totals = $this->recalculateFromLines($lines, array_merge($quotation->toArray(), $data));
                $data = array_merge($data, $totals);
            }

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
        if (! $quotation->isConvertible()) {
            throw new InvalidArgumentException('Only approved or sent quotations can be converted to project.');
        }

        if ($quotation->converted_project_id) {
            throw new InvalidArgumentException('Quotation has already been converted to a project.');
        }

        return DB::transaction(function () use ($quotation, $userId, $overrides) {
            $project = $this->projectService->createFromQuotation($quotation, $userId, $overrides);

            $quotation->update([
                'project_id' => $project->id,
                'converted_project_id' => $project->id,
            ]);

            return $project;
        });
    }

    public function loadFull(Quotation $quotation): Quotation
    {
        return $quotation->load([
            'customer', 'lead', 'project', 'template', 'termsSet.clauses',
            'lines.product', 'lines.group', 'itemGroups.lines',
            'versions.creator', 'approvals.user', 'creator', 'approver',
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
        $totals = $this->calculator->calculateQuotationTotals(
            $lines,
            (float) $quotation->discount_amount,
            $vatInclusive,
            (float) $quotation->vat_rate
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
                'unit' => $line['unit'] ?? 'pcs',
                'unit_price' => $line['unit_price'] ?? 0,
                'discount_amount' => $line['discount_amount'] ?? 0,
                'vat_rate' => $line['vat_rate'] ?? $quotation->vat_rate,
                'vat_amount' => $calculated['vat_amount'] ?? 0,
                'line_total' => $calculated['line_total'] ?? 0,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{subtotal: float, vat_amount: float, total_amount: float}
     */
    protected function recalculateFromLines(array $lines, array $quotationData): array
    {
        return $this->calculator->calculateQuotationTotals(
            $lines,
            (float) ($quotationData['discount_amount'] ?? 0),
            (bool) ($quotationData['vat_inclusive'] ?? false),
            (float) ($quotationData['vat_rate'] ?? 15)
        );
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
