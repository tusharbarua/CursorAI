<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\QuotationResource;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Requests\StoreQuotationRequest;
use App\Modules\Sales\Requests\UpdateQuotationRequest;
use App\Modules\Sales\Services\QuotationMailService;
use App\Modules\Sales\Services\QuotationPdfService;
use App\Modules\Sales\Services\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class QuotationController extends ApiController
{
    public function __construct(
        protected QuotationService $quotations,
        protected QuotationPdfService $pdf,
        protected QuotationMailService $mail,
        protected ProductService $products
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->quotations->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'customer_id', 'sort', 'outcome_status', 'include_archived']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($q) => new QuotationResource($q))
        );
    }

    public function productLookup(Request $request): JsonResponse
    {
        $paginator = $this->products->paginate(
            $request->user()->organization_id,
            array_merge(
                $request->only([
                    'search',
                    'category_id',
                    'sort',
                    'cable_category',
                    'voltage_v',
                    'cross_section_mm2',
                    'manufacturer',
                    'cable_type',
                    'battery_type',
                    'voltage_level_type',
                    'stored_energy_kwh',
                    'origin',
                    'model_number',
                ]),
                ['is_active' => true]
            ),
            min($request->integer('per_page', 50), 100)
        );

        return $this->paginated(
            $paginator->through(fn ($p) => new ProductResource($p))
        );
    }

    public function productCategories(Request $request): JsonResponse
    {
        $categories = ProductCategory::query()
            ->where('organization_id', $request->user()->organization_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 100), 200));

        return $this->paginated($categories);
    }

    public function store(StoreQuotationRequest $request): JsonResponse
    {
        $validated = $request->validated();

        Log::info('Quotation create request', [
            'organization_id' => $request->user()->organization_id,
            'user_id' => $request->user()->id,
            'customer_id' => $validated['customer_id'] ?? null,
            'guest_name' => $validated['guest_name'] ?? null,
            'line_count' => count($validated['lines'] ?? []),
        ]);

        try {
            $quotation = $this->quotations->create(
                $request->user()->organization_id,
                $request->user()->id,
                $validated
            );

            return $this->created(new QuotationResource($quotation));
        } catch (InvalidArgumentException $e) {
            Log::warning('Quotation create rejected', [
                'organization_id' => $request->user()->organization_id,
                'user_id' => $request->user()->id,
                'message' => $e->getMessage(),
            ]);

            return $this->error($e->getMessage(), 422);
        } catch (Throwable $e) {
            Log::error('Quotation create failed', [
                'organization_id' => $request->user()->organization_id,
                'user_id' => $request->user()->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return $this->error('Could not create quotation.', 500);
        }
    }

    public function show(Quotation $quotation): JsonResponse
    {
        return $this->success(new QuotationResource(
            $this->quotations->loadFull($quotation)
        ));
    }

    public function update(UpdateQuotationRequest $request, Quotation $quotation): JsonResponse
    {
        try {
            $quotation = $this->quotations->update($quotation, $request->validated());

            return $this->success(new QuotationResource($quotation));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function destroy(Quotation $quotation): JsonResponse
    {
        try {
            $this->quotations->delete($quotation);

            return $this->success(null, 'Quotation deleted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function pdf(Request $request, Quotation $quotation)
    {
        try {
            return $this->pdf->download($quotation, $request->boolean('reissue'));
        } catch (Throwable $e) {
            Log::error('Quotation PDF download failed', [
                'quotation_id' => $quotation->id,
                'message' => $e->getMessage(),
            ]);

            return $this->error('Failed to generate quotation PDF. Please check proposal cover/logo images are PNG or JPEG.', 500);
        }
    }

    public function preview(Quotation $quotation)
    {
        try {
            return $this->pdf->stream($quotation);
        } catch (Throwable $e) {
            Log::error('Quotation PDF preview failed', [
                'quotation_id' => $quotation->id,
                'message' => $e->getMessage(),
            ]);

            return $this->error('Failed to generate quotation PDF preview.', 500);
        }
    }

    public function email(Request $request, Quotation $quotation): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string'],
            'mark_sent' => ['nullable', 'boolean'],
        ]);

        try {
            $this->mail->send(
                $quotation,
                $validated['email'],
                $validated['subject'] ?? null,
                $validated['message'] ?? null,
                ($validated['mark_sent'] ?? true) ? $request->user()->id : null
            );

            return $this->success(null, 'Quotation email sent');
        } catch (\Throwable $e) {
            Log::error('Quotation email failed', [
                'quotation_id' => $quotation->id,
                'exception' => $e::class,
            ]);

            return $this->error('Failed to send quotation email.', 500);
        }
    }

    public function submit(Request $request, Quotation $quotation): JsonResponse
    {
        try {
            $quotation = $this->quotations->submitForReview(
                $quotation,
                $request->user()->id,
                $request->input('comments')
            );

            return $this->success(new QuotationResource($quotation), 'Quotation submitted for review');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function approve(Request $request, Quotation $quotation): JsonResponse
    {
        try {
            $quotation = $this->quotations->approve(
                $quotation,
                $request->user()->id,
                $request->input('comments'),
                $request->input('approval_level', 'internal')
            );

            return $this->success(new QuotationResource($quotation), 'Quotation approved');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function reject(Request $request, Quotation $quotation): JsonResponse
    {
        try {
            $quotation = $this->quotations->reject(
                $quotation,
                $request->user()->id,
                $request->input('comments')
            );

            return $this->success(new QuotationResource($quotation), 'Quotation rejected');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function revision(Request $request, Quotation $quotation): JsonResponse
    {
        try {
            if ($request->boolean('create_snapshot', true)) {
                $version = $this->quotations->createRevision(
                    $quotation,
                    $request->user()->id,
                    $request->input('change_summary')
                );
            }

            if ($request->boolean('request_changes', false)) {
                $quotation = $this->quotations->requestRevision(
                    $quotation,
                    $request->user()->id,
                    $request->input('comments')
                );
            } else {
                $quotation = $this->quotations->loadFull($quotation->fresh());
            }

            return $this->success([
                'quotation' => new QuotationResource($quotation),
                'version' => isset($version) ? $version : null,
            ], 'Revision created');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function convertInvoice(Request $request, Quotation $quotation): JsonResponse
    {
        try {
            $invoice = $this->quotations->convertToInvoice(
                $quotation,
                $request->user()->id,
                $request->boolean('post_journal', false),
                $request->input('due_date')
            );

            return $this->created([
                'invoice' => new InvoiceResource($invoice),
                'quotation' => new QuotationResource($this->quotations->loadFull($quotation->fresh())),
            ], 'Quotation converted to invoice');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function convertProject(Request $request, Quotation $quotation): JsonResponse
    {
        try {
            $project = $this->quotations->convertToProject(
                $quotation,
                $request->user()->id,
                $request->only(['name', 'capacity_kw', 'contract_value', 'project_type', 'site_address', 'district', 'project_manager_id'])
            );

            return $this->created([
                'project' => $project,
                'quotation' => new QuotationResource($this->quotations->loadFull($quotation->fresh())),
            ], 'Quotation converted to project');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function markPendingDecision(Request $request, Quotation $quotation): JsonResponse
    {
        if (! \App\Support\QuotationOutcomeAuthorization::canSetOutcome($request->user())) {
            return $this->error('You are not allowed to set quotation outcome.', 403);
        }

        try {
            $quotation = $this->quotations->markPendingDecision(
                $quotation,
                $request->user()->id,
                $request->input('comments')
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new QuotationResource($quotation), 'Quotation marked pending decision');
    }

    public function markUnsold(Request $request, Quotation $quotation): JsonResponse
    {
        if (! \App\Support\QuotationOutcomeAuthorization::canSetOutcome($request->user())) {
            return $this->error('You are not allowed to set quotation outcome.', 403);
        }

        try {
            $quotation = $this->quotations->markUnsold(
                $quotation,
                $request->user()->id,
                $request->input('comments')
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new QuotationResource($quotation), 'Quotation marked unsold');
    }

    public function markSold(Request $request, Quotation $quotation): JsonResponse
    {
        if (! \App\Support\QuotationOutcomeAuthorization::canSetOutcome($request->user())) {
            return $this->error('You are not allowed to mark quotation as sold.', 403);
        }

        try {
            $result = $this->quotations->markSold(
                $quotation,
                $request->user()->id,
                $request->only(['name', 'capacity_kw', 'contract_value', 'project_type', 'site_address', 'district', 'project_manager_id'])
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success([
            'project' => $result['project'],
            'quotation' => new QuotationResource($result['quotation']),
            'created' => $result['created'],
        ], $result['created'] ? 'Quotation marked sold and project created' : 'Quotation already linked to project');
    }

    public function archive(Request $request, Quotation $quotation): JsonResponse
    {
        if (! \App\Support\QuotationOutcomeAuthorization::canArchive($request->user())) {
            return $this->error('Only Super Admin can archive quotations.', 403);
        }

        try {
            $quotation = $this->quotations->archive(
                $quotation,
                $request->user()->id,
                $request->input('comments')
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new QuotationResource($quotation), 'Quotation archived');
    }

    public function revokeVerification(Request $request, Quotation $quotation): JsonResponse
    {
        if (! \App\Support\QuotationVerificationAuthorization::canRevoke($request->user())) {
            return $this->error('Only Super Admin can revoke quotation verification.', 403);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $quotation = \App\Support\QuotationVerification::revoke(
                $quotation,
                $request->user()->id,
                $validated['reason'],
                $validated['internal_note'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        Log::info('quotation.verification.revoked', [
            'quotation' => $quotation->quotation_number,
            'revision' => $quotation->revision_number,
            'revoked_by' => $request->user()->id,
            'reason' => $validated['reason'],
        ]);

        return $this->success(
            new QuotationResource($this->quotations->loadFull($quotation)),
            'Quotation verification revoked'
        );
    }

    public function versions(Quotation $quotation): JsonResponse
    {
        return $this->success(
            $quotation->versions()->with('creator')->orderByDesc('version_number')->get()
        );
    }
}
