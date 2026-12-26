<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemergerScannerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_scan_uses_the_requested_calendar_window_and_separates_ambiguous_actions(): void
    {
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 12, 25));
        Http::fake([
            'www.nseindia.com/' => Http::response('OK'),
            'www.nseindia.com/api/*' => Http::response([
                ['symbol' => 'FIRST', 'subject' => 'De-merger', 'exDate' => '25-Dec-2026', 'recDate' => '26-Dec-2026'],
                ['symbol' => 'LAST', 'subject' => 'Demerger', 'exDate' => '-', 'recDate' => '25-Mar-2027'],
                ['symbol' => 'EARLY', 'subject' => 'Demerger', 'exDate' => '24-Dec-2026'],
                ['symbol' => 'LATE', 'subject' => 'Demerger', 'exDate' => '26-Mar-2027'],
                ['symbol' => 'ARRANGED', 'subject' => 'Scheme of Arrangement', 'exDate' => '01-Jan-2027'],
                ['symbol' => 'OTHER', 'subject' => 'Dividend', 'exDate' => '01-Jan-2027'],
            ]),
        ]);
        $this->get(route('demergers.index'))->assertRedirect();
        $this->actingAs(User::factory()->create())->get(route('demergers.index'))->assertOk()
            ->assertSee('2027-03-25')->assertSee('Scan demergers');
        Http::assertNothingSent();
        $this->get(route('demergers.index', ['from' => '2026-12-25', 'to' => '2027-03-25']))->assertOk()
            ->assertSeeInOrder(['FIRST', 'ARRANGED', 'Check scheme', 'LAST'])
            ->assertDontSee('EARLY')->assertDontSee('LATE')->assertDontSee('>OTHER<', false);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'corporates-corporateActions')
            && $request['from_date'] === '25-12-2026' && $request['to_date'] === '25-03-2027');
    }

    public function test_reversed_range_is_rejected_and_exchange_failure_is_visible(): void
    {
        Http::fake(['*' => Http::response('Unavailable', 503)]);
        $this->actingAs(User::factory()->create())->get(route('demergers.index', ['from' => '2026-12-31', 'to' => '2026-12-01']))
            ->assertSessionHasErrors('to');
        Http::assertNothingSent();
        $this->get(route('demergers.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()->assertSee('NSE could not be reached')->assertDontSee('No published demerger dates');
        Http::assertSentCount(2);
    }

    public function test_scan_keeps_the_last_good_calendar_if_a_refresh_returns_an_error_page(): void
    {
        $this->freezeTime();
        Http::fake([
            'www.nseindia.com/' => Http::response('OK'),
            'www.nseindia.com/api/*' => Http::sequence()
                ->push([['symbol' => 'SAVED', 'subject' => 'Demerger', 'exDate' => '03-Jan-2027']])
                ->push('<html>Unavailable</html>'),
        ]);
        $url = route('demergers.index', ['from' => '2027-01-01', 'to' => '2027-01-31']);
        $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertSee('SAVED');
        $this->get($url)->assertOk()->assertSee('SAVED');
        Http::assertSentCount(2);
        $this->travel(11)->minutes();
        $this->get($url)->assertOk()->assertSee('Showing saved results')->assertSee('SAVED');
        Http::assertSentCount(4);
    }
}
