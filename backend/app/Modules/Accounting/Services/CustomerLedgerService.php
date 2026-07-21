<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Core\Models\Organization;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoicePayment;
use App\Support\PdfImage;
use App\Support\PdfRenderer;
use App\Modules\Sales\Models\QuotationTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\Response;

class CustomerLedgerService
{
    /**
     * Build authoritative customer subledger for a date range.
     *
     * @return array{
     *   customer: array,
     *   period: array{from:string,to:string},
     *   opening_balance: float,
     *   opening_nature: string,
     *   closing_balance: float,
     *   closing_nature: string,
     *   closing_label: string,
     *   total_debit: float,
     *   total_credit: float,
     *   movements: list<array>,
     *   classic_rows: list<array>,
     *   classic_debit_total: float,
     *   classic_credit_total: float,
     *   ageing: array
     * }
     */
    public function build(Customer $customer, string $from, string $to): array
    {
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->endOfDay();

        $opening = $this->balanceBefore($customer, $fromDate->toDateString());
        $movements = $this->movementsInRange($customer, $fromDate->toDateString(), $toDate->toDateString());

        $running = $opening;
        $enriched = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($movements as $row) {
            $running = round($running + $row['debit'] - $row['credit'], 4);
            $totalDebit = round($totalDebit + $row['debit'], 4);
            $totalCredit = round($totalCredit + $row['credit'], 4);
            $nature = $this->nature($running);
            $enriched[] = array_merge($row, [
                'running_balance' => abs($running),
                'balance_signed' => $running,
                'balance_nature' => $nature['side'],
                'balance_label' => $nature['label'],
            ]);
        }

        $closingNature = $this->nature($running);
        $classic = $this->classicRows($opening, $enriched, $running);

        return [
            'customer' => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->billing_address ?? $customer->address,
                'tin_number' => $customer->tin_number,
                'bin_number' => $customer->bin_number,
            ],
            'period' => [
                'from' => $fromDate->toDateString(),
                'to' => $toDate->toDateString(),
            ],
            'opening_balance' => abs($opening),
            'opening_signed' => $opening,
            'opening_nature' => $this->nature($opening)['side'],
            'closing_balance' => abs($running),
            'closing_signed' => $running,
            'closing_nature' => $closingNature['side'],
            'closing_label' => $closingNature['label'],
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'movements' => $enriched,
            'classic_rows' => $classic['rows'],
            'classic_debit_total' => $classic['debit_total'],
            'classic_credit_total' => $classic['credit_total'],
            'ageing' => $this->ageing($customer),
        ];
    }

    public function balanceBefore(Customer $customer, string $beforeDate): float
    {
        $running = (float) $customer->opening_balance;
        foreach ($this->movementsInRange($customer, null, Carbon::parse($beforeDate)->subDay()->toDateString()) as $row) {
            $running = round($running + $row['debit'] - $row['credit'], 4);
        }

        return $running;
    }

    /**
     * @return list<array{date:string,type:string,voucher_type:string,voucher_number:string,particulars:string,reference_id:int,debit:float,credit:float,due_date:?string,payment_status:?string}>
     */
    public function movementsInRange(Customer $customer, ?string $from, ?string $to): array
    {
        $invoiceQuery = Invoice::query()
            ->where('customer_id', $customer->id)
            ->where(function ($q) {
                $q->whereIn('status', ['unpaid', 'posted', 'partial', 'paid', 'overdue', 'refunded'])
                    ->orWhereIn('document_status', ['posted', 'voided']);
            });

        if ($from) {
            $invoiceQuery->whereDate('invoice_date', '>=', $from);
        }
        if ($to) {
            $invoiceQuery->whereDate('invoice_date', '<=', $to);
        }

        $entries = collect();

        foreach ($invoiceQuery->orderBy('invoice_date')->orderBy('id')->get() as $invoice) {
            $isCreditNote = in_array($invoice->invoice_type, ['credit_note'], true);
            $amount = (float) $invoice->total_amount;
            $entries->push([
                'date' => $invoice->invoice_date->format('Y-m-d'),
                'type' => $isCreditNote ? 'credit_note' : 'invoice',
                'voucher_type' => $isCreditNote ? 'Credit Note' : 'Sales',
                'voucher_number' => (string) $invoice->invoice_number,
                'particulars' => $isCreditNote ? 'Credit Note' : 'Sales',
                'reference_id' => $invoice->id,
                'debit' => $isCreditNote ? 0.0 : $amount,
                'credit' => $isCreditNote ? $amount : 0.0,
                'due_date' => $invoice->due_date?->format('Y-m-d'),
                'payment_status' => $invoice->payment_status ?? $invoice->status,
            ]);
        }

        $paymentQuery = InvoicePayment::query()
            ->whereHas('invoice', fn ($q) => $q->where('customer_id', $customer->id));
        if ($from) {
            $paymentQuery->whereDate('payment_date', '>=', $from);
        }
        if ($to) {
            $paymentQuery->whereDate('payment_date', '<=', $to);
        }

        foreach ($paymentQuery->with('invoice')->orderBy('payment_date')->orderBy('id')->get() as $payment) {
            $isBank = in_array($payment->payment_method, ['bank_transfer', 'cheque', 'card'], true);
            $entries->push([
                'date' => $payment->payment_date->format('Y-m-d'),
                'type' => $payment->is_advance ? 'advance' : 'receipt',
                'voucher_type' => 'Receipt',
                'voucher_number' => (string) ($payment->receipt_number ?: $payment->payment_number),
                'particulars' => $isBank ? 'Bank Account' : 'Cash Account',
                'reference_id' => $payment->id,
                'debit' => 0.0,
                'credit' => (float) $payment->amount,
                'due_date' => null,
                'payment_status' => null,
            ]);
        }

        return $entries->sortBy([
            ['date', 'asc'],
            ['voucher_number', 'asc'],
        ])->values()->all();
    }

    /**
     * Classic ledger presentation rows including opening and balancing closing line.
     * Closing balance line does NOT create a journal entry.
     *
     * @param  list<array>  $movements
     * @return array{rows:list<array>,debit_total:float,credit_total:float}
     */
    public function classicRows(float $openingSigned, array $movements, float $closingSigned): array
    {
        $rows = [];
        $debitTotal = 0.0;
        $creditTotal = 0.0;

        if (abs($openingSigned) > 0.00005) {
            $side = $openingSigned >= 0 ? 'debit' : 'credit';
            $amount = abs($openingSigned);
            $rows[] = [
                'date' => null,
                'particulars' => $side === 'debit' ? 'To Opening Balance' : 'By Opening Balance',
                'voucher_type' => '',
                'voucher_number' => '',
                'debit' => $side === 'debit' ? $amount : 0.0,
                'credit' => $side === 'credit' ? $amount : 0.0,
                'is_opening' => true,
                'is_closing' => false,
            ];
            $debitTotal += $side === 'debit' ? $amount : 0;
            $creditTotal += $side === 'credit' ? $amount : 0;
        }

        foreach ($movements as $row) {
            $isDebit = $row['debit'] > 0;
            $particulars = ($isDebit ? 'To ' : 'By ').$row['particulars'];
            $rows[] = [
                'date' => $row['date'],
                'particulars' => $particulars,
                'voucher_type' => $row['voucher_type'],
                'voucher_number' => $row['voucher_number'],
                'debit' => (float) $row['debit'],
                'credit' => (float) $row['credit'],
                'is_opening' => false,
                'is_closing' => false,
            ];
            $debitTotal = round($debitTotal + $row['debit'], 4);
            $creditTotal = round($creditTotal + $row['credit'], 4);
        }

        // Presentation-only balancing closing line (does not post to GL).
        $diff = round($debitTotal - $creditTotal, 4);
        if (abs($diff) > 0.00005) {
            if ($diff > 0) {
                $rows[] = [
                    'date' => null,
                    'particulars' => 'By Closing Balance',
                    'voucher_type' => '',
                    'voucher_number' => '',
                    'debit' => 0.0,
                    'credit' => $diff,
                    'is_opening' => false,
                    'is_closing' => true,
                ];
                $creditTotal = round($creditTotal + $diff, 4);
            } else {
                $rows[] = [
                    'date' => null,
                    'particulars' => 'To Closing Balance',
                    'voucher_type' => '',
                    'voucher_number' => '',
                    'debit' => abs($diff),
                    'credit' => 0.0,
                    'is_opening' => false,
                    'is_closing' => true,
                ];
                $debitTotal = round($debitTotal + abs($diff), 4);
            }
        }

        return [
            'rows' => $rows,
            'debit_total' => $debitTotal,
            'credit_total' => $creditTotal,
            'true_closing_signed' => $closingSigned,
        ];
    }

    /**
     * @return array{side:string,label:string}
     */
    public function nature(float $signedBalance): array
    {
        if (abs($signedBalance) < 0.00005) {
            return ['side' => 'zero', 'label' => 'Zero balance'];
        }
        if ($signedBalance > 0) {
            return ['side' => 'Dr', 'label' => 'Receivable from customer'];
        }

        return ['side' => 'Cr', 'label' => 'Advance received from customer'];
    }

    public function ageing(Customer $customer): array
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->where(function ($q) {
                $q->whereIn('status', ['unpaid', 'posted', 'partial', 'overdue'])
                    ->orWhereIn('payment_status', ['unpaid', 'partially_paid']);
            })
            ->where('balance_amount', '>', 0)
            ->get();

        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            '90_plus' => 0.0,
        ];

        foreach ($invoices as $invoice) {
            $due = $invoice->due_date ? Carbon::parse($invoice->due_date)->startOfDay() : Carbon::parse($invoice->invoice_date)->startOfDay();
            $days = $due->diffInDays(now()->startOfDay(), false);
            $amount = (float) $invoice->balance_amount;
            if ($days <= 0) {
                $buckets['current'] += $amount;
            } elseif ($days <= 30) {
                $buckets['1_30'] += $amount;
            } elseif ($days <= 60) {
                $buckets['31_60'] += $amount;
            } elseif ($days <= 90) {
                $buckets['61_90'] += $amount;
            } else {
                $buckets['90_plus'] += $amount;
            }
        }

        return array_map(fn ($v) => round($v, 4), $buckets);
    }

    public function downloadClassicPdf(Customer $customer, string $from, string $to, ?int $generatedBy = null): Response
    {
        $ledger = $this->build($customer, $from, $to);
        $org = Organization::query()->find($customer->organization_id);
        $template = QuotationTemplate::query()
            ->where('organization_id', $customer->organization_id)
            ->where('is_default', true)
            ->first();
        $logoPath = PdfImage::resolvePublicStoragePath($template?->logo_path);

        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.customer-classic-ledger', [
            'ledger' => $ledger,
            'companyName' => $org?->name ?? 'Alektra Renewable',
            'companyAddress' => $org?->address ?? '',
            'companyBin' => $org?->bin_number ?? '',
            'companyPhone' => $org?->phone ?? '',
            'companyEmail' => $org?->email ?? '',
            'logoPath' => $logoPath,
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d-M-Y h:i A'),
            'generatedBy' => $generatedBy,
        ]));

        $binary = $pdf->output();
        if (strlen($binary) < 100 || ! str_starts_with($binary, '%PDF-')) {
            abort(500, 'Invalid ledger PDF generated.');
        }

        $filename = 'Customer-Ledger-'.($customer->code ?: $customer->id).'-'.$from.'-'.$to.'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function downloadModernPdf(Customer $customer, string $from, string $to, ?int $generatedBy = null): Response
    {
        $ledger = $this->build($customer, $from, $to);
        $org = Organization::query()->find($customer->organization_id);
        $template = QuotationTemplate::query()
            ->where('organization_id', $customer->organization_id)
            ->where('is_default', true)
            ->first();
        $logoPath = PdfImage::resolvePublicStoragePath($template?->logo_path);

        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.customer-modern-statement', [
            'ledger' => $ledger,
            'companyName' => $org?->name ?? 'Alektra Renewable',
            'companyAddress' => $org?->address ?? '',
            'companyBin' => $org?->bin_number ?? '',
            'companyPhone' => $org?->phone ?? '',
            'companyEmail' => $org?->email ?? '',
            'logoPath' => $logoPath,
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d-M-Y h:i A'),
            'generatedBy' => $generatedBy,
        ]));

        $binary = $pdf->output();
        if (strlen($binary) < 100 || ! str_starts_with($binary, '%PDF-')) {
            abort(500, 'Invalid statement PDF generated.');
        }

        $filename = 'Customer-Statement-'.($customer->code ?: $customer->id).'-'.$from.'-'.$to.'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }
}
