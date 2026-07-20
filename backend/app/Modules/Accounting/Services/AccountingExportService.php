<?php

namespace App\Modules\Accounting\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingExportService
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public function csvResponse(string $filename, array $headers, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<string>  $keys
     * @return list<list<scalar|null>>
     */
    public function mapRows(array $lines, array $keys): array
    {
        return array_map(function (array $line) use ($keys) {
            return array_map(fn (string $key) => $line[$key] ?? null, $keys);
        }, $lines);
    }

    /**
     * @param  iterable<list<scalar|null>>  $rows
     */
    public function streamCsvResponse(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
