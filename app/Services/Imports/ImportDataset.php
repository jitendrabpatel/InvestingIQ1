<?php

namespace App\Services\Imports;

use App\Exceptions\InvalidImportRowException;
use App\Models\DataImport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One kind of data that can be downloaded as CSV and uploaded again. The download columns are the
 * upload format; rows are matched on natural keys (symbol, scheme, date), never on database ids, so
 * a file taken from one server can be loaded into another.
 */
abstract class ImportDataset
{
    abstract public function label(): string;

    /** @return list<string> download column names */
    abstract public function columns(): array;

    /** @return list<string> columns an upload must have */
    abstract public function required(): array;

    abstract protected function table(): string;

    abstract public function dateColumn(): string;

    /** Rows of the table (aliased "t") with every download column selected, plus "id". */
    abstract public function exportQuery(): Builder;

    /**
     * @param  array<string, ?string>  $row  cells keyed by header
     * @return array<string, mixed>
     *
     * @throws InvalidImportRowException
     */
    abstract public function normalise(array $row): array;

    /** @param  array<string, mixed>  $record */
    abstract public function key(array $record): string;

    /**
     * Upserts the rows.
     *
     * @param  list<array<string, mixed>>  $records
     * @return int how many of them already existed
     */
    abstract public function write(array $records): int;

    /** Rebuilds whatever is derived from the imported rows. */
    public function finalise(DataImport $import): void {}

    /**
     * Two rows of one file with the same key: the later one wins.
     *
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     * @return array<string, mixed>
     */
    public function merge(array $first, array $second): array
    {
        return $second;
    }

    /** @return list<array{month: string, rows: int}> months on file, newest first */
    public function months(): array
    {
        $month = "substr({$this->dateColumn()}, 1, 7)";

        return DB::table($this->table())
            ->selectRaw("{$month} AS month, COUNT(*) AS rows_count")
            ->groupByRaw($month)
            ->orderByDesc('month')
            ->get()
            ->map(static fn (object $row): array => ['month' => (string) $row->month, 'rows' => (int) $row->rows_count])
            ->all();
    }

    /** @param  array<string, ?string>  $row */
    protected function text(array $row, string $field, int $max, bool $required = false): ?string
    {
        $value = trim((string) ($row[$field] ?? ''));
        if ($value === '') {
            if ($required) {
                throw new InvalidImportRowException("{$field} is empty.");
            }

            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new InvalidImportRowException("{$field} is longer than {$max} characters.");
        }

        return $value;
    }

    /** @param  array<string, ?string>  $row */
    protected function number(array $row, string $field, float $limit = 1.0e15): ?float
    {
        $value = str_replace(',', '', trim((string) ($row[$field] ?? '')));
        if ($value === '') {
            return null;
        }
        if (! is_numeric($value) || abs((float) $value) >= $limit) {
            throw new InvalidImportRowException("{$field} is not a number this column can hold.");
        }

        return (float) $value;
    }

    /** @param  array<string, ?string>  $row */
    protected function date(array $row, string $field): string
    {
        $value = trim((string) ($row[$field] ?? ''));
        foreach (['/^(?<y>\d{4})-(?<m>\d{2})-(?<d>\d{2})( 00:00:00)?$/', '/^(?<d>\d{2})-(?<m>\d{2})-(?<y>\d{4})$/'] as $pattern) {
            if (preg_match($pattern, $value, $part) === 1 && checkdate((int) $part['m'], (int) $part['d'], (int) $part['y'])) {
                return "{$part['y']}-{$part['m']}-{$part['d']}";
            }
        }

        throw new InvalidImportRowException("{$field} is not a date (use YYYY-MM-DD).");
    }

    /**
     * Stock ids by symbol, adding stocks this database has never seen. Existing stocks are not changed.
     *
     * @param  list<array<string, mixed>>  $records
     * @return array<string, int>
     */
    protected function stockIds(array $records): array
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
