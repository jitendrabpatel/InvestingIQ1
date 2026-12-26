<?php

namespace App\Services\Insights;

use App\Exceptions\InsightSourceException;
use Carbon\CarbonImmutable;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class DemergerScanner
{
    public const CALENDAR = 'https://www.nseindia.com/companies-listing/corporate-filings-actions';

    /** @return array{rows: list<array<string, string|null>>, checked: ?string, failed: bool} */
    public function scan(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $key = 'demergers.'.$from->toDateString().'.'.$to->toDateString();
        $saved = Cache::get($key);
        if ($saved && $saved['expires'] > now()->timestamp) {
            return $saved + ['failed' => false];
        }

        try {
            $client = Http::withOptions(['cookies' => new CookieJar, 'verify' => config('services.nse.ca_bundle') ?: true])
                ->withUserAgent('Mozilla/5.0 (compatible; InvestingIQ/1.0)')->connectTimeout(5)->timeout(12);
            $client->get('https://www.nseindia.com/');
            $response = $client->acceptJson()->withHeaders(['Referer' => self::CALENDAR])
                ->get('https://www.nseindia.com/api/corporates-corporateActions', [
                    'index' => 'equities', 'from_date' => $from->format('d-m-Y'), 'to_date' => $to->format('d-m-Y'),
                ])->throw();
            $payload = $response->object();
            $data = $payload->data ?? $payload;
            if (! is_array($data)) {
                throw new InsightSourceException('Invalid corporate actions response.');
            }
            $rows = [];
            foreach ($data as $item) {
                if (! is_string($item->symbol ?? null) || ! is_string($item->subject ?? null)) {
                    throw new InsightSourceException('Unexpected corporate action format.');
                }
                $purpose = trim($item->subject);
                $explicit = preg_match('/\b(?:de[\s-]?merg\w*|spin[\s-]?off|hive[\s-]?off)\b/i', $purpose);
                if (! $explicit && ! preg_match('/scheme of arrangement/i', $purpose)) {
                    continue;
                }
                $ex = $this->date($item->exDate ?? null);
                $record = $this->date($item->recDate ?? $item->recordDate ?? null);
                $date = $ex ?? $record;
                if (! $date || $date < $from->toDateString() || $date > $to->toDateString()) {
                    continue;
                }
                $symbol = trim($item->symbol);
                $rows[$date.'|'.$symbol.'|'.$purpose] = [
                    'symbol' => $symbol, 'name' => $item->comp ?? $item->companyName ?? '',
                    'purpose' => $purpose, 'ex' => $ex, 'record' => $record, 'date' => $date,
                    'kind' => $explicit ? 'Demerger' : 'Check scheme',
                ];
            }
            ksort($rows);
            $result = ['rows' => array_values($rows), 'checked' => now('Asia/Kolkata')->format('j M Y, H:i'), 'expires' => now()->addMinutes(10)->timestamp];
            Cache::put($key, $result, now()->addDay());

            return $result + ['failed' => false];
        } catch (HttpClientException|InsightSourceException) {
            return ($saved ?? ['rows' => [], 'checked' => null]) + ['failed' => true];
        }
    }

    private function date(?string $date): ?string
    {
        foreach (['d-M-Y', 'd-m-Y', 'Y-m-d'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat('!'.$format, trim($date ?? ''));
            if ($parsed && ! $parsed->getLastErrors()) {
                return $parsed->format('Y-m-d');
            }
        }

        return null;
    }
}
