<?php

namespace App\Services\Insights;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MarketRiskScanner
{
    private const CACHE_KEY = 'market-risk:v1';

    private const FEEDS = [
        'Indian equities' => ['India', 'IN', '("Nifty 50" OR Sensex OR "Indian stocks")'],
        'Indian economy' => ['India', 'IN', '(RBI OR rupee OR "FII flows") (markets OR inflation OR rates)'],
        'US markets' => ['Global', 'US', '("S&P 500" OR Nasdaq OR "Wall Street" OR "Federal Reserve") (stocks OR yields OR rates)'],
        'Asia and Europe' => ['Global', 'GB', '("Asian markets" OR "European stocks" OR Nikkei OR "Hang Seng" OR STOXX)'],
        'Energy and trade' => ['Global', 'US', '("crude oil" OR Brent OR tariffs OR geopolitical) (markets OR stocks OR supply)'],
    ];

    public function __construct(
        private readonly NewsImporter $news,
        private readonly MarketHeadlineRules $rules,
    ) {}

    /** The scheduler and subscriber refreshes share one short cooldown. */
    public function refresh(): bool
    {
        if (! Cache::add(self::CACHE_KEY.':refresh', true, 300)) {
            return false;
        }

        $responses = Http::pool(function (Pool $pool): void {
            foreach (self::FEEDS as $name => [, $region, $query]) {
                $pool->as($name)->connectTimeout(2)->timeout(6)->withoutRedirecting()
                    ->withUserAgent('InvestingIQ/1.0')->get($this->news->feedUrl($query.' when:1d', $region));
            }
        });

        $previous = Cache::get(self::CACHE_KEY, []);
        $feeds = [];
        $failed = [];
        foreach (self::FEEDS as $name => [$scope]) {
            $response = $responses[$name] ?? null;
            $items = $response instanceof Response && $response->successful() ? $this->read($response->body()) : null;
            if ($items === null) {
                $failed[] = $name;
                if (isset($previous['feeds'][$name])) {
                    $feeds[$name] = $previous['feeds'][$name];
                }

                continue;
            }

            $feeds[$name] = ['scope' => $scope, 'items' => $items, 'updated' => now()->timestamp];
        }

        Cache::put(self::CACHE_KEY, ['checked' => now()->timestamp, 'failed' => $failed, 'feeds' => $feeds], 86400);

        return true;
    }

    /**
     * Keep each feed bounded and store only headline metadata. A failed feed can
     * retain earlier items, but every read enforces the rolling 24-hour cutoff.
     *
     * @return list<array{headline: string, url: string, publisher: string, time: int, tone: string, reason: string}>|null
     */
    private function read(string $body): ?array
    {
        if (strlen($body) > 2000000 || stripos($body, '<!DOCTYPE') !== false) {
            return null;
        }

        $items = $this->news->parse($body);
        if ($items === []) {
            return null;
        }

        $stories = [];
        $now = now()->timestamp;
        foreach ($items as $item) {
            $time = $item['published_at']->timestamp;
            $url = $item['url'];
            $headline = trim(strip_tags($item['headline']));
            if ($time > $now || $time < $now - 86400 || $headline === '' || mb_strlen($headline) > 500
                || strlen($url) > 2048 || ! filter_var($url, FILTER_VALIDATE_URL)
                || ! in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)) {
                continue;
            }

            $stories[] = [
                'headline' => $headline, 'url' => $url, 'time' => $time,
                'publisher' => mb_substr((string) ($item['publisher'] ?: 'Google News'), 0, 100),
            ] + $this->rules->classify($headline);
        }

        return collect($stories)->sortByDesc('time')->unique('url')->take(15)->values()->all();
    }

    /** @return array{checked: ?int, unavailable: bool, failed: list<string>, groups: array<string, array{items: list<array<string,mixed>>, counts: array<string,int>}>} */
    public function report(): array
    {
        $snapshot = Cache::get(self::CACHE_KEY);
        $failed = $snapshot['failed'] ?? [];
        $groups = [];
        $cutoff = now()->timestamp - 86400;
        foreach (['India', 'Global'] as $scope) {
            $stories = [];
            foreach ($snapshot['feeds'] ?? [] as $name => $feed) {
                if ($feed['scope'] !== $scope) {
                    continue;
                }
                foreach ($feed['items'] as $story) {
                    if ($story['time'] >= $cutoff) {
                        $stories[] = $story + ['topic' => $name, 'updated' => $feed['updated'], 'cached' => in_array($name, $failed, true)];
                    }
                }
            }
            $items = collect($stories)->sortByDesc('time')->unique('url')
                ->unique(static fn (array $row): string => preg_replace('/[^\pL\pN]+/u', '', mb_strtolower($row['headline'])))
                ->sortBy(static fn (array $row): int => match ($row['tone']) {
                    'negative' => 0,
                    'mixed' => 1,
                    default => 2,
                })->values();
            $groups[$scope] = [
                'counts' => $items->countBy('tone')->all(),
                'items' => $items->all(),
            ];
        }

        return [
            'checked' => $snapshot['checked'] ?? null,
            'failed' => $failed, 'unavailable' => count($failed) === count(self::FEEDS),
            'groups' => $groups,
        ];
    }
}
