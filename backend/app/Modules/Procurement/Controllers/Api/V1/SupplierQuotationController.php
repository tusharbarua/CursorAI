<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\SupplierQuotationResource;
use App\Modules\Procurement\Models\SupplierQuotation;
use App\Modules\Procurement\Services\SupplierQuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SupplierQuotationController extends ApiController
{
    public function __construct(
        protected SupplierQuotationService $quotations
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->quotations->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'supplier_id', 'rfq_id', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($q) => new SupplierQuotationResource($q))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'rfq_id' => ['nullable', 'exists:rfqs,id'],
            'purchase_request_id' => ['nullable', 'exists:purchase_requests,id'],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date'],
            'delivery_days' => ['nullable', 'integer', 'min:0'],
            'warranty_months' => ['nullable', 'integer', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:draft,received,shortlisted,selected,rejected'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        try {
            $quotation = $this->quotations->create(
                $request->user()->organization_id,
                $request->user()->id,
                $validated
            );

            return $this->created(new SupplierQuotationResource($quotation));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function show(SupplierQuotation $supplierQuotation): JsonResponse
    {
        return $this->success(new SupplierQuotationResource(
            $this->quotations->loadFull($supplierQuotation)
        ));
    }

    public function update(Request $request, SupplierQuotation $supplierQuotation): JsonResponse
    {
        $validated = $request->validate([
            'quotation_date' => ['sometimes', 'date'],
            'valid_until' => ['nullable', 'date'],
            'delivery_days' => ['nullable', 'integer', 'min:0'],
            'warranty_months' => ['nullable', 'integer', 'min:0'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:draft,received,shortlisted,selected,rejected'],
            'notes' => ['nullable', 'string'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        try {
            $quotation = $this->quotations->update($supplierQuotation, $validated);

            return $this->success(new SupplierQuotationResource($quotation));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function destroy(SupplierQuotation $supplierQuotation): JsonResponse
    {
        try {
            $this->quotations->delete($supplierQuotation);

            return $this->success(null, 'Supplier quotation deleted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function compare(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'quotation_ids' => ['required', 'array', 'min:2'],
            'quotation_ids.*' => ['integer', 'exists:supplier_quotations,id'],
        ]);

        try {
            $results = $this->quotations->compareQuotations(
                $request->user()->organization_id,
                $validated['quotation_ids']
            );

            return $this->success(collect($results)->map(fn ($row) => [
                'quotation' => new SupplierQuotationResource($row['quotation']),
                'scores' => $row['scores'],
            ]));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function select(SupplierQuotation $supplierQuotation): JsonResponse
    {
        try {
            $quotation = $this->quotations->selectQuotation($supplierQuotation);

            return $this->success(new SupplierQuotationResource($quotation), 'Supplier quotation selected');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
