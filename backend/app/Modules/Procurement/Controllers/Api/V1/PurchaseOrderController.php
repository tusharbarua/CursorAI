<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProductResource;
use App\Http\Resources\PurchaseOrderResource;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\SupplierQuotation;
use App\Modules\Procurement\Requests\StorePurchaseOrderRequest;
use App\Modules\Procurement\Requests\UpdatePurchaseOrderRequest;
use App\Modules\Procurement\Services\PurchaseOrderMailService;
use App\Modules\Procurement\Services\PurchaseOrderPdfService;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Support\PurchaseOrderAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PurchaseOrderController extends ApiController
{
    public function __construct(
        protected PurchaseOrderService $purchaseOrders,
        protected PurchaseOrderPdfService $pdf,
        protected PurchaseOrderMailService $mail,
        protected ProductService $products
    ) {}

    public function productLookup(Request $request): JsonResponse
    {
        $paginator = $this->products->paginate(
            $request->user()->organization_id,
            array_merge(
                $request->only(['search', 'category_id', 'sort']),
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

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->purchaseOrders->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'supplier_id', 'project_id', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($po) => new PurchaseOrderResource($po))
        );
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->create(
                $request->user()->organization_id,
                $request->user()->id,
                $request->validated()
            );

            return $this->created(new PurchaseOrderResource($po));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return $this->success(new PurchaseOrderResource(
            $this->purchaseOrders->loadFull($purchaseOrder)
        ));
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->update($purchaseOrder, $request->validated());

            return $this->success(new PurchaseOrderResource($po));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function destroy(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        PurchaseOrderAuthorization::assertCanDelete($request->user());

        try {
            $this->purchaseOrders->delete($purchaseOrder, $request->user());

            return $this->success(null, 'Purchase order deleted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function dashboardStats(Request $request): JsonResponse
    {
        return $this->success($this->purchaseOrders->dashboardStats($request->user()->organization_id));
    }

    public function pdf(PurchaseOrder $purchaseOrder)
    {
        return $this->pdf->download($purchaseOrder);
    }

    public function preview(PurchaseOrder $purchaseOrder)
    {
        return $this->pdf->stream($purchaseOrder);
    }

    public function email(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string'],
            'mark_sent' => ['nullable', 'boolean'],
        ]);

        try {
            $this->mail->send(
                $purchaseOrder,
                $validated['email'],
                $validated['subject'] ?? null,
                $validated['message'] ?? null,
                ($validated['mark_sent'] ?? true) ? $request->user()->id : null
            );

            return $this->success(null, 'Purchase order email sent');
        } catch (\Throwable $e) {
            return $this->error('Failed to send email: ' . $e->getMessage(), 500);
        }
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->submitForReview(
                $purchaseOrder,
                $request->user()->id,
                $request->input('comments')
            );

            return $this->success(new PurchaseOrderResource($po), 'Purchase order submitted for review');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->approve(
                $purchaseOrder,
                $request->user()->id,
                $request->input('comments'),
                $request->input('approval_level', 'procurement')
            );

            return $this->success(new PurchaseOrderResource($po), 'Purchase order approved');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function reject(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->reject(
                $purchaseOrder,
                $request->user()->id,
                $request->input('comments')
            );

            return $this->success(new PurchaseOrderResource($po), 'Purchase order rejected');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function revision(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            if ($request->boolean('create_snapshot', true)) {
                $version = $this->purchaseOrders->createRevision(
                    $purchaseOrder,
                    $request->user()->id,
                    $request->input('change_summary')
                );
            }

            if ($request->boolean('request_changes', false)) {
                $po = $this->purchaseOrders->requestRevision(
                    $purchaseOrder,
                    $request->user()->id,
                    $request->input('comments')
                );
            } else {
                $po = $this->purchaseOrders->loadFull($purchaseOrder->fresh());
            }

            return $this->success([
                'purchase_order' => new PurchaseOrderResource($po),
                'version' => $version ?? null,
            ], 'Revision created');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->markSent(
                $purchaseOrder,
                $request->user()->id,
                $request->input('comments')
            );

            return $this->success(new PurchaseOrderResource($po), 'Purchase order marked as sent');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->cancel(
                $purchaseOrder,
                $request->user()->id,
                $request->input('reason')
            );

            return $this->success(new PurchaseOrderResource($po), 'Purchase order cancelled');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function createFromQuotation(Request $request, SupplierQuotation $supplierQuotation): JsonResponse
    {
        try {
            $po = $this->purchaseOrders->createFromSupplierQuotation(
                $supplierQuotation,
                $request->user()->id,
                $request->only(['warehouse_id', 'project_id', 'expected_delivery_date', 'delivery_address'])
            );

            return $this->created(new PurchaseOrderResource($po), 'Purchase order created from supplier quotation');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function versions(PurchaseOrder $purchaseOrder): JsonResponse
    {
        return $this->success(
            $purchaseOrder->versions()->with('creator')->orderByDesc('version_number')->get()
        );
    }
}
