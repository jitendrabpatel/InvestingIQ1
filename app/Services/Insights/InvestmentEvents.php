<?php

namespace App\Services\Insights;

use App\Models\Stock;
use App\Models\StockEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class InvestmentEvents
{
    public const TYPES = [
        'all' => 'All events', 'major' => 'Major announcements', 'announcement' => 'All exchange filings',
        'resignation' => 'Key resignations', 'order' => 'Orders & contracts', 'bonus' => 'Bonus shares',
        'split' => 'Stock splits', 'dividend' => 'Dividends', 'news' => 'Stock news',
        'qip' => 'QIP', 'rights' => 'Rights issues', 'bulk_deal' => 'Bulk deals', 'block_deal' => 'Block deals',
        'demerger' => 'Demergers', 'buyback' => 'Buybacks', 'results' => 'Results',
    ];

    private const TERMS = [
        'resignation' => ['resign', 'steps down', 'stepped down', 'quits', 'stepping down'],
        'order' => ['order win', 'wins order', 'bagging', 'purchase order', 'work order', 'contract', 'letter of award', 'receipt of order', 'receiving of order'],
        'bonus' => ['bonus'], 'split' => ['stock split', 'share split', 'split of', 'sub-division', 'sub division', 'subdivision'],
        'dividend' => ['dividend'], 'qip' => ['qip', 'qualified institution'],
        'rights' => ['rights issue', 'right issue', 'rights basis', 'rights entitlement', 'issue of rights'],
        'demerger' => ['demerg', 'de-merg', 'de merg', 'spin off', 'spin-off'],
        'buyback' => ['buyback', 'buy-back', 'buy back'], 'results' => ['financial results', 'quarterly results'],
    ];

    /**
     * @param  array<int, int>  $stockIds
     * @return Builder<StockEvent>
     */
    public function query(array $stockIds, string $type, string $sentiment, int $days): Builder
    {
        $today = today('Asia/Kolkata');
        $query = StockEvent::query()->with('stock:id,symbol,company_name')
            ->whereIn('stock_id', $stockIds)
            ->where('event_date', '>=', $today->copy()->subDays($days - 1)->toDateString())
            ->where('event_date', '<', $today->copy()->addDay()->toDateString())
            ->latest('event_date')->latest('published_at')->latest('id');

        if ($type === 'major') {
            $query->where('source', StockEvent::SOURCE_ANNOUNCEMENT)->where('importance', '>=', 4);
        } elseif (isset(self::TERMS[$type])) {
            $query->whereIn('source', [StockEvent::SOURCE_ANNOUNCEMENT, StockEvent::SOURCE_NEWS])
                ->when($type === 'order', fn (Builder $query) => $query->where('category', '!=', 'regulatory')
                    ->whereNotLike('headline', '%court order%')->whereNotLike('headline', '%tax order%')
                    ->whereNotLike('headline', '%sebi order%'))
                ->where(function (Builder $matches) use ($type): void {
                    if (in_array($type, ['order', 'results', 'buyback'], true)) {
                        $matches->where('category', $type);
                    }
                    foreach (self::TERMS[$type] as $term) {
                        $matches->orWhereLike('headline', "%{$term}%")->orWhereLike('detail', "%{$term}%");
                    }
                });
        } elseif ($type !== 'all') {
            $query->where('source', $type);
        }

        return match ($sentiment) {
            'positive' => $query->where('sentiment', '>', 0),
            'negative' => $query->where('sentiment', '<', 0),
            'neutral' => $query->where('sentiment', 0),
            'unscored' => $query->whereNull('sentiment'),
            default => $query,
        };
    }

    public function key(int $userId, string $module, int $selection): string
    {
        return 'events.scan.'.$userId.'.'.$module.'.'.$selection;
    }

    /** @return array<string, mixed> */
    public function state(string $key): array
    {
        return Cache::get($key, ['state' => 'idle']);
    }

    /**
     * @param  Collection<int, Stock>  $stocks
     * @return array<string, mixed>
     */
    public function start(string $key, Collection $stocks, InsightRefresher $refresher, ?MarketRiskScanner $market = null): array
    {
        $lock = Cache::lock($key.'.lock', 1800);
        if (! $lock->get()) {
            return $this->state($key);
        }
        $running = ['state' => 'running', 'stage' => 'Starting', 'total' => $stocks->count()];
        Cache::put($key, $running, 1800);
        $ran = false;
        app()->terminating(function () use ($key, $lock, $stocks, $refresher, $market, $running, &$ran): void {
            if ($ran) {
                return;
            }
            $ran = true;
            try {
                set_time_limit(0);
                $marketWarning = null;
                if ($market !== null) {
                    Cache::put($key, ['stage' => 'Checking India and global headlines'] + $running, 1800);
                    try {
                        $market->refresh();
                    } catch (Throwable $exception) {
                        report($exception);
                        $marketWarning = 'Market refresh interrupted. Company news was checked separately.';
                    }
                }
                $result = $refresher->refreshEvents($stocks, function (string $stage) use ($key, $running): void {
                    Cache::put($key, ['stage' => $stage] + $running, 1800);
                }, force: true);
                if ($marketWarning !== null) {
                    $result['warnings'][] = $marketWarning;
                }
                Cache::put($key, [
                    'state' => 'done', 'finished' => now('Asia/Kolkata')->format('j M Y, H:i'),
                    'total' => $stocks->count(), 'warnings' => $result['warnings'], 'sources' => $result['sources'],
                ], now()->addDays(7));
            } catch (Throwable $exception) {
                report($exception);
                Cache::put($key, ['state' => 'failed'], 3600);
            } finally {
                $lock->release();
            }
        });

        return $running;
    }
}
