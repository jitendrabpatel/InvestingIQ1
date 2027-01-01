<?php

namespace App\Services\Insights;

use App\Models\Portfolio;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\User;
use App\Services\FeatureAccess;
use Illuminate\Support\Collection;

class PortfolioRiskReport
{
    public const DAYS = 7;

    public function __construct(
        private readonly FeatureAccess $access,
        private readonly TrackedStocks $tracking,
        private readonly InvestmentEvents $events,
    ) {}

    /** @return Collection<int, Portfolio> */
    public function choices(User $user): Collection
    {
        if (! $this->access->allows('portfolio', $user) || ! $this->access->allows('portfolio_insights', $user)) {
            return collect();
        }

        return $user->portfolios()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return array{portfolio: Portfolio, ids: list<int>, rows: Collection, negative: int, covered: int, days: int, state: array<string,mixed>}
     */
    public function forPortfolio(User $user, int $selection): array
    {
        $portfolio = $user->portfolios()->findOrFail($selection);
        $ids = $this->tracking->heldIds($user, portfolioId: $selection)->all();
        $stocks = Stock::query()->whereIn('id', $ids)->orderBy('symbol')->get(['id', 'symbol', 'company_name']);
        $news = $this->events->query($ids, 'news', 'all', self::DAYS)
            ->without('stock')
            ->where(fn ($query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->get(['stock_id', 'headline', 'publisher', 'url', 'event_date', 'sentiment', 'sentiment_reason'])
            ->groupBy('stock_id');

        $rows = $stocks->map(static function (Stock $stock) use ($news): array {
            $stories = $news->get($stock->id, collect());
            $negative = $stories->filter(static fn (StockEvent $story): bool => $story->sentiment < 0);

            return [
                'stock' => $stock, 'count' => $stories->count(), 'negative' => $negative->count(),
                'headline' => $negative->first() ?? $stories->first(),
            ];
        })->sortBy([['negative', 'desc'], ['count', 'desc'], ['stock.symbol', 'asc']])->values();

        return [
            'portfolio' => $portfolio, 'ids' => $ids, 'rows' => $rows,
            'negative' => $rows->where('negative', '>', 0)->count(),
            'covered' => $rows->where('count', '>', 0)->count(),
            'days' => self::DAYS,
            'state' => $this->events->state($this->events->key($user->id, 'portfolio', $selection)),
        ];
    }
}
