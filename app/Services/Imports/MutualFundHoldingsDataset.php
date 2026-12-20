<?php

namespace App\Services\Imports;

use App\Exceptions\InvalidImportRowException;
use App\Models\DataImport;
use App\Services\Insights\MutualFundStockMatcher;
use App\Services\MutualFundTrendService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class MutualFundHoldingsDataset extends ImportDataset
{
    public function label(): string
    {
        return 'Mutual fund holdings';
    }

    public function columns(): array
    {
        return [
            'recovery_format_version', 'schemecode', 'scheme_name', 'category', 'amc', 'fincode', 'symbol',
            'stock_key', 'stock_name', 'month_label', 'shares', 'weight_pct', 'value_cr',
        ];
    }

    public function required(): array
    {
        return ['scheme_name', 'stock_name', 'month_label'];
    }

    protected function table(): string
    {
        return 'mutual_fund_holdings';
    }

    public function dateColumn(): string
    {
        return 'holding_month';
    }

    public function exportQuery(): Builder
    {
        return DB::table('mutual_fund_holdings as t')
            ->leftJoin('stocks as s', 's.id', '=', 't.stock_id')
            ->select([
                't.id', 't.scheme_code as schemecode', 't.scheme_name', 't.category', 't.amc', 't.fincode', 's.symbol',
                't.stock_key', 't.stock_name', 't.month_label', 't.shares', 't.weight_pct', 't.value_cr',
            ]);
    }

    public function normalise(array $row): array
    {
        $schemeName = $this->text($row, 'scheme_name', 255, true);
        $stockName = $this->text($row, 'stock_name', 255, true);
        $monthLabel = $this->text($row, 'month_label', 20, true);
        try {
            $month = Carbon::createFromFormat('!M-y', $monthLabel);
        } catch (\InvalidArgumentException) {
            $month = null;
        }
        if (! $month) {
            throw new InvalidImportRowException('month_label is not a month such as Nov-26.');
        }

        $fincode = $this->text($row, 'fincode', 30);
        $fincode = $fincode === '0' ? null : $fincode;
        $stockKey = $this->text($row, 'stock_key', 255);
        if ($stockKey === null) {
            $name = Str::of($stockName)->lower()->replaceMatches('/[^a-z0-9]/u', '')->toString();
            $stockKey = $fincode !== null ? "FC:{$fincode}" : 'NAME:'.preg_replace('/(limited|ltd)$/', '', $name);
        }

        $schemeCode = trim((string) ($row['schemecode'] ?? $row['scheme_code'] ?? ''));
        if ($schemeCode !== '' && ! ctype_digit($schemeCode)) {
            throw new InvalidImportRowException('schemecode is not a number.');
        }

        return [
            'scheme_code' => $schemeCode === '' ? null : (int) $schemeCode,
            'scheme_name' => $schemeName,
            'category' => $this->text($row, 'category', 100) ?? 'Other',
            'amc' => $this->text($row, 'amc', 150),
            'fincode' => $fincode,
            'symbol' => $this->symbol($row),
            'stock_key' => $stockKey,
            'stock_name' => $stockName,
            'month_label' => $monthLabel,
            'holding_month' => $month->startOfMonth()->toDateString(),
            'shares' => max(0, (int) $this->number($row, 'shares', 1.0e18)),
            'weight_pct' => $this->number($row, 'weight_pct', 1.0e8) ?? 0.0,
            'value_cr' => $this->number($row, 'value_cr', 1.0e14) ?? 0.0,
        ];
    }

    public function key(array $record): string
    {
        return mb_strtolower(implode("\x1f", [$record['scheme_name'], $record['stock_key'], $record['holding_month']]));
    }

    public function merge(array $first, array $second): array
    {
        foreach (['shares', 'weight_pct', 'value_cr'] as $field) {
            $second[$field] += $first[$field];
        }

        return $second;
    }

    public function write(array $records): int
    {
        $stored = DB::table('mutual_fund_holdings')
            ->whereIn('scheme_name', array_values(array_unique(array_column($records, 'scheme_name'))))
            ->whereIn('stock_key', array_values(array_unique(array_column($records, 'stock_key'))))
            ->whereIn('holding_month', array_values(array_unique(array_column($records, 'holding_month'))))
            ->get(['scheme_name', 'stock_key', 'holding_month'])
            ->mapWithKeys(fn (object $row): array => [
                $this->key(['holding_month' => substr((string) $row->holding_month, 0, 10)] + (array) $row) => true,
            ])
            ->all();
        $existing = count(array_filter($records, fn (array $record): bool => isset($stored[$this->key($record)])));

        // Stocks this database has never seen are added, or their holdings would stay out of the Main Board view.
        $stockIds = $this->stockIds(array_map(
            static fn (array $record): array => ['symbol' => $record['symbol'], 'company_name' => $record['stock_name']],
            array_values(array_filter($records, static fn (array $record): bool => $record['symbol'] !== null))
        ));

        $now = now();
        $linked = $unlinked = [];
        foreach ($records as $record) {
            $stockId = $stockIds[$record['symbol'] ?? ''] ?? null;
            unset($record['symbol']);
            $record += ['stock_id' => $stockId, 'created_at' => $now, 'updated_at' => $now];
            if ($stockId === null) {
                $unlinked[] = $record;
            } else {
                $linked[] = $record;
            }
        }

        $update = ['scheme_code', 'category', 'amc', 'fincode', 'stock_name', 'month_label', 'shares', 'weight_pct', 'value_cr', 'updated_at'];
        // A row the file cannot link keeps whatever link this database already has.
        foreach ([[$linked, [...$update, 'stock_id']], [$unlinked, $update]] as [$rows, $columns]) {
            if ($rows !== []) {
                DB::table('mutual_fund_holdings')->upsert($rows, ['scheme_name', 'stock_key', 'holding_month'], $columns);
            }
        }

        return $existing;
    }

    public function finalise(DataImport $import): void
    {
        MutualFundTrendService::flushFacetCache();
        app(MutualFundStockMatcher::class)->linkUnlinked();
        $this->shareLinksBetweenMonths();
        MutualFundTrendService::flushFacetCache();

        foreach (['mutual-funds:build-flows', 'mutual-funds:warm-cache'] as $command) {
            if (Artisan::call($command) !== 0) {
                throw new RuntimeException("The {$command} step failed after the holdings import.");
            }
        }

        $months = app(MutualFundTrendService::class)->availableMonths();
        if ($months->count() === 1) {
            $import->note("Only {$months[0]->month_label} is stored. Upload the month before or after it to see buying and selling on MF Trends.");
        }
    }

    /** A fund identifier linked to one stock in any month is linked to it in every month. */
    private function shareLinksBetweenMonths(): void
    {
        $unlinked = DB::table('mutual_fund_holdings')->whereNull('stock_id')->distinct()->pluck('stock_key');
        foreach ($unlinked->chunk(500) as $keys) {
            $links = DB::table('mutual_fund_holdings')
                ->whereIn('stock_key', $keys->all())
                ->whereNotNull('stock_id')
                ->groupBy('stock_key')
                ->havingRaw('COUNT(DISTINCT stock_id) = 1')
                ->selectRaw('stock_key, MAX(stock_id) AS stock_id')
                ->pluck('stock_id', 'stock_key');
            foreach ($links as $key => $stockId) {
                DB::table('mutual_fund_holdings')->where('stock_key', $key)->whereNull('stock_id')->update(['stock_id' => $stockId]);
            }
        }
    }

    /**
     * @param  array<string, ?string>  $row
     */
    private function symbol(array $row): ?string
    {
        $symbol = strtoupper((string) $this->text($row, 'symbol', 30));

        return preg_match('/^[A-Z0-9&._-]+$/', $symbol) === 1 ? $symbol : null;
    }
}
