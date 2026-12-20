<?php

namespace App\Services\Imports;

use App\Exceptions\InvalidImportRowException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Data stored once per stock per day. Only the columns present in an uploaded file are updated.
 */
abstract class StockDailyDataset extends ImportDataset
{
    /**
     * Value columns: name => ['number', limit], ['int', default], ['text', max, default] or ['bool'].
     *
     * @return array<string, array{0: string, 1?: mixed, 2?: mixed}>
     */
    abstract protected function fields(): array;

    public function columns(): array
    {
        return ['recovery_format_version', 'symbol', 'company_name', 'series', $this->dateColumn(), ...array_keys($this->fields())];
    }

    public function exportQuery(): Builder
    {
        return DB::table($this->table().' as t')
            ->join('stocks as s', 's.id', '=', 't.stock_id')
            ->select([
                't.id', 's.symbol', 's.company_name', 's.series', 't.'.$this->dateColumn(),
                ...array_map(static fn (string $field): string => "t.{$field}", array_keys($this->fields())),
            ]);
    }

    public function normalise(array $row): array
    {
        $symbol = strtoupper((string) $this->text($row, 'symbol', 30, true));
        if (preg_match('/^[A-Z0-9&._-]+$/', $symbol) !== 1) {
            throw new InvalidImportRowException('symbol has characters a stock symbol cannot have.');
        }

        $record = [
            'symbol' => $symbol,
            'company_name' => $this->text($row, 'company_name', 255),
            'series' => $this->text($row, 'series', 10),
            $this->dateColumn() => $this->date($row, $this->dateColumn()),
        ];
        foreach ($this->fields() as $field => $rule) {
            if (! array_key_exists($field, $row)) {
                continue;
            }
            $record[$field] = match ($rule[0]) {
                'number' => $this->number($row, $field, $rule[1]),
                'int' => (int) ($this->number($row, $field) ?? $rule[1]),
                'text' => $this->text($row, $field, $rule[1]) ?? ($rule[2] ?? null),
                'bool' => in_array(strtolower(trim((string) $row[$field])), ['1', 'true', 'yes'], true),
            };
        }

        return $record;
    }

    public function key(array $record): string
    {
        return $record['symbol'].'|'.$record[$this->dateColumn()];
    }

    public function write(array $records): int
    {
        $ids = $this->stockIds($records);
        $date = $this->dateColumn();
        $now = now();
        $rows = [];
        foreach ($records as $record) {
            $stockId = $ids[$record['symbol']] ?? throw new InvalidImportRowException("Stock {$record['symbol']} could not be saved.");
            unset($record['symbol'], $record['company_name'], $record['series']);
            $rows[] = ['stock_id' => $stockId, ...$record, 'created_at' => $now, 'updated_at' => $now];
        }

        $stored = DB::table($this->table())
            ->whereIn('stock_id', array_values(array_unique(array_column($rows, 'stock_id'))))
            ->whereIn($date, array_values(array_unique(array_column($rows, $date))))
            ->get(['stock_id', $date])
            ->mapWithKeys(static fn (object $row): array => [$row->stock_id.'|'.substr((string) $row->{$date}, 0, 10) => true])
            ->all();
        $existing = count(array_filter($rows, static fn (array $row): bool => isset($stored[$row['stock_id'].'|'.$row[$date]])));

        DB::table($this->table())->upsert(
            $rows,
            ['stock_id', $date],
            array_values(array_diff(array_keys($rows[0]), ['stock_id', $date, 'created_at']))
        );

        return $existing;
    }

    /**
     * Stock ids by symbol, adding stocks this database has never seen. Existing stocks are not changed.
     *
     * @param  list<array<string, mixed>>  $records
     * @return array<string, int>
     */
    private function stockIds(array $records): array
    {
        $bySymbol = array_column($records, null, 'symbol');
        $symbols = array_map('strval', array_keys($bySymbol));
        $find = static function () use ($symbols): array {
            $ids = [];
            foreach (DB::table('stocks')->whereIn('symbol', $symbols)->pluck('id', 'symbol') as $symbol => $id) {
                $ids[strtoupper((string) $symbol)] = (int) $id;
            }

            return $ids;
        };

        $known = $find();
        $missing = array_values(array_filter($symbols, static fn (string $symbol): bool => ! isset($known[$symbol])));
        if ($missing === []) {
            return $known;
        }

        $now = now();
        DB::table('stocks')->insertOrIgnore(array_map(static fn (string $symbol): array => [
            'symbol' => $symbol,
            'company_name' => $bySymbol[$symbol]['company_name'],
            'series' => $bySymbol[$symbol]['series'] ?? 'EQ',
            'created_at' => $now,
            'updated_at' => $now,
        ], $missing));

        return $find();
    }
}
