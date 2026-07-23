<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\InvoicePaymentResource;
use App\Http\Resources\InvoiceResource;
use App\Jobs\GenerateInvoicePdfJob;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Requests\RecordInvoicePaymentRequest;
use App\Modules\Sales\Requests\StoreInvoiceRequest;
use App\Modules\Sales\Requests\UpdateInvoiceRequest;
use App\Modules\Sales\Services\InvoiceMailService;
use App\Modules\Sales\Services\InvoicePaymentService;
use App\Modules\Sales\Services\InvoicePdfService;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\QuotationBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends ApiController
{
    public function __construct(
        protected InvoiceService $invoices,
        protected InvoicePaymentService $payments,
        protected InvoicePdfService $pdf,
        protected InvoiceMailService $mail,
        protected QuotationBillingService $billing
    ) {}

    public function billableQuotations(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'include_fully_invoiced' => ['nullable', 'boolean'],
        ]);

        $rows = $this->billing->listBillableQuotations(
            (int) $request->user()->organization_id,
            (int) $data['customer_id'],
            (bool) ($data['include_fully_invoiced'] ?? false)
        );

        return $this->success($rows);
    }

    public function quotationBillingSummary(Request $request, int $quotation): JsonResponse
    {
        $model = \App\Modules\Sales\Models\Quotation::query()
            ->where('organization_id', $request->user()->organization_id)
            ->with(['project', 'convertedProject'])
            ->findOrFail($quotation);

        return $this->success($this->billing->billingSummary($model));
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->invoices->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'status', 'customer_id', 'invoice_type', 'sort']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($invoice) => new InvoiceResource($invoice))
        );
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        try {
            $invoice = $this->invoices->create(
                $request->user()->organization_id,
                $request->user()->id,
                $request->validated()
            );

            return $this->created(new InvoiceResource($invoice));
        } catch (ValidationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return $this->success(new InvoiceResource(
            $this->invoices->loadFull($invoice)
        ));
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        try {
            $invoice = $this->invoices->update(
                $invoice,
                $request->validated(),
                $request->user()->id
            );

            return $this->success(new InvoiceResource($invoice));
        } catch (ValidationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            $status = str_contains(strtolower($e->getMessage()), 'posted') ? 409 : 422;

            return $this->error($e->getMessage(), $status);
        }
    }

    public function destroy(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $this->invoices->delete(
                $invoice,
                $request->user()->id,
                $request->input('reason')
            );

            return $this->success(null, 'Invoice archived');
        } catch (InvalidArgumentException $e) {
            $status = str_contains(strtolower($e->getMessage()), 'posted') ? 409 : 422;

            return $this->error($e->getMessage(), $status);
        }
    }

    public function post(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $invoice = $this->invoices->postInvoice($invoice, $request->user()->id);

            GenerateInvoicePdfJob::dispatch($invoice->id, $invoice->organization_id);

            return $this->success(new InvoiceResource($invoice), 'Invoice posted');
        } catch (ValidationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            $status = str_contains(strtolower($e->getMessage()), 'already been posted') ? 409 : 422;

            return $this->error($e->getMessage(), $status);
        }
    }

    public function submit(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            return $this->success(
                new InvoiceResource($this->invoices->submit($invoice, $request->user()->id)),
                'Invoice submitted'
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function approve(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            return $this->success(
                new InvoiceResource($this->invoices->approve($invoice, $request->user()->id)),
                'Invoice approved'
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function reject(Request $request, Invoice $invoice): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            return $this->success(
                new InvoiceResource($this->invoices->reject($invoice, $request->user()->id, $data['reason'])),
                'Invoice rejected'
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function pdf(Invoice $invoice): Response|JsonResponse
    {
        $cacheKey = "invoice_pdf:{$invoice->organization_id}:{$invoice->id}";
        $cached = Cache::get($cacheKey);

        if ($cached) {
            $binary = base64_decode($cached, true) ?: $cached;
            $filename = "{$invoice->invoice_number}-rev{$invoice->revision_number}.pdf";

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        GenerateInvoicePdfJob::dispatchSync($invoice->id, $invoice->organization_id);
        $cached = Cache::get($cacheKey);

        if ($cached) {
            $binary = base64_decode($cached, true) ?: $cached;
            $filename = "{$invoice->invoice_number}-rev{$invoice->revision_number}.pdf";

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        return $this->pdf->download($invoice);
    }

    public function preview(Invoice $invoice)
    {
        return $this->pdf->stream($invoice);
    }

    public function email(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string'],
        ]);

        try {
            $this->mail->send(
                $invoice,
                $validated['email'],
                $validated['subject'] ?? null,
                $validated['message'] ?? null,
                $request->user()->id
            );

            return $this->success(null, 'Invoice email sent');
        } catch (\Throwable $e) {
            return $this->error('Failed to send email: ' . $e->getMessage(), 500);
        }
    }

    public function recordPayment(RecordInvoicePaymentRequest $request, Invoice $invoice): JsonResponse
    {
        try {
            $payment = $this->payments->recordPayment(
                $invoice,
                $request->user()->id,
                $request->validated()
            );

            return $this->created(new InvoicePaymentResource($payment));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function creditNote(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'vat_amount' => ['nullable', 'numeric', 'min:0'],
            'credit_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string'],
            'settlement' => ['nullable', 'in:reduce_ar,customer_credit'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'lines' => ['nullable', 'array'],
            'lines.*.invoice_line_id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required_with:lines', 'numeric', 'gt:0'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
        ]);

        try {
            $creditNote = $this->invoices->createCreditNote($invoice, $request->user()->id, $validated);

            return $this->created([
                'credit_note' => $creditNote,
                'invoice' => new InvoiceResource($this->invoices->loadFull($invoice->fresh())),
            ], 'Credit note created');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function debitNote(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'subtotal' => ['required', 'numeric', 'min:0'],
            'vat_amount' => ['nullable', 'numeric', 'min:0'],
            'debit_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string'],
        ]);

        try {
            $debitNote = $this->invoices->createDebitNote($invoice, $request->user()->id, $validated);

            return $this->created([
                'debit_note' => $debitNote,
                'invoice' => new InvoiceResource($this->invoices->loadFull($invoice->fresh())),
            ], 'Debit note created');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function revision(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $version = $this->invoices->createRevision(
                $invoice,
                $request->user()->id,
                $request->input('change_summary')
            );

            return $this->success([
                'invoice' => new InvoiceResource($this->invoices->loadFull($invoice->fresh())),
                'version' => $version,
            ], 'Revision created');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function cancel(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            $invoice = $this->invoices->cancel(
                $invoice,
                $request->user()->id,
                $request->input('reason')
            );

            return $this->success(new InvoiceResource($invoice), 'Invoice cancelled');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function agingSummary(Request $request): JsonResponse
    {
        $summary = $this->invoices->agingSummary($request->user()->organization_id);
        $stats = $this->invoices->dashboardStats($request->user()->organization_id);

        return $this->success(array_merge($summary, $stats));
    }
}
