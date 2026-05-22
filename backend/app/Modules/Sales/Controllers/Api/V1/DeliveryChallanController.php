<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DeliveryChallanResource;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Services\DeliveryChallanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DeliveryChallanController extends ApiController
{
    public function __construct(
        protected DeliveryChallanService $challans
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->challans->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'customer_id']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($challan) => new DeliveryChallanResource($challan))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'quotation_id' => ['nullable', 'exists:quotations,id'],
            'challan_date' => ['required', 'date'],
            'vehicle_no' => ['nullable', 'string', 'max:30'],
            'driver_name' => ['nullable', 'string', 'max:255'],
            'delivery_address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.serial_number' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $challan = $this->challans->create(
                $request->user()->organization_id,
                $request->user()->id,
                $validated
            );

            return $this->created(new DeliveryChallanResource($challan));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function show(DeliveryChallan $deliveryChallan): JsonResponse
    {
        return $this->success(new DeliveryChallanResource(
            $this->challans->loadFull($deliveryChallan)
        ));
    }

    public function update(Request $request, DeliveryChallan $deliveryChallan): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['sometimes', 'exists:customers,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'quotation_id' => ['nullable', 'exists:quotations,id'],
            'challan_date' => ['sometimes', 'date'],
            'vehicle_no' => ['nullable', 'string', 'max:30'],
            'driver_name' => ['nullable', 'string', 'max:255'],
            'delivery_address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.serial_number' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $challan = $this->challans->update($deliveryChallan, $validated);

            return $this->success(new DeliveryChallanResource($challan));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function destroy(DeliveryChallan $deliveryChallan): JsonResponse
    {
        try {
            $this->challans->delete($deliveryChallan);

            return $this->success(null, 'Delivery challan deleted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function dispatch(Request $request, DeliveryChallan $deliveryChallan): JsonResponse
    {
        try {
            $challan = $this->challans->dispatch(
                $deliveryChallan,
                $request->user()->id,
                $request->only(['vehicle_no', 'driver_name', 'delivery_address', 'notes'])
            );

            return $this->success(new DeliveryChallanResource($challan), 'Delivery challan dispatched');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function deliver(Request $request, DeliveryChallan $deliveryChallan): JsonResponse
    {
        try {
            $challan = $this->challans->deliver(
                $deliveryChallan,
                $request->only(['received_by_name', 'signature_notes'])
            );

            return $this->success(new DeliveryChallanResource($challan), 'Delivery challan marked delivered');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function pdf(DeliveryChallan $deliveryChallan)
    {
        return $this->challans->downloadPdf($deliveryChallan);
    }
}
