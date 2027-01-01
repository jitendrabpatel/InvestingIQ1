<?php

namespace App\Console\Commands;

use App\Services\Insights\MarketRiskScanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('insights:market-risk')]
#[Description('Update the shared India and global news on Risk Flags')]
class ScanMarketRiskCommand extends Command
{
    public function handle(MarketRiskScanner $scanner): int
    {
        if (! $scanner->refresh()) {
            $this->info('A market news scan started within the last five minutes.');

            return self::SUCCESS;
        }

        $report = $scanner->report();
        if ($report['failed']) {
            $this->warn('Unavailable feeds • '.implode(', ', $report['failed']));
        }
        foreach ($report['groups'] as $scope => $group) {
            $this->info($scope.' · '.count($group['items']).' headlines in the last 24 hours');
        }

        return $report['unavailable'] ? self::FAILURE : self::SUCCESS;
    }
}
