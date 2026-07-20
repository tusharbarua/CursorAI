<?php

namespace App\Modules\Procurement\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\VendorBillPaymentResource;
use App\Http\Resources\VendorBillResource;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Requests\RecordVendorPaymentRequest;
use App\Modules\Procurement\Services\PurchaseReturnService;
use App\Modules\Procurement\Services\VendorBillPaymentService;
use App\Modules\Procurement\Services\VendorBillService;
use App\Rules\BdtCurrencyOnly;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class VendorBillController extends ApiController
{
    public function __construct(
        protected VendorBillService $bills,
        protected VendorBillPaymentService $payments,
        protected PurchaseReturnService $purchaseReturns
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->bills->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'supplier_id', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($bill) => new VendorBillResource($bill))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:50'],
            'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'goods_received_note_id' => ['nullable', 'exists:goods_received_notes,id'],
            'bill_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'vat_inclusive' => ['nullable', 'boolean'],
            'ait_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3', new BdtCurrencyOnly],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.product_id' => ['nullable', 'exists:products,id'],
            'lines.*.grn_item_id' => ['nullable', 'exists:grn_items,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        try {
            $bill = $this->bills->create(
                $request->user()->organization_id,
                $request->user()->id,
                $validated
            );

            return $this->created(new VendorBillResource($bill));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function show(VendorBill $vendorBill): JsonResponse
    {
        return $this->success(new VendorBillResource(
            $this->bills->loadFull($vendorBill)
        ));
    }

    public function createFromGrn(Request $request, GoodsReceivedNote $goodsReceivedNote): JsonResponse
    {
        try {
            $bill = $this->bills->createFromGrn(
                $goodsReceivedNote,
                $request->user()->id,
                $request->only(['supplier_invoice_no', 'bill_date', 'due_date'])
            );

            return $this->created(new VendorBillResource($bill), 'Vendor bill created from GRN');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function post(Request $request, VendorBill $vendorBill): JsonResponse
    {
        try {
            $bill = $this->bills->postBill($vendorBill, $request->user()->id);

            return $this->success(new VendorBillResource($bill), 'Vendor bill posted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function recordPayment(RecordVendorPaymentRequest $request, VendorBill $vendorBill): JsonResponse
    {
        try {
            $payment = $this->payments->recordPayment(
                $vendorBill,
                $request->user()->id,
                $request->validated()
            );

            return $this->created(new VendorBillPaymentResource($payment));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function purchaseReturn(Request $request, VendorBill $vendorBill): JsonResponse
    {
        $validated = $request->validate([
            'return_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string'],
            'settlement' => ['nullable', 'in:reduce_ap,supplier_credit'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.vendor_bill_line_id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
        ]);

        try {
            $purchaseReturn = $this->purchaseReturns->processReturn(
                $vendorBill,
                $request->user()->id,
                $validated
            );

            return $this->created([
                'purchase_return' => $purchaseReturn,
                'vendor_bill' => new VendorBillResource($this->bills->loadFull($vendorBill->fresh())),
            ], 'Purchase return posted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
