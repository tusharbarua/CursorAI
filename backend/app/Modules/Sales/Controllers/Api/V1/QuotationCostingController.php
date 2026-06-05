<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\QuotationCostingResource;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Requests\StoreQuotationCostingRequest;
use App\Modules\Sales\Services\QuotationCostingService;
use App\Support\QuotationCostingAuthorization;
use Illuminate\Http\JsonResponse;

class QuotationCostingController extends ApiController
{
    public function __construct(
        protected QuotationCostingService $costings
    ) {}

    public function show(Quotation $quotation): JsonResponse
    {
        $user = request()->user();

        if (! QuotationCostingAuthorization::canView($user)) {
            return $this->error('Forbidden', 403);
        }

        if ($quotation->organization_id !== $user->organization_id) {
            return $this->error('Forbidden', 403);
        }

        $costing = $this->costings->getForQuotation($quotation);

        return $this->success(new QuotationCostingResource($costing));
    }

    public function update(StoreQuotationCostingRequest $request, Quotation $quotation): JsonResponse
    {
        $user = $request->user();

        if (! QuotationCostingAuthorization::canManage($user)) {
            return $this->error('Forbidden', 403);
        }

        if ($quotation->organization_id !== $user->organization_id) {
            return $this->error('Forbidden', 403);
        }

        $costing = $this->costings->save(
            $quotation,
            $request->validated('lines'),
            $user
        );

        return $this->success(new QuotationCostingResource($costing), 'Project costing saved');
    }
}
