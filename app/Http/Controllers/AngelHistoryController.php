<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Services\BackgroundTasks;
use App\Services\Brokers\AngelCandles;
use App\Services\Brokers\AngelDownloadManager;
use App\Services\Brokers\AngelHistory;
use App\Services\Imports\DatasetRegistry;
use App\Services\Imports\FiftyTwoWeekHighDataset;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AngelHistoryController extends Controller
{
    public function __construct(
        private readonly AngelHistory $history,
        private readonly BackgroundTasks $tasks,
        private readonly AngelDownloadManager $manager,
    ) {}

    public function index(Request $request, AngelCandles $candles): View
    {
        $enabled = $this->history->enabled();
        $provider = $this->history->provider();
        $lastCompleted = $this->history->lastCompletedDate();
        $defaultTo = $lastCompleted->toDateString();
        $defaultFrom = $lastCompleted->subYearNoOverflow()->toDateString();
        $stats = $this->history->fiftyTwoWeekHighStats($defaultFrom, $defaultTo);
        $selected = null;
        $highs = [];
        if ($enabled && $request->filled('stock')) {
            $selected = Stock::query()->findOrFail($request->integer('stock'));
            $highs = $candles->highs($this->history->bars($selected));
        }

        return view('admin.imports.angel-history', [
            'enabled' => $enabled,
            'hasToken' => $enabled && $this->manager->hasToken(),
            'source' => $provider->credentialSource(),
            'selected' => $selected,
            'highs' => $highs,
            'defaultFrom' => $defaultFrom,
            'defaultTo' => $defaultTo,
            'stats' => $stats,
        ] + ($enabled ? $this->status() : []));
    }

    public function check(): RedirectResponse
    {
        abort_unless($this->history->enabled(), 403);

        $result = $this->history->checkConnection();

        return back()->with($result['ok'] ? 'success' : 'error', $this->history->provider()->credentialSource().' · '.$result['message']);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->history->enabled(), 403);
        if (! $this->history->provider()->supportsDirectLogin()) {
            return back()->with('error', 'Configure the Angel One administrator login first.');
        }

        $source = $request->input('source', 'manual');
        $request->validate([
            'source' => ['sometimes', 'in:52wh,manual,momentum,market'],
            'years' => ['exclude_if:source,momentum,market', 'required', 'integer', 'in:1,2,3,5,10,15,20'],
            'daily' => ['sometimes', 'boolean'],
        ]);

        if ($source === 'market') {
            if (! $this->history->momentumCoverage()['eligible']) {
                return back()->with('error', 'No eligible shares found. Refresh the NSE directory under Advanced options first.');
            }
            $queued = $this->history->startMarketSync();

            return to_route('admin.angel.index')->withFragment('angel-progress')
                ->with('success', 'Daily updates enabled. '.number_format($queued).' additional stocks queued. Saved progress is kept.');
        }

        if ($source === 'momentum') {
            $queued = $this->history->queueMomentum($request->boolean('daily'));
            $message = $queued.' '.str('stock')->plural($queued).' queued for momentum scans. Existing downloads and paused stocks retain their progress.';
            if ($this->manager->mode() !== 'running') {
                $message .= ' Press Start downloads to run batches here.';
            }

            return to_route('admin.angel.index')->withFragment('angel-progress')->with('success', $message);
        }

        if ($source === '52wh') {
            $validated = $request->validate([
                'from_date' => ['required', 'date_format:Y-m-d'],
                'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            ]);
            $symbols = $this->history->fiftyTwoWeekHighSymbols($validated['from_date'], $validated['to_date']);
            if ($symbols === []) {
                return back()->withInput()->withErrors([
                    'from_date' => 'No NSE equity stocks were found in the 52-week high list for that date range.',
                ]);
            }
            $result = $this->history->request($symbols, $request->integer('years'), $request->boolean('daily'), skipUnavailable: true);
        } else {
            $request->validate([
                'symbols' => ['required', 'string', 'max:50000'],
            ]);
            $symbols = array_values(array_unique(preg_split('/[\s,]+/', strtoupper($request->string('symbols')->trim()), flags: PREG_SPLIT_NO_EMPTY)));
            $result = $this->history->request($symbols, $request->integer('years'), $request->boolean('daily'));
        }

        $message = $result['queued'].' '.str('stock')->plural($result['queued']).match ($this->manager->mode()) {
            'scheduled' => ' queued for the next scheduler run.',
            'running' => ' queued for the next batch.',
            default => ' queued. Press Start downloads to resume.',
        };
        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' skipped (no completed sessions or ineligible series).';
        }

        return to_route('admin.angel.index')->withFragment('angel-progress')->with('success', $message);
    }

    public function control(Stock $stock, string $action): RedirectResponse
    {
        abort_unless($this->history->enabled(), 403);
        $row = DB::table(AngelHistory::TABLE)->where('stock_id', $stock->id);
        match ($action) {
            'pause' => $row->where('status', 'pending')->update(['status' => 'paused', 'error' => null]),
            'resume' => $row->whereIn('status', ['paused', 'failed'])->update(['status' => 'pending', 'error' => null, 'retry_at' => null, 'retries' => 0]),
            'daily', 'manual' => $row->update(['auto_update' => $action === 'daily']),
        };

        return back()->withFragment('angel-stock-'.$stock->id);
    }

    public function syncOhlcv(): RedirectResponse
    {
        abort_unless($this->history->enabled(), 403);
        $result = $this->history->syncAllSavedOhlcv();

        return to_route('admin.angel.index')->with(
            'success',
            'Synced '.number_format($result['bars']).' '.str('bar')->plural($result['bars'])
            .' across '.number_format($result['stocks']).' '.str('stock')->plural($result['stocks'])
            .' into the shared price history. Official NSE prices were preserved.'
        );
    }

    public function export52wHighs(Request $request, AngelCandles $candles): StreamedResponse
    {
        abort_unless($this->history->enabled(), 403);
        $validated = $request->validate([
            'stock' => ['nullable', 'integer', 'exists:stocks,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $stockId = isset($validated['stock']) ? (int) $validated['stock'] : null;
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;

        $prefix = 'angel-52w-highs';
        if ($stockId !== null) {
            $symbol = (string) Stock::query()->whereKey($stockId)->value('symbol');
            $prefix .= '-'.strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '-', $symbol) ?? 'stock');
        }
        $period = $from !== null || $to !== null ? ($from ?? 'start').'_to_'.($to ?? 'latest') : 'all';
        $filename = "{$prefix}-{$period}.csv";

        $columns = (new FiftyTwoWeekHighDataset)->columns();

        return response()->streamDownload(function () use ($candles, $columns, $stockId, $from, $to): void {
            set_time_limit(0);
            $output = fopen('php://output', 'wb');
            fputcsv($output, $columns, ',', '"', '', "\r\n");

            $query = DB::table(AngelHistory::TABLE.' as a')
                ->join('stocks as s', function ($join): void {
                    $join->on('s.id', '=', 'a.stock_id')
                        ->on('s.symbol', '=', 'a.symbol')
                        ->on('s.series', '=', 'a.series');
                })
                ->where('a.sessions', '>', 0)
                ->select(['a.stock_id', 's.symbol', 's.company_name', 's.series', 'a.bars'])
                ->orderBy('a.stock_id');

            if ($stockId !== null) {
                $query->where('a.stock_id', $stockId);
            }

            $query->chunkById(50, function ($rows) use ($output, $candles, $columns, $from, $to): void {
                foreach ($rows as $row) {
                    $bars = json_decode($row->bars ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                    if (! is_array($bars) || $bars === []) {
                        continue;
                    }
                    foreach ($candles->highs($bars) as $high) {
                        if ($from !== null && $high['date'] < $from) {
                            continue;
                        }
                        if ($to !== null && $high['date'] > $to) {
                            continue;
                        }
                        $values = [
                            'recovery_format_version' => 1,
                            'symbol' => $row->symbol,
                            'company_name' => $row->company_name,
                            'series' => $row->series,
                            'trade_date' => $high['date'],
                            'ltp' => $high['ltp'],
                            'high_price' => $high['high_price'],
                            'prev_close' => $high['prev_close'],
                            'change_val' => $high['change_val'],
                            'p_change' => $high['p_change'],
                            'prev_52w_high' => $high['prev_52w_high'],
                            'prev_52w_date' => $high['prev_52w_date'],
                            'consecutive_days' => $high['consecutive_days'],
                            'total_appearances_30d' => $high['total_appearances_30d'],
                            'is_new' => $high['is_new'] ? 1 : 0,
                        ];
                        $line = array_map(
                            static fn (string $column): mixed => DatasetRegistry::spreadsheetSafe($values[$column] ?? null),
                            $columns
                        );
                        fputcsv($output, $line, ',', '"', '', "\r\n");
                    }
                }
            }, 'a.stock_id', 'stock_id');

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function progress(): Response
    {
        abort_unless($this->history->enabled(), 403);

        return response()->view('admin.imports.angel-progress', $this->status())->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $counts = DB::table(AngelHistory::TABLE)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $filter = request()->query('filter');
        $filter = in_array($filter, ['ready', 'pending', 'paused', 'failed'], true) ? $filter : 'all';
        $items = DB::table(AngelHistory::TABLE)
            ->when($filter !== 'all', fn ($query) => $query->where('status', $filter))
            ->orderByDesc('requested_at')->orderBy('symbol')
            ->paginate(50, ['stock_id', 'symbol', 'status', 'from_date', 'to_date', 'next_end', 'first_date', 'last_date', 'sessions', 'auto_update', 'error', 'retry_at'])
            ->withPath(route('admin.angel.index'))->appends(['filter' => $filter])->fragment('angel-stocks');
        foreach ($items as $row) {
            $end = CarbonImmutable::parse($row->to_date);
            $total = $end->diffInDays($row->from_date, true) + 1;
            $done = $end->diffInDays($row->next_end, true);
            $row->percent = $row->status === 'ready' ? 100 : min(99, (int) floor(100 * $done / $total));
        }

        return [
            'coverage' => $this->history->momentumCoverage(),
            ...$this->history->syncStatus(),
            'configured' => $this->history->provider()->supportsDirectLogin(),
            'latestPrice' => DB::table(AngelHistory::TABLE)->max('last_date'),
            'items' => $items,
            'manager' => $this->manager->stats(),
            'filter' => $filter,
            'counts' => $counts,
            'cron' => $this->tasks->cronIsRunning(),
            'heartbeat' => $this->tasks->lastCronHeartbeat()?->timezone('Asia/Kolkata')->format('d M H:i:s'),
            'lastRun' => $this->history->lastRun(),
            'issues' => DB::table(AngelHistory::TABLE)->whereIn('status', ['failed', 'pending'])
                ->whereNotNull('error')->orderByDesc('updated_at')->limit(3)->get(['symbol', 'error']),
        ];
    }
}
