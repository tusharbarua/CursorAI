<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Customer Statement — {{ $ledger['customer']['name'] }}</title>
    <style>
        @include('pdf.partials.page-margins-compact')
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; }
        .company { font-size: 13px; font-weight: bold; }
        .muted { color: #555; font-size: 8px; }
        h1 { font-size: 12px; margin: 8px 0 4px; }
        table.stmt { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.stmt thead { display: table-header-group; }
        table.stmt th, table.stmt td {
            border: 1px solid #ccc; padding: 3px 4px; font-size: 7.5px; vertical-align: top;
        }
        table.stmt th { background: #ecfdf5; color: #14532d; }
        table.stmt tbody tr { page-break-inside: avoid; }
        .right { text-align: right; }
        .summary { margin-top: 10px; width: 100%; }
        .summary td { border: none; padding: 2px 0; }
        .footer {
            position: fixed; bottom: 12px; left: 0; right: 0;
            text-align: center; font-size: 7px; color: #555;
        }
    </style>
</head>
<body>
    @if(!empty($logoPath))
        <img src="{{ $logoPath }}" alt="Logo" style="height:28px;">
    @endif
    <div class="company">{{ $companyName }}</div>
    <div class="muted">{{ $companyAddress }} @if($companyPhone)· {{ $companyPhone }}@endif</div>

    <h1>Customer Statement</h1>
    <div><strong>{{ $ledger['customer']['name'] }}</strong> ({{ $ledger['customer']['code'] }})</div>
    <div class="muted">
        Period: {{ $ledger['period']['from'] }} to {{ $ledger['period']['to'] }}
    </div>

    <table class="stmt" style="margin-top:8px;">
        <thead>
            <tr>
                <th style="width:10%">Date</th>
                <th style="width:14%">Document</th>
                <th style="width:22%">Description</th>
                <th style="width:10%">Due date</th>
                <th style="width:12%" class="right">Debit</th>
                <th style="width:12%" class="right">Credit</th>
                <th style="width:12%" class="right">Balance</th>
                <th style="width:8%">Nature</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="4">Opening balance</td>
                <td class="right"></td>
                <td class="right"></td>
                <td class="right">{{ number_format($ledger['opening_balance'], 2) }}</td>
                <td>{{ $ledger['opening_nature'] }}</td>
            </tr>
            @foreach($ledger['movements'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['voucher_number'] }}</td>
                    <td>{{ $row['particulars'] }}</td>
                    <td>{{ $row['due_date'] ?? '—' }}</td>
                    <td class="right">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                    <td class="right">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                    <td class="right">{{ number_format($row['running_balance'], 2) }}</td>
                    <td>{{ $row['balance_nature'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="summary">
        <tr>
            <td><strong>Closing balance:</strong>
                BDT {{ number_format($ledger['closing_balance'], 2) }}
                {{ $ledger['closing_nature'] }} — {{ $ledger['closing_label'] }}
            </td>
        </tr>
        <tr>
            <td>
                Ageing — Current: BDT {{ number_format($ledger['ageing']['current'], 2) }}
                · 1–30: BDT {{ number_format($ledger['ageing']['1_30'], 2) }}
                · 31–60: BDT {{ number_format($ledger['ageing']['31_60'], 2) }}
                · 61–90: BDT {{ number_format($ledger['ageing']['61_90'], 2) }}
                · 90+: BDT {{ number_format($ledger['ageing']['90_plus'], 2) }}
            </td>
        </tr>
    </table>

    <div class="footer">
        Generated {{ $generatedAt }} · {{ $companyName }} ·
        <script type="text/php">
            if (isset($pdf)) {
                $pdf->page_text(270, 820, "Page {PAGE_NUM} of {PAGE_COUNT}", "DejaVu Sans", 7, array(0.4,0.4,0.4));
            }
        </script>
    </div>
</body>
</html>
