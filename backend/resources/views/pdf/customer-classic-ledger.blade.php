<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Ledger Account — {{ $ledger['customer']['name'] }}</title>
    <style>
        @include('pdf.partials.page-margins-compact')
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; }
        .header { margin-bottom: 8px; }
        .company { font-size: 13px; font-weight: bold; margin: 0; }
        .muted { color: #444; font-size: 8px; }
        .title { font-size: 12px; font-weight: bold; margin: 10px 0 2px; }
        .party { font-size: 11px; font-weight: bold; }
        .meta { width: 100%; margin-bottom: 6px; }
        .meta td { border: none; vertical-align: top; padding: 0; }
        .page-right { text-align: right; }
        table.ledger { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.ledger thead { display: table-header-group; }
        table.ledger th, table.ledger td {
            border-top: 1px solid #333; border-bottom: 1px solid #333;
            padding: 3px 4px; vertical-align: top; font-size: 8px;
        }
        table.ledger th { font-weight: bold; background: #f5f5f5; }
        table.ledger tbody tr { page-break-inside: avoid; }
        .right { text-align: right; }
        .center { text-align: center; }
        .totals td { font-weight: bold; border-top: 2px solid #111; }
        .footer {
            position: fixed; bottom: 12px; left: 0; right: 0;
            text-align: center; font-size: 7px; color: #555;
        }
        .closing-note { margin-top: 8px; font-size: 9px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        @if(!empty($logoPath))
            <img src="{{ $logoPath }}" alt="Logo" style="height:28px;margin-bottom:3px;">
        @endif
        <p class="company">{{ $companyName }}</p>
        <div class="muted">
            {{ $companyAddress }}
            @if($companyPhone) · {{ $companyPhone }} @endif
            @if($companyEmail) · {{ $companyEmail }} @endif
        </div>
    </div>

    <div class="title">Ledger Account</div>
    <div class="party">{{ $ledger['customer']['name'] }}</div>
    <div class="muted">
        @if(!empty($ledger['customer']['address'])) {{ $ledger['customer']['address'] }}<br> @endif
        @if(!empty($ledger['customer']['phone'])) {{ $ledger['customer']['phone'] }} @endif
        @if(!empty($ledger['customer']['tin_number'])) · TIN {{ $ledger['customer']['tin_number'] }} @endif
        @if(!empty($ledger['customer']['bin_number'])) · BIN {{ $ledger['customer']['bin_number'] }} @endif
    </div>

    <table class="meta">
        <tr>
            <td>
                {{ \Carbon\Carbon::parse($ledger['period']['from'])->format('j-M-Y') }}
                to
                {{ \Carbon\Carbon::parse($ledger['period']['to'])->format('j-M-Y') }}
            </td>
            <td class="page-right">
                <script type="text/php">
                    if (isset($pdf)) {
                        $pdf->page_text(520, 95, "Page {PAGE_NUM}", "DejaVu Sans", 8, array(0.2,0.2,0.2));
                    }
                </script>
            </td>
        </tr>
    </table>

    <table class="ledger">
        <thead>
            <tr>
                <th style="width:12%">Date</th>
                <th style="width:30%">Particulars</th>
                <th style="width:14%">Vch Type</th>
                <th style="width:12%">Vch No.</th>
                <th style="width:16%" class="right">Debit</th>
                <th style="width:16%" class="right">Credit</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ledger['classic_rows'] as $row)
                <tr>
                    <td>{{ $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('j-n-Y') : '' }}</td>
                    <td>{{ $row['particulars'] }}</td>
                    <td>{{ $row['voucher_type'] }}</td>
                    <td>{{ $row['voucher_number'] }}</td>
                    <td class="right">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                    <td class="right">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td colspan="4" class="right">Totals</td>
                <td class="right">{{ number_format($ledger['classic_debit_total'], 2) }}</td>
                <td class="right">{{ number_format($ledger['classic_credit_total'], 2) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="closing-note">
        Closing balance: BDT {{ number_format($ledger['closing_balance'], 2) }}
        {{ $ledger['closing_nature'] }} — {{ $ledger['closing_label'] }}
    </div>

    <div class="footer">
        Generated {{ $generatedAt }} · {{ $companyName }} · Classic Customer Ledger ·
        <script type="text/php">
            if (isset($pdf)) {
                $pdf->page_text(270, 820, "Page {PAGE_NUM} of {PAGE_COUNT}", "DejaVu Sans", 7, array(0.4,0.4,0.4));
            }
        </script>
    </div>
</body>
</html>
