<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $quotation->quotation_number }} — Quotation</title>
    <style>
        @include('pdf.partials.page-margins')

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #1e293b;
            line-height: 1.45;
        }

        .brand-row td { vertical-align: top; }
        .brand-header { width: 100%; margin-bottom: 16px; }
        .brand-header:after { content: ""; display: table; clear: both; }
        .brand-left { float: left; width: 55%; }
        .brand-right { float: right; width: 42%; text-align: right; }
        .logo { max-height: 48px; max-width: 130px; }
        .company-name { font-size: 15px; font-weight: bold; color: {{ $primaryColor }}; }
        .doc-title { font-size: 13px; font-weight: bold; color: #0f172a; text-align: right; }
        .doc-meta { font-size: 9px; color: #64748b; text-align: right; margin-top: 4px; line-height: 1.5; }

        .section { margin-bottom: 12px; page-break-inside: auto; }
        .section--compact { margin-bottom: 8px; }
        .section-title {
            font-size: 11px;
            font-weight: bold;
            color: {{ $primaryColor }};
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #d1fae5;
            padding-bottom: 4px;
            margin-bottom: 8px;
            page-break-after: avoid;
        }

        .info-grid { width: 100%; border-collapse: collapse; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .label { color: #64748b; font-size: 8px; text-transform: uppercase; }
        .value { font-weight: bold; color: #0f172a; font-size: 10px; }
        .info-block { margin-bottom: 6px; }

        .items-table { width: 100%; border-collapse: collapse; margin-top: 4px; table-layout: fixed; page-break-inside: auto; }
        .items-table thead { display: table-header-group; }
        .items-table thead tr { page-break-inside: avoid; page-break-after: avoid; }
        .items-table th {
            background: {{ $primaryColor }};
            color: #fff;
            padding: 6px 5px;
            font-size: 8px;
            text-transform: uppercase;
            text-align: left;
        }
        .items-table td {
            padding: 5px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
            font-size: 9px;
        }
        .items-table tbody tr:nth-child(even) td { background: #f8fafc; }
        .items-table tbody tr { page-break-inside: auto; }
        .items-table tbody td { orphans: 2; widows: 2; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .line-spec { font-size: 8px; color: #64748b; line-height: 1.45; margin-top: 3px; }
        .line-spec-item { white-space: nowrap; }
        .line-spec-item--long { white-space: normal; }
        .line-spec-label { font-weight: bold; color: #475569; }
        .line-spec-sep { white-space: normal; }
        .line-spec--compact { white-space: normal; word-wrap: break-word; }
        .line-spec--compact .line-spec-item { white-space: normal; }
        .line-per-watt-summary { font-size: 8px; color: #334155; margin-top: 4px; line-height: 1.45; font-weight: bold; }
        .line-per-meter-summary { font-size: 8px; color: #334155; margin-top: 4px; line-height: 1.45; }

        .totals-box { width: 55%; max-width: 280px; margin-left: auto; margin-top: 10px; border: 1px solid #cbd5e1; border-collapse: collapse; table-layout: fixed; page-break-inside: avoid; }
        .scope-block { page-break-inside: auto; }
        .totals-box td { padding: 5px 8px; font-size: 9px; }
        .totals-box .grand { background: {{ $primaryColor }}; color: #fff; font-weight: bold; font-size: 11px; }

        .content-block { font-size: 9px; line-height: 1.5; color: #334155; }
        .content-block p { margin-bottom: 6px; }
        .bank-grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .bank-grid td { padding: 3px 6px; font-size: 9px; vertical-align: top; }
        .bank-grid .label { width: 28%; }

        .signature-row td { vertical-align: bottom; padding-top: 16px; }
        .proposal-signature-company { font-size: 9px; font-weight: bold; color: #0f172a; margin-bottom: 4px; }
        .proposal-signature-image { max-width: 150px; width: auto; height: auto; max-height: 56px; display: block; margin: 4px 0 6px; }
        .proposal-signature-line { border-bottom: 1px solid #94a3b8; width: 45%; margin: 32px 0 6px; height: 1px; }
        .proposal-signature-designation { font-size: 9px; color: #0f172a; margin-top: 2px; }
        .proposal-signature-department { font-size: 9px; color: #475569; margin-top: 2px; }
        .qr-box { text-align: center; }
        .qr-box img { width: 80px; height: 80px; }
        .verify-code { font-family: monospace; font-size: 8px; color: {{ $primaryColor }}; font-weight: bold; margin-top: 4px; }

        .environmental-section {
            margin-top: 12px;
            margin-bottom: 12px;
            padding: 13px 12px 12px;
            background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 100%);
            border: 1px solid #bbf7d0;
            border-radius: 7px;
            page-break-inside: auto;
        }
        .environmental-header { text-align: center; margin-bottom: 12px; }
        .environmental-title {
            font-size: 12px;
            font-weight: bold;
            color: #065f46;
            letter-spacing: 0.3px;
            margin-bottom: 4px;
        }
        .environmental-subtitle {
            font-size: 10px;
            color: #047857;
            margin-bottom: 7px;
        }
        .environmental-system-badge {
            display: inline-block;
            font-size: 8px;
            color: #334155;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-radius: 999px;
            padding: 4px 10px;
        }
        .impact-grid { border-collapse: separate; border-spacing: 7px; }
        .impact-cell { vertical-align: top; padding: 0; }
        .impact-card {
            background: #ffffff;
            border: 1px solid #d1fae5;
            border-radius: 7px;
            padding: 11px 10px 10px;
            text-align: center;
            min-height: 113px;
            box-shadow: 0 1px 0 #ecfdf5;
        }
        .impact-card--energy { border-top: 3px solid #22c55e; }
        .impact-card--co2 { border-top: 3px solid #16a34a; }
        .impact-card--trees { border-top: 3px solid #15803d; }
        .impact-card--flights { border-top: 3px solid #059669; }
        .impact-icon-table {
            width: 32px;
            height: 32px;
            margin: 0 auto 7px;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .impact-icon {
            width: 32px;
            height: 32px;
            padding: 0;
            text-align: center;
            vertical-align: middle;
            border-radius: 16px;
            color: #ffffff;
            font-weight: bold;
            line-height: 1;
        }
        .impact-icon-glyph {
            display: inline-block;
            line-height: 1;
            vertical-align: middle;
        }
        .impact-icon--energy { background: #22c55e; }
        .impact-icon--energy .impact-icon-glyph { font-size: 17px; padding-top: 1px; }
        .impact-icon--co2 { background: #16a34a; }
        .impact-icon--co2 .impact-icon-glyph { font-size: 10px; letter-spacing: -0.2px; padding-top: 0; }
        .impact-icon--trees { background: #15803d; }
        .impact-icon--trees .impact-icon-glyph { font-size: 16px; line-height: 1; padding-top: 1px; }
        .impact-icon--flights { background: #059669; }
        .impact-icon--flights .impact-icon-glyph { font-size: 14px; padding-top: 1px; }
        .impact-value {
            font-size: 17px;
            font-weight: bold;
            color: #064e3b;
            line-height: 1.1;
            margin-bottom: 2px;
        }
        .impact-unit {
            font-size: 8px;
            font-weight: bold;
            color: #059669;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
        }
        .impact-secondary {
            font-size: 8px;
            color: #047857;
            margin-bottom: 4px;
        }
        .impact-label {
            font-size: 8px;
            color: #475569;
            line-height: 1.35;
            padding: 0 4px;
        }
        .environmental-disclaimer {
            margin: 10px 0 0;
            font-size: 8px;
            color: #64748b;
            line-height: 1.45;
            text-align: center;
        }

        /* Cover page (Page 1) — single A4, same margins as quotation body */
        .cover-page {
            page-break-after: always;
            page-break-inside: avoid;
            font-family: DejaVu Sans, sans-serif;
        }
        .brand-highlight { font-weight: bold; color: {{ $cover['brandColor'] ?? '#065f46' }}; }
        .cover-top-bar { border-collapse: collapse; margin-bottom: 6pt; }
        .cover-top-bar td { vertical-align: top; padding: 0 3pt; }
        .cover-top-left { text-align: left; }
        .cover-top-center { text-align: center; }
        .cover-top-right { text-align: right; }
        .cover-meta-label { font-size: 7pt; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; }
        .cover-meta-label--spaced { margin-top: 4pt; }
        .cover-meta-value { font-size: 8.5pt; font-weight: bold; color: #0f172a; margin-top: 1pt; }
        .cover-meta-email { font-size: 7.5pt; color: #334155; margin-top: 1pt; }
        .cover-client-name { font-size: 10.5pt; font-weight: bold; color: {{ $cover['brandColor'] ?? '#065f46' }}; margin-top: 2pt; line-height: 1.2; letter-spacing: 0.2px; }
        .cover-image-wrap {
            width: 100%;
            margin: 5pt 0 7pt;
            overflow: hidden;
            line-height: 0;
        }
        .cover-image {
            width: 100%;
            height: auto;
            max-height: 130pt;
            display: block;
        }
        .cover-title {
            text-align: center;
            font-family: DejaVu Sans, sans-serif;
            font-size: 16pt;
            font-weight: bold;
            color: {{ $cover['brandColor'] ?? '#065f46' }};
            margin: 0 0 7pt;
            line-height: 1.12;
            letter-spacing: 0.8pt;
        }
        .cover-welcome {
            font-size: 9pt;
            line-height: 1.38;
            color: #334155;
            text-align: justify;
            margin-bottom: 6pt;
        }
        .cover-welcome p { margin: 0; }
        .cover-welcome p + p { margin-top: 18pt; }
        .cover-footer { border-collapse: collapse; margin-top: 4pt; }
        .cover-footer td { vertical-align: bottom; padding-top: 4pt; }
        .cover-closing-salutation { font-size: 8pt; color: #334155; margin-bottom: 5pt; }
        .cover-signature-heading { font-size: 7.5pt; margin-bottom: 4pt; letter-spacing: 0.4px; font-weight: bold; }
        .cover-signature-line { border-bottom: 1px solid #94a3b8; width: 68%; margin: 4pt 0 4pt; height: 14pt; }
        .cover-signature-image { max-height: 36pt; max-width: 120pt; margin: 2pt 0 4pt; }
        .cover-signature-name { font-size: 8pt; font-weight: bold; color: #0f172a; letter-spacing: 0.2px; }
        .cover-signature-title { font-size: 7.5pt; color: #475569; margin-top: 1pt; }
        .cover-signature-email { font-size: 7pt; color: #64748b; margin-top: 1pt; }
        .cover-qr { text-align: center; }
        .cover-qr-label { font-size: 7pt; color: #64748b; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 3pt; }
        .cover-qr-image { width: 72pt; height: 72pt; }
        .cover-qr-ref { font-size: 6.5pt; color: {{ $cover['brandColor'] ?? '#065f46' }}; font-family: DejaVu Sans Mono, monospace; margin-top: 3pt; font-weight: bold; }
    </style>
</head>
<body>

    @include('pdf.partials.quotation-cover', ['cover' => $cover, 'qrUrl' => $qrUrl])

    <div class="brand-header">
        <div class="brand-left">
            @if($template?->logo_path && \App\Support\PdfImage::isDomPdfSupported(public_path('storage/' . $template->logo_path)))
                <img src="{{ public_path('storage/' . $template->logo_path) }}" class="logo" alt="Logo">
            @else
                <div class="company-name">Alektra Renewable</div>
            @endif
            <div style="font-size:8px;color:#64748b;margin-top:4px;">{{ $template?->header_text ?? 'Premium Solar EPC Solutions — Bangladesh' }}</div>
        </div>
        <div class="brand-right">
            <div class="doc-title">{{ $template?->header_title ?? 'Solar EPC Proposal & Quotation' }}</div>
            <div class="doc-meta">
                <strong>{{ $quotation->quotation_number }}</strong>
                @if($quotation->revision_number > 1) &nbsp;|&nbsp; Rev {{ $quotation->revision_number }} @endif
                <br>
                Date: {{ $quotation->quotation_date?->format('d M Y') }}
                @if($quotation->valid_until)
                    <br>Valid Until: {{ $quotation->valid_until->format('d M Y') }}
                @elseif($quotation->validity_days)
                    <br>Validity: {{ $quotation->validity_days }} days
                @endif
            </div>
        </div>
    </div>

    <div class="section section--compact">
        <div class="section-title">Customer &amp; Project Details</div>
        <table class="info-grid">
            <tr>
                <td width="50%">
                    <div class="label">Prepared For</div>
                    <div class="value">{{ $customerName }}</div>
                    @if($contactPerson)
                        <div class="info-block" style="margin-top:6px;"><span class="label">Contact:</span> {{ $contactPerson }}</div>
                    @endif
                    @if($phone)
                        <div class="info-block"><span class="label">Phone:</span> {{ $phone }}</div>
                    @endif
                    @if($email)
                        <div class="info-block"><span class="label">Email:</span> {{ $email }}</div>
                    @endif
                    @if($address)
                        <div class="info-block" style="font-size:9px;margin-top:4px;">{{ $address }}</div>
                    @endif
                </td>
                <td width="50%">
                    <div class="label">Project Title</div>
                    <div class="value">{{ $quotation->title ?? 'Solar Energy Proposal' }}</div>
                    @if($quotation->project_location)
                        <div class="info-block" style="margin-top:6px;"><span class="label">Location:</span> {{ $quotation->project_location }}</div>
                    @endif
                    @if($quotation->capacity_kw)
                        <div class="info-block"><span class="label">Capacity:</span> {{ number_format($quotation->capacity_kw, 2) }} kW</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="section scope-block">
        <div class="section-title">Scope of Work &amp; Pricing</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th width="4%">#</th>
                    <th width="34%">Description</th>
                    <th width="8%" class="text-center">Qty</th>
                    <th width="8%" class="text-center">Unit</th>
                    <th width="12%" class="text-right">Unit Price</th>
                    <th width="10%" class="text-right">VAT</th>
                    <th width="14%" class="text-right">Amount (BDT)</th>
                </tr>
            </thead>
            <tbody>
                @php $lineNum = 0; @endphp
                @if($groups->count() > 0)
                    @foreach($groups as $group)
                        @foreach($group->lines->where('is_optional', false) as $line)
                            @php $lineNum++; @endphp
                            @include('pdf.partials.quotation-line-row', ['line' => $line, 'lineNum' => $lineNum, 'vatEnabled' => $vatEnabled])
                        @endforeach
                    @endforeach
                @else
                    @foreach($lines as $line)
                        @php $lineNum++; @endphp
                        @include('pdf.partials.quotation-line-row', ['line' => $line, 'lineNum' => $lineNum, 'vatEnabled' => $vatEnabled])
                    @endforeach
                @endif
            </tbody>
        </table>

        <table class="totals-box">
            <tr>
                <td>Subtotal</td>
                <td class="text-right">BDT {{ number_format($quotation->subtotal ?? 0, 2) }}</td>
            </tr>
            @if(($quotation->discount_amount ?? 0) > 0)
                <tr>
                    <td>Discount</td>
                    <td class="text-right">- BDT {{ number_format($quotation->discount_amount, 2) }}</td>
                </tr>
            @endif
            @if($vatEnabled)
                <tr>
                    <td>VAT ({{ number_format($quotation->vat_rate ?? 0, 2) }}%)</td>
                    <td class="text-right">BDT {{ number_format($quotation->vat_amount ?? 0, 2) }}</td>
                </tr>
            @endif
            <tr class="grand">
                <td>Grand Total {{ $vatEnabled && $quotation->vat_inclusive ? '(VAT Inclusive)' : '' }}</td>
                <td class="text-right">BDT {{ number_format($quotation->total_amount ?? 0, 2) }}</td>
            </tr>
        </table>
    </div>

    @include('pdf.partials.environmental-impact', ['environmentalImpact' => $environmentalImpact ?? null])

    @if($template?->payment_instructions || !empty($bankDetails))
        <div class="section">
            <div class="section-title">Payment Information</div>
            <div class="content-block">
                @if($template?->payment_instructions)
                    <p>{{ $template->payment_instructions }}</p>
                @endif
                @if(!empty($bankDetails))
                    @include('pdf.partials.bank-details', ['bankDetails' => $bankDetails])
                @endif
            </div>
        </div>
    @endif

    @if($includeTermsInPdf ?? true)
        <div class="section">
            <div class="section-title">Terms &amp; Conditions</div>
            <div class="content-block">
                @if(!empty($termsIntro))
                    <p>{!! nl2br(e($termsIntro)) !!}</p>
                @endif
                @if($template?->warranty_notes)
                    <p><strong>Warranty</strong><br>{!! nl2br(e($warrantyNotes ?? $template->warranty_notes)) !!}</p>
                @endif
                @if(!empty($termsClauses))
                    @foreach($termsClauses as $clause)
                        <p><strong>{{ $clause['title'] }}</strong><br>{!! nl2br(e($clause['content'])) !!}</p>
                    @endforeach
                @elseif(!empty($customTermsHtml))
                    {!! $customTermsHtml !!}
                @elseif(!empty($plainTerms))
                    <p>{!! nl2br(e($plainTerms)) !!}</p>
                @endif
                @if(!empty($termsDisclaimer))
                    <p style="margin-top:8px;font-size:8px;color:#64748b;">{!! nl2br(e($termsDisclaimer)) !!}</p>
                @endif
            </div>
        </div>
    @elseif(!empty($customTermsHtml) || !empty($plainTerms))
        <div class="section">
            <div class="section-title">Terms &amp; Conditions</div>
            <div class="content-block">
                @if(!empty($customTermsHtml))
                    {!! $customTermsHtml !!}
                @elseif(!empty($plainTerms))
                    <p>{!! nl2br(e($plainTerms)) !!}</p>
                @endif
            </div>
        </div>
    @endif

    <div class="section section--compact">
        <table width="100%" class="signature-row">
            <tr>
                <td width="60%" valign="bottom">
                    @include('pdf.partials.quotation-proposal-signature', ['proposalSignature' => $proposalSignature])
                </td>
                <td width="40%" class="qr-box" valign="bottom">
                    @if(!empty($qrUrl))
                        <img src="{{ $qrUrl }}" alt="Verification QR Code">
                    @endif
                    <div style="font-size:8px;color:#0f172a;margin-top:4px;">Scan to verify this quotation and view the issued document.</div>
                    @if(!empty($verificationUrl))
                        <div style="font-size:6px;color:#64748b;word-break:break-all;margin-top:3px;">{{ $verificationUrl }}</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

</body>
</html>
