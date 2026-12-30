<?php

namespace App\Services\Brokers;

use App\Exceptions\BrokerAuthException;
use App\Exceptions\BrokerException;
use App\Models\Stock;
use App\Services\BackgroundTasks;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use stdClass;

class AngelHistory
{
    public const TABLE = 'angel_price_histories';

    public function __construct(private readonly BrokerManager $brokers, private readonly AngelCandles $candles) {}

    public function provider(): AngelOneProvider
    {
        return $this->brokers->provider('angelone');
    }

    public function lastCompletedDate(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Kolkata');

        return ($now->hour >= 18 ? $now : $now->subDay())->startOfDay();
    }

    public function enabled(): bool
    {
        return config('app.env') === 'production' && Schema::hasTable(self::TABLE);
    }

    /** @param list<string> $symbols */
    public function request(array $symbols, int $years, bool $auto): void
    {
        $stocks = Stock::query()->whereIn('symbol', $symbols)->whereIn('series', ['EQ', 'BE', 'BZ', 'SM', 'ST'])
            ->get(['id', 'symbol', 'series', 'listing_date'])->keyBy('symbol');
        $missing = array_diff($symbols, $stocks->keys()->all());
        if ($missing || ! $symbols) {
            throw ValidationException::withMessages(['symbols' => 'Enter valid NSE stock symbols. Unavailable symbols include '.implode(', ', $missing)]);
        }
        $end = $this->lastCompletedDate();
        $start = $end->subYearsNoOverflow($years)->toDateString();
        $rows = [];
        foreach ($stocks as $stock) {
            $from = max($start, (string) $stock->getRawOriginal('listing_date'));
            if ($from > $end->toDateString()) {
                throw ValidationException::withMessages(['symbols' => $stock->symbol.' has no completed sessions yet.']);
            }
            $rows[] = [
                'stock_id' => $stock->id, 'symbol' => $stock->symbol, 'series' => $stock->series,
                'from_date' => $from, 'to_date' => $end->toDateString(), 'next_end' => $end->toDateString(), 'status' => 'pending',
                'auto_update' => $auto, 'error' => null, 'retries' => 0, 'retry_at' => null, 'requested_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table(self::TABLE)->upsert($rows, ['stock_id'], ['from_date', 'to_date', 'next_end', 'status', 'auto_update', 'error', 'retries', 'retry_at', 'requested_at', 'updated_at']);
    }

    private function queueUpdates(): void
    {
        $end = $this->lastCompletedDate();
        if ($end->isWeekend()) {
            return;
        }
        $end = $end->toDateString();
        DB::table(self::TABLE)->where('auto_update', true)->where('status', 'ready')
            ->where('to_date', '<', $end)->update([
                'from_date' => DB::raw('last_date'), 'to_date' => $end, 'next_end' => $end, 'status' => 'pending', 'updated_at' => now(),
            ]);
    }

    /**
     * One login per batch. A failed login stops the batch until an administrator retries.
     */
    public function process(int $limit = 10): int
    {
        if (! app()->runningInConsole() || BackgroundTasks::$runningFromWeb || ! $this->enabled()) {
            return 0;
        }

        return (int) Cache::lock('angel-history:process', 240)->get(function () use ($limit): int {
            $this->queueUpdates();
            $pending = DB::table(self::TABLE)->where('status', 'pending')
                ->where(function (Builder $query): void {
                    $query->whereNull('retry_at')->orWhere('retry_at', '<=', now());
                });
            if (! $pending->exists()) {
                return 0;
            }
            $started = microtime(true);
            $provider = $this->provider();
            try {
                $session = $provider->directLogin();
            } catch (BrokerException) {
                $pending->update(['status' => 'failed', 'error' => 'Angel One login failed. Check admin credentials and connectivity before retrying.', 'updated_at' => now()]);

                return 0;
            }

            $processed = 0;
            while ($processed < $limit && ($processed === 0 || microtime(true) - $started < 30)) {
                $row = (clone $pending)->orderBy('updated_at')->orderBy('stock_id')->first();
                if (! $row) {
                    break;
                }
                if ($processed > 0 && ! app()->runningUnitTests()) {
                    usleep(1100000);
                }
                $current = (clone $pending)->where('stock_id', $row->stock_id)->where('next_end', $row->next_end)
                    ->where('from_date', $row->from_date)->where('to_date', $row->to_date);
                try {
                    $values = $this->download($provider, $session->accessToken, $row);
                } catch (BrokerAuthException) {
                    $pending->update(['status' => 'failed', 'error' => 'Market data access refused. Check the key and session in Broker apps.', 'updated_at' => now()]);
                    break;
                } catch (BrokerException $e) {
                    $transient = in_array($e->getCode(), [408, 429], true) || $e->getCode() >= 500;
                    if ($transient && $row->retries < 3) {
                        $delay = [1, 3, 10][$row->retries];
                        $current->update([
                            'retries' => $row->retries + 1, 'retry_at' => now()->addMinutes($delay),
                            'error' => 'Temporary connection or rate limit issue. Automatic retry '.($row->retries + 1).' of 3 scheduled.',
                            'updated_at' => now(),
                        ]);
                        break;
                    }
                    $values = ['status' => 'failed', 'error' => $e->getMessage()];
                }
                $current->update($values + ['updated_at' => now()]);
                $processed++;
            }

            return $processed;
        });
    }

    /**
     * Work backwards so recent candles are immediately useful. Each step commits its
     * candles and cursor in the same update. A retry resumes at the failed window.
     *
     * @return array<string, mixed>
     */
    private function download(AngelOneProvider $provider, string $token, stdClass $row): array
    {
        $stock = Stock::query()->find($row->stock_id);
        if (! $stock || $stock->symbol !== $row->symbol || $stock->series !== $row->series) {
            throw new BrokerException('The NSE symbol or series changed. Check the listing before continuing.');
        }
        $instrument = $provider->instrumentToken($token, $row->symbol, $row->series);
        if ($row->instrument !== null && $row->instrument !== $instrument) {
            throw new BrokerException('The NSE instrument changed. Previous prices were kept separate.');
        }
        $end = CarbonImmutable::parse($row->next_end);
        $from = $end->subDays(729)->toDateString();
        if ($end->subDays(760)->toDateString() <= $row->from_date) {
            $from = $row->from_date;
        }
        $data = $provider->dailyHistory($token, $instrument, $from, $row->next_end);
        $incoming = $this->candles->parse($data, $from, $row->next_end);
        if (! $incoming) {
            throw new BrokerException('No candles for '.$from.' to '.$row->next_end.'. Try a shorter history or check listing dates.');
        }

        $bars = $incoming + json_decode($row->bars ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        ksort($bars);
        $complete = $from === $row->from_date;

        return [
            'instrument' => $instrument, 'bars' => json_encode($bars, JSON_THROW_ON_ERROR),
            'sessions' => count($bars), 'first_date' => array_key_first($bars), 'last_date' => array_key_last($bars),
            'next_end' => $complete ? $row->next_end : CarbonImmutable::parse($from)->subDay()->toDateString(),
            'status' => $complete ? 'ready' : 'pending', 'error' => null, 'retries' => 0, 'retry_at' => null,
        ];
    }

    /** @return array<string, array{open: float, high: float, low: float, close: float, volume: int}> */
    public function bars(Stock $stock): array
    {
        $json = DB::table(self::TABLE)->where('stock_id', $stock->id)
            ->where('symbol', $stock->symbol)->where('series', $stock->series)->value('bars');

        return json_decode($json ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }
}
