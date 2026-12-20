<?php

namespace App\Services\Imports;

use InvalidArgumentException;

class DatasetRegistry
{
    private const DATASETS = [
        'mf_holdings' => MutualFundHoldingsDataset::class,
        '52wh' => FiftyTwoWeekHighDataset::class,
        'volume_gainers' => VolumeGainerDataset::class,
        'ohlcv' => PriceHistoryDataset::class,
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_map('strval', array_keys(self::DATASETS));
    }

    public static function get(string $key): ImportDataset
    {
        $class = self::DATASETS[$key] ?? throw new InvalidArgumentException("Unknown dataset {$key}.");

        return new $class;
    }

    /** Text a spreadsheet would run as a formula gets a leading quote; the importer removes it again. */
    public static function spreadsheetSafe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && ! is_numeric($value) && ($value[0] === "'" || str_contains("=+-@\t\r\n", $value[0]))) {
            return "'".$value;
        }

        return $value;
    }
}
