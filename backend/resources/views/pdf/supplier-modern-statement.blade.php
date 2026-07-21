<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Supplier Statement — {{ $ledger['supplier']['name'] }}</title>
    <style>
        @include('pdf.partials.accounting-pdf-styles')
        table.stmt th, table.stmt td {
            border: 1px solid #ccc; padding: 3px 4px; font-size: 7.5px; vertical-align: top;
        }
        table.stmt th { background: #ecfdf5; color: #14532d; font-weight: bold; }
    </style>
</head>
<body>
    @include('pdf.partials.accounting-pdf-header', [
        'documentTitle' => 'SUPPLIER STATEMENT',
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

    <table class="stmt data">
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
            <tr class="row-opening">
                <td colspan="4">Opening balance</td>
                <td class="right"></td>
                <td class="right"></td>
                <td class="right">{{ number_format($ledger['opening_balance'], 2) }}</td>
                <td>{{ $ledger['opening_nature'] }}</td>
            </tr>
            @php $dataRowIndex = 0; @endphp
            @foreach($ledger['movements'] as $row)
                @php
                    $rowClass = ($dataRowIndex % 2 === 1) ? 'row-alt' : '';
                    $dataRowIndex++;
                @endphp
                <tr class="{{ $rowClass }}">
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

    @include('pdf.partials.accounting-pdf-footer', ['generatedAt' => $generatedAt])
</body>
</html>
