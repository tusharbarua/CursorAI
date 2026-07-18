<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Daily Conveyance Report — {{ $monthLabel }}</title>
    <style>
        @include('pdf.partials.page-margins-compact')

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5px;
            color: #111;
            line-height: 1.3;
        }

        h1 {
            font-size: 14px;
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
            font-size: 7.5px;
            color: #444;
            display: block;
        }

        .meta-value {
            font-size: 8.5px;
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
            padding: 3px 4px;
            text-align: left;
            font-size: 7.5px;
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

        .right { text-align: right; }
        .center { text-align: center; }

        .total-row td {
            background: #f0fdf4 !important;
            font-weight: bold;
            border-top: 2px solid #86efac;
        }

        .signatures {
            width: 100%;
            margin-top: 28px;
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
            margin-top: 36px;
            padding-top: 4px;
            font-size: 8px;
        }

        .footer {
            position: fixed;
            bottom: 12px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 7px;
            color: #666;
        }

        .pagenum:before {
            content: counter(page);
        }
    </style>
</head>
<body>
    @if(!empty($logoPath))
        <img src="{{ $logoPath }}" alt="Logo" style="height:32px;margin-bottom:4px;">
    @endif
    <div class="company-name">{{ $companyName }}</div>
    <h1>Daily Conveyance Report</h1>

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
                <th style="width:5%" class="center">S/N</th>
                <th style="width:10%">Date</th>
                <th style="width:13%">From</th>
                <th style="width:9%">Departure</th>
                <th style="width:13%">To</th>
                <th style="width:9%">Arrival</th>
                <th style="width:10%">Means</th>
                <th style="width:11%" class="right">Amount</th>
                <th style="width:20%">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td class="center">{{ $row['serial'] }}</td>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['from'] }}</td>
                    <td>{{ $row['departure'] }}</td>
                    <td>{{ $row['to'] }}</td>
                    <td>{{ $row['arrival'] }}</td>
                    <td>{{ $row['means'] }}</td>
                    <td class="right">BDT {{ $row['amount'] }}</td>
                    <td>{{ $row['remarks'] }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="7" class="right">Monthly Total</td>
                <td class="right">BDT {{ $monthlyTotal }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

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
        {{ $companyName }} — Daily Conveyance Report —
        <script type="text/php">
            if (isset($pdf)) {
                $pdf->page_text(270, 820, "Page {PAGE_NUM} of {PAGE_COUNT}", "DejaVu Sans", 7, array(0.4, 0.4, 0.4));
            }
        </script>
    </div>
</body>
</html>
