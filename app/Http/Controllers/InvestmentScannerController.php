<?php

namespace App\Http\Controllers;

use App\Models\Portfolio;
use App\Models\Stock;
use App\Models\Watchlist;
use App\Services\Insights\DailyPortfolioScan;
use App\Services\Insights\InsightRefresher;
use App\Services\Insights\InvestmentEvents;
use App\Services\Insights\MarketRiskScanner;
use App\Services\Insights\TrackedStocks;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvestmentScannerController extends Controller
{
    public function __construct(private readonly InvestmentEvents $events, private readonly TrackedStocks $tracking) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'selection' => ['nullable', 'integer'],
            'stock' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(InvestmentEvents::TYPES))],
            'sentiment' => ['nullable', Rule::in(['all', 'positive', 'negative', 'neutral', 'unscored'])],
            'days' => ['nullable', Rule::in([1, 7, 14, 30, 90])],
        ]);
        $module = $this->module($request);
        $choices = $this->selections($request)->orderBy('name')->get(['id', 'name']);
        $selected = isset($filters['selection']) ? $choices->firstWhere('id', $filters['selection']) : $choices->first();
        abort_if(isset($filters['selection']) && ! $selected, 404);
        $stocks = $selected ? $this->stocks($request, $selected) : collect();
        $ids = $stocks->pluck('id');
        if (isset($filters['stock'])) {
            $ids = $ids->intersect([(int) $filters['stock']]);
        }
        $type = $filters['type'] ?? 'all';
        $sentiment = $filters['sentiment'] ?? 'all';
        $days = (int) ($filters['days'] ?? 14);
        $events = $this->events->query($ids->all(), $type, $sentiment, $days)->paginate(30)->withQueryString();

        return view('insights.scanner', compact('module', 'choices', 'stocks', 'type', 'sentiment', 'days', 'events') + [
            'selection' => $selected?->id,
            'stockId' => $filters['stock'] ?? null,
            'types' => InvestmentEvents::TYPES,
            'state' => $selected ? $this->events->state($this->key($request, $selected->id)) : ['state' => 'idle'],
        ]);
    }

    public function scan(Request $request, int $selection, InsightRefresher $refresher, DailyPortfolioScan $daily, MarketRiskScanner $market): JsonResponse
    {
        $stocks = $this->stocks($request, $this->selections($request)->findOrFail($selection));
        if ($stocks->isEmpty()) {
            return response()->json(['message' => 'Add a stock before scanning.'], 422);
        }
        $state = $this->events->start($this->key($request, $selection), $stocks, $refresher,
            $request->routeIs('trading-engine.avoid.portfolio.run') ? $market : null);
        $response = response()->json($state, 202);
        $daily->closeConnection($response);

        return $response;
    }

    public function status(Request $request, int $selection): JsonResponse
    {
        $this->selections($request)->findOrFail($selection);

        return response()->json($this->events->state($this->key($request, $selection)))->header('Cache-Control', 'no-store');
    }

    private function module(Request $request): string
    {
        return $request->routeIs('watchlists.*') ? 'watchlists' : 'portfolio';
    }

    private function key(Request $request, int $selection): string
    {
        return $this->events->key($request->user()->id, $this->module($request), $selection);
    }

    private function selections(Request $request): HasMany
    {
        return $this->module($request) === 'watchlists'
            ? $request->user()->watchlists()
            : $request->user()->portfolios();
    }

    /** @return Collection<int, Stock> */
    private function stocks(Request $request, Watchlist|Portfolio $selection): Collection
    {
        if ($selection instanceof Watchlist) {
            return $selection->stocks()->orderBy('symbol')->get();
        }

        $held = $this->tracking->heldIds($request->user(), portfolioId: $selection->id);

        return Stock::query()->whereIn('id', $held)->orderBy('symbol')->get();
    }
}
