<?php

namespace Tests\Unit\Services;

use App\Services\NseScraperService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NseScraperServiceTest extends TestCase
{
    public function test_nse_requests_validate_certificates_by_default(): void
    {
        config(['services.nse.ca_bundle' => null]);
        $service = new NseScraperService;
        $client = (new \ReflectionProperty($service, 'client'))->getValue($service);

        $this->assertTrue($client->getConfig('verify'));
    }

    public function test_bhavcopy_parser_includes_supported_sme_and_fund_series(): void
    {
        $csv = implode("\n", [
            'SYMBOL,SERIES,OPEN_PRICE,HIGH_PRICE,LOW_PRICE,CLOSE_PRICE,TTL_TRD_QNTY,TTL_TRD_VAL',
            'MAIN,EQ,10,12,9,11,1000,11000',
            'SMALL,SM,10,12,9,11,1000,11000',
            'SME,ST,10,12,9,11,1000,11000',
            'FUND,ETF,10,12,9,11,1000,11000',
            'UNSUPPORTED,ZZ,10,12,9,11,1000,11000',
        ]);

        $rows = (new NseScraperService)->parseBhavcopyCsv($csv);

        $this->assertSame(['MAIN', 'SMALL', 'SME', 'FUND'], array_column($rows, 'symbol'));
    }

    #[DataProvider('invalidVolumeRows')]
    public function test_live_volume_gainers_does_not_treat_invalid_rows_as_success(string $payload): void
    {
        $response = static fn (string $body = ''): Response => new Response(200, [], $body);
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            $response(),
            $response(),
            $response($payload),
            $response($payload),
            $response($payload),
        ]))]);

        $result = (new NseScraperService($client))->fetchLiveVolumeGainers();

        $this->assertFalse($result['success']);
        $this->assertSame([], $result['data']);
        $this->assertSame('NSE Volume Gainers live endpoint failed.', $result['error']);
    }

    public static function invalidVolumeRows(): array
    {
        return [
            'empty data list' => ['{"data":[]}'],
            'non-list data' => ['{"data":"unexpected"}'],
            'missing data field' => ['{}'],
        ];
    }

    public function test_live_volume_gainers_accepts_non_empty_rows(): void
    {
        $response = static fn (string $body = ''): Response => new Response(200, [], $body);
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            $response(),
            $response(),
            $response('{"data":[{"symbol":"RELIANCE"}]}'),
        ]))]);

        $result = (new NseScraperService($client))->fetchLiveVolumeGainers();

        $this->assertTrue($result['success']);
        $this->assertSame([['symbol' => 'RELIANCE']], $result['data']);
    }
}
