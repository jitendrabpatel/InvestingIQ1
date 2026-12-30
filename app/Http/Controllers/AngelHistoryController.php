<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Services\BackgroundTasks;
use App\Services\Brokers\AngelCandles;
use App\Services\Brokers\AngelHistory;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AngelHistoryController extends Controller
{
    public function __construct(private readonly AngelHistory $history, private readonly BackgroundTasks $tasks) {}

    public function index(Request $request, AngelCandles $candles): View
    {
        $enabled = $this->history->enabled();
        $provider = $this->history->provider();
        $selected = null;
        $highs = [];
        if ($enabled && $request->filled('stock')) {
            $selected = Stock::query()->findOrFail($request->integer('stock'));
            $highs = $candles->highs($this->history->bars($selected));
        }

        return view('admin.imports.angel-history', [
            'enabled' => $enabled,
            'configured' => $provider->supportsDirectLogin(),
            'source' => $provider->credentialSource(),
            'selected' => $selected,
            'highs' => $highs,
        ] + ($enabled ? $this->status() : []));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->history->enabled(), 403);
        if (! $this->history->provider()->supportsDirectLogin()) {
            return back()->with('error', 'Configure the Angel One administrator login first.');
        }
        $request->validate([
            'symbols' => ['required', 'string', 'max:1600'],
            'years' => ['required', 'integer', 'in:1,3,5,10,15,20'],
            'daily' => ['sometimes', 'boolean'],
        ]);
        $symbols = array_values(array_unique(preg_split('/[\s,]+/', strtoupper($request->string('symbols')->trim()), flags: PREG_SPLIT_NO_EMPTY)));
        if (count($symbols) > 50) {
            return back()->withInput()->withErrors(['symbols' => 'Choose up to 50 stocks per request.']);
        }

        $this->history->request($symbols, $request->integer('years'), $request->boolean('daily'));

        return to_route('admin.angel.index')->withFragment('angel-progress')
            ->with('success', count($symbols).' '.str('stock')->plural(count($symbols)).' queued for the next scheduler run.');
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

    public function progress(): Response
    {
        abort_unless($this->history->enabled(), 403);

        return response()->view('admin.imports.angel-progress', $this->status())->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $counts = DB::table(AngelHistory::TABLE)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $items = DB::table(AngelHistory::TABLE)->orderByDesc('requested_at')->orderBy('symbol')
            ->paginate(50, ['stock_id', 'symbol', 'status', 'from_date', 'to_date', 'next_end', 'first_date', 'last_date', 'sessions', 'auto_update', 'error'])
            ->withPath(route('admin.angel.index'));
        foreach ($items as $row) {
            $end = CarbonImmutable::parse($row->to_date);
            $total = $end->diffInDays($row->from_date, true) + 1;
            $done = $end->diffInDays($row->next_end, true);
            $row->percent = $row->status === 'ready' ? 100 : min(99, (int) floor(100 * $done / $total));
        }

        return ['items' => $items, 'counts' => $counts, 'cron' => $this->tasks->cronIsRunning()];
    }
}
