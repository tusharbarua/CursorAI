<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $po->po_number }} - Purchase Order</title>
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
        .brand-row { width: 100%; }
        .brand-row td { vertical-align: middle; }
        .logo { max-height: 50px; max-width: 140px; }
        .company-name { font-size: 16px; font-weight: bold; color: #059669; }
        .doc-title { font-size: 13px; font-weight: bold; color: #0f172a; text-align: right; }
        .doc-meta { font-size: 9px; color: #64748b; text-align: right; }
        .po-number-label { font-size: 8px; color: #64748b; text-transform: uppercase; text-align: right; letter-spacing: 0.4px; }
        .po-number-value { font-size: 14px; font-weight: bold; color: #0f172a; text-align: right; margin: 2px 0 6px; }
        .section { margin-bottom: 14px; }
        .section-title { font-size: 11px; font-weight: bold; color: #059669; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #d1fae5; padding-bottom: 4px; margin-bottom: 8px; }
        .info-grid { width: 100%; border-collapse: collapse; }
        .info-grid td { padding: 4px 6px; vertical-align: top; width: 50%; }
        .label { color: #64748b; font-size: 8px; text-transform: uppercase; }
        .value { font-weight: bold; color: #0f172a; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 6px; table-layout: fixed; }
        .items-table th { background: #059669; color: #fff; padding: 6px 5px; font-size: 8px; text-transform: uppercase; text-align: left; }
        .items-table td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .items-table tr:nth-child(even) td { background: #f8fafc; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .totals-box { width: 55%; max-width: 260px; margin-left: auto; margin-top: 10px; border: 1px solid #cbd5e1; table-layout: fixed; }
        .totals-box td { padding: 5px 8px; }
        .totals-box .grand { background: #059669; color: #fff; font-weight: bold; font-size: 11px; }
        .terms-box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 8px 10px; margin-top: 6px; font-size: 9px; line-height: 1.25; white-space: pre-line; }
        .signature-area { margin-top: 24px; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 40px; padding-top: 4px; font-size: 9px; }
        .qr-box { text-align: center; }
        .qr-box img { width: 90px; height: 90px; }
        .verify-code { font-family: monospace; font-size: 8px; color: #64748b; margin-top: 4px; }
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
                </td>
                <td width="45%">
                    <div class="doc-title">{{ $template?->header_title ?? 'Purchase Order' }}</div>
                    <div class="po-number-label">Purchase Order No:</div>
                    <div class="po-number-value">{{ $po->po_number }}</div>
                    <div class="doc-meta">
                        Rev {{ $po->revision_number }}<br>
                        Date: {{ $po->order_date?->format('d M Y') }}
                        @if($po->expected_delivery_date) &nbsp;|&nbsp; Expected: {{ $po->expected_delivery_date->format('d M Y') }} @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer">
        <table width="100%">
            <tr>
                <td>{{ $template?->footer_thank_you ?? 'Alektra Renewable — Procurement Department' }}</td>
                <td class="text-right">
                    @if($verificationCode)
                        Verify: {{ $verificationCode }} &nbsp;|&nbsp;
                    @endif
                    Page <span class="page-num"></span>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Supplier Details</div>
        <table class="info-grid">
            <tr>
                <td>
                    <div class="label">Supplier Name</div>
                    <div class="value">{{ $supplier?->name ?? '—' }}</div>
                    @if($supplier?->contact_person)
                        <div style="margin-top:4px;"><span class="label">Contact:</span> {{ $supplier->contact_person }}</div>
                    @endif
                    @if($supplier?->phone)
                        <div><span class="label">Phone:</span> {{ $supplier->phone }}</div>
                    @endif
                    @if($supplier?->email)
                        <div><span class="label">Email:</span> {{ $supplier->email }}</div>
                    @endif
                </td>
                <td>
                    @if($supplier?->bin_number)
                        <div class="label">BIN</div>
                        <div class="value">{{ $supplier->bin_number }}</div>
                    @endif
                    @if($supplier?->tin_number)
                        <div class="label" style="margin-top:6px;">TIN</div>
                        <div class="value">{{ $supplier->tin_number }}</div>
                    @endif
                    @if($supplier?->address)
                        <div class="label" style="margin-top:6px;">Address</div>
                        <div class="value" style="font-weight:normal;">{{ $supplier->address }}</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Delivery Information</div>
        <table class="info-grid">
            <tr>
                <td>
                    <div class="label">Delivery Address</div>
                    <div class="value" style="font-weight:normal;">{{ $po->delivery_address ?? '—' }}</div>
                    @if($po->project)
                        <div style="margin-top:6px;"><span class="label">Project:</span> {{ $po->project->name }}</div>
                    @endif
                </td>
                <td>
                    <div class="label">Receiving Warehouse</div>
                    <div class="value">{{ $warehouse?->name ?? '—' }}</div>
                    @if($po->expected_delivery_date)
                        <div style="margin-top:6px;"><span class="label">Expected Delivery:</span> {{ $po->expected_delivery_date->format('d M Y') }}</div>
                    @endif
                    <div style="margin-top:6px;"><span class="label">Currency:</span> {{ $po->currency }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Line Items</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th width="4%" class="text-center">SN</th>
                    <th width="12%">SKU</th>
                    <th width="34%">Product Name</th>
                    <th width="8%" class="text-center">Qty</th>
                    <th width="6%">Unit</th>
                    <th width="14%" class="text-right">Unit Price</th>
                    <th width="14%" class="text-right">Total Price</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lines as $line)
                <tr>
                    <td class="text-center">{{ $line->line_number }}</td>
                    <td>{{ $line->product?->sku ?? '—' }}</td>
                    <td>
                        {{ $line->product?->name ?? $line->description }}
                        @if($line->product?->category)
                            <br><span style="font-size:7px;color:#64748b;">{{ $line->product->category->name }}</span>
                        @endif
                    </td>
                    <td class="text-center">{{ number_format((float) $line->quantity, 2) }}</td>
                    <td>{{ $line->unit }}</td>
                    <td class="text-right">{{ number_format((float) $line->unit_price, 2) }}</td>
                    <td class="text-right"><strong>{{ number_format((float) $line->line_total, 2) }}</strong></td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals-box">
            <tr class="grand"><td>Grand Total</td><td class="text-right">{{ number_format((float) $po->total_amount, 2) }} {{ $po->currency }}</td></tr>
        </table>
    </div>

    @if(!empty($paymentTerms))
    <div class="section">
        <div class="section-title">Payment Terms &amp; Conditions</div>
        <div class="terms-box">{{ $paymentTerms }}</div>
    </div>
    @endif

    @if(!empty($generalTerms))
    <div class="section">
        <div class="section-title">General Terms &amp; Conditions</div>
        <div class="terms-box">{{ $generalTerms }}</div>
    </div>
    @endif

    <div class="signature-area">
        <table width="100%">
            <tr>
                <td width="35%">
                    @if($qrUrl)
                        <div class="qr-box">
                            <img src="{{ $qrUrl }}" alt="Verification QR">
                            <div class="verify-code">{{ $verificationCode }}</div>
                        </div>
                    @endif
                </td>
                <td width="32%">
                    <div class="sig-line">Authorized Signatory — Alektra Renewable</div>
                </td>
                <td width="33%">
                    <div class="sig-line">Supplier Acknowledgement</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
