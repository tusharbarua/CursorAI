<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }} - Tax Invoice</title>
    <style>
        @include('pdf.partials.page-margins-fixed-header')

        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.45; }
        .header {
            position: fixed;
            top: -1.35in;
            left: 0;
            right: 0;
            height: 1.15in;
            border-bottom: 3px solid #059669;
            padding-bottom: 8px;
        }
        .footer {
            position: fixed;
            bottom: -1.35in;
            left: 0;
            right: 0;
            height: 1.1in;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            font-size: 8px;
            color: #64748b;
        }
        .brand-row td { vertical-align: middle; }
        .logo { max-height: 50px; max-width: 140px; }
        .company-name { font-size: 16px; font-weight: bold; color: #059669; }
        .doc-title { font-size: 13px; font-weight: bold; color: #0f172a; text-align: right; }
        .doc-meta { font-size: 9px; color: #64748b; text-align: right; }
        .mushak-badge { background: #0f172a; color: #fff; padding: 3px 8px; font-size: 8px; font-weight: bold; display: inline-block; margin-top: 4px; }
        .section { margin-bottom: 14px; }
        .section-title { font-size: 11px; font-weight: bold; color: #059669; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #d1fae5; padding-bottom: 4px; margin-bottom: 8px; }
        .info-grid { width: 100%; border-collapse: collapse; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .label { color: #64748b; font-size: 8px; text-transform: uppercase; }
        .value { font-weight: bold; color: #0f172a; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 6px; table-layout: fixed; }
        .items-table th { background: #059669; color: #fff; padding: 6px 5px; font-size: 8px; text-transform: uppercase; text-align: left; }
        .items-table td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .items-table tr:nth-child(even) td { background: #f8fafc; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .totals-box { width: 55%; max-width: 280px; margin-left: auto; margin-top: 10px; border: 1px solid #cbd5e1; table-layout: fixed; }
        .totals-box td { padding: 5px 8px; }
        .totals-box .grand { background: #059669; color: #fff; font-weight: bold; font-size: 11px; }
        .vat-summary { background: #f0fdf4; border: 1px solid #bbf7d0; padding: 10px; }
        .vat-summary table { width: 100%; }
        .vat-summary td { padding: 3px 6px; }
        .bank-grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .bank-grid td { padding: 3px 6px; font-size: 9px; vertical-align: top; }
        .bank-grid .label { width: 28%; color: #64748b; font-size: 8px; text-transform: uppercase; }
        .qr-box { text-align: center; }
        .qr-box img { width: 80px; height: 80px; }
        .verify-code { font-family: monospace; font-size: 8px; color: #059669; font-weight: bold; }
        .page-num:after { content: counter(page); }
        .badge { display: inline-block; background: #ecfdf5; color: #047857; padding: 2px 6px; border-radius: 3px; font-size: 8px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <table class="brand-row" width="100%">
            <tr>
                <td width="55%">
                    @if($template?->logo_path)
                        <img src="{{ public_path('storage/' . $template->logo_path) }}" class="logo" alt="Logo">
                    @else
                        <div class="company-name">Alektra Renewable</div>
                    @endif
                    <div style="font-size:8px;color:#64748b;margin-top:4px;">{{ $template?->header_text ?? 'Premium Solar EPC Solutions — Bangladesh' }}</div>
                    <div class="mushak-badge">MUSHAK-6.3 / VAT Invoice</div>
                </td>
                <td width="45%">
                    <div class="doc-title">{{ $template?->header_title ?? 'Tax Invoice (Mushak Challan)' }}</div>
                    <div class="doc-meta">
                        <strong>{{ $invoice->invoice_number }}</strong> &nbsp;|&nbsp; Rev {{ $invoice->revision_number }}<br>
                        Mushak Challan: <strong>{{ $invoice->mushak_challan_no }}</strong><br>
                        Date: {{ $invoice->invoice_date?->format('d M Y') }}
                        @if($invoice->due_date) &nbsp;|&nbsp; Due: {{ $invoice->due_date->format('d M Y') }} @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer">
        <table width="100%">
            <tr>
                <td width="70%">
                    {{ $template?->office_address ?? 'House 12, Road 5, Dhanmondi, Dhaka-1205' }}<br>
                    @if($template?->phone_numbers) {{ implode(' | ', $template->phone_numbers) }} @endif
                    @if($template?->email) &nbsp;|&nbsp; {{ $template->email }} @endif
                </td>
                <td width="30%" class="text-right">
                    {{ $template?->footer_thank_you ?? 'Thank you for your business' }}<br>
                    Page <span class="page-num"></span>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Buyer & VAT Registration</div>
        <table class="info-grid">
            <tr>
                <td width="50%">
                    <div class="label">Bill To</div>
                    <div class="value">{{ $customer?->name ?? 'N/A' }}</div>
                    @if($customer?->contact_person)<div style="margin-top:4px;"><span class="label">Contact:</span> {{ $customer->contact_person }}</div>@endif
                    @if($customer?->phone)<div><span class="label">Phone:</span> {{ $customer->phone }}</div>@endif
                    @if($customer?->billing_address)<div style="margin-top:4px;font-size:9px;">{{ $customer->billing_address }}</div>@endif
                </td>
                <td width="50%">
                    <div class="label">VAT Registration</div>
                    @if($customer?->bin_number)<div><span class="label">BIN:</span> <span class="value">{{ $customer->bin_number }}</span></div>@endif
                    @if($customer?->tin_number)<div><span class="label">TIN:</span> <span class="value">{{ $customer->tin_number }}</span></div>@endif
                    @if($customer?->is_vat_registered)<div style="margin-top:4px;"><span class="badge">VAT Registered</span></div>@endif
                    @if($invoice->project)<div style="margin-top:6px;"><span class="label">Project:</span> {{ $invoice->project->name }}</div>@endif
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Invoice Line Items</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th width="4%">#</th>
                    <th width="36%">Description</th>
                    <th width="8%" class="text-center">Qty</th>
                    <th width="8%" class="text-center">Unit</th>
                    <th width="12%" class="text-right">Unit Price</th>
                    <th width="8%" class="text-right">Disc.</th>
                    <th width="10%" class="text-right">VAT</th>
                    <th width="14%" class="text-right">Amount (BDT)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lines as $line)
                <tr>
                    <td>{{ $line->line_number }}</td>
                    <td>
                        <strong>{{ $line->description }}</strong>
                        @if($line->billing_category)<div style="font-size:8px;color:#64748b;">{{ ucfirst($line->billing_category) }}</div>@endif
                    </td>
                    <td class="text-center">{{ number_format($line->quantity, 2) }}</td>
                    <td class="text-center">{{ $line->unit }}</td>
                    <td class="text-right">{{ number_format($line->unit_price, 2) }}</td>
                    <td class="text-right">{{ number_format($line->discount_amount ?? 0, 2) }}</td>
                    <td class="text-right">{{ number_format($line->vat_amount, 2) }}</td>
                    <td class="text-right">{{ number_format($line->line_total, 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals-box">
            <tr><td>Subtotal</td><td class="text-right">BDT {{ number_format($invoice->subtotal, 2) }}</td></tr>
            @if($invoice->discount_amount > 0)
            <tr><td>Discount</td><td class="text-right">- BDT {{ number_format($invoice->discount_amount, 2) }}</td></tr>
            @endif
            <tr><td>VAT ({{ number_format($invoice->vat_rate, 2) }}%)</td><td class="text-right">BDT {{ number_format($invoice->vat_amount, 2) }}</td></tr>
            @if($invoice->ait_amount > 0)
            <tr><td>AIT</td><td class="text-right">BDT {{ number_format($invoice->ait_amount, 2) }}</td></tr>
            @endif
            <tr class="grand"><td>Total {{ $invoice->vat_inclusive ? '(VAT Inclusive)' : '' }}</td><td class="text-right">BDT {{ number_format($invoice->total_amount, 2) }}</td></tr>
            @if($invoice->paid_amount > 0)
            <tr><td>Advance / Payment Applied</td><td class="text-right">BDT {{ number_format($invoice->paid_amount, 2) }}</td></tr>
            <tr><td><strong>Balance Due</strong></td><td class="text-right"><strong>BDT {{ number_format($invoice->balance_amount, 2) }}</strong></td></tr>
            @endif
        </table>
    </div>

    <div class="section">
        <div class="section-title">VAT Summary (Mushak)</div>
        <div class="vat-summary">
            <table>
                <tr>
                    <td width="25%" class="label">VAT Type</td>
                    <td class="value">{{ ucfirst($invoice->vat_type) }}</td>
                    <td width="25%" class="label">VAT Rate</td>
                    <td class="value">{{ number_format($invoice->vat_rate, 2) }}%</td>
                </tr>
                <tr>
                    <td class="label">Taxable Value</td>
                    <td class="value">BDT {{ number_format($invoice->subtotal - $invoice->discount_amount, 2) }}</td>
                    <td class="label">VAT Amount</td>
                    <td class="value">BDT {{ number_format($invoice->vat_amount, 2) }}</td>
                </tr>
                <tr>
                    <td class="label">Mushak Challan No.</td>
                    <td class="value">{{ $invoice->mushak_challan_no }}</td>
                    <td class="label">Invoice Status</td>
                    <td class="value">{{ strtoupper($invoice->status) }}</td>
                </tr>
            </table>
        </div>
    </div>

    @if($template?->payment_instructions || !empty($bankDetails))
    <div class="section">
        <div class="section-title">Payment Information</div>
        @if($template?->payment_instructions)
            <p style="font-size:9px;margin-bottom:6px;">{{ $template->payment_instructions }}</p>
        @endif
        @include('pdf.partials.bank-details', ['bankDetails' => $bankDetails ?? []])
    </div>
    @endif

    @if($invoice->notes)
    <div class="section">
        <div class="section-title">Notes</div>
        <p>{{ $invoice->notes }}</p>
    </div>
    @endif

    <div style="margin-top: 24px;">
        <table width="100%">
            <tr>
                <td width="60%" valign="bottom">
                    @if($template?->signature_block)
                        <p style="font-size:9px;">{!! nl2br(e($template->signature_block)) !!}</p>
                    @else
                        <div style="border-top:1px solid #94a3b8;margin-top:40px;padding-top:4px;font-size:9px;">Authorized Signature — Alektra Renewable Ltd.</div>
                    @endif
                </td>
                <td width="40%" class="qr-box" valign="bottom">
                    <img src="{{ $qrUrl }}" alt="QR Code">
                    <div class="verify-code">{{ $verificationCode }}</div>
                    <div style="font-size:7px;color:#64748b;">Scan to verify invoice authenticity</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
