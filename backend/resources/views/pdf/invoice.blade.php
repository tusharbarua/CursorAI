<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }} - Invoice</title>
    <style>
        @page { margin: 18mm 14mm 22mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; line-height: 1.4; }
        .center { text-align: center; }
        .right { text-align: right; }
        .muted { color: #64748b; }
        .logo { max-height: 52px; max-width: 160px; margin: 0 auto 6px; display: block; }
        .tagline { font-size: 9px; color: #334155; margin: 2px 0; }
        .contact { font-size: 8.5px; color: #475569; margin: 1px 0; }
        .doc-title { font-size: 18px; font-weight: bold; letter-spacing: 1px; margin: 10px 0 6px; }
        .green-line { border: 0; border-top: 2.5px solid #059669; margin: 0 0 12px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-table td { vertical-align: top; padding: 0; width: 50%; }
        .bill-to-heading { font-size: 12px; font-weight: bold; margin-bottom: 4px; }
        .bill-line { font-size: 10px; margin: 1px 0; }
        .detail-row { margin: 2px 0; font-size: 9.5px; }
        .detail-label { color: #64748b; display: inline-block; min-width: 140px; }
        .items-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 4px; }
        .items-table th {
            background: #059669; color: #fff; padding: 6px 5px; font-size: 8px;
            text-transform: uppercase; text-align: left;
        }
        .items-table td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; font-size: 9.5px; }
        .items-table tr:nth-child(even) td { background: #f8fafc; }
        .totals { width: 52%; max-width: 280px; margin-left: auto; margin-top: 10px; border-collapse: collapse; }
        .totals td { padding: 4px 8px; font-size: 9.5px; }
        .totals .grand { background: #059669; color: #fff; font-weight: bold; font-size: 11px; }
        .bank-box {
            border: 1px solid #cbd5e1; padding: 8px 10px; margin-top: 14px;
        }
        .bank-box .title { font-weight: bold; font-size: 10px; margin-bottom: 4px; color: #059669; }
        .bank-box .row { font-size: 9px; margin: 2px 0; }
        .bank-box .lbl { color: #64748b; display: inline-block; min-width: 110px; }
        .footer-row { width: 100%; margin-top: 28px; border-collapse: collapse; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 36px; padding-top: 4px; font-size: 9px; width: 70%; }
        .qr-box { text-align: center; }
        .qr-box img { width: 78px; height: 78px; }
        .verify-code { font-family: monospace; font-size: 8px; color: #059669; font-weight: bold; }
        .vat-summary { background: #f0fdf4; border: 1px solid #bbf7d0; padding: 8px; margin-top: 12px; }
        .vat-summary table { width: 100%; }
        .vat-summary td { padding: 2px 4px; font-size: 9px; }
    </style>
</head>
@php
    $isZeroVat = ($invoice->vat_pricing_mode ?? null) === 'zero'
        || ((float) $invoice->vat_amount <= 0 && (float) $invoice->vat_rate <= 0);
    $companyName = $template?->company_name
        ?? $template?->header_title
        ?? 'ALEKTRA RENEWABLE';
    $legalName = trim((string) $companyName);
    if ($legalName === '' || stripos($legalName, 'ltd') === false && strtoupper($legalName) !== 'ALEKTRA RENEWABLE') {
        // Prefer configured name; fall back without inventing Ltd.
        $signatureCompany = $legalName !== '' ? $legalName : 'ALEKTRA RENEWABLE';
    } else {
        $signatureCompany = $legalName;
    }
@endphp
<body>
    <div class="center">
        @if($template?->logo_path)
            <img src="{{ public_path('storage/' . $template->logo_path) }}" class="logo" alt="Logo">
        @endif
        <div class="tagline">{{ $template?->header_text ?: 'Premium On-Grid, Off-Grid & Hybrid Solar Solutions — Certified EPC Contractor' }}</div>
        @php
            $phones = is_array($template?->phone_numbers) ? array_filter($template->phone_numbers) : [];
            $contact = $phones ? implode(' | ', $phones) : null;
        @endphp
        @if($contact || $template?->email)
            <div class="contact">
                @if($contact) Contact: {{ $contact }} @endif
                @if($contact && $template?->email) | @endif
                @if($template?->email) Email: {{ $template->email }} @endif
            </div>
        @endif
        @if($template?->office_address)
            <div class="contact">Office Address: {{ $template->office_address }}</div>
        @endif
        @if($template?->bin_number)
            <div class="contact">BIN: {{ $template->bin_number }}</div>
        @endif
        <div class="doc-title">INVOICE</div>
    </div>
    <hr class="green-line">

    <table class="meta-table">
        <tr>
            <td>
                <div class="bill-to-heading">BILL TO</div>
                @if($customer?->contact_person && $customer?->contact_person !== $customer?->name)
                    <div class="bill-line"><strong>{{ $customer->contact_person }}</strong></div>
                @endif
                @if($customer?->name)
                    <div class="bill-line"><strong>{{ $customer->name }}</strong></div>
                @endif
                @if($customer?->phone)
                    <div class="bill-line">{{ $customer->phone }}</div>
                @endif
                @if($customer?->billing_address || $customer?->office_address)
                    <div class="bill-line muted">{{ $customer->billing_address ?: $customer->office_address }}</div>
                @endif
                @if($customer?->bin_number)
                    <div class="bill-line">BIN: {{ $customer->bin_number }}</div>
                @endif
            </td>
            <td>
                <div class="detail-row"><span class="detail-label">Invoice Date</span>{{ $invoice->invoice_date?->format('d M Y') }}</div>
                @if($invoice->due_date)
                    <div class="detail-row"><span class="detail-label">Due Date</span>{{ $invoice->due_date->format('d M Y') }}</div>
                @endif
                @if($invoice->approved_quotation_reference || $invoice->quotation?->quotation_number)
                    <div class="detail-row"><span class="detail-label">Approved Quotation</span>{{ $invoice->approved_quotation_reference ?: $invoice->quotation?->quotation_number }}</div>
                @endif
                @if($invoice->work_order_reference)
                    <div class="detail-row"><span class="detail-label">Work Order Reference</span>{{ $invoice->work_order_reference }}</div>
                @endif
                @if($invoice->work_order_date)
                    <div class="detail-row"><span class="detail-label">Work Order Date</span>{{ $invoice->work_order_date->format('d M Y') }}</div>
                @endif
                <div class="detail-row"><span class="detail-label">Invoice Number</span><strong>{{ $invoice->invoice_number }}</strong></div>
                @if($invoice->project?->name)
                    <div class="detail-row"><span class="detail-label">Project Name</span>{{ $invoice->project->name }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th width="38%">Description</th>
                <th width="8%" class="center">Qty</th>
                <th width="8%" class="center">Unit</th>
                <th width="15%" class="right">Rate</th>
                <th width="13%" class="right">VAT</th>
                <th width="18%" class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($lines as $line)
            <tr>
                <td>{{ $line->description }}</td>
                <td class="center">{{ number_format((float) $line->quantity, 2) }}</td>
                <td class="center">{{ $line->unit }}</td>
                <td class="right">BDT {{ number_format((float) $line->unit_price, 2) }}</td>
                <td class="right">BDT {{ number_format((float) $line->vat_amount, 2) }}</td>
                <td class="right">BDT {{ number_format((float) $line->line_total, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="right">BDT {{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
        @if((float) $invoice->discount_amount > 0)
        <tr><td>Discount</td><td class="right">- BDT {{ number_format((float) $invoice->discount_amount, 2) }}</td></tr>
        @endif
        @unless($isZeroVat)
        <tr><td>VAT ({{ number_format((float) $invoice->vat_rate, 2) }}%)</td><td class="right">BDT {{ number_format((float) $invoice->vat_amount, 2) }}</td></tr>
        @else
        <tr><td>VAT</td><td class="right">BDT 0.00</td></tr>
        @endunless
        <tr class="grand"><td>Grand Total</td><td class="right">BDT {{ number_format((float) $invoice->total_amount, 2) }}</td></tr>
        @if((float) $invoice->paid_amount > 0)
        <tr><td>Paid</td><td class="right">BDT {{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
        <tr><td><strong>Balance Due</strong></td><td class="right"><strong>BDT {{ number_format((float) $invoice->balance_amount, 2) }}</strong></td></tr>
        @endif
    </table>

    @unless($isZeroVat)
    <div class="vat-summary">
        <table>
            <tr>
                <td class="muted">VAT Type</td>
                <td><strong>{{ ucfirst((string) ($invoice->vat_type ?: 'standard')) }}</strong></td>
                <td class="muted">VAT Rate</td>
                <td><strong>{{ number_format((float) $invoice->vat_rate, 2) }}%</strong></td>
            </tr>
            <tr>
                <td class="muted">Taxable Value</td>
                <td><strong>BDT {{ number_format((float) $invoice->subtotal - (float) $invoice->discount_amount, 2) }}</strong></td>
                <td class="muted">VAT Amount</td>
                <td><strong>BDT {{ number_format((float) $invoice->vat_amount, 2) }}</strong></td>
            </tr>
            @if($invoice->mushak_challan_no)
            <tr>
                <td class="muted">Mushak Challan No.</td>
                <td colspan="3"><strong>{{ $invoice->mushak_challan_no }}</strong></td>
            </tr>
            @endif
        </table>
    </div>
    @endunless

    @php
        $hasBank = !empty($bankDetails) && collect($bankDetails)->filter()->isNotEmpty();
    @endphp
    @if($hasBank || $template?->payment_instructions)
    <div class="bank-box">
        <div class="title">Bank Account Information</div>
        @if($template?->payment_instructions)
            <div class="row">{{ $template->payment_instructions }}</div>
        @endif
        @foreach([
            'account_name' => 'Account Name',
            'bank_name' => 'Bank Name',
            'branch' => 'Branch',
            'account_number' => 'Account Number',
            'routing_number' => 'Routing Number',
            'swift' => 'SWIFT',
        ] as $key => $label)
            @if(!empty($bankDetails[$key]))
                <div class="row"><span class="lbl">{{ $label }}</span>{{ $bankDetails[$key] }}</div>
            @endif
        @endforeach
    </div>
    @endif

    @if($invoice->notes)
    <div style="margin-top:12px;">
        <strong>Notes</strong>
        <div class="muted">{{ $invoice->notes }}</div>
    </div>
    @endif

    <table class="footer-row">
        <tr>
            <td width="58%" valign="bottom">
                @if($template?->signature_block)
                    <div style="font-size:9px;">{!! nl2br(e($template->signature_block)) !!}</div>
                @else
                    <div class="sig-line">
                        Authorized Signature<br>
                        <strong>{{ $signatureCompany }}</strong>
                    </div>
                @endif
            </td>
            <td width="42%" class="qr-box" valign="bottom">
                <img src="{{ $qrUrl }}" alt="QR Code">
                <div class="verify-code">{{ $verificationCode }}</div>
                <div class="muted" style="font-size:7px;">Scan to verify invoice authenticity</div>
            </td>
        </tr>
    </table>
</body>
</html>
