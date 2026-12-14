<?php

namespace App\Console\Commands;

use App\Exceptions\InsightSourceException;
use App\Services\Insights\MutualFundStockMatcher;
use App\Services\Insights\StockDirectoryImporter;
use App\Services\MutualFundTrendService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('ipos:sync')]
#[Description('Download the exchange equity list for official listing dates, link new listings to fund holdings and refresh the Recent IPOs view')]
class SyncRecentIposCommand extends Command
{
    public function handle(StockDirectoryImporter $directory, MutualFundStockMatcher $matcher): int
    {
        try {
            $result = $directory->importEquityList();
        } catch (InsightSourceException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $linked = $matcher->linkUnlinked();
        MutualFundTrendService::flushFacetCache();
        // Flows copy each holding's stock link, so rebuild them to pick up the links made above.
        $this->call('mutual-funds:build-flows');

        $recent = DB::table('stocks')->whereNotNull('listing_date')->where('listing_date', '>=', now()->subMonths(6)->toDateString())->count();
        $this->info("Exchange list has {$result['listed']} equities; added {$result['created']} missing stocks, linked {$linked} fund holdings. {$recent} stocks listed in the last six months.");

        return self::SUCCESS;
    }
}
