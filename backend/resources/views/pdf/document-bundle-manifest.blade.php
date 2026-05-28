<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Document Bundle Manifest</title>
    <style>
        @include('pdf.partials.page-margins')

        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 18px; color: #059669; margin-bottom: 4px; }
        h2 { font-size: 13px; margin: 16px 0 8px; color: #0f172a; }
        .meta { margin-bottom: 16px; }
        .meta td { padding: 3px 8px 3px 0; vertical-align: top; }
        .label { color: #64748b; font-size: 9px; text-transform: uppercase; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #059669; color: #fff; padding: 6px; text-align: left; font-size: 9px; }
        table.items td { padding: 6px; border-bottom: 1px solid #e2e8f0; }
        .footer { margin-top: 24px; font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    <h1>Document Bundle Manifest</h1>
    <table class="meta">
        <tr>
            <td><span class="label">Project</span><br><strong>{{ $project->project_code }} — {{ $project->name }}</strong></td>
            <td><span class="label">Bundle Type</span><br><strong>{{ ucfirst(str_replace('_', ' ', $bundleType)) }}</strong></td>
        </tr>
        <tr>
            <td><span class="label">Generated</span><br>{{ $generatedAt->format('d M Y H:i') }}</td>
            <td><span class="label">Total Files</span><br>{{ count($entries) }}</td>
        </tr>
    </table>

    <h2>Included Documents</h2>
    <table class="items">
        <thead>
            <tr>
                <th>#</th>
                <th>Name</th>
                <th>Category</th>
                <th>Filename</th>
                <th>Version</th>
                <th>Size</th>
            </tr>
        </thead>
        <tbody>
            @foreach($entries as $index => $entry)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $entry['name'] }}</td>
                    <td>{{ $entry['category'] ?? '—' }}</td>
                    <td>{{ $entry['filename'] }}</td>
                    <td>{{ $entry['version'] ?? 1 }}</td>
                    <td>{{ number_format(($entry['size_bytes'] ?? 0) / 1024, 1) }} KB</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        Alektra Renewable ERP — Document Management System
    </div>
</body>
</html>
