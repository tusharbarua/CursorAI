<?php

namespace App\Modules\Projects\Services;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Services\AccountMappingService;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseAttachment;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Models\ProjectExpenseLine;
use App\Modules\Projects\Models\ProjectExpenseNote;
use App\Modules\Projects\Models\ProjectExpenseReport;
use App\Modules\Projects\Models\ProjectProgressEntry;
use App\Modules\Projects\Models\ProjectReceivedEntry;
use App\Support\DocumentSequenceService;
use App\Support\ProjectExpenseAuthorization;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProjectExpenseTrackingService
{
    public function __construct(
        protected ProjectExpenseFileService $files,
        protected DocumentSequenceService $sequences,
        protected AccountingPostingService $posting,
        protected AccountMappingService $mappings
    ) {}

    public function dashboard(Project $project, array $filters = []): array
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        $expenseQuery = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->whereIn('status', ['submitted', 'verified']);

        $verifiedQuery = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->where('status', 'verified');

        $receivedQuery = ProjectReceivedEntry::query()->where('project_id', $project->id);

        if ($from) {
            $expenseQuery->whereDate('entry_date', '>=', $from);
            $verifiedQuery->whereDate('entry_date', '>=', $from);
            $receivedQuery->whereDate('entry_date', '>=', $from);
        }
        if ($to) {
            $expenseQuery->whereDate('entry_date', '<=', $to);
            $verifiedQuery->whereDate('entry_date', '<=', $to);
            $receivedQuery->whereDate('entry_date', '<=', $to);
        }

        $totalExpense = (float) $expenseQuery->sum('total_amount');
        $verifiedExpense = (float) $verifiedQuery->sum('total_amount');
        $totalReceived = (float) $receivedQuery->sum('amount');

        $dates = $this->uniqueWorkingDates($project);
        $manpower = $this->manpowerStats($project, $from, $to);
        $latestProgress = ProjectProgressEntry::query()
            ->where('project_id', $project->id)
            ->orderByDesc('entry_date')
            ->value('progress_percent') ?? 0;

        $outstanding = max(0, $totalExpense - $totalReceived);
        $overflow = max(0, $totalReceived - $totalExpense);

        $lastEntry = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->with(['creator', 'updater'])
            ->latest('updated_at')
            ->first();

        $notes = ProjectExpenseNote::query()
            ->where('project_id', $project->id)
            ->with(['creator', 'updater'])
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get();

        $today = now()->toDateString();
        $todayExpense = (float) ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->whereDate('entry_date', $today)
            ->whereIn('status', ['submitted', 'verified'])
            ->sum('total_amount');
        $todayReceived = (float) ProjectReceivedEntry::query()
            ->where('project_id', $project->id)
            ->whereDate('entry_date', $today)
            ->sum('amount');

        return [
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'project_code' => $project->project_code,
                'customer_name' => $project->customer?->name,
                'location' => $project->site_address,
                'status' => $project->status,
            ],
            'days_worked' => $dates->count(),
            'manpower_total_entries' => $manpower['total_entries'],
            'manpower_unique_names' => $manpower['unique_names'],
            'total_expense' => $totalExpense,
            'total_verified_expense' => $verifiedExpense,
            'total_received' => $totalReceived,
            'outstanding_payment' => $outstanding,
            'overflow_payment' => $overflow,
            'work_completion_status' => (int) $latestProgress,
            'last_updated_by' => $lastEntry?->updater?->name ?? $lastEntry?->creator?->name,
            'last_updated_at' => $lastEntry?->updated_at?->toIso8601String(),
            'today_expense' => $todayExpense,
            'today_received' => $todayReceived,
            'sticky_notes' => $notes,
        ];
    }

    public function dailyTable(Project $project, array $filters = []): Collection
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $dates = $this->uniqueWorkingDates($project, $from, $to);

        if ($dates->isEmpty()) {
            return collect();
        }

        $expenseTotals = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->whereIn('status', ['submitted', 'verified'])
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->selectRaw('entry_date, SUM(total_amount) as total')
            ->groupBy('entry_date')
            ->pluck('total', 'entry_date');

        $receivedTotals = ProjectReceivedEntry::query()
            ->where('project_id', $project->id)
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->selectRaw('entry_date, SUM(amount) as total')
            ->groupBy('entry_date')
            ->pluck('total', 'entry_date');

        $progressEntries = ProjectProgressEntry::query()
            ->where('project_id', $project->id)
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->get()
            ->keyBy(fn (ProjectProgressEntry $entry) => Carbon::parse($entry->entry_date)->toDateString());

        $day = 1;
        $previousProgress = 0;

        return $dates->map(function (string $date) use ($expenseTotals, $receivedTotals, $progressEntries, &$day, &$previousProgress) {
            $progress = $progressEntries->get($date);
            $progressPercent = (int) ($progress?->progress_percent ?? $previousProgress);
            $previousProgress = max($previousProgress, $progressPercent);

            return [
                'day_counter' => 'Day '.$day++,
                'date' => $date,
                'total_expense' => (float) ($expenseTotals[$date] ?? 0),
                'total_received' => (float) ($receivedTotals[$date] ?? 0),
                'progress_percent' => $progressPercent,
                'notes' => $progress?->remarks,
                'progress_entry_id' => $progress?->id,
            ];
        })->values();
    }

    public function expenseDetailsForDate(Project $project, string $date): Collection
    {
        return ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->whereDate('entry_date', $date)
            ->whereIn('status', ['submitted', 'verified'])
            ->with(['lines.attachments', 'creator'])
            ->orderBy('id')
            ->get()
            ->flatMap(function (ProjectExpenseEntry $entry, int $index) {
                return $entry->lines->map(function (ProjectExpenseLine $line, int $lineIndex) use ($entry, $index) {
                    $attachment = $line->attachments->first();

                    return [
                        'sn' => $index + 1,
                        'line_id' => $line->id,
                        'expense_type' => $entry->expense_type,
                        'title' => $entry->expense_type,
                        'description' => $line->person_name
                            ? "{$line->person_name}: {$line->description}"
                            : $line->description,
                        'amount' => (float) $line->amount,
                        'remarks' => $entry->remarks,
                        'added_by' => $entry->creator?->name,
                        'added_at' => $entry->created_at?->toIso8601String(),
                        'attachment' => $attachment ? $this->attachmentPayload($attachment) : null,
                        'has_receipt' => $attachment !== null,
                    ];
                });
            })
            ->values();
    }

    public function receivedDetailsForDate(Project $project, string $date): Collection
    {
        return ProjectReceivedEntry::query()
            ->where('project_id', $project->id)
            ->whereDate('entry_date', $date)
            ->with(['creator', 'attachments'])
            ->orderBy('id')
            ->get()
            ->map(fn (ProjectReceivedEntry $entry, int $index) => [
                'sn' => $index + 1,
                'entry_id' => $entry->id,
                'amount' => (float) $entry->amount,
                'medium' => $entry->medium,
                'reference_no' => $entry->reference_no,
                'remarks' => $entry->remarks,
                'received_by' => $entry->creator?->name,
                'received_at' => $entry->created_at?->toIso8601String(),
                'attachment' => $entry->attachments->first()
                    ? $this->attachmentPayload($entry->attachments->first())
                    : null,
                'has_receipt' => $entry->attachments->isNotEmpty(),
            ]);
    }

    protected function attachmentPayload(ProjectExpenseAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'original_file_name' => $attachment->original_file_name,
            'mime_type' => $attachment->mime_type,
            'file_size' => $attachment->file_size,
            'has_receipt' => true,
        ];
    }

    public function createExpense(
        Project $project,
        array $data,
        int $userId,
        ?array $lineReceipts = null,
        bool $force = false
    ): ProjectExpenseEntry {
        if (! empty($data['client_request_id'])) {
            $existing = ProjectExpenseEntry::query()
                ->where('project_id', $project->id)
                ->where('client_request_id', $data['client_request_id'])
                ->with(['lines', 'attachments', 'creator'])
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        if (! $force) {
            $this->assertNotDuplicateExpense($project, $data, $userId);
        }

        return DB::transaction(function () use ($project, $data, $userId, $lineReceipts) {
            if (! empty($data['client_request_id'])) {
                $existing = ProjectExpenseEntry::query()
                    ->where('project_id', $project->id)
                    ->where('client_request_id', $data['client_request_id'])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $existing->load(['lines', 'attachments', 'creator']);
                }
            }

            $lines = $data['lines'] ?? [];
            $total = collect($lines)->sum(fn ($line) => (float) ($line['amount'] ?? 0));

            $entry = ProjectExpenseEntry::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'entry_date' => $data['entry_date'] ?? now()->toDateString(),
                'expense_type' => $data['expense_type'],
                'total_amount' => $total,
                'remarks' => $data['remarks'] ?? null,
                'status' => $data['status'] ?? 'submitted',
                'created_by' => $userId,
                'updated_by' => $userId,
                'client_request_id' => $data['client_request_id'] ?? null,
            ]);

            foreach ($lines as $index => $line) {
                $expenseLine = ProjectExpenseLine::create([
                    'expense_entry_id' => $entry->id,
                    'line_no' => $index + 1,
                    'person_name' => $line['person_name'] ?? null,
                    'description' => $line['description'] ?? '',
                    'amount' => $line['amount'] ?? 0,
                ]);

                $receipt = $lineReceipts[$index] ?? null;
                if ($receipt instanceof UploadedFile) {
                    $this->files->storeLineReceipt($project, $entry, $expenseLine, $receipt, $userId);
                }
            }

            return $entry->load(['lines.attachments', 'creator']);
        });
    }

    public function updateExpense(
        ProjectExpenseEntry $entry,
        array $data,
        int $userId,
        ?array $lineReceipts = null
    ): ProjectExpenseEntry {
        return DB::transaction(function () use ($entry, $data, $userId, $lineReceipts) {
            $lines = $data['lines'] ?? null;
            $total = $lines !== null
                ? collect($lines)->sum(fn ($line) => (float) ($line['amount'] ?? 0))
                : $entry->total_amount;

            $entry->update([
                'entry_date' => $data['entry_date'] ?? $entry->entry_date,
                'expense_type' => $data['expense_type'] ?? $entry->expense_type,
                'total_amount' => $total,
                'remarks' => $data['remarks'] ?? $entry->remarks,
                'status' => $data['status'] ?? $entry->status,
                'updated_by' => $userId,
            ]);

            if ($lines !== null) {
                $entry->lines()->delete();
                $project = $entry->project;
                foreach ($lines as $index => $line) {
                    $expenseLine = ProjectExpenseLine::create([
                        'expense_entry_id' => $entry->id,
                        'line_no' => $index + 1,
                        'person_name' => $line['person_name'] ?? null,
                        'description' => $line['description'] ?? '',
                        'amount' => $line['amount'] ?? 0,
                    ]);

                    $receipt = $lineReceipts[$index] ?? null;
                    if ($receipt instanceof UploadedFile && $project) {
                        $this->files->storeLineReceipt($project, $entry, $expenseLine, $receipt, $userId);
                    }
                }
            }

            return $entry->fresh(['lines.attachments', 'creator']);
        });
    }

    public function deleteExpense(ProjectExpenseEntry $entry, int $userId): void
    {
        if ($entry->status === 'verified' && ! ProjectExpenseAuthorization::canDeleteVerified(request()->user())) {
            throw new InvalidArgumentException('Only Super Admin or Director can delete verified expenses.');
        }

        if ($entry->status === 'draft' && (int) $entry->created_by !== $userId
            && ! ProjectExpenseAuthorization::canManageAll(request()->user())) {
            throw new InvalidArgumentException('You can only delete your own draft expenses.');
        }

        $entry->delete();
    }

    public function verifyExpense(ProjectExpenseEntry $entry, int $userId): ProjectExpenseEntry
    {
        return DB::transaction(function () use ($entry, $userId) {
            $entry = ProjectExpenseEntry::query()->lockForUpdate()->findOrFail($entry->id);

            if ($entry->status === 'verified' && $entry->journal_entry_id) {
                return $entry->fresh(['lines', 'creator', 'verifier']);
            }

            $entry->update([
                'status' => 'verified',
                'verified_by' => $userId,
                'verified_at' => now(),
                'rejection_reason' => null,
                'updated_by' => $userId,
            ]);

            if (! $entry->journal_entry_id && (float) $entry->total_amount > 0) {
                $this->mappings->ensureDefaults((int) $entry->organization_id);
                $expenseAccount = $this->mappings->require(
                    (int) $entry->organization_id,
                    AccountMapping::KEY_OPERATING_EXPENSES
                );
                $creditAccount = $this->mappings->require(
                    (int) $entry->organization_id,
                    AccountMapping::KEY_DEFAULT_CASH
                );

                $journal = $this->posting->postDirectExpense(
                    (int) $entry->organization_id,
                    $userId,
                    ProjectExpenseEntry::class,
                    (int) $entry->id,
                    'PE-'.$entry->id,
                    $entry->entry_date?->format('Y-m-d') ?? now()->toDateString(),
                    (float) $entry->total_amount,
                    $expenseAccount->id,
                    $creditAccount->id,
                    (int) $entry->project_id
                );

                $entry->update(['journal_entry_id' => $journal->id]);
            }

            return $entry->fresh(['lines', 'creator', 'verifier']);
        });
    }

    public function rejectExpense(ProjectExpenseEntry $entry, int $userId, string $reason): ProjectExpenseEntry
    {
        $entry->update([
            'status' => 'rejected',
            'verified_by' => $userId,
            'verified_at' => now(),
            'rejection_reason' => $reason,
            'updated_by' => $userId,
        ]);

        return $entry->fresh(['lines', 'creator', 'verifier']);
    }

    public function createReceived(Project $project, array $data, int $userId, ?UploadedFile $receipt = null): ProjectReceivedEntry
    {
        if (! empty($data['client_request_id'])) {
            $existing = ProjectReceivedEntry::query()
                ->where('project_id', $project->id)
                ->where('client_request_id', $data['client_request_id'])
                ->with(['creator', 'attachments'])
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($project, $data, $userId, $receipt) {
            if (! empty($data['client_request_id'])) {
                $existing = ProjectReceivedEntry::query()
                    ->where('project_id', $project->id)
                    ->where('client_request_id', $data['client_request_id'])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $existing->load(['creator', 'attachments']);
                }
            }

            $entry = ProjectReceivedEntry::create([
                'organization_id' => $project->organization_id,
                'project_id' => $project->id,
                'entry_date' => $data['entry_date'] ?? now()->toDateString(),
                'amount' => $data['amount'],
                'medium' => $data['medium'],
                'reference_no' => $data['reference_no'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
                'client_request_id' => $data['client_request_id'] ?? null,
            ]);

            if ($receipt instanceof UploadedFile) {
                $this->files->storeReceivedReceipt($project, $entry, $receipt, $userId);
            }

            return $entry->load(['creator', 'attachments']);
        });
    }

    public function updateReceived(ProjectReceivedEntry $entry, array $data, int $userId): ProjectReceivedEntry
    {
        $entry->update([
            'entry_date' => $data['entry_date'] ?? $entry->entry_date,
            'amount' => $data['amount'] ?? $entry->amount,
            'medium' => $data['medium'] ?? $entry->medium,
            'reference_no' => $data['reference_no'] ?? $entry->reference_no,
            'remarks' => $data['remarks'] ?? $entry->remarks,
            'updated_by' => $userId,
        ]);

        return $entry->fresh(['creator']);
    }

    public function deleteReceived(ProjectReceivedEntry $entry): void
    {
        $entry->delete();
    }

    public function upsertProgress(Project $project, array $data, int $userId): ProjectProgressEntry
    {
        $date = $data['entry_date'] ?? now()->toDateString();
        $percent = (int) $data['progress_percent'];

        $maxPrevious = (int) ProjectProgressEntry::query()
            ->where('project_id', $project->id)
            ->whereDate('entry_date', '<', $date)
            ->max('progress_percent');

        if ($percent < $maxPrevious) {
            throw new InvalidArgumentException(
                'Project progress cannot be reduced from the previous recorded percentage.'
            );
        }

        return ProjectProgressEntry::updateOrCreate(
            [
                'project_id' => $project->id,
                'entry_date' => $date,
            ],
            [
                'organization_id' => $project->organization_id,
                'progress_percent' => $percent,
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $userId,
            ]
        );
    }

    public function saveNote(Project $project, array $data, int $userId, ?ProjectExpenseNote $note = null): ProjectExpenseNote
    {
        if ($note) {
            $note->update([
                'note' => $data['note'],
                'updated_by' => $userId,
            ]);

            return $note->fresh(['creator', 'updater']);
        }

        return ProjectExpenseNote::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'note' => $data['note'],
            'created_by' => $userId,
            'updated_by' => $userId,
        ])->load(['creator']);
    }

    public function deleteNote(ProjectExpenseNote $note): void
    {
        $note->delete();
    }

    public function generateReport(Project $project, int $userId, ?string $from = null, ?string $to = null): ProjectExpenseReport
    {
        $bounds = $this->projectDateBounds($project);
        $dateFrom = $from ?? $bounds['from'];
        $dateTo = $to ?? $bounds['to'];

        $reportNo = $this->sequences->next(
            $project->organization_id,
            DocumentSequenceService::TYPE_PROJECT_EXPENSE
        );

        return ProjectExpenseReport::create([
            'organization_id' => $project->organization_id,
            'project_id' => $project->id,
            'report_no' => $reportNo,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'generated_by' => $userId,
            'generated_at' => now(),
        ]);
    }

    /** @return array{from: ?string, to: ?string} */
    public function projectDateBounds(Project $project): array
    {
        $expenseDates = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->pluck('entry_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString());

        $receivedDates = ProjectReceivedEntry::query()
            ->where('project_id', $project->id)
            ->pluck('entry_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString());

        $progressDates = ProjectProgressEntry::query()
            ->where('project_id', $project->id)
            ->pluck('entry_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString());

        $dates = $expenseDates->merge($receivedDates)->merge($progressDates)->unique()->sort()->values();

        if ($dates->isEmpty()) {
            return ['from' => null, 'to' => null];
        }

        return [
            'from' => $dates->first(),
            'to' => $dates->last(),
        ];
    }

    public function exportCsv(Project $project, array $filters = []): string
    {
        $daily = $this->dailyTable($project, $filters);
        $lines = ["Day,Date,Total Expense,Total Received,Progress %,Notes"];
        foreach ($daily as $row) {
            $lines[] = implode(',', [
                '"'.$row['day_counter'].'"',
                $row['date'],
                $row['total_expense'],
                $row['total_received'],
                $row['progress_percent'],
                '"'.str_replace('"', '""', (string) ($row['notes'] ?? '')).'"',
            ]);
        }

        return implode("\n", $lines);
    }

    protected function uniqueWorkingDates(Project $project, ?string $from = null, ?string $to = null): Collection
    {
        $expenseDates = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->whereIn('status', ['submitted', 'verified'])
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->pluck('entry_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString());

        $receivedDates = ProjectReceivedEntry::query()
            ->where('project_id', $project->id)
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->pluck('entry_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString());

        $progressDates = ProjectProgressEntry::query()
            ->where('project_id', $project->id)
            ->when($from, fn ($q) => $q->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))
            ->pluck('entry_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString());

        return $expenseDates->merge($receivedDates)->merge($progressDates)->unique()->sort()->values();
    }

    protected function manpowerStats(Project $project, ?string $from = null, ?string $to = null): array
    {
        $query = ProjectExpenseLine::query()
            ->whereHas('entry', function ($q) use ($project, $from, $to) {
                $q->where('project_id', $project->id)
                    ->where('expense_type', 'manpower')
                    ->whereIn('status', ['submitted', 'verified']);
                if ($from) {
                    $q->whereDate('entry_date', '>=', $from);
                }
                if ($to) {
                    $q->whereDate('entry_date', '<=', $to);
                }
            });

        $lines = $query->get();
        $names = $lines->pluck('person_name')->filter()->unique()->values();

        return [
            'total_entries' => $lines->count(),
            'unique_names' => $names->count(),
            'names' => $names->all(),
        ];
    }

    protected function assertNotDuplicateExpense(Project $project, array $data, int $userId): void
    {
        $lines = $data['lines'] ?? [];
        $total = collect($lines)->sum(fn ($line) => (float) ($line['amount'] ?? 0));
        $descriptionSignature = $this->expenseDescriptionSignature($lines);
        $remarks = trim((string) ($data['remarks'] ?? ''));

        $candidates = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->where('created_by', $userId)
            ->where('expense_type', $data['expense_type'])
            ->whereDate('entry_date', $data['entry_date'] ?? now()->toDateString())
            ->where('total_amount', $total)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->with('lines')
            ->get();

        foreach ($candidates as $candidate) {
            $candidateSignature = $this->expenseDescriptionSignature(
                $candidate->lines->map(fn ($line) => [
                    'person_name' => $line->person_name,
                    'description' => $line->description,
                    'amount' => $line->amount,
                ])->all()
            );

            $candidateRemarks = trim((string) ($candidate->remarks ?? ''));

            if ($candidateSignature === $descriptionSignature && $candidateRemarks === $remarks) {
                throw new InvalidArgumentException('duplicate_expense_warning');
            }
        }
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    protected function expenseDescriptionSignature(array $lines): string
    {
        $parts = collect($lines)
            ->map(function ($line) {
                $person = strtolower(trim((string) ($line['person_name'] ?? '')));
                $description = strtolower(trim((string) ($line['description'] ?? '')));
                $amount = number_format((float) ($line['amount'] ?? 0), 4, '.', '');

                return "{$person}|{$description}|{$amount}";
            })
            ->sort()
            ->values()
            ->all();

        return implode(';;', $parts);
    }
}
