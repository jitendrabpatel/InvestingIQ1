<?php

namespace App\Services;

use App\Exceptions\PortfolioSourceException;
use App\Services\Insights\MutualFundStockMatcher;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads the newest monthly equity holdings of one mutual-fund scheme from the Rupeevest
 * portfolio tracker (the same source the MF2 desktop scraper uses) and upserts them into
 * mutual_fund_holdings. MutualFundSyncRunner works through all schemes.
 */
class MutualFundHoldingsSyncService
{
    private const PORTFOLIO_URL = 'https://www.rupeevest.com/home/get_mf_portfolio_tracker';

    private const CATALOG_URL = 'https://www.rupeevest.com/home/get_search_data';

    /** Scheme codes found to hold no equity (debt, liquid, hybrid...), so later syncs skip them. */
    private const REJECTED_CACHE_KEY = 'mutual-funds.holdings-sync.rejected';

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
     * Downloads one scheme's portfolio and checks that the answer is usable. It does not retry:
     * the runner tries the scheme again later.
     *
     * @return array<string, mixed>
     *
     * @throws PortfolioSourceException
     */
    public function fetchPortfolio(int $schemeCode): array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->connectTimeout(10)
                ->timeout(20)
                ->get(self::PORTFOLIO_URL, ['schemecode' => $schemeCode]);
        } catch (ConnectionException $exception) {
            throw new PortfolioSourceException('The source did not answer in time.');
        }

        if (! $response->successful()) {
            $status = $response->status();

            throw new PortfolioSourceException(
                "Portfolio source answered {$status} for scheme {$schemeCode}.",
                permanent: $response->clientError() && ! in_array($status, [408, 425, 429], true)
            );
        }

        $payload = $response->json();
        if (! is_array($payload) || (! array_key_exists('stock_data', $payload) && ! array_key_exists('fund_info', $payload))) {
            throw new PortfolioSourceException('The source sent something other than portfolio data.');
        }

        return $payload;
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

        // Stocks missing from the download are deleted below, so a cut-short answer must not get that far.
        $stored = DB::table('mutual_fund_holdings')->where('scheme_code', $scheme['scheme_code'])->where('holding_month', $holdingMonth)->count();
        if ($stored >= 10 && count($records) < $stored / 2) {
            throw new PortfolioSourceException('The source lists '.count($records)." stocks where {$stored} are stored for {$monthLabel}; kept the stored ones.", permanent: true);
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
     * Adds a scheme new to the catalog when it holds equity, and remembers it when it does not.
     *
     * @param  array{scheme_code: int, scheme_name: string, amc: ?string}  $entry
     * @param  array<string, mixed>  $payload
     * @return int holding rows written; 0 when the scheme holds no equity
     */
    public function discoverScheme(array $entry, array $payload): int
    {
        $category = $this->categoryFor((string) ($payload['fund_info'][0]['classification'] ?? ''));
        $rows = $category === null ? 0 : $this->storePortfolio(['category' => $category] + $entry, $payload);
        if ($rows === 0) {
            $this->rememberRejected([$entry['scheme_code']]);
        }

        return $rows;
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
     * Runs once every scheme is done: links new stock names, then rebuilds the pages that read the data.
     *
     * @return bool false when the holdings are saved but a derived view could not be rebuilt
     */
    public function rebuild(): bool
    {
        $this->harmonizeStockNames();
        MutualFundTrendService::flushFacetCache();
        app(MutualFundStockMatcher::class)->linkUnlinked();

        try {
            return Artisan::call('mutual-funds:build-flows') === 0 && Artisan::call('mutual-funds:warm-cache') === 0;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function number(mixed $value): float
    {
        $clean = str_replace(',', '', trim((string) $value));

        return is_numeric($clean) ? (float) $clean : 0.0;
    }
}
