<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $payment->receipt_number }} - {{ $receiptTitle }}</title>
    <style>
        @include('pdf.partials.page-margins')

        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.5; }
        .header { text-align: center; border-bottom: 3px solid #059669; padding-bottom: 12px; margin-bottom: 20px; }
        .company-name { font-size: 18px; font-weight: bold; color: #059669; }
        .receipt-title { font-size: 14px; font-weight: bold; color: #0f172a; margin-top: 6px; }
        .receipt-no { font-size: 11px; color: #64748b; margin-top: 4px; }
        .amount-box { background: #059669; color: #fff; text-align: center; padding: 16px; margin: 20px 0; border-radius: 4px; }
        .amount-box .label { font-size: 10px; opacity: 0.9; }
        .amount-box .amount { font-size: 22px; font-weight: bold; margin-top: 4px; }
        .details { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .details td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; }
        .details .label { color: #64748b; width: 35%; }
        .footer { margin-top: 30px; text-align: center; font-size: 8px; color: #64748b; border-top: 1px solid #cbd5e1; padding-top: 10px; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 50px; padding-top: 4px; font-size: 9px; width: 200px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="company-name">{{ $template?->company_name ?? $template?->header_title ?? 'Alektra Renewable' }}</div>
        <div style="font-size:8px;color:#64748b;">{{ $template?->office_address ?? 'Dhaka, Bangladesh' }}</div>
        <div class="receipt-title">{{ $receiptTitle }}</div>
        <div class="receipt-no">Receipt No: <strong>{{ $payment->receipt_number }}</strong> &nbsp;|&nbsp; Payment Ref: {{ $payment->payment_number }}</div>
    </div>

    <div class="amount-box">
        <div class="label">{{ $isUnappliedAdvance ? 'Advance Received' : ($isAllocation ? 'Amount Applied' : 'Amount Received') }}</div>
        <div class="amount">BDT {{ number_format($payment->amount, 2) }}</div>
    </div>

    <table class="details">
        <tr><td class="label">Received From</td><td><strong>{{ $customer?->name ?? 'N/A' }}</strong></td></tr>
        @if($invoice)
        <tr><td class="label">Invoice Number</td><td>{{ $invoice->invoice_number }}</td></tr>
        @else
        <tr><td class="label">Invoice Number</td><td>Unapplied (pre-invoice advance)</td></tr>
        @endif
        <tr><td class="label">Payment Date</td><td>{{ $payment->payment_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Payment Method</td><td>{{ ucwords(str_replace('_', ' ', $payment->payment_method)) }}</td></tr>
        @if($payment->reference_no)<tr><td class="label">Reference No.</td><td>{{ $payment->reference_no }}</td></tr>@endif
        @if($isUnappliedAdvance)
        <tr><td class="label">Type</td><td>Customer Advance / Unapplied Receipt</td></tr>
        <tr><td class="label">Unallocated Balance</td><td>BDT {{ number_format((float) ($payment->unallocated_amount ?? $payment->amount), 2) }}</td></tr>
        @elseif($isAllocation)
        <tr><td class="label">Type</td><td>Advance Allocation (no second bank debit)</td></tr>
        <tr><td class="label">Invoice Balance After</td><td>BDT {{ number_format((float) $invoice->balance_amount, 2) }}</td></tr>
        @else
        <tr><td class="label">Type</td><td>Payment Against Invoice</td></tr>
        <tr><td class="label">Invoice Balance After</td><td>BDT {{ number_format((float) $invoice->balance_amount, 2) }}</td></tr>
        @endif
        @if($payment->notes)<tr><td class="label">Notes</td><td>{{ $payment->notes }}</td></tr>@endif
    </table>

    <div class="sig-line">Authorized Signature</div>

    <div class="footer">
        {{ $template?->footer_thank_you ?? 'Thank you for your payment' }}<br>
        This is a computer-generated receipt.
    </div>
</body>
</html>
