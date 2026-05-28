<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\QuotationTermsResource;
use App\Modules\Sales\Models\QuotationTerm;
use App\Modules\Sales\Services\QuotationTermsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class QuotationTermsController extends ApiController
{
    public function __construct(
        protected QuotationTermsService $terms
    ) {}

    protected function ensureSuperAdmin(Request $request): void
    {
        if (! $request->user()->hasRole('super-admin')) {
            abort(403, 'Only super administrators can manage proposal terms and conditions.');
        }
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->terms->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'category']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($t) => new QuotationTermsResource($t))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:50'],
            'is_default' => ['nullable', 'boolean'],
            'intro' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'include_in_pdf' => ['nullable', 'boolean'],
            'clauses' => ['nullable', 'array'],
            'clauses.*.title' => ['required_with:clauses', 'string', 'max:255'],
            'clauses.*.content' => ['required_with:clauses', 'string'],
            'clauses.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'clauses.*.is_enabled' => ['nullable', 'boolean'],
        ]);

        $terms = $this->terms->create(
            $request->user()->organization_id,
            $validated
        );

        return $this->created(new QuotationTermsResource($terms));
    }

    public function show(QuotationTerm $quotationTerm): JsonResponse
    {
        return $this->success(new QuotationTermsResource(
            $quotationTerm->load('clauses')
        ));
    }

    public function update(Request $request, QuotationTerm $quotationTerm): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:50'],
            'is_default' => ['nullable', 'boolean'],
            'intro' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'include_in_pdf' => ['nullable', 'boolean'],
            'clauses' => ['nullable', 'array'],
            'clauses.*.title' => ['required_with:clauses', 'string', 'max:255'],
            'clauses.*.content' => ['required_with:clauses', 'string'],
            'clauses.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'clauses.*.is_enabled' => ['nullable', 'boolean'],
        ]);

        $terms = $this->terms->update($quotationTerm, $validated);

        return $this->success(new QuotationTermsResource($terms));
    }

    public function destroy(QuotationTerm $quotationTerm): JsonResponse
    {
        $this->ensureSuperAdmin(request());

        try {
            $this->terms->delete($quotationTerm);

            return $this->success(null, 'Terms deleted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function syncClauses(Request $request, QuotationTerm $quotationTerm): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'clauses' => ['required', 'array'],
            'clauses.*.title' => ['required', 'string', 'max:255'],
            'clauses.*.content' => ['required', 'string'],
            'clauses.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'clauses.*.is_enabled' => ['nullable', 'boolean'],
        ]);

        $terms = $this->terms->syncClauses($quotationTerm, $validated['clauses']);

        return $this->success(new QuotationTermsResource($terms), 'Clauses synced');
    }

    public function reorderClauses(Request $request, QuotationTerm $quotationTerm): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'clause_ids' => ['required', 'array', 'min:1'],
            'clause_ids.*' => ['integer', 'exists:quotation_term_clauses,id'],
        ]);

        $terms = $this->terms->reorderClauses($quotationTerm, $validated['clause_ids']);

        return $this->success(new QuotationTermsResource($terms), 'Clauses reordered');
    }
}
