<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $quotation->quotation_number }} - Quotation</title>
    <style>
        @page { margin: 120px 40px 100px 40px; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.45; }
        .header { position: fixed; top: -100px; left: 0; right: 0; height: 90px; border-bottom: 3px solid #059669; padding-bottom: 8px; }
        .footer { position: fixed; bottom: -80px; left: 0; right: 0; height: 70px; border-top: 1px solid #cbd5e1; padding-top: 8px; font-size: 8px; color: #64748b; }
        .brand-row { width: 100%; }
        .brand-row td { vertical-align: middle; }
        .logo { max-height: 50px; max-width: 140px; }
        .company-name { font-size: 16px; font-weight: bold; color: #059669; }
        .doc-title { font-size: 13px; font-weight: bold; color: #0f172a; text-align: right; }
        .doc-meta { font-size: 9px; color: #64748b; text-align: right; }
        .section { margin-bottom: 14px; }
        .section-title { font-size: 11px; font-weight: bold; color: #059669; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #d1fae5; padding-bottom: 4px; margin-bottom: 8px; }
        .info-grid { width: 100%; border-collapse: collapse; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .label { color: #64748b; font-size: 8px; text-transform: uppercase; }
        .value { font-weight: bold; color: #0f172a; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .items-table th { background: #059669; color: #fff; padding: 6px 5px; font-size: 8px; text-transform: uppercase; text-align: left; }
        .items-table td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .items-table tr:nth-child(even) td { background: #f8fafc; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .group-header td { background: #ecfdf5 !important; font-weight: bold; color: #047857; padding: 6px 5px; }
        .totals-box { width: 260px; margin-left: auto; margin-top: 10px; border: 1px solid #cbd5e1; }
        .totals-box td { padding: 5px 8px; }
        .totals-box .grand { background: #059669; color: #fff; font-weight: bold; font-size: 11px; }
        .solar-summary { background: #f0fdf4; border: 1px solid #bbf7d0; padding: 10px; border-radius: 4px; }
        .solar-summary table { width: 100%; }
        .solar-summary td { padding: 3px 6px; }
        .terms ol { padding-left: 16px; }
        .terms li { margin-bottom: 6px; }
        .terms h4 { font-size: 9px; color: #047857; margin-bottom: 2px; }
        .bank-box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 8px; margin-top: 8px; }
        .signature-area { margin-top: 24px; }
        .signature-area table { width: 100%; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 40px; padding-top: 4px; font-size: 9px; }
        .qr-box { text-align: center; }
        .qr-box img { width: 80px; height: 80px; }
        .verify-code { font-family: monospace; font-size: 8px; color: #059669; font-weight: bold; }
        .page-num:after { content: counter(page); }
        .badge { display: inline-block; background: #ecfdf5; color: #047857; padding: 2px 6px; border-radius: 3px; font-size: 8px; font-weight: bold; }
        .optional { color: #94a3b8; font-style: italic; }
    </style>
</head>
<body>
    {{-- Repeating Header --}}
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
                    <div class="doc-title">{{ $template?->header_title ?? 'Solar EPC Proposal & Quotation' }}</div>
                    <div class="doc-meta">
                        <strong>{{ $quotation->quotation_number }}</strong> &nbsp;|&nbsp; Rev {{ $quotation->revision_number }}<br>
                        Date: {{ $quotation->quotation_date?->format('d M Y') }}
                        @if($quotation->valid_until) &nbsp;|&nbsp; Valid Until: {{ $quotation->valid_until->format('d M Y') }} @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Repeating Footer --}}
    <div class="footer">
        <table width="100%">
            <tr>
                <td width="70%">
                    {{ $template?->office_address ?? 'House 12, Road 5, Dhanmondi, Dhaka-1205' }}<br>
                    @if($template?->phone_numbers)
                        {{ implode(' | ', $template->phone_numbers) }}
                    @endif
                    @if($template?->email) &nbsp;|&nbsp; {{ $template->email }} @endif
                    @if($template?->website) &nbsp;|&nbsp; {{ $template->website }} @endif
                </td>
                <td width="30%" class="text-right">
                    {{ $template?->footer_thank_you ?? 'Thank you for choosing Alektra Renewable' }}<br>
                    Page <span class="page-num"></span>
                </td>
            </tr>
        </table>
    </div>

    {{-- Customer Section --}}
    <div class="section">
        <div class="section-title">Customer & Project Details</div>
        <table class="info-grid">
            <tr>
                <td width="50%">
                    <div class="label">Prepared For</div>
                    <div class="value">{{ $customer?->name ?? 'N/A' }}</div>
                    @if($quotation->contact_person ?? $customer?->contact_person)
                        <div style="margin-top:4px;"><span class="label">Contact:</span> {{ $quotation->contact_person ?? $customer?->contact_person }}</div>
                    @endif
                    @if($customer?->phone)<div><span class="label">Phone:</span> {{ $customer->phone }}</div>@endif
                    @if($customer?->email)<div><span class="label">Email:</span> {{ $customer->email }}</div>@endif
                    @if($customer?->billing_address)<div style="margin-top:4px;font-size:9px;">{{ $customer->billing_address }}</div>@endif
                </td>
                <td width="50%">
                    @if($quotation->title)<div class="label">Project Title</div><div class="value">{{ $quotation->title }}</div>@endif
                    @if($quotation->project_location)<div style="margin-top:4px;"><span class="label">Site Location</span><br>{{ $quotation->project_location }}</div>@endif
                    @if($quotation->capacity_kw)<div style="margin-top:4px;"><span class="label">System Capacity</span><br><span class="badge">{{ number_format($quotation->capacity_kw, 2) }} kWp</span></div>@endif
                </td>
            </tr>
        </table>
    </div>

    {{-- Solar Summary --}}
    @if(!empty($solarSummary))
    <div class="section">
        <div class="section-title">Solar System Summary</div>
        <div class="solar-summary">
            <table>
                @foreach($solarSummary as $key => $val)
                <tr>
                    <td width="40%" class="label">{{ ucwords(str_replace('_', ' ', $key)) }}</td>
                    <td class="value">{{ is_array($val) ? json_encode($val) : $val }}</td>
                </tr>
                @endforeach
            </table>
        </div>
    </div>
    @endif

    {{-- Line Items --}}
    <div class="section">
        <div class="section-title">Scope of Work & Pricing</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th width="4%">#</th>
                    <th width="38%">Description</th>
                    <th width="8%" class="text-center">Qty</th>
                    <th width="8%" class="text-center">Unit</th>
                    <th width="14%" class="text-right">Unit Price</th>
                    <th width="10%" class="text-right">VAT</th>
                    <th width="18%" class="text-right">Amount (BDT)</th>
                </tr>
            </thead>
            <tbody>
                @php $lineNum = 0; @endphp
                @if($groups->count() > 0)
                    @foreach($groups as $group)
                        <tr class="group-header"><td colspan="7">{{ $group->name }}</td></tr>
                        @foreach($group->lines->where('is_optional', false) as $line)
                            @php $lineNum++; @endphp
                            <tr>
                                <td>{{ $lineNum }}</td>
                                <td>
                                    <strong>{{ $line->description }}</strong>
                                    @if($line->specifications)
                                        <div style="font-size:8px;color:#64748b;margin-top:2px;">
                                            @foreach($line->specifications as $sk => $sv)
                                                {{ ucfirst($sk) }}: {{ $sv }}@if(!$loop->last), @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="text-center">{{ number_format($line->quantity, 2) }}</td>
                                <td class="text-center">{{ $line->unit }}</td>
                                <td class="text-right">{{ number_format($line->unit_price, 2) }}</td>
                                <td class="text-right">{{ number_format($line->vat_amount, 2) }}</td>
                                <td class="text-right">{{ number_format($line->line_total, 2) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    @foreach($lines->whereNull('group_id')->where('is_optional', false) as $line)
                        @php $lineNum++; @endphp
                        <tr>
                            <td>{{ $lineNum }}</td>
                            <td><strong>{{ $line->description }}</strong></td>
                            <td class="text-center">{{ number_format($line->quantity, 2) }}</td>
                            <td class="text-center">{{ $line->unit }}</td>
                            <td class="text-right">{{ number_format($line->unit_price, 2) }}</td>
                            <td class="text-right">{{ number_format($line->vat_amount, 2) }}</td>
                            <td class="text-right">{{ number_format($line->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                @else
                    @foreach($lines as $line)
                        @php $lineNum++; @endphp
                        <tr>
                            <td>{{ $lineNum }}</td>
                            <td>
                                <strong>{{ $line->description }}</strong>
                                @if($line->is_optional)<span class="optional"> (Optional)</span>@endif
                            </td>
                            <td class="text-center">{{ number_format($line->quantity, 2) }}</td>
                            <td class="text-center">{{ $line->unit }}</td>
                            <td class="text-right">{{ number_format($line->unit_price, 2) }}</td>
                            <td class="text-right">{{ number_format($line->vat_amount, 2) }}</td>
                            <td class="text-right">{{ number_format($line->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>

        <table class="totals-box">
            <tr><td>Subtotal</td><td class="text-right">BDT {{ number_format($quotation->subtotal, 2) }}</td></tr>
            @if($quotation->discount_amount > 0)
            <tr><td>Discount</td><td class="text-right">- BDT {{ number_format($quotation->discount_amount, 2) }}</td></tr>
            @endif
            <tr><td>VAT ({{ number_format($quotation->vat_rate, 2) }}%)</td><td class="text-right">BDT {{ number_format($quotation->vat_amount, 2) }}</td></tr>
            <tr class="grand"><td>Grand Total {{ $quotation->vat_inclusive ? '(VAT Inclusive)' : '' }}</td><td class="text-right">BDT {{ number_format($quotation->total_amount, 2) }}</td></tr>
        </table>
    </div>

    {{-- Payment & Bank --}}
    @if($template?->bank_details || $template?->payment_instructions)
    <div class="section">
        <div class="section-title">Payment Information</div>
        @if($template?->payment_instructions)
            <p style="margin-bottom:6px;">{{ $template->payment_instructions }}</p>
        @endif
        @if($template?->bank_details)
        <div class="bank-box">
            @foreach($template->bank_details as $key => $val)
                <strong>{{ ucwords(str_replace('_', ' ', $key)) }}:</strong> {{ $val }}<br>
            @endforeach
        </div>
        @endif
    </div>
    @endif

    {{-- Terms --}}
    <div class="section terms">
        <div class="section-title">Terms & Conditions</div>
        @if($quotation->custom_terms_html)
            {!! $quotation->custom_terms_html !!}
        @elseif($terms)
            @if($terms->intro)<p style="margin-bottom:8px;">{{ $terms->intro }}</p>@endif
            <ol>
                @foreach($terms->clauses->where('is_enabled', true) as $clause)
                <li>
                    <h4>{{ $clause->title }}</h4>
                    <div>{{ $clause->content }}</div>
                </li>
                @endforeach
            </ol>
        @elseif($quotation->terms)
            <p>{{ $quotation->terms }}</p>
        @endif
    </div>

    @if($template?->warranty_notes)
    <div class="section">
        <div class="section-title">Warranty</div>
        <p>{{ $template->warranty_notes }}</p>
    </div>
    @endif

    {{-- Signature & QR --}}
    <div class="signature-area">
        <table width="100%">
            <tr>
                <td width="60%" valign="bottom">
                    @if($template?->signature_block)
                        <p style="font-size:9px;">{!! nl2br(e($template->signature_block)) !!}</p>
                    @else
                        <div class="sig-line">Authorized Signature — Alektra Renewable Ltd.</div>
                    @endif
                    @if($template?->disclaimer)
                        <p style="font-size:7px;color:#94a3b8;margin-top:8px;">{{ $template->disclaimer }}</p>
                    @endif
                </td>
                <td width="40%" class="qr-box" valign="bottom">
                    <img src="{{ $qrUrl }}" alt="QR Code">
                    <div class="verify-code">{{ $verificationCode }}</div>
                    <div style="font-size:7px;color:#64748b;">Scan to verify authenticity</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
