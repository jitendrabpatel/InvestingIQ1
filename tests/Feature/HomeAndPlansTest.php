<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Auth\ReferralAccess;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class HomeAndPlansTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_mobile_installation_uses_the_public_home_and_valid_app_icons(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('app.webmanifest')
            ->assertSee('apple-touch-icon.png')
            ->assertSee('data-install-app', false)
            ->assertSee('data-fullscreen', false);

        $manifest = json_decode(file_get_contents(public_path('app.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('InvestingIQ', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('./', $manifest['start_url']);
        $this->assertContains('192x192', array_column($manifest['icons'], 'sizes'));
        $this->assertContains('512x512', array_column($manifest['icons'], 'sizes'));
        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], $width.'x'.$height);
        }
    }

    public function test_visitors_see_the_plans_and_prices_on_the_home_page(): void
    {
        AppSetting::set(ReferralAccess::MODE, 'public');
        $this->get('/')
            ->assertOk()
            ->assertSee('Start my free trial')
            ->assertSee('Stocks + Mutual Funds')
            ->assertSee('Choose Stocks')
            ->assertDontSee('Starter')
            ->assertDontSee('₹500')
            ->assertSee('₹1,000')
            ->assertSee('₹2,000')
            ->assertSeeText(config('terms.footer'))
            ->assertDontSee('id="terms-consent"', false);
    }

    public function test_an_old_yearly_link_only_shows_available_monthly_prices(): void
    {
        $this->get('/?billing=ANNUAL')->assertOk()->assertDontSee('₹4,999')->assertDontSee('₹19,999')->assertSee('/ month');
    }

    public function test_signed_in_users_go_straight_to_their_dashboard(): void
    {
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_plan_prices_come_from_one_place_for_the_pricing_page_and_checkout(): void
    {
        config(['plans.plans.PRO.monthly' => 1234]);

        $this->get(route('pricing.index'))->assertOk()->assertSee('1,234');

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('pricing.checkout', ['tier' => 'PRO', 'billing' => 'MONTHLY']))
            ->assertOk()
            ->assertSee('1,234');
    }

    public function test_strategy_simulator_is_not_available_as_a_route(): void
    {
        $this->get('/strategy-simulation')->assertNotFound();
    }

    public function test_choosing_a_plan_as_a_guest_returns_to_checkout_after_signing_in(): void
    {
        AppSetting::set(ReferralAccess::MODE, 'public');
        $user = User::factory()->subscribed('STARTER')->create(['password' => 'secret-pass']);
        $checkout = route('pricing.checkout', ['tier' => 'PRO', 'billing' => 'MONTHLY']);

        $this->get($checkout)->assertRedirect(route('register'));
        $location = (string) $this->post(route('login.post'), ['email' => $user->email, 'password' => 'secret-pass'])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(route('pricing.checkout'), strtok($location, '?'));
        $this->assertSame(['PRO', 'MONTHLY'], [$query['tier'], $query['billing']]);
    }

    public function test_a_trial_user_is_told_how_long_is_left_and_where_to_choose_a_plan(): void
    {
        $user = User::factory()->onTrial()->create();
        $user->forceFill(['trial_ends_at' => now()->addDays(2)->addHour()])->save();

        $this->actingAs($user)->get(route('profile'))
            ->assertOk()
            ->assertSee('Your free trial ends in 3 days', false)
            ->assertSee('Choose a plan');
    }

    public function test_a_plan_that_is_about_to_end_shows_a_renewal_reminder(): void
    {
        $user = User::factory()->subscribed('PRO')->create();
        $user->forceFill(['subscription_ends_at' => now()->addDays(3)->addHour()])->save();

        $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('Your Stocks plan ends in 4 days')->assertSee('Renew now');
    }

    public function test_an_ended_plan_or_trial_asks_the_user_to_choose_a_plan(): void
    {
        $lapsed = User::factory()->subscribed('PRO')->create();
        $lapsed->forceFill(['subscription_ends_at' => now()->subDay()])->save();
        $this->actingAs($lapsed)->get(route('profile'))->assertOk()->assertSee('Your plan has ended');

        $trialOver = User::factory()->create();
        $trialOver->forceFill(['trial_ends_at' => now()->subDay(), 'role' => 'guest'])->save();
        $this->actingAs($trialOver)->get(route('profile'))->assertOk()->assertSee('Your free trial has ended');
    }

    public function test_healthy_plans_and_admins_see_no_banner_and_elite_has_no_upgrade_button(): void
    {
        $this->actingAs(User::factory()->subscribed('ELITE')->create())->get(route('profile'))
            ->assertOk()
            ->assertDontSee('⏳')
            ->assertDontSee('⚡ Upgrade');

        $this->actingAs(User::factory()->create(['role' => 'admin', 'subscription_tier' => 'ELITE', 'subscription_status' => 'ACTIVE', 'subscription_ends_at' => now()->addDays(2)]))
            ->get(route('profile'))->assertOk()->assertDontSee('⏳');
    }

    public function test_admin_profile_shows_lifetime_elite_access_despite_a_starter_payment(): void
    {
        $admin = User::factory()->subscribed('STARTER')->create(['role' => 'admin', 'billing_cycle' => 'MONTHLY']);

        $this->actingAs($admin)->get(route('profile'))->assertOk()
            ->assertSeeTextInOrder(['SUPER ADMIN', 'ACTIVE', 'ADMIN ACCESS', 'Plan Tier', 'All tools', 'Valid Until', 'Lifetime', 'Days Remaining', 'Unlimited'])
            ->assertDontSeeText('MONTHLY BILLING')
            ->assertDontSeeText('Upgrade / Change Plan')
            ->assertDontSeeText($admin->subscription_ends_at->format('M d, Y'));
    }

    public function test_subscription_tools_match_the_selected_plan_after_admin_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->subscribed('ELITE')->create();
        $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('✓ MF Trends')->assertSee('✓ Fund Flow Tracker');

        $this->actingAs($admin)->post(route('admin.users.update-tier', $user), [
            'role' => 'elite', 'subscription_tier' => 'PRO', 'subscription_status' => 'ACTIVE', 'billing_cycle' => 'MONTHLY',
        ])->assertSessionHas('success');

        $this->actingAs($user->fresh())->get(route('profile'))->assertOk()->assertSee('✓ Breakout Scanner')
            ->assertDontSee('✓ MF Trends')->assertDontSee('✓ Fund Flow Tracker');
        $this->get(route('mutual-funds.index'))->assertRedirect(route('pricing.index', ['required_tier' => 'ELITE']));
    }

    public function test_the_upgrade_button_shows_for_everyone_who_is_not_on_elite(): void
    {
        $this->actingAs(User::factory()->subscribed('STARTER')->create())->get(route('profile'))->assertOk()->assertSee('⚡ Upgrade');
    }
}
