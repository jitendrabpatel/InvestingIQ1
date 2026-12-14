<?php

namespace App\Services;

use App\Jobs\DiscoverMutualFundSchemesChunk;
use App\Jobs\SyncMutualFundHoldingsChunk;
use App\Services\Insights\MutualFundStockMatcher;
use Carbon\Carbon;
use Illuminate\Bus\Batch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads the newest monthly equity holdings of every tracked mutual-fund scheme from the
 * Rupeevest portfolio tracker (the same source the MF2 desktop scraper uses) and upserts them into
 * mutual_fund_holdings. The work runs as a batch of small queued jobs so that no single job or web
 * request has to survive the ~1,200 sequential API calls.
 */
class MutualFundHoldingsSyncService
{
    private const PORTFOLIO_URL = 'https://www.rupeevest.com/home/get_mf_portfolio_tracker';

    private const CATALOG_URL = 'https://www.rupeevest.com/home/get_search_data';

    /** Scheme codes found to hold no equity (debt, liquid, hybrid...), so later syncs skip them. */
    private const REJECTED_CACHE_KEY = 'mutual-funds.holdings-sync.rejected';

    public const BATCH_CACHE_KEY = 'mutual-funds.holdings-sync.batch';

    public const SUMMARY_CACHE_KEY = 'mutual-funds.holdings-sync.summary';

    private const CHUNK_SIZE = 15;

    /** Pause between API calls, in microseconds, to stay polite with the source. */
    private const REQUEST_DELAY = 250_000;

    /**
     * Queues the sync as a batch and returns it, or returns the batch already running.
     */
    public function start(): ?Batch
    {
        $running = $this->currentBatch();
        if ($running !== null && ! $running->finished() && ! $running->cancelled()) {
            return $running;
        }

        $codes = $this->trackedSchemes()->pluck('scheme_code')->all();
        if ($codes === []) {
            return null;
        }

        $discovery = $this->undiscoveredSchemes();

        Cache::forget(self::SUMMARY_CACHE_KEY);
        $jobs = array_map(
            static fn (array $chunk): SyncMutualFundHoldingsChunk => new SyncMutualFundHoldingsChunk($chunk),
            array_chunk($codes, self::CHUNK_SIZE)
        );
        foreach (array_chunk($discovery, self::CHUNK_SIZE) as $entries) {
            $jobs[] = new DiscoverMutualFundSchemesChunk($entries);
        }

        $batch = Bus::batch($jobs)
            ->name('Mutual-fund holdings sync')
            ->allowFailures()
            ->finally(static function (Batch $batch): void {
                app(self::class)->finish();
            })
            ->dispatch();

        Cache::put(self::BATCH_CACHE_KEY, $batch->id, now()->addDay());

        return $batch;
    }

    public function currentBatch(): ?Batch
    {
        $id = Cache::get(self::BATCH_CACHE_KEY);

        return is_string($id) ? Bus::findBatch($id) : null;
    }

    /**
     * Schemes already tracked in the trend database: one row per scheme code with the category and
     * fund house it was imported with, so a refresh never re-labels a scheme.
     *
     * @return Collection<int, array{scheme_code: int, scheme_name: string, category: string, amc: ?string}>
     */
    public function trackedSchemes(): Collection
    {
        return DB::table('mutual_fund_holdings')
            ->whereNotNull('scheme_code')
            ->select('scheme_code')
            ->selectRaw('MAX(scheme_name) AS scheme_name, MAX(category) AS category, MAX(amc) AS amc')
            ->groupBy('scheme_code')
            ->orderBy('scheme_code')
            ->get()
            ->map(static fn (object $row): array => [
                'scheme_code' => (int) $row->scheme_code,
                'scheme_name' => (string) $row->scheme_name,
                'category' => (string) $row->category,
                'amc' => $row->amc,
            ]);
    }

    /**
     * Syncs the latest disclosed month for the given scheme codes.
     *
     * @param  list<int>  $schemeCodes
     * @return array{synced: int, failed: int, rows: int}
     */
    public function syncSchemes(array $schemeCodes): array
    {
        $schemes = $this->trackedSchemes()->keyBy('scheme_code');
        $result = ['synced' => 0, 'failed' => 0, 'rows' => 0];

        foreach ($schemeCodes as $code) {
            $scheme = $schemes->get($code);
            if ($scheme === null) {
                continue;
            }

            try {
                $rows = $this->syncScheme($scheme);
                $result['synced'] += $rows > 0 ? 1 : 0;
                $result['rows'] += $rows;
            } catch (Throwable $exception) {
                $result['failed']++;
                report($exception);
            }

            usleep(self::REQUEST_DELAY);
        }

        return $result;
    }

    /**
     * Replaces one scheme's holdings for the newest month the source reports.
     *
     * @param  array{scheme_code: int, scheme_name: string, category: string, amc: ?string}  $scheme
     * @return int holding rows written
     */
    public function syncScheme(array $scheme): int
    {
        return $this->storePortfolio($scheme, $this->fetchPortfolio($scheme['scheme_code']));
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchPortfolio(int $schemeCode): array
    {
        $response = Http::acceptJson()
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->timeout(20)
            ->retry(3, 1000, throw: false)
            ->get(self::PORTFOLIO_URL, ['schemecode' => $schemeCode]);

        if (! $response->successful()) {
            throw new \RuntimeException("Portfolio source answered {$response->status()} for scheme {$schemeCode}.");
        }

        $payload = $response->json();

        return is_array($payload) ? $payload : [];
    }

    /**
     * @param  array{scheme_code: int, scheme_name: string, category: string, amc: ?string}  $scheme
     * @param  array<string, mixed>  $payload
     */
    public function storePortfolio(array $scheme, array $payload): int
    {
        $monthLabel = trim((string) ($payload['month_name'][0] ?? ''));
        $items = $payload['stock_data'][0] ?? [];
        if ($monthLabel === '' || ! is_array($items) || $items === []) {
            return 0;
        }

        $month = Carbon::createFromFormat('!M-y', $monthLabel);
        if ($month === false) {
            return 0;
        }

        $holdingMonth = $month->startOfMonth()->toDateString();
        $aum = (float) ($payload['fund_info'][0]['aumtotal'] ?? 0);
        $names = is_array($payload['stock_mapping'] ?? null) ? $payload['stock_mapping'] : [];
        $now = now();
        $records = [];

        foreach ($items as $item) {
            $fincode = trim((string) ($item['fincode'] ?? ''));
            $stockName = trim((string) ($names[$fincode] ?? ''));
            if ($fincode === '' || $fincode === '0' || $stockName === '') {
                continue;
            }

            $weight = $this->number($item['percent_aum'] ?? null);
            $stockKey = "FC:{$fincode}";
            $record = [
                'scheme_code' => $scheme['scheme_code'],
                'scheme_name' => $scheme['scheme_name'],
                'category' => $scheme['category'] !== '' ? $scheme['category'] : 'Other',
                'amc' => $scheme['amc'],
                'fincode' => $fincode,
                'stock_id' => null,
                'stock_key' => $stockKey,
                'stock_name' => $stockName,
                'month_label' => $monthLabel,
                'holding_month' => $holdingMonth,
                'shares' => max(0, (int) $this->number($item['noshares'] ?? null)),
                'weight_pct' => $weight,
                'value_cr' => round($aum * $weight / 100, 2),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (isset($records[$stockKey])) {
                $records[$stockKey]['shares'] += $record['shares'];
                $records[$stockKey]['weight_pct'] += $record['weight_pct'];
                $records[$stockKey]['value_cr'] += $record['value_cr'];
            } else {
                $records[$stockKey] = $record;
            }
        }

        if ($records === []) {
            return 0;
        }

        DB::transaction(function () use ($records, $scheme, $holdingMonth): void {
            // Keep a stock's existing link instead of waiting for the matcher to find it again.
            $linked = DB::table('mutual_fund_holdings')
                ->whereIn('stock_key', array_keys($records))
                ->whereNotNull('stock_id')
                ->groupBy('stock_key')
                ->selectRaw('stock_key, MAX(stock_id) AS stock_id')
                ->pluck('stock_id', 'stock_key');

            $rows = [];
            foreach ($records as $key => $record) {
                $record['stock_id'] = $linked[$key] ?? null;
                $rows[] = $record;
            }

            // A stock the fund fully exited is no longer in the disclosure for this month.
            DB::table('mutual_fund_holdings')
                ->where('scheme_code', $scheme['scheme_code'])
                ->where('holding_month', $holdingMonth)
                ->whereNotIn('stock_key', array_keys($records))
                ->delete();

            foreach (array_chunk($rows, 500) as $batch) {
                DB::table('mutual_fund_holdings')->upsert(
                    $batch,
                    ['scheme_name', 'stock_key', 'holding_month'],
                    ['scheme_code', 'category', 'amc', 'fincode', 'stock_id', 'stock_name', 'month_label', 'shares', 'weight_pct', 'value_cr', 'updated_at']
                );
            }
        });

        return count($records);
    }

    /**
     * Catalog schemes the trend database has never seen and that were not already ruled out.
     * An unreachable catalog only skips discovery; it never blocks the sync of tracked schemes.
     *
     * @return list<array{scheme_code: int, scheme_name: string, amc: ?string}>
     */
    public function undiscoveredSchemes(): array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->timeout(30)
                ->retry(2, 1000, throw: false)
                ->get(self::CATALOG_URL);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        if (! $response->successful()) {
            return [];
        }

        $known = array_flip($this->trackedSchemes()->pluck('scheme_code')->all());
        $rejected = array_flip(Cache::get(self::REJECTED_CACHE_KEY, []));
        $entries = [];

        foreach ((array) $response->json('search_data', []) as $row) {
            $code = (int) ($row['schemecode'] ?? 0);
            $name = trim((string) ($row['s_name1'] ?? $row['s_name'] ?? ''));
            if ($code <= 0 || $name === '' || isset($known[$code]) || isset($rejected[$code])) {
                continue;
            }

            $house = trim((string) ($row["REPLACE (sr.fund_house,'-',' ')"] ?? $row['fund_house'] ?? ''));
            $entries[$code] = ['scheme_code' => $code, 'scheme_name' => $name, 'amc' => $house !== '' ? $house : null];
        }

        return array_values($entries);
    }

    /**
     * Fetches schemes new to the catalog and adds those that hold equity.
     *
     * @param  list<array{scheme_code: int, scheme_name: string, amc: ?string}>  $entries
     * @return array{discovered: int, failed: int, rows: int}
     */
    public function discoverSchemes(array $entries): array
    {
        $result = ['discovered' => 0, 'failed' => 0, 'rows' => 0];
        $rejected = [];

        foreach ($entries as $entry) {
            try {
                $rows = $this->discoverScheme($entry);
                if ($rows > 0) {
                    $result['discovered']++;
                    $result['rows'] += $rows;
                } else {
                    $rejected[] = $entry['scheme_code'];
                }
            } catch (Throwable $exception) {
                $result['failed']++;
                report($exception);
            }

            usleep(self::REQUEST_DELAY);
        }

        $this->rememberRejected($rejected);

        return $result;
    }

    /**
     * @param  array{scheme_code: int, scheme_name: string, amc: ?string}  $entry
     * @return int holding rows written; 0 when the scheme holds no equity
     */
    public function discoverScheme(array $entry): int
    {
        $payload = $this->fetchPortfolio($entry['scheme_code']);
        $category = $this->categoryFor((string) ($payload['fund_info'][0]['classification'] ?? ''));
        if ($category === null) {
            return 0;
        }

        return $this->storePortfolio($entry + ['category' => $category], $payload);
    }

    /**
     * Maps the source's classification ("Equity : Mid Cap") to the category names the trend page already
     * uses. Debt, liquid, gold and hybrid schemes return null, as the tracked set holds equity schemes only.
     */
    public function categoryFor(string $classification): ?string
    {
        $lower = strtolower(trim($classification));
        if (! str_starts_with($lower, 'equity')) {
            return null;
        }

        return match (true) {
            str_contains($lower, 'etf'), str_contains($lower, 'index') => 'Index Funds / ETFs',
            str_contains($lower, 'sectoral'), str_contains($lower, 'thematic') => 'Sectoral / Thematic',
            str_contains($lower, 'large & mid'), str_contains($lower, 'large and mid') => 'Large & Mid Cap',
            str_contains($lower, 'large cap') => 'Large Cap',
            str_contains($lower, 'mid cap') => 'Mid Cap',
            str_contains($lower, 'small cap') => 'Small Cap',
            str_contains($lower, 'flexi') => 'Flexi Cap',
            str_contains($lower, 'multi cap') => 'Multi Cap',
            str_contains($lower, 'focus') => 'Focused',
            str_contains($lower, 'elss'), str_contains($lower, 'tax') => 'ELSS (Tax Saver)',
            str_contains($lower, 'dividend') => 'Dividend Yield',
            str_contains($lower, 'value'), str_contains($lower, 'contra') => 'Value / Contra',
            default => 'Equity - Other',
        };
    }

    /**
     * @param  list<int>  $codes
     */
    private function rememberRejected(array $codes): void
    {
        if ($codes === []) {
            return;
        }

        $lock = Cache::lock('mutual-funds.holdings-sync.rejected-lock', 10);
        $lock->block(5);

        try {
            $all = array_values(array_unique([...Cache::get(self::REJECTED_CACHE_KEY, []), ...$codes]));
            Cache::put(self::REJECTED_CACHE_KEY, $all, now()->addDays(30));
        } finally {
            $lock->release();
        }
    }

    /**
     * Folds the batch's per-chunk results into one summary.
     *
     * @param  array<string, int>  $result
     */
    public function recordResult(array $result): void
    {
        $lock = Cache::lock('mutual-funds.holdings-sync.summary-lock', 10);
        $lock->block(5);

        try {
            $summary = Cache::get(self::SUMMARY_CACHE_KEY, ['synced' => 0, 'discovered' => 0, 'failed' => 0, 'rows' => 0]);
            foreach ($result as $field => $count) {
                $summary[$field] = ($summary[$field] ?? 0) + $count;
            }
            Cache::put(self::SUMMARY_CACHE_KEY, $summary, now()->addDay());
        } finally {
            $lock->release();
        }
    }

    /**
     * The source spells a company differently for different schemes and months ("360 ONE WAM Ltd.",
     * "EQ - 360 ONE WAM LIMITED"). Gives every holding of one stock key a single name: the spelling
     * used in the earliest month, so months imported earlier keep the names they always had.
     *
     * @return int holding rows renamed
     */
    public function harmonizeStockNames(): int
    {
        // Two plain grouped passes are far faster than one query with a dependent subquery.
        $conflicted = array_flip(DB::table('mutual_fund_holdings')
            ->groupBy('stock_key')
            ->havingRaw('COUNT(DISTINCT stock_name) > 1')
            ->pluck('stock_key')
            ->all());
        $variants = DB::table('mutual_fund_holdings')
            ->select('stock_key', 'stock_name')
            ->selectRaw('MIN(holding_month) AS first_month, COUNT(*) AS rows_n')
            ->groupBy('stock_key', 'stock_name')
            ->get()
            ->filter(fn (object $row): bool => isset($conflicted[$row->stock_key]))
            ->groupBy('stock_key');
        if ($variants->isEmpty()) {
            return 0;
        }

        DB::statement('CREATE TEMPORARY TABLE IF NOT EXISTS tmp_canonical_stock_names (stock_key VARCHAR(255) PRIMARY KEY, stock_name VARCHAR(255) NOT NULL)');
        DB::table('tmp_canonical_stock_names')->delete();

        $canonical = [];
        foreach ($variants as $key => $names) {
            $best = $names->sort(fn (object $a, object $b): int => [substr((string) $a->first_month, 0, 10), -$a->rows_n, $a->stock_name] <=> [substr((string) $b->first_month, 0, 10), -$b->rows_n, $b->stock_name])->first();
            $canonical[] = ['stock_key' => (string) $key, 'stock_name' => (string) $best->stock_name];
        }
        foreach (array_chunk($canonical, 500) as $chunk) {
            DB::table('tmp_canonical_stock_names')->insert($chunk);
        }

        $renamed = DB::update('UPDATE mutual_fund_holdings SET stock_name = (SELECT c.stock_name FROM tmp_canonical_stock_names c WHERE c.stock_key = mutual_fund_holdings.stock_key) WHERE stock_key IN (SELECT stock_key FROM tmp_canonical_stock_names) AND stock_name <> (SELECT c.stock_name FROM tmp_canonical_stock_names c WHERE c.stock_key = mutual_fund_holdings.stock_key)');
        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_canonical_stock_names');

        return $renamed;
    }

    /**
     * Runs once every chunk is done: links new stock names, then rebuilds the pages that read the data.
     */
    public function finish(): void
    {
        $this->harmonizeStockNames();
        MutualFundTrendService::flushFacetCache();
        app(MutualFundStockMatcher::class)->linkUnlinked();
        $summary = Cache::get(self::SUMMARY_CACHE_KEY, ['synced' => 0, 'discovered' => 0, 'failed' => 0, 'rows' => 0]);

        try {
            Artisan::call('mutual-funds:build-flows');
            Artisan::call('mutual-funds:warm-cache');
        } catch (Throwable $exception) {
            // The holdings are saved; a failed rebuild must not leave the page waiting for ever.
            report($exception);
            $summary['rebuild_failed'] = true;
        }

        Cache::put(self::SUMMARY_CACHE_KEY, $summary + ['finished_at' => now()->toIso8601String()], now()->addDay());
    }

    private function number(mixed $value): float
    {
        $clean = str_replace(',', '', trim((string) $value));

        return is_numeric($clean) ? (float) $clean : 0.0;
    }
}
