<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Monthly Daily Conveyance Report — {{ $monthLabel }}</title>
    <style>
        @page {
            margin: 48pt 36pt 56pt 36pt;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
            color: #111;
            line-height: 1.3;
        }

        h1 {
            font-size: 13px;
            margin: 0 0 2px;
            font-weight: bold;
        }

        .company-name {
            font-size: 9px;
            color: #555;
            margin-bottom: 6px;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .meta-table td {
            width: 33.33%;
            vertical-align: top;
            padding: 2px 8px 2px 0;
            border: none;
        }

        .meta-label {
            font-weight: bold;
            font-size: 7px;
            color: #444;
            display: block;
        }

        .meta-value {
            font-size: 8px;
        }

        .conveyance-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-top: 4px;
            page-break-inside: auto;
        }

        .conveyance-table thead {
            display: table-header-group;
        }

        .conveyance-table thead tr {
            page-break-inside: avoid;
            page-break-after: avoid;
        }

        .conveyance-table tbody tr {
            page-break-inside: avoid;
        }

        .conveyance-table th,
        .conveyance-table td {
            border: 1px solid #d1d5db;
            padding: 3px 3px;
            text-align: left;
            font-size: 7px;
            vertical-align: top;
            word-wrap: break-word;
        }

        .conveyance-table th {
            background: #ecfdf5;
            font-weight: bold;
            color: #14532d;
        }

        .conveyance-table tr:nth-child(even) td {
            background: #f9fafb;
        }

        .day-summary td {
            background: #f0fdf4 !important;
            font-weight: bold;
            border-top: 1.5px solid #86efac;
        }

        .right { text-align: right; }
        .center { text-align: center; }

        .summary-box {
            width: 48%;
            margin-top: 14px;
            border: 1px solid #86efac;
            background: #f0fdf4;
            padding: 8px 10px;
            page-break-inside: avoid;
        }

        .summary-box table {
            width: 100%;
            border-collapse: collapse;
        }

        .summary-box td {
            border: none;
            padding: 2px 0;
            font-size: 8px;
        }

        .summary-box .label { color: #14532d; }
        .summary-box .value { text-align: right; font-weight: bold; }

        .note {
            margin-top: 8px;
            font-size: 7.5px;
            color: #374151;
            font-style: italic;
        }

        .signatures {
            width: 100%;
            margin-top: 24px;
            border-collapse: collapse;
            page-break-inside: avoid;
        }

        .signatures td {
            width: 33.33%;
            border: none;
            vertical-align: top;
            padding: 0 10px 0 0;
        }

        .sig-line {
            border-top: 1px solid #333;
            margin-top: 32px;
            padding-top: 4px;
            font-size: 8px;
        }

        .footer {
            position: fixed;
            bottom: -36pt;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 7px;
            color: #666;
        }
    </style>
</head>
<body>
    @if(!empty($logoPath))
        <img src="{{ $logoPath }}" alt="Logo" style="height:28px;margin-bottom:3px;">
    @endif
    <div class="company-name">{{ $companyName }}</div>
    <h1>Monthly Daily Conveyance Report</h1>

    <table class="meta-table">
        <tr>
            <td>
                <span class="meta-label">Employee</span>
                <span class="meta-value">{{ $employeeName }}</span>
            </td>
            <td>
                <span class="meta-label">Employee ID</span>
                <span class="meta-value">{{ $employeeCode ?: '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Reporting Month</span>
                <span class="meta-value">{{ $monthLabel }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="meta-label">Designation / Role</span>
                <span class="meta-value">{{ $designation ?: ($roles ?: '—') }}</span>
            </td>
            <td>
                <span class="meta-label">Department</span>
                <span class="meta-value">{{ $department ?: '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Status</span>
                <span class="meta-value">{{ $status }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="meta-label">Submitted</span>
                <span class="meta-value">{{ $submittedAt ?: '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Approved</span>
                <span class="meta-value">{{ $approvedAt ?: '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Generated</span>
                <span class="meta-value">{{ $generatedAt }}</span>
            </td>
        </tr>
    </table>

    <table class="conveyance-table">
        <thead>
            <tr>
                <th style="width:4%" class="center">S/N</th>
                <th style="width:8%">Date</th>
                <th style="width:10%">From</th>
                <th style="width:7%">Departure</th>
                <th style="width:10%">To</th>
                <th style="width:7%">Arrival</th>
                <th style="width:7%">Means</th>
                <th style="width:8%" class="right">Conveyance</th>
                <th style="width:7%" class="right">Food</th>
                <th style="width:7%" class="right">Misc.</th>
                <th style="width:7%" class="right">Advance</th>
                <th style="width:8%" class="right">Net Due</th>
                <th style="width:10%">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach($groups as $group)
                @foreach($group['entries'] as $entry)
                    <tr>
                        <td class="center">{{ $entry['serial'] }}</td>
                        <td>{{ $entry['date_label'] }}</td>
                        <td>{{ $entry['started_from'] }}</td>
                        <td>{{ $entry['departure_time_label'] }}</td>
                        <td>{{ $entry['destination'] }}</td>
                        <td>{{ $entry['arrival_time_label'] }}</td>
                        <td>{{ $entry['means_label'] }}</td>
                        <td class="right">BDT {{ number_format((float) $entry['amount'], 2) }}</td>
                        <td class="right">—</td>
                        <td class="right">—</td>
                        <td class="right">—</td>
                        <td class="right">—</td>
                        <td>{{ $entry['remarks'] ?: '—' }}</td>
                    </tr>
                @endforeach
                @php $t = $group['totals']; @endphp
                <tr class="day-summary">
                    <td colspan="7" class="right">Daily total · {{ $group['date_label'] }}</td>
                    <td class="right">BDT {{ number_format($t['conveyance_total'], 2) }}</td>
                    <td class="right">BDT {{ number_format($t['food_cost'], 2) }}</td>
                    <td class="right">BDT {{ number_format($t['miscellaneous_cost'], 2) }}</td>
                    <td class="right">BDT {{ number_format($t['advance_received'], 2) }}</td>
                    <td class="right">
                        @if($t['net_label'] === 'excess_advance')
                            Excess BDT {{ number_format($t['excess_advance'], 2) }}
                        @else
                            BDT {{ number_format($t['due_to_employee'], 2) }}
                        @endif
                    </td>
                    <td>
                        @if(!empty($group['miscellaneous_description']) || !empty($group['advance_reference']))
                            {{ $group['miscellaneous_description'] ? 'Misc: '.$group['miscellaneous_description'] : '' }}
                            {{ (!empty($group['miscellaneous_description']) && !empty($group['advance_reference'])) ? ' · ' : '' }}
                            {{ $group['advance_reference'] ? 'Adv: '.$group['advance_reference'] : '' }}
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="summary-box">
        <table>
            <tr>
                <td class="label">Total Conveyance Cost</td>
                <td class="value">BDT {{ $monthlyConveyance }}</td>
            </tr>
            <tr>
                <td class="label">Total Food Cost</td>
                <td class="value">BDT {{ $monthlyFood }}</td>
            </tr>
            <tr>
                <td class="label">Total Miscellaneous Cost</td>
                <td class="value">BDT {{ $monthlyMisc }}</td>
            </tr>
            <tr>
                <td class="label">Gross Monthly Cost</td>
                <td class="value">BDT {{ $monthlyGross }}</td>
            </tr>
            <tr>
                <td class="label">Total Advance Received</td>
                <td class="value">BDT {{ $monthlyAdvance }}</td>
            </tr>
            <tr>
                <td class="label">Due Payment to Employee</td>
                <td class="value">BDT {{ $monthlyDue }}</td>
            </tr>
            @if(($netLabel ?? '') === 'excess_advance' || (float) str_replace(',', '', $monthlyExcess) > 0)
                <tr>
                    <td class="label">Excess Advance with Employee</td>
                    <td class="value">BDT {{ $monthlyExcess }}</td>
                </tr>
            @endif
        </table>
        <div class="note">{{ $independenceNote }}</div>
    </div>

    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line">
                    Submitted By<br>
                    {{ $submitterName ?: '—' }}
                </div>
            </td>
            <td>
                <div class="sig-line">
                    Checked By<br>
                    {{ $isApproved ? ($approverName ?: '—') : '' }}
                </div>
            </td>
            <td>
                <div class="sig-line">
                    Approved By<br>
                    {{ $isApproved ? ($approverName ?: '—') : '' }}
                </div>
            </td>
        </tr>
    </table>

    <div class="footer">
        {{ $companyName }} — Monthly Daily Conveyance Report —
        <script type="text/php">
            if (isset($pdf)) {
                $pdf->page_text(400, 560, "Page {PAGE_NUM} of {PAGE_COUNT}", "DejaVu Sans", 7, array(0.4, 0.4, 0.4));
            }
        </script>
    </div>
</body>
</html>
