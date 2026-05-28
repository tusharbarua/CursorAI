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
        .terms-box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px; margin-top: 8px; font-size: 9px; }
        .approval-box { border: 1px solid #bbf7d0; background: #f0fdf4; padding: 10px; margin-top: 12px; }
        .approval-table { width: 100%; border-collapse: collapse; font-size: 8px; }
        .approval-table th { background: #ecfdf5; padding: 4px; text-align: left; color: #047857; }
        .approval-table td { padding: 4px; border-bottom: 1px solid #d1fae5; }
        .badge { display: inline-block; background: #ecfdf5; color: #047857; padding: 2px 6px; border-radius: 3px; font-size: 8px; font-weight: bold; text-transform: uppercase; }
        .signature-area { margin-top: 24px; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 40px; padding-top: 4px; font-size: 9px; }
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
                    <div class="doc-meta">
                        <strong>{{ $po->po_number }}</strong> &nbsp;|&nbsp; Rev {{ $po->revision_number }}<br>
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
                <td>{{ $template?->footer_text ?? 'Alektra Renewable — Procurement Department' }}</td>
                <td class="text-right">Page <span class="page-num"></span></td>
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
        <div class="section-title">Delivery &amp; Payment Terms</div>
        <table class="info-grid">
            <tr>
                <td>
                    <div class="label">Delivery Address</div>
                    <div class="value" style="font-weight:normal;">{{ $po->delivery_address ?? $po->warehouse?->name ?? 'As per warehouse' }}</div>
                    @if($po->project)
                        <div style="margin-top:6px;"><span class="label">Project:</span> {{ $po->project->name }}</div>
                    @endif
                </td>
                <td>
                    <div class="label">Payment Terms</div>
                    <div class="value">{{ $po->payment_terms_days ?? $supplier?->payment_terms_days ?? 30 }} days from invoice</div>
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
                    <th width="4%">#</th>
                    <th width="36%">Description</th>
                    <th width="8%" class="text-center">Qty</th>
                    <th width="6%">Unit</th>
                    <th width="12%" class="text-right">Unit Price</th>
                    <th width="8%" class="text-right">Disc.</th>
                    <th width="8%" class="text-right">VAT</th>
                    <th width="12%" class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lines as $line)
                <tr>
                    <td>{{ $line->line_number }}</td>
                    <td>
                        {{ $line->description }}
                        @if($line->procurement_category)
                            <br><span class="badge">{{ $line->procurement_category }}</span>
                        @endif
                        @if($line->warranty_months)
                            <br><span style="font-size:7px;color:#64748b;">Warranty: {{ $line->warranty_months }} months</span>
                        @endif
                    </td>
                    <td class="text-center">{{ number_format((float) $line->quantity, 2) }}</td>
                    <td>{{ $line->unit }}</td>
                    <td class="text-right">{{ number_format((float) $line->unit_price, 2) }}</td>
                    <td class="text-right">{{ number_format((float) $line->discount_amount, 2) }}</td>
                    <td class="text-right">{{ number_format((float) $line->vat_amount, 2) }}</td>
                    <td class="text-right"><strong>{{ number_format((float) $line->line_total, 2) }}</strong></td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals-box">
            <tr><td>Subtotal</td><td class="text-right">{{ number_format((float) $po->subtotal, 2) }} {{ $po->currency }}</td></tr>
            @if((float) $po->discount_amount > 0)
            <tr><td>Discount</td><td class="text-right">-{{ number_format((float) $po->discount_amount, 2) }}</td></tr>
            @endif
            <tr><td>VAT ({{ number_format((float) $po->vat_rate, 2) }}%)</td><td class="text-right">{{ number_format((float) $po->vat_amount, 2) }}</td></tr>
            <tr class="grand"><td>Grand Total</td><td class="text-right">{{ number_format((float) $po->total_amount, 2) }} {{ $po->currency }}</td></tr>
        </table>
    </div>

    @if($po->terms)
    <div class="section">
        <div class="section-title">Terms &amp; Conditions</div>
        <div class="terms-box">{!! nl2br(e($po->terms)) !!}</div>
    </div>
    @endif

    @if($approvals && $approvals->count())
    <div class="section">
        <div class="section-title">Approval History</div>
        <div class="approval-box">
            <table class="approval-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Action</th>
                        <th>Level</th>
                        <th>By</th>
                        <th>Comments</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($approvals as $approval)
                    <tr>
                        <td>{{ $approval->created_at?->format('d M Y H:i') }}</td>
                        <td><span class="badge">{{ str_replace('_', ' ', $approval->action) }}</span></td>
                        <td>{{ $approval->approval_level ?? '—' }}</td>
                        <td>{{ $approval->user?->name ?? '—' }}</td>
                        <td>{{ $approval->comments ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @if($po->approved_at && $po->approver)
            <div style="margin-top:8px;font-size:9px;">
                <strong>Final Approval:</strong> {{ $po->approver->name }} on {{ $po->approved_at->format('d M Y') }}
            </div>
            @endif
        </div>
    </div>
    @endif

    <div class="signature-area">
        <table width="100%">
            <tr>
                <td width="50%">
                    <div class="sig-line">Authorized Signatory — Alektra Renewable</div>
                </td>
                <td width="50%">
                    <div class="sig-line">Supplier Acknowledgement</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
