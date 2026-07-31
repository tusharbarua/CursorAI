<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\JournalEntryResource;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\GeneralLedgerService;
use App\Modules\Accounting\Services\JournalEntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JournalEntryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = JournalEntry::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['lines.account', 'creator']);

        if ($status = $request->query('filter.status')) {
            $query->where('status', $status);
        }

        if ($type = $request->query('filter.entry_type')) {
            $query->where('entry_type', $type);
        }

        if ($from = $request->query('filter.from_date')) {
            $query->where('entry_date', '>=', $from);
        }

        if ($to = $request->query('filter.to_date')) {
            $query->where('entry_date', '<=', $to);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('entry_number', 'ilike', "%{$search}%")
                    ->orWhere('narration', 'ilike', "%{$search}%");
            });
        }

        $sort = ltrim($request->query('sort', '-entry_date'), '-');
        $direction = str_starts_with($request->query('sort', '-entry_date'), '-') ? 'desc' : 'asc';
        $query->orderBy($sort, $direction);

        $paginator = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => JournalEntryResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    public function store(Request $request, JournalEntryService $service): JsonResponse
    {
        $validated = $request->validate([
            'entry_date' => 'required|date',
            'entry_type' => 'nullable|in:manual,auto,opening,closing,adjustment',
            'narration' => 'nullable|string|max:500',
            'reference_type' => 'nullable|string|max:100',
            'reference_id' => 'nullable|integer',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'required|exists:chart_of_accounts,id',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.cost_center' => 'nullable|string|max:50',
            'lines.*.project_code' => 'nullable|string|max:30',
            'lines.*.customer_id' => 'nullable|integer|exists:customers,id',
            'lines.*.supplier_id' => 'nullable|integer|exists:suppliers,id',
            'lines.*.project_id' => 'nullable|integer|exists:projects,id',
        ]);

        $entry = $service->create(
            $request->user()->organization_id,
            $request->user()->id,
            $validated
        );

        return $this->success(new JournalEntryResource($entry), 'Journal entry created', 201);
    }

    public function show(JournalEntry $journalEntry): JsonResponse
    {
        return $this->success(
            new JournalEntryResource(
                $journalEntry->load(['lines.account', 'creator', 'poster', 'financialYear', 'fiscalPeriod'])
            )
        );
    }

    public function update(Request $request, JournalEntry $journalEntry, JournalEntryService $service): JsonResponse
    {
        $validated = $request->validate([
            'entry_date' => 'sometimes|date',
            'narration' => 'nullable|string|max:500',
            'lines' => 'sometimes|array|min:2',
            'lines.*.account_id' => 'required_with:lines|exists:chart_of_accounts,id',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.customer_id' => 'nullable|integer|exists:customers,id',
            'lines.*.supplier_id' => 'nullable|integer|exists:suppliers,id',
            'lines.*.project_id' => 'nullable|integer|exists:projects,id',
        ]);

        $entry = $service->update($journalEntry, $validated);

        return $this->success(new JournalEntryResource($entry));
    }

    public function post(JournalEntry $journalEntry, Request $request, JournalEntryService $service): JsonResponse
    {
        $entry = $service->post($journalEntry, $request->user()->id);

        return $this->success(new JournalEntryResource($entry), 'Journal entry posted');
    }

    public function reverse(Request $request, JournalEntry $journalEntry, JournalEntryService $service): JsonResponse
    {
        $validated = $request->validate(['narration' => 'nullable|string|max:500']);

        $reversal = $service->reverse(
            $journalEntry,
            $request->user()->id,
            $validated['narration'] ?? null
        );

        return $this->success(new JournalEntryResource($reversal), 'Journal entry reversed');
    }

    public function destroy(JournalEntry $journalEntry): JsonResponse
    {
        if (! $journalEntry->isDraft()) {
            return $this->error('Only draft journal entries can be deleted', 422);
        }

        $journalEntry->lines()->delete();
        $journalEntry->delete();

        return $this->success(null, 'Journal entry deleted');
    }

    public function trialBalance(Request $request, GeneralLedgerService $ledger): JsonResponse
    {
        return $this->success(
            $ledger->trialBalance($request->user()->organization_id, $request->query('as_of'))
        );
    }

    public function ledger(Request $request, int $accountId, GeneralLedgerService $ledger): JsonResponse
    {
        return $this->success(
            $ledger->accountLedger(
                $accountId,
                $request->query('from_date'),
                $request->query('to_date')
            )
        );
    }
}
