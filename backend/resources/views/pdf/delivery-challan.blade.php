<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $challan->challan_number }} - Delivery Challan</title>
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
        .company-name { font-size: 16px; font-weight: bold; color: #059669; }
        .doc-title { font-size: 13px; font-weight: bold; color: #0f172a; text-align: right; }
        .section { margin-bottom: 14px; }
        .section-title { font-size: 11px; font-weight: bold; color: #059669; text-transform: uppercase; border-bottom: 1px solid #d1fae5; padding-bottom: 4px; margin-bottom: 8px; }
        .info-grid td { padding: 4px 6px; vertical-align: top; }
        .label { color: #64748b; font-size: 8px; text-transform: uppercase; }
        .value { font-weight: bold; color: #0f172a; }
        .items-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .items-table th { background: #059669; color: #fff; padding: 6px 5px; font-size: 8px; text-transform: uppercase; }
        .items-table td { padding: 5px; border-bottom: 1px solid #e2e8f0; }
        .text-center { text-align: center; }
        .sig-line { border-top: 1px solid #94a3b8; margin-top: 50px; padding-top: 4px; font-size: 9px; }
    </style>
</head>
<body>
    <div class="header">
        <table width="100%">
            <tr>
                <td width="55%">
                    <div class="company-name">Alektra Renewable</div>
                    <div style="font-size:8px;color:#64748b;">{{ $template?->header_text ?? 'Solar EPC Delivery Challan' }}</div>
                </td>
                <td width="45%" style="text-align:right;">
                    <div class="doc-title">Delivery Challan</div>
                    <div style="font-size:9px;color:#64748b;">
                        <strong>{{ $challan->challan_number }}</strong><br>
                        Date: {{ $challan->challan_date?->format('d M Y') }} &nbsp;|&nbsp; Status: {{ strtoupper($challan->status) }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer">
        {{ $template?->office_address ?? 'Dhaka, Bangladesh' }}
        @if($template?->phone_numbers) &nbsp;|&nbsp; {{ implode(' | ', $template->phone_numbers) }} @endif
    </div>

    <div class="section">
        <table class="info-grid" width="100%">
            <tr>
                <td width="50%">
                    <div class="label">Deliver To</div>
                    <div class="value">{{ $customer?->name ?? 'N/A' }}</div>
                    <div style="margin-top:4px;font-size:9px;">{{ $challan->delivery_address ?? $customer?->shipping_address ?? $customer?->site_address }}</div>
                </td>
                <td width="50%">
                    @if($challan->vehicle_no)<div><span class="label">Vehicle:</span> {{ $challan->vehicle_no }}</div>@endif
                    @if($challan->driver_name)<div><span class="label">Driver:</span> {{ $challan->driver_name }}</div>@endif
                    @if($challan->invoice)<div style="margin-top:4px;"><span class="label">Invoice Ref:</span> {{ $challan->invoice->invoice_number }}</div>@endif
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Items Delivered</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th width="6%">#</th>
                    <th width="44%">Description</th>
                    <th width="12%" class="text-center">Qty</th>
                    <th width="10%" class="text-center">Unit</th>
                    <th width="28%">Serial No.</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lines as $line)
                <tr>
                    <td>{{ $line->line_number }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="text-center">{{ number_format($line->quantity, 2) }}</td>
                    <td class="text-center">{{ $line->unit }}</td>
                    <td>{{ $line->serial_number ?? '—' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if($challan->notes)
    <div class="section">
        <div class="section-title">Notes</div>
        <p>{{ $challan->notes }}</p>
    </div>
    @endif

    <table width="100%" style="margin-top:30px;">
        <tr>
            <td width="50%">
                <div class="sig-line">Dispatched By (Company)</div>
            </td>
            <td width="50%">
                <div class="sig-line">Received By: {{ $challan->received_by_name ?? '________________' }}</div>
                @if($challan->signature_notes)<div style="font-size:8px;margin-top:4px;">{{ $challan->signature_notes }}</div>@endif
            </td>
        </tr>
    </table>
</body>
</html>
