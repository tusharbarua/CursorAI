<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report->report_no }}</title>
    <style>
        @include('pdf.partials.page-margins-compact')

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5px;
            color: #111;
            line-height: 1.3;
        }

        h1 {
            font-size: 13px;
            margin: 0 0 1px;
            font-weight: bold;
        }

        .company-name {
            font-size: 9px;
            color: #555;
            margin-bottom: 5px;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }

        .meta-table td {
            width: 33.33%;
            vertical-align: top;
            padding: 1px 6px 1px 0;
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
            color: #111;
        }

        .summary-row {
            width: 100%;
            border-collapse: separate;
            border-spacing: 3px 0;
            margin: 4px 0 6px;
        }

        .summary-row td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .capsule {
            border-radius: 10px;
            padding: 4px 6px;
            text-align: center;
            border: 1px solid #ddd;
        }

        .capsule-label {
            font-size: 6.5px;
            color: #555;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }

        .capsule-value {
            font-size: 9px;
            font-weight: bold;
            margin-top: 1px;
        }

        .capsule-expense { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
        .capsule-received { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
        .capsule-outstanding { background: #fff7ed; border-color: #fed7aa; color: #c2410c; }
        .capsule-overflow { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }

        .completion-cell {
            text-align: center;
            vertical-align: middle;
        }

        .battery-wrap {
            text-align: center;
        }

        .battery-label {
            font-size: 6.5px;
            color: #555;
            margin-bottom: 2px;
        }

        .battery-table {
            width: 76px;
            margin: 0 auto;
            border-collapse: collapse;
        }

        .battery-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .battery-body {
            border: 1.5px solid #10b981;
            border-radius: 2px;
            padding: 1px;
            background: #f0fdf4;
            height: 12px;
        }

        .battery-fill {
            height: 10px;
            background: #10b981;
        }

        .battery-cap {
            width: 3px;
            height: 6px;
            background: #10b981;
        }

        .battery-percent {
            font-size: 8px;
            font-weight: bold;
            color: #047857;
            margin-top: 2px;
        }

        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 2px;
            table-layout: fixed;
        }

        .details-table th,
        .details-table td {
            border: 1px solid #d1d5db;
            padding: 3px 4px;
            text-align: left;
            font-size: 8px;
            vertical-align: top;
            word-wrap: break-word;
        }

        .details-table th {
            background: #dcfce7;
            font-weight: bold;
            color: #14532d;
        }

        .details-table tr.data-row:nth-child(even) td {
            background: #f9fafb;
        }

        .details-table tr.data-row:nth-child(odd) td {
            background: #ffffff;
        }

        .details-table tr.total-row td {
            background: #f0fdf4;
            font-weight: bold;
            border-top: 2px solid #86efac;
        }

        .details-table tr {
            page-break-inside: avoid;
        }

        .right { text-align: right; }

        .notes-section {
            margin-top: 6px;
            font-size: 8px;
        }

        .notes-section h3 {
            font-size: 9px;
            margin: 0 0 2px;
        }

        .authorized {
            margin-top: 6px;
            font-size: 8px;
        }
    </style>
</head>
<body>
    @if(!empty($logoPath))
        <img src="{{ $logoPath }}" alt="Logo" style="height:30px;margin-bottom:2px;">
    @endif
    <h1>Project Expense Report</h1>
    <p class="company-name">{{ $template?->company_name ?? config('app.name') }}</p>

    <table class="meta-table">
        <tr>
            <td>
                <span class="meta-label">Report No</span>
                <span class="meta-value">{{ $report->report_no }}</span>
            </td>
            <td>
                <span class="meta-label">Project</span>
                <span class="meta-value">{{ $project->name }} ({{ $project->project_code }})</span>
            </td>
            <td>
                <span class="meta-label">Customer</span>
                <span class="meta-value">{{ $project->customer?->name ?? '—' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="meta-label">Location</span>
                <span class="meta-value">{{ $project->site_address ?? '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Expense Date Range</span>
                <span class="meta-value">{{ $dateRangeLabel }}</span>
            </td>
            <td>
                <span class="meta-label">Report Date</span>
                <span class="meta-value">{{ $reportDate ?? now()->format('d M Y') }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="meta-label">Prepared By</span>
                <span class="meta-value">{{ $preparedBy ?? '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Generated At</span>
                <span class="meta-value">{{ $report->generated_at?->format('d M Y H:i') ?? '—' }}</span>
            </td>
            <td>
                <span class="meta-label">Currency</span>
                <span class="meta-value">BDT</span>
            </td>
        </tr>
    </table>

    <table class="summary-row">
        <tr>
            <td style="width:20%">
                <div class="capsule capsule-expense">
                    <div class="capsule-label">Total Expense</div>
                    <div class="capsule-value">{{ number_format($dashboard['total_expense'], 2) }} BDT</div>
                </div>
            </td>
            <td style="width:20%">
                <div class="capsule capsule-received">
                    <div class="capsule-label">Total Received</div>
                    <div class="capsule-value">{{ number_format($dashboard['total_received'], 2) }} BDT</div>
                </div>
            </td>
            <td style="width:20%">
                <div class="capsule capsule-outstanding">
                    <div class="capsule-label">Outstanding</div>
                    <div class="capsule-value">{{ number_format($dashboard['outstanding_payment'], 2) }} BDT</div>
                </div>
            </td>
            <td style="width:20%">
                <div class="capsule capsule-overflow">
                    <div class="capsule-label">Overflow</div>
                    <div class="capsule-value">{{ number_format($dashboard['overflow_payment'], 2) }} BDT</div>
                </div>
            </td>
            <td style="width:20%" class="completion-cell">
                @php $pct = max(0, min(100, (int) ($completionPercent ?? 0))); @endphp
                <div class="battery-wrap">
                    <div class="battery-label">Completion</div>
                    <table class="battery-table">
                        <tr>
                            <td class="battery-body">
                                <div class="battery-fill" style="width: {{ $pct }}%;"></div>
                            </td>
                            <td class="battery-cap"></td>
                        </tr>
                    </table>
                    <div class="battery-percent">{{ $pct }}%</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="details-table">
        <thead>
            <tr>
                <th style="width:6%">Day</th>
                <th style="width:9%">Date</th>
                <th style="width:11%">Category</th>
                <th style="width:28%">Description</th>
                <th class="right" style="width:12%">Expense (BDT)</th>
                <th class="right" style="width:12%">Received (BDT)</th>
                <th style="width:14%">Remarks / Ref</th>
                <th style="width:8%">Receipt</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr class="data-row">
                    <td>{{ $row['day_counter'] }}</td>
                    <td>{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $row['expense_type'])) }}</td>
                    <td>{{ $row['expense_description'] }}</td>
                    <td class="right">{{ $row['expense_amount'] > 0 ? number_format($row['expense_amount'], 2) : '—' }}</td>
                    <td class="right">{{ $row['received_amount'] > 0 ? number_format($row['received_amount'], 2) : '—' }}</td>
                    <td>{{ $row['remarks'] }}</td>
                    <td>{{ !empty($row['has_receipt']) ? 'Yes' : '—' }}</td>
                </tr>
            @empty
                <tr class="data-row">
                    <td colspan="8">No expense or received entries in the selected date range.</td>
                </tr>
            @endforelse
            <tr class="total-row">
                <td colspan="4" class="right">Grand Total (BDT)</td>
                <td class="right">{{ number_format($dashboard['total_expense'], 2) }}</td>
                <td class="right">{{ number_format($dashboard['total_received'], 2) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>

    @if(!empty($dashboard['sticky_notes']) && count($dashboard['sticky_notes']) > 0)
        <div class="notes-section">
            <h3>Sticky Notes</h3>
            <ul style="margin:0;padding-left:12px;">
                @foreach($dashboard['sticky_notes'] as $note)
                    @php
                        $noteText = is_array($note) ? ($note['note'] ?? '') : ($note->note ?? '');
                        $noteAuthor = is_array($note)
                            ? ($note['creator']['name'] ?? $note['creator_name'] ?? '—')
                            : ($note->creator?->name ?? '—');
                        $noteDate = is_array($note)
                            ? ($note['created_at'] ?? null)
                            : ($note->created_at?->format('d M Y'));
                    @endphp
                    <li>{{ $noteText }} — {{ $noteAuthor }}@if($noteDate) ({{ is_string($noteDate) ? \Carbon\Carbon::parse($noteDate)->format('d M Y') : $noteDate }})@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    <p class="authorized"><strong>Authorized Person:</strong> {{ $preparedBy ?? '—' }}</p>
</body>
</html>
