<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Core\Models\Organization;
use App\Modules\Procurement\Models\PurchaseReturn;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Models\VendorBill;
use App\Modules\Procurement\Models\VendorBillPayment;
use App\Support\PdfImage;
use App\Support\PdfRenderer;
use App\Modules\Sales\Models\QuotationTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\Response;

class SupplierLedgerService
{
    /**
     * Build authoritative supplier subledger for a date range.
     *
     * Signed convention (AP): positive = we owe supplier (Cr liability).
     * Bills CREDIT, payments DEBIT. Running = opening + credit − debit.
     *
     * @return array{
     *   supplier: array,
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
    public function build(Supplier $supplier, string $from, string $to): array
    {
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->endOfDay();

        $opening = $this->balanceBefore($supplier, $fromDate->toDateString());
        $movements = $this->movementsInRange($supplier, $fromDate->toDateString(), $toDate->toDateString());

        $running = $opening;
        $enriched = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($movements as $row) {
            $running = round($running + $row['credit'] - $row['debit'], 4);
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
            'supplier' => [
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'tin_number' => $supplier->tin_number,
                'bin_number' => $supplier->bin_number,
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
            'ageing' => $this->ageing($supplier),
        ];
    }

    public function balanceBefore(Supplier $supplier, string $beforeDate): float
    {
        $running = (float) $supplier->opening_balance;
        foreach ($this->movementsInRange($supplier, null, Carbon::parse($beforeDate)->subDay()->toDateString()) as $row) {
            $running = round($running + $row['credit'] - $row['debit'], 4);
        }

        return $running;
    }

    /**
     * @return list<array{date:string,type:string,voucher_type:string,voucher_number:string,particulars:string,reference_id:int,debit:float,credit:float,due_date:?string,payment_status:?string}>
     */
    public function movementsInRange(Supplier $supplier, ?string $from, ?string $to): array
    {
        $billQuery = VendorBill::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', ['posted', 'partial', 'paid']);

        if ($from) {
            $billQuery->whereDate('bill_date', '>=', $from);
        }
        if ($to) {
            $billQuery->whereDate('bill_date', '<=', $to);
        }

        $entries = collect();

        foreach ($billQuery->orderBy('bill_date')->orderBy('id')->get() as $bill) {
            $amount = (float) $bill->total_amount;
            $entries->push([
                'date' => $bill->bill_date->format('Y-m-d'),
                'type' => 'bill',
                'voucher_type' => 'Purchase',
                'voucher_number' => (string) $bill->bill_number,
                'particulars' => 'Purchase',
                'reference_id' => $bill->id,
                'debit' => 0.0,
                'credit' => $amount,
                'due_date' => $bill->due_date?->format('Y-m-d'),
                'payment_status' => $bill->status,
            ]);
        }

        $paymentQuery = VendorBillPayment::query()
            ->where(function ($q) use ($supplier) {
                $q->where('supplier_id', $supplier->id)
                    ->orWhereHas('vendorBill', fn ($b) => $b->where('supplier_id', $supplier->id));
            });
        if ($from) {
            $paymentQuery->whereDate('payment_date', '>=', $from);
        }
        if ($to) {
            $paymentQuery->whereDate('payment_date', '<=', $to);
        }

        foreach ($paymentQuery->with('vendorBill')->orderBy('payment_date')->orderBy('id')->get() as $payment) {
            $isBank = in_array($payment->payment_method, ['bank_transfer', 'cheque', 'card'], true);
            $entries->push([
                'date' => $payment->payment_date->format('Y-m-d'),
                'type' => $payment->is_advance ? 'advance' : 'payment',
                'voucher_type' => 'Payment',
                'voucher_number' => (string) ($payment->receipt_number ?: $payment->payment_number),
                'particulars' => $isBank ? 'Bank Account' : 'Cash Account',
                'reference_id' => $payment->id,
                'debit' => (float) $payment->amount,
                'credit' => 0.0,
                'due_date' => null,
                'payment_status' => null,
            ]);
        }

        // Posted purchase returns reduce AP (debit) so GL control matches the supplier subledger.
        $returnQuery = PurchaseReturn::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', 'posted')
            ->whereNotNull('vendor_bill_id');
        if ($from) {
            $returnQuery->whereDate('return_date', '>=', $from);
        }
        if ($to) {
            $returnQuery->whereDate('return_date', '<=', $to);
        }

        foreach ($returnQuery->orderBy('return_date')->orderBy('id')->get() as $purchaseReturn) {
            $entries->push([
                'date' => $purchaseReturn->return_date->format('Y-m-d'),
                'type' => 'purchase_return',
                'voucher_type' => 'Purchase Return',
                'voucher_number' => (string) $purchaseReturn->return_number,
                'particulars' => 'Purchase Return',
                'reference_id' => $purchaseReturn->id,
                'debit' => (float) $purchaseReturn->total_amount,
                'credit' => 0.0,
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
     * Positive opening (payable) posts to the Credit side (By Opening Balance).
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
            // AP: positive = Cr payable → By Opening Balance
            $side = $openingSigned >= 0 ? 'credit' : 'debit';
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
            return ['side' => 'Cr', 'label' => 'Payable to supplier'];
        }

        return ['side' => 'Dr', 'label' => 'Advance paid to supplier'];
    }

    public function ageing(Supplier $supplier): array
    {
        $bills = VendorBill::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('status', ['posted', 'partial'])
            ->where('balance_amount', '>', 0)
            ->get();

        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            '90_plus' => 0.0,
        ];

        foreach ($bills as $bill) {
            $due = $bill->due_date ? Carbon::parse($bill->due_date)->startOfDay() : Carbon::parse($bill->bill_date)->startOfDay();
            $days = $due->diffInDays(now()->startOfDay(), false);
            $amount = (float) $bill->balance_amount;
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

    public function downloadClassicPdf(Supplier $supplier, string $from, string $to, ?int $generatedBy = null): Response
    {
        $ledger = $this->build($supplier, $from, $to);
        $org = Organization::query()->find($supplier->organization_id);
        $template = QuotationTemplate::query()
            ->where('organization_id', $supplier->organization_id)
            ->where('is_default', true)
            ->first();
        $logoPath = PdfImage::resolvePublicStoragePath($template?->logo_path);

        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.supplier-classic-ledger', [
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

        $filename = 'Supplier-Ledger-'.($supplier->code ?: $supplier->id).'-'.$from.'-'.$to.'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function downloadModernPdf(Supplier $supplier, string $from, string $to, ?int $generatedBy = null): Response
    {
        $ledger = $this->build($supplier, $from, $to);
        $org = Organization::query()->find($supplier->organization_id);
        $template = QuotationTemplate::query()
            ->where('organization_id', $supplier->organization_id)
            ->where('is_default', true)
            ->first();
        $logoPath = PdfImage::resolvePublicStoragePath($template?->logo_path);

        $pdf = PdfRenderer::configure(Pdf::loadView('pdf.supplier-modern-statement', [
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

        $filename = 'Supplier-Statement-'.($supplier->code ?: $supplier->id).'-'.$from.'-'.$to.'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }
}
