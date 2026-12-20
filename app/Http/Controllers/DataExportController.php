<?php

namespace App\Http\Controllers;

use App\Services\Imports\DatasetRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a dataset as CSV, for a month, a date range or everything. The file can be uploaded as it is.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request, string $dataset): StreamedResponse
    {
        abort_unless(in_array($dataset, DatasetRegistry::keys(), true), 404);
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        [$from, $to] = [$validated['from'] ?? null, $validated['to'] ?? null];
        if (isset($validated['month'])) {
            $month = Carbon::createFromFormat('!Y-m', $validated['month']);
            [$from, $to] = [$month->toDateString(), $month->endOfMonth()->toDateString()];
        }

        $source = DatasetRegistry::get($dataset);
        $query = $source->exportQuery();
        if ($from !== null) {
            $query->whereDate('t.'.$source->dateColumn(), '>=', $from);
        }
        if ($to !== null) {
            $query->whereDate('t.'.$source->dateColumn(), '<=', $to);
        }

        $period = $validated['month'] ?? ($from !== null || $to !== null ? ($from ?? 'start').'_to_'.($to ?? 'latest') : 'all');

        return response()->streamDownload(function () use ($source, $query): void {
            set_time_limit(0);
            $output = fopen('php://output', 'wb');
            $columns = $source->columns();
            fputcsv($output, $columns, ',', '"', '', "\r\n");
            $query->chunkById(2000, function ($rows) use ($output, $columns, $source): void {
                foreach ($rows as $row) {
                    $values = (array) $row + ['recovery_format_version' => 1];
                    $line = [];
                    foreach ($columns as $column) {
                        $value = $values[$column] ?? null;
                        $line[] = $column === $source->dateColumn() && $value !== null
                            ? substr((string) $value, 0, 10)
                            : DatasetRegistry::spreadsheetSafe($value);
                    }
                    fputcsv($output, $line, ',', '"', '', "\r\n");
                }
            }, 't.id', 'id');
            fclose($output);
        }, str_replace('_', '-', $dataset)."-{$period}.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
