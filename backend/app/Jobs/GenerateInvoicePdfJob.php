<?php

namespace App\Jobs;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Services\InvoicePdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateInvoicePdfJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public int $invoiceId,
        public int $organizationId,
    ) {}

    public function handle(InvoicePdfService $pdfService): void
    {
        $invoice = Invoice::query()
            ->where('organization_id', $this->organizationId)
            ->findOrFail($this->invoiceId);

        $output = $pdfService->output($invoice);
        $cacheKey = InvoicePdfService::cacheKey($invoice);

        Cache::put($cacheKey, base64_encode($output), config('security.pdf_cache_ttl', 3600));
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('jobs')->error('GenerateInvoicePdfJob failed', [
            'invoice_id' => $this->invoiceId,
            'organization_id' => $this->organizationId,
            'error' => $exception->getMessage(),
        ]);
    }

    public function cacheKey(): string
    {
        return "invoice_pdf:{$this->organizationId}:{$this->invoiceId}";
    }
}
