<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\InvoicePaymentResource;
use App\Modules\Accounting\Requests\AllocateCustomerAdvanceRequest;
use App\Modules\Accounting\Requests\ReverseCustomerReceiptRequest;
use App\Modules\Accounting\Requests\StoreCustomerReceiptRequest;
use App\Modules\Accounting\Services\CustomerReceiptService;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Modules\Sales\Services\InvoicePdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class CustomerReceiptController extends ApiController
{
    public function __construct(
        protected CustomerReceiptService $receipts,
        protected InvoicePdfService $pdf
    ) {}

    public function store(StoreCustomerReceiptRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $customer = Customer::query()->findOrFail($validated['customer_id']);

        try {
            if ($validated['receipt_type'] === 'customer_advance') {
                $payment = $this->receipts->recordAdvance($customer, (int) $request->user()->id, $validated);
            } else {
                $invoice = Invoice::query()->findOrFail($validated['invoice_id']);
                $payment = $this->receipts->recordInvoicePayment($invoice, (int) $request->user()->id, $validated);
            }
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->created(new InvoicePaymentResource($payment), 'Customer receipt recorded');
    }

    public function advances(Request $request): JsonResponse
    {
        $customerId = $request->query('customer_id') ? (int) $request->query('customer_id') : null;
        $rows = $this->receipts->unallocatedAdvances(
            (int) $request->user()->organization_id,
            $customerId
        );

        return $this->success(InvoicePaymentResource::collection(collect($rows)));
    }

    public function allocate(AllocateCustomerAdvanceRequest $request, InvoicePayment $payment): JsonResponse
    {
        $validated = $request->validated();
        $invoice = Invoice::query()->findOrFail($validated['invoice_id']);

        try {
            $settlement = $this->receipts->allocateAdvance(
                $payment,
                $invoice,
                (int) $request->user()->id,
                $validated
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new InvoicePaymentResource($settlement), 'Advance allocated');
    }

    public function reverse(ReverseCustomerReceiptRequest $request, InvoicePayment $payment): JsonResponse
    {
        if ((int) $payment->organization_id !== (int) $request->user()->organization_id) {
            return $this->error('Receipt not found', 404);
        }

        try {
            if ($payment->allocated_from_advance) {
                $reversed = $this->receipts->reverseAllocation(
                    $payment,
                    (int) $request->user()->id,
                    $request->validated()
                );
            } else {
                $reversed = $this->receipts->reverseReceipt(
                    $payment,
                    (int) $request->user()->id,
                    $request->validated()
                );
            }
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success(new InvoicePaymentResource($reversed), 'Receipt reversed');
    }

    public function pdf(InvoicePayment $payment): Response|JsonResponse
    {
        if ((int) $payment->organization_id !== (int) request()->user()->organization_id) {
            return $this->error('Receipt not found', 404);
        }

        return $this->pdf->downloadReceipt($payment);
    }
}
