<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TermsConsentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_can_browse_without_consent_and_cannot_record_a_decision(): void
    {
        foreach ([route('home'), route('login'), route('terms.show')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('id="terms-consent"', false)
                ->assertDontSee('I agree, continue')->assertDontSee('You have accepted');
        }

        $this->post(route('terms.accept'), ['agree' => '1'])->assertRedirect(route('login'));
        $this->post(route('terms.decline'))->assertRedirect(route('login'));
        $this->assertDatabaseEmpty('consent_logs');
    }

    public function test_signed_in_member_can_accept_with_one_click_and_continue(): void
    {
        $user = User::factory()->subscribed('PRO')->create();
        $this->actingAs($user)->get(route('profile'))->assertOk()
            ->assertSee('id="terms-consent"', false)
            ->assertSee('input type="hidden" name="agree" value="1"', false)
            ->assertSee('not registered with SEBI');

        $this->post(route('terms.accept'), ['return' => '/profile'])->assertSessionHasErrors('agree');
        $this->assertSame(0, DB::table('consent_logs')->count());

        $this->withHeader('User-Agent', 'TestBrowser/1.0')
            ->post(route('terms.accept'), ['agree' => '1', 'return' => '/profile'])
            ->assertRedirect('/profile');

        $log = DB::table('consent_logs')->first();
        $this->assertSame([$user->id, config('terms.version'), 'accepted', 'TestBrowser/1.0'], [$log->user_id, $log->terms_version, $log->decision, $log->user_agent]);
        $this->assertNotNull($log->ip_address);

        $this->get(route('profile'))->assertOk()->assertDontSee('id="terms-consent"', false);
    }

    public function test_a_signed_in_user_who_accepted_is_not_asked_again_on_a_later_visit(): void
    {
        $user = User::factory()->subscribed('PRO')->create();

        $this->actingAs($user)->post(route('terms.accept'), ['agree' => '1', 'return' => '/profile'])->assertRedirect('/profile');
        $this->assertSame(config('terms.version'), $user->fresh()->terms_accepted_version);

        // A fresh visit (new session) still skips the disclaimer because the acceptance is stored on the user.
        $this->flushSession();
        $this->actingAs($user)->get(route('profile'))->assertOk()->assertDontSee('id="terms-consent"', false);
    }

    public function test_admins_are_never_shown_the_disclaimer(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('profile'))->assertOk()->assertDontSee('id="terms-consent"', false);
    }

    public function test_declining_is_logged_and_signs_the_user_out(): void
    {
        $user = User::factory()->subscribed('PRO')->create();

        $this->actingAs($user)->post(route('terms.decline'))->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertSame('declined', DB::table('consent_logs')->where('user_id', $user->id)->value('decision'));
        $this->get('/')->assertDontSee('id="terms-consent"', false);
    }

    public function test_acceptance_is_permanent_and_the_return_address_stays_on_this_site(): void
    {
        $this->actingAs(User::factory()->subscribed()->create());
        $this->post(route('terms.accept'), ['agree' => '1', 'return' => 'https://evil.example.com/phish'])->assertRedirect(route('home'));
        $this->post(route('terms.accept'), ['agree' => '1', 'return' => '//evil.example.com'])->assertRedirect(route('home'));
        $this->get(route('profile'))->assertOk()->assertDontSee('id="terms-consent"', false);

        config(['terms.version' => '2099-01-01']);
        $this->get(route('profile'))->assertOk()->assertDontSee('id="terms-consent"', false);
        $this->assertDatabaseCount('consent_logs', 1);
        $this->assertNotSame('2099-01-01', auth()->user()->terms_accepted_version);
    }

    public function test_every_page_shows_the_disclaimer_and_the_full_terms_are_public(): void
    {
        $this->get('/')->assertSee('not a SEBI-registered Investment Adviser or Research Analyst')->assertDontSee('NSE India Real-Time');

        $this->get(route('terms.show'))
            ->assertOk()
            ->assertSee('Limitation of liability')
            ->assertSee('AI-generated and automated content')
            ->assertDontSee('id="terms-consent"', false);
    }
}
