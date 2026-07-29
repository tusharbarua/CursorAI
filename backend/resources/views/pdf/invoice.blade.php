<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }} - Sales Invoice</title>
    <style>
        @page { margin: 16mm 12mm 20mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; line-height: 1.4; }
        .center { text-align: center; }
        .right { text-align: right; }
        .muted { color: #64748b; }
        .logo { max-height: 52px; max-width: 160px; margin: 4px auto 6px; display: block; }
        .doc-title {
            font-size: 18px; font-weight: bold; letter-spacing: 1.5px;
            margin: 0 0 4px; color: #0f172a;
        }
        .company-name {
            font-size: 15px; font-weight: bold; letter-spacing: 0.8px;
            color: #059669; margin: 2px 0 4px;
        }
        .contact { font-size: 8.5px; color: #475569; margin: 1px 0; }
        .green-line { border: 0; border-top: 2.5px solid #059669; margin: 8px 0 12px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta-table td { vertical-align: top; padding: 0; width: 50%; }
        .section-heading { font-size: 11px; font-weight: bold; color: #059669; margin-bottom: 4px; text-transform: uppercase; }
        .customer-name { font-size: 13px; font-weight: bold; margin: 2px 0; }
        .bill-line { font-size: 9.5px; margin: 1px 0; }
        .detail-row { margin: 2px 0; font-size: 9.5px; }
        .detail-label { color: #64748b; display: inline-block; min-width: 130px; }
        .items-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 4px; }
        .items-table thead { display: table-header-group; }
        .items-table tr { page-break-inside: avoid; }
        .items-table th {
            background: #059669; color: #fff; padding: 6px 4px; font-size: 7.5px;
            text-transform: uppercase; text-align: left;
        }
        .items-table td { padding: 5px 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; font-size: 9px; word-wrap: break-word; }
        .items-table tr:nth-child(even) td { background: #f8fafc; }
        .totals { width: 55%; max-width: 300px; margin-left: auto; margin-top: 10px; border-collapse: collapse; }
        .totals td { padding: 4px 8px; font-size: 9.5px; }
        .totals .grand { background: #059669; color: #fff; font-weight: bold; font-size: 11px; }
        .amount-words { margin-top: 8px; font-size: 9px; font-style: italic; color: #334155; }
        .bank-box { border: 1px solid #cbd5e1; padding: 8px 10px; margin-top: 14px; page-break-inside: avoid; }
        .bank-box .title { font-weight: bold; font-size: 10px; margin-bottom: 4px; color: #059669; }
        .bank-box .row { font-size: 9px; margin: 2px 0; }
        .bank-box .lbl { color: #64748b; display: inline-block; min-width: 110px; }
        .footer-row { width: 100%; margin-top: 24px; border-collapse: collapse; page-break-inside: avoid; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 36px; padding-top: 4px; font-size: 9px; width: 75%; }
        .qr-box { text-align: center; }
        .qr-box img { width: 78px; height: 78px; }
        .verify-code { font-family: monospace; font-size: 8px; color: #059669; font-weight: bold; }
        .vat-summary { background: #f0fdf4; border: 1px solid #bbf7d0; padding: 8px; margin-top: 12px; page-break-inside: avoid; }
        .vat-summary table { width: 100%; }
        .vat-summary td { padding: 2px 4px; font-size: 9px; }
        .page-footer {
            position: fixed; bottom: -14mm; left: 0; right: 0;
            font-size: 7.5px; color: #64748b;
        }
        .page-footer .pagenum:after { content: counter(page); }
    </style>
</head>
@php
    $isZeroVat = ($invoice->vat_pricing_mode ?? null) === 'zero'
        || ((float) $invoice->vat_amount <= 0 && (float) $invoice->vat_rate <= 0);
    $companyName = strtoupper((string) ($template?->company_name ?? $template?->header_title ?? 'ALEKTRA RENEWABLE'));
    if ($companyName === '' || stripos($companyName, 'ALEKTRA') === false) {
        $companyName = 'ALEKTRA RENEWABLE';
    }
    $phones = is_array($template?->phone_numbers) ? array_filter($template->phone_numbers) : [];
    $contactLine = $phones ? implode(' | ', $phones) : null;
    $advanceApplied = (float) ($advanceApplied ?? 0);
    $directPayments = (float) ($directPayments ?? max(0, (float) $invoice->paid_amount - $advanceApplied));
    $creditNotes = (float) ($creditNoteApplied ?? 0);
    $amountWords = $amountInWords ?? 'ZERO TAKA ONLY';
    $generatedAt = $generatedAt ?? now()->format('d M Y H:i');
@endphp
<body>
    {{-- Header order: SALES INVOICE → logo → brand → address → BIN → contacts --}}
    <div class="center">
        <div class="doc-title">SALES INVOICE</div>
        @if($template?->logo_path)
            <img src="{{ public_path('storage/' . $template->logo_path) }}" class="logo" alt="Logo">
        @endif
        <div class="company-name">{{ $companyName }}</div>
        @if($template?->office_address)
            <div class="contact">{{ $template->office_address }}</div>
        @endif
        @if($template?->bin_number)
            <div class="contact"><strong>BIN:</strong> {{ $template->bin_number }}</div>
        @endif
        @if($contactLine || $template?->email)
            <div class="contact">
                @if($contactLine) {{ $contactLine }} @endif
                @if($contactLine && $template?->email) | @endif
                @if($template?->email) {{ $template->email }} @endif
            </div>
        @endif
        @if($template?->header_text)
            <div class="contact muted">{{ $template->header_text }}</div>
        @endif
    </div>
    <hr class="green-line">

    <table class="meta-table">
        <tr>
            <td>
                <div class="section-heading">Customer</div>
                <div class="customer-name">{{ $customer?->name ?? 'N/A' }}</div>
                @if($customer?->customer_code || $customer?->code)
                    <div class="bill-line"><span class="muted">Code:</span> {{ $customer->customer_code ?? $customer->code }}</div>
                @endif
                @if($customer?->billing_address || $customer?->office_address)
                    <div class="bill-line">{{ $customer->billing_address ?: $customer->office_address }}</div>
                @endif
                @if($customer?->contact_person)
                    <div class="bill-line"><span class="muted">Contact:</span> {{ $customer->contact_person }}</div>
                @endif
                @if($customer?->phone)
                    <div class="bill-line"><span class="muted">Phone:</span> {{ $customer->phone }}</div>
                @endif
                @if($customer?->email)
                    <div class="bill-line"><span class="muted">Email:</span> {{ $customer->email }}</div>
                @endif
                @if($customer?->bin_number)
                    <div class="bill-line"><span class="muted">Customer BIN:</span> {{ $customer->bin_number }}</div>
                @endif
                @if($invoice->project?->name)
                    <div class="bill-line" style="margin-top:6px;"><span class="muted">Project:</span> <strong>{{ $invoice->project->name }}</strong></div>
                @endif
                @if($invoice->approved_quotation_reference || $invoice->quotation?->quotation_number)
                    <div class="bill-line"><span class="muted">Quotation:</span> {{ $invoice->approved_quotation_reference ?: $invoice->quotation?->quotation_number }}</div>
                @endif
            </td>
            <td>
                <div class="section-heading">Invoice Details</div>
                <div class="detail-row"><span class="detail-label">Invoice Number</span><strong>{{ $invoice->invoice_number }}</strong></div>
                <div class="detail-row"><span class="detail-label">Invoice Date</span>{{ $invoice->invoice_date?->format('d M Y') }}</div>
                @if($invoice->due_date)
                    <div class="detail-row"><span class="detail-label">Due Date</span>{{ $invoice->due_date->format('d M Y') }}</div>
                @endif
                <div class="detail-row"><span class="detail-label">Document Status</span>{{ strtoupper((string) ($invoice->document_status ?: $invoice->status)) }}</div>
                <div class="detail-row"><span class="detail-label">Payment Status</span>{{ strtoupper((string) ($invoice->payment_status ?: $invoice->status)) }}</div>
                <div class="detail-row"><span class="detail-label">Currency</span>{{ $invoice->currency ?: 'BDT' }}</div>
                @if($invoice->payment_type || $template?->payment_terms)
                    <div class="detail-row"><span class="detail-label">Payment Terms</span>{{ $invoice->payment_type ?: $template?->payment_terms }}</div>
                @endif
                @if($invoice->creator?->name ?? $invoice->createdBy?->name ?? null)
                    <div class="detail-row"><span class="detail-label">Prepared By</span>{{ $invoice->creator->name ?? $invoice->createdBy->name }}</div>
                @endif
                <div class="detail-row"><span class="detail-label">Revision</span>{{ $invoice->revision_number }}</div>
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th width="4%">S/N</th>
                <th width="10%">SKU</th>
                <th width="16%">Product/Service</th>
                <th width="22%">Description</th>
                <th width="7%" class="center">Qty</th>
                <th width="6%" class="center">Unit</th>
                <th width="11%" class="right">Unit Price</th>
                <th width="10%" class="right">VAT/Tax</th>
                <th width="14%" class="right">Line Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($lines as $line)
            <tr>
                <td>{{ $line->line_number ?? $loop->iteration }}</td>
                <td>{{ $line->product?->sku ?? $line->sku ?? '—' }}</td>
                <td>{{ $line->product?->name ?? ($line->billing_category ? ucfirst($line->billing_category) : '—') }}</td>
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
        <tr><td>VAT @unless($isZeroVat)({{ number_format((float) $invoice->vat_rate, 2) }}%)@endunless</td><td class="right">BDT {{ number_format((float) $invoice->vat_amount, 2) }}</td></tr>
        <tr class="grand"><td>Invoice Total</td><td class="right">BDT {{ number_format((float) $invoice->total_amount, 2) }}</td></tr>
        @if($directPayments > 0.0001)
        <tr><td>Payment Received</td><td class="right">BDT {{ number_format($directPayments, 2) }}</td></tr>
        @endif
        @if($advanceApplied > 0.0001)
        <tr><td>Customer Advance Applied</td><td class="right">BDT {{ number_format($advanceApplied, 2) }}</td></tr>
        @elseif((float) $invoice->paid_amount > 0)
        <tr><td>Advance / Payment Applied</td><td class="right">BDT {{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
        @endif
        @if($creditNotes > 0.0001)
        <tr><td>Credit Note Applied</td><td class="right">BDT {{ number_format($creditNotes, 2) }}</td></tr>
        @endif
        <tr><td><strong>Balance Due</strong></td><td class="right"><strong>BDT {{ number_format((float) $invoice->balance_amount, 2) }}</strong></td></tr>
    </table>
    <div class="amount-words"><strong>Amount in words:</strong> {{ $amountWords }}</div>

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
        <div class="title">Payment Instructions</div>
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
                        <strong>{{ $companyName }}</strong>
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

    <div class="page-footer">
        <table width="100%">
            <tr>
                <td>Generated {{ $generatedAt }}</td>
                <td class="right">Page <span class="pagenum"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
