<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $certificate->certificate_number }} - Solar Installation Certificate</title>
    <style>
        @include('pdf.partials.page-margins-fixed-header')

        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1e293b; line-height: 1.55; }
        .header {
            position: fixed;
            top: -1.35in;
            left: 0;
            right: 0;
            height: 1.15in;
            border-bottom: 3px solid #065f46;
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
        .logo { max-height: 48px; max-width: 140px; }
        .company-name { font-size: 15px; font-weight: bold; color: #065f46; }
        .doc-meta { font-size: 9px; color: #64748b; text-align: right; }
        .main-title {
            text-align: center;
            font-size: 18px;
            font-weight: bold;
            color: #065f46;
            letter-spacing: 0.6px;
            margin: 18px 0 8px;
            text-transform: uppercase;
        }
        .subtitle {
            text-align: center;
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 18px;
        }
        .intro {
            text-align: justify;
            margin-bottom: 14px;
            font-size: 10.5px;
        }
        .section-title {
            font-size: 11px;
            font-weight: bold;
            color: #065f46;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border-bottom: 1px solid #d1fae5;
            padding-bottom: 4px;
            margin: 16px 0 10px;
        }
        .details-table { width: 100%; border-collapse: collapse; }
        .details-table td {
            padding: 6px 8px;
            vertical-align: top;
            border-bottom: 1px solid #e2e8f0;
        }
        .details-table tr:nth-child(even) td { background: #f8fafc; }
        .label { width: 38%; color: #64748b; font-size: 9px; text-transform: uppercase; }
        .value { font-weight: bold; color: #0f172a; }
        .closing { margin-top: 16px; text-align: justify; }
        .signature-row { margin-top: 28px; width: 100%; }
        .signature-row td { vertical-align: bottom; padding-top: 16px; }
        .signature-heading { font-size: 9px; font-weight: bold; color: #065f46; margin-bottom: 8px; text-transform: uppercase; }
        .proposal-signature-company { font-size: 9px; font-weight: bold; color: #0f172a; margin-bottom: 4px; text-transform: uppercase; }
        .proposal-signature-image { max-width: 150px; width: auto; height: auto; max-height: 56px; display: block; margin: 4px 0 6px; }
        .proposal-signature-line { border-bottom: 1px solid #94a3b8; width: 70%; margin: 32px 0 6px; height: 1px; }
        .proposal-signature-designation { font-size: 9px; color: #0f172a; margin-top: 2px; }
        .proposal-signature-department { font-size: 9px; color: #475569; margin-top: 2px; }
        .qr-box { text-align: center; padding-left: 12px; }
        .qr-box img { width: 80px; height: 80px; }
        .qr-caption { font-size: 8px; color: #64748b; margin-top: 4px; }
        .qr-ref { font-size: 7px; color: #059669; font-family: DejaVu Sans Mono, monospace; margin-top: 3px; font-weight: bold; }
        .page-num:after { content: counter(page); }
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
                    <div style="font-size:8px;color:#64748b;margin-top:4px;">
                        {{ $template?->header_text ?? 'Premium Solar EPC Solutions — Bangladesh' }}
                    </div>
                </td>
                <td width="45%">
                    <div class="doc-meta">
                        <strong>{{ $certificate->certificate_number }}</strong><br>
                        Installation Date: {{ $certificate->installation_date?->format('d M Y') }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer">
        <table width="100%">
            <tr>
                <td>Alektra Renewable — Official Solar Installation Certificate</td>
                <td style="text-align:right;">Page <span class="page-num"></span></td>
            </tr>
        </table>
    </div>

    <div class="main-title">Solar Installation Certificate</div>
    <div class="subtitle">Certificate of Solar Installation</div>

    <div class="intro">
        This is to certify that <strong>ALEKTRA RENEWABLE</strong> has successfully designed, supplied, installed,
        tested, and commissioned a Solar Photovoltaic (PV) System for the client identified below.
    </div>
    <div class="intro">
        The system has been installed in accordance with applicable engineering standards, manufacturer recommendations,
        and industry best practices to ensure safe, reliable, and efficient operation.
    </div>

    <div class="section-title">Installation Details</div>
    <table class="details-table">
        <tr>
            <td class="label">Customer Name</td>
            <td class="value">{{ $certificate->customer_name }}</td>
        </tr>
        <tr>
            <td class="label">Project Location</td>
            <td class="value">{{ $certificate->customer_address }}</td>
        </tr>
        <tr>
            <td class="label">Installed Solar DC Capacity</td>
            <td class="value">{{ $installedDcCapacity }}</td>
        </tr>
        <tr>
            <td class="label">Total Inverter AC Capacity</td>
            <td class="value">{{ $totalAcCapacity }}</td>
        </tr>
        <tr>
            <td class="label">Module Model</td>
            <td class="value">{{ $certificate->module_model_number }}</td>
        </tr>
        <tr>
            <td class="label">Inverter Model Number</td>
            <td class="value">{{ $certificate->inverter_model_number }}</td>
        </tr>
        <tr>
            <td class="label">Date of Installation</td>
            <td class="value">{{ $certificate->installation_date?->format('d M Y') }}</td>
        </tr>
        @if($coordinatesDms)
            <tr>
                <td class="label">GPS Location</td>
                <td class="value">{{ $coordinatesDms }}</td>
            </tr>
        @endif
    </table>

    <div class="closing">
        We hereby confirm that the installation was completed successfully and the system was placed into operational
        service on the stated installation date.
    </div>
    <div class="closing">
        This certificate is issued as an official record of installation and may be used for project documentation,
        warranty support, sustainability reporting, and compliance purposes.
    </div>

    <table width="100%" class="signature-row">
        <tr>
            <td width="60%" valign="bottom">
                <div class="signature-heading">FOR {{ $proposalSignature['companyName'] }}</div>
                @include('pdf.partials.quotation-proposal-signature', ['proposalSignature' => $proposalSignature])
            </td>
            <td width="40%" class="qr-box" valign="bottom">
                @if($qrDataUri)
                    <img src="{{ $qrDataUri }}" alt="Verification QR Code">
                @endif
                <div class="qr-caption">Scan to Verify Authenticity</div>
                <div class="qr-ref">{{ $certificate->certificate_number }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
