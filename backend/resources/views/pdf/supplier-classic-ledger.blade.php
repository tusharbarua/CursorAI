<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Supplier Ledger — {{ $ledger['supplier']['name'] }}</title>
    <style>
        @include('pdf.partials.accounting-pdf-styles')
        table.ledger th, table.ledger td {
            border-top: 1px solid #333; border-bottom: 1px solid #333;
            padding: 3px 4px; vertical-align: top; font-size: 8px;
        }
        table.ledger th { font-weight: bold; background: #f5f5f5; }
        table.ledger .totals td { font-weight: bold; border-top: 2px solid #111; background: #fff; }
    </style>
</head>
<body>
    @include('pdf.partials.accounting-pdf-header', [
        'documentTitle' => 'SUPPLIER LEDGER',
        'logoPath' => $logoPath ?? null,
        'companyName' => $companyName,
        'companyAddress' => $companyAddress,
        'companyBin' => $companyBin ?? null,
        'companyPhone' => $companyPhone ?? null,
        'companyEmail' => $companyEmail ?? null,
        'partyName' => $ledger['supplier']['name'],
        'partyAddress' => $ledger['supplier']['address'] ?? null,
        'partyBin' => $ledger['supplier']['bin_number'] ?? null,
        'partyPhone' => $ledger['supplier']['phone'] ?? null,
        'partyEmail' => $ledger['supplier']['email'] ?? null,
        'periodFrom' => $ledger['period']['from'],
        'periodTo' => $ledger['period']['to'],
    ])

    <table class="ledger data">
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
            @php $dataRowIndex = 0; @endphp
            @foreach($ledger['classic_rows'] as $row)
                @php
                    if (! empty($row['is_opening'])) {
                        $rowClass = 'row-opening';
                    } elseif (! empty($row['is_closing'])) {
                        $rowClass = 'row-closing';
                    } else {
                        $rowClass = ($dataRowIndex % 2 === 1) ? 'row-alt' : '';
                        $dataRowIndex++;
                    }
                @endphp
                <tr class="{{ $rowClass }}">
                    <td>{{ $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('j-n-Y') : '' }}</td>
                    <td>{{ $row['particulars'] }}</td>
                    <td>{{ $row['voucher_type'] }}</td>
                    <td>{{ $row['voucher_number'] }}</td>
                    <td class="right">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '' }}</td>
                    <td class="right">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '' }}</td>
                </tr>
            @endforeach
            <tr class="totals row-totals">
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

    @include('pdf.partials.accounting-pdf-footer', ['generatedAt' => $generatedAt])
</body>
</html>
