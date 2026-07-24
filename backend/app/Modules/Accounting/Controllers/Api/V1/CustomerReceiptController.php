<?php

namespace App\Modules\Accounting\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\InvoicePaymentResource;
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

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|integer',
            'project_id' => 'nullable|integer',
            'receipt_type' => 'required|in:invoice_payment,customer_advance',
            'invoice_id' => 'nullable|integer|required_if:receipt_type,invoice_payment',
            'bank_account_id' => 'nullable|integer',
            'amount' => 'required|numeric|gt:0',
            'payment_method' => 'required|string|max:30',
            'payment_date' => 'required|date',
            'reference_no' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:2000',
            'client_request_id' => 'nullable|string|max:120',
        ]);

        $customer = Customer::query()->findOrFail($validated['customer_id']);
        if ((int) $customer->organization_id !== (int) $request->user()->organization_id) {
            return $this->error('Customer not found', 404);
        }

        try {
            if ($validated['receipt_type'] === 'customer_advance') {
                $payment = $this->receipts->recordAdvance($customer, (int) $request->user()->id, $validated);
            } else {
                $invoice = Invoice::query()->findOrFail($validated['invoice_id']);
                if ((int) $invoice->organization_id !== (int) $request->user()->organization_id) {
                    return $this->error('Invoice not found', 404);
                }
                if ((int) $invoice->customer_id !== (int) $customer->id) {
                    return $this->error('Invoice does not belong to the selected customer.', 422);
                }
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

    public function allocate(Request $request, InvoicePayment $payment): JsonResponse
    {
        if ((int) $payment->organization_id !== (int) $request->user()->organization_id) {
            return $this->error('Advance not found', 404);
        }

        $validated = $request->validate([
            'invoice_id' => 'required|integer',
            'amount' => 'required|numeric|gt:0',
            'allocation_date' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'client_request_id' => 'nullable|string|max:120',
        ]);

        $invoice = Invoice::query()->findOrFail($validated['invoice_id']);
        if ((int) $invoice->organization_id !== (int) $request->user()->organization_id) {
            return $this->error('Invoice not found', 404);
        }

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

    public function pdf(InvoicePayment $payment): Response|JsonResponse
    {
        if ((int) $payment->organization_id !== (int) request()->user()->organization_id) {
            return $this->error('Receipt not found', 404);
        }

        return $this->pdf->downloadReceipt($payment);
    }
}
