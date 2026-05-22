<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $payment->receipt_number }} - Payment Receipt</title>
    <style>
        @page { margin: 80px 40px 60px 40px; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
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
        <div class="company-name">Alektra Renewable</div>
        <div style="font-size:8px;color:#64748b;">{{ $template?->office_address ?? 'Dhaka, Bangladesh' }}</div>
        <div class="receipt-title">Official Payment Receipt</div>
        <div class="receipt-no">Receipt No: <strong>{{ $payment->receipt_number }}</strong> &nbsp;|&nbsp; Payment Ref: {{ $payment->payment_number }}</div>
    </div>

    <div class="amount-box">
        <div class="label">Amount Received</div>
        <div class="amount">BDT {{ number_format($payment->amount, 2) }}</div>
    </div>

    <table class="details">
        <tr><td class="label">Received From</td><td><strong>{{ $customer?->name ?? 'N/A' }}</strong></td></tr>
        <tr><td class="label">Invoice Number</td><td>{{ $invoice->invoice_number }}</td></tr>
        <tr><td class="label">Payment Date</td><td>{{ $payment->payment_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Payment Method</td><td>{{ ucwords(str_replace('_', ' ', $payment->payment_method)) }}</td></tr>
        @if($payment->reference_no)<tr><td class="label">Reference No.</td><td>{{ $payment->reference_no }}</td></tr>@endif
        @if($payment->is_advance)<tr><td class="label">Type</td><td>Customer Advance</td></tr>@endif
        @if($payment->allocated_from_advance)<tr><td class="label">Type</td><td>Advance Allocation</td></tr>@endif
        <tr><td class="label">Invoice Balance After</td><td>BDT {{ number_format($invoice->balance_amount, 2) }}</td></tr>
        @if($payment->notes)<tr><td class="label">Notes</td><td>{{ $payment->notes }}</td></tr>@endif
    </table>

    <div class="sig-line">Authorized Signature</div>

    <div class="footer">
        {{ $template?->footer_thank_you ?? 'Thank you for your payment' }}<br>
        This is a computer-generated receipt.
    </div>
</body>
</html>
