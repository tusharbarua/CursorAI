<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payslip</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
        th { background: #f5f5f5; }
        .meta { margin-top: 12px; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <h1>Payslip</h1>
    <div class="meta">
        <div><strong>Employee:</strong> {{ $employee->full_name }} ({{ $employee->employee_code }})</div>
        <div><strong>Department:</strong> {{ $employee->department?->name ?? '—' }}</div>
        <div><strong>Period:</strong> {{ $period?->period_number ?? ($payslip->month . '/' . $payslip->year) }}</div>
        <div><strong>Pay Date:</strong> {{ $period?->end_date?->format('Y-m-d') ?? '—' }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Amount (BDT)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Basic Salary</td>
                <td class="right">{{ number_format((float) ($item->basic_salary ?? 0), 2) }}</td>
            </tr>
            <tr>
                <td>Allowances</td>
                <td class="right">{{ number_format((float) ($item->allowances ?? 0), 2) }}</td>
            </tr>
            <tr>
                <td><strong>Gross Salary</strong></td>
                <td class="right"><strong>{{ number_format((float) $payslip->gross_salary, 2) }}</strong></td>
            </tr>
            <tr>
                <td>Total Deductions</td>
                <td class="right">{{ number_format((float) $payslip->total_deduction, 2) }}</td>
            </tr>
            <tr>
                <td><strong>Net Payable</strong></td>
                <td class="right"><strong>{{ number_format((float) $payslip->net_payable, 2) }}</strong></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
