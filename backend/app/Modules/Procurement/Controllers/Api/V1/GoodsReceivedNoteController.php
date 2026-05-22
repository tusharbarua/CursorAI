<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\GoodsReceivedNoteResource;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Requests\StoreGrnRequest;
use App\Modules\Procurement\Services\GrnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class GoodsReceivedNoteController extends ApiController
{
    public function __construct(
        protected GrnService $grns
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->grns->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'purchase_order_id', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($grn) => new GoodsReceivedNoteResource($grn))
        );
    }

    public function store(StoreGrnRequest $request): JsonResponse
    {
        try {
            $grn = $this->grns->create(
                $request->user()->organization_id,
                $request->user()->id,
                $request->validated()
            );

            return $this->created(new GoodsReceivedNoteResource($grn));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function show(GoodsReceivedNote $goodsReceivedNote): JsonResponse
    {
        return $this->success(new GoodsReceivedNoteResource(
            $this->grns->loadFull($goodsReceivedNote)
        ));
    }

    public function createFromPo(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $grn = $this->grns->createFromPo(
                $purchaseOrder,
                $request->user()->id,
                $request->only(['received_date', 'notes', 'inspection_notes', 'items'])
            );

            return $this->created(new GoodsReceivedNoteResource($grn), 'GRN created from purchase order');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function post(Request $request, GoodsReceivedNote $goodsReceivedNote): JsonResponse
    {
        try {
            $grn = $this->grns->postGrn($goodsReceivedNote, $request->user()->id);

            return $this->success(new GoodsReceivedNoteResource($grn), 'GRN posted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
