<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\Auth\ReferralAccess;
use App\Services\SystemSyncService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;
use Tests\TestCase;

class ReferralAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DETAILS = ['name' => 'Maya Shah', 'email' => 'maya@example.test', 'phone' => '98200 12345'];

    private const REFERRAL = ['referral_name' => 'Asha Mehta', 'referral_phone' => '98765 43210'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.single_device.enabled' => false]);
    }

    public function test_beta_is_default_and_guests_cannot_select_a_plan_or_omit_referral_details(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('Request beta access')->assertDontSee(route('pricing.checkout'));
        $this->get(route('pricing.index'))->assertOk()->assertDontSee(route('pricing.checkout'));
        $this->get(route('pricing.checkout', ['tier' => 'PRO']))->assertRedirect(route('register'))->assertSessionMissing('url.intended');
        $this->get(route('register'))->assertOk()->assertSee('referral_name')->assertSee('referral_phone');
        Mail::fake();
        $input = ['method' => 'email'] + self::DETAILS;
        $this->post(route('register.post'), $input)->assertSessionHasErrors(['referral_name', 'referral_phone']);
        foreach (['123', '9820012345', 'invalid9820012345'] as $number) {
            $this->post(route('register.post'), ['referral_phone' => $number] + $input + self::REFERRAL)
                ->assertSessionHasErrors('referral_phone');
        }
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('users', ['email' => self::DETAILS['email']]);
    }

    public function test_verified_applicant_cannot_access_data_or_pay_until_admin_review_then_gets_full_trial(): void
    {
        $this->freezeTime();
        $this->mock(SystemSyncService::class)->shouldNotReceive('needsDailySyncToday');
        Mail::fake();
        $this->post(route('register.post'), ['method' => 'email'] + self::DETAILS + self::REFERRAL)
            ->assertRedirect(route('email.verify'));
        $this->post(route('email.confirm'), ['code' => $this->code()])->assertRedirect(route('referral.status'));
        $user = User::where('email', self::DETAILS['email'])->firstOrFail();
        $this->assertSame('pending', $user->referral_status);
        $this->assertNull($user->trial_ends_at);
        $this->assertSame('+919876543210', $user->referral_phone);
        $this->assertNotSame('+919876543210', $user->getRawOriginal('referral_phone'));
        $this->assertArrayNotHasKey('referral_phone', $user->toArray());
        $this->get(route('referral.status'))->assertOk()->assertSee('Waiting for admin approval')->assertDontSee('terms-consent');
        foreach (['dashboard', 'watchlists.index', 'pricing.index', 'pricing.checkout', 'profile'] as $route) {
            $this->get(route($route))->assertRedirect(route('referral.status'));
        }
        foreach (['payment.order', 'payment.verify'] as $route) {
            $this->postJson(route($route), ['tier' => 'ELITE'])->assertForbidden();
        }
        $this->assertDatabaseCount('payments', 0);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('1 pending')->assertSee('Referral pending')->assertViewHas('expiredUsers', 0);
        $this->post(route('admin.users.update-tier', $user), ['role' => 'admin'])->assertSessionHas('error');
        $this->assertSame('guest', $user->fresh()->role);
        $this->actingAs($admin)->get(route('admin.referrals.index'))->assertOk()->assertSee('Asha Mehta')->assertSee('+919876543210');
        $this->post(route('admin.referrals.review', $user), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame($admin->id, $user->fresh()->referral_reviewed_by);
        $this->assertNull($user->fresh()->trial_ends_at);
        $this->travel(8)->days();
        $this->actingAs($user->fresh())->get(route('referral.status'))->assertRedirect(route('pricing.index'));
        $this->assertTrue($user->fresh()->trial_ends_at->isSameSecond(now()->addDays(7)));
        $this->get(route('pricing.checkout', ['tier' => 'PRO']))->assertOk();
        $this->travel(1)->days();
        $this->get(route('pricing.index'))->assertOk();
        $this->assertTrue($user->fresh()->trial_ends_at->isSameSecond(now()->addDays(6)));
    }

    public function test_password_registration_requires_email_verification_and_declined_users_remain_blocked(): void
    {
        Mail::fake();
        $this->post(route('register.post'), [
            'method' => 'password', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password',
        ] + self::DETAILS + self::REFERRAL)->assertRedirect(route('email.verify'));
        $this->get(route('email.verify'))->assertOk()->assertDontSee('Skip for now')->assertDontSee('terms-consent');
        $user = User::where('email', self::DETAILS['email'])->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.referrals.review', $user), ['decision' => 'approved'])->assertSessionHas('error');
        $this->actingAs($user)->post(route('email.confirm'), ['code' => $this->code()])->assertRedirect(route('referral.status'));
        $this->post(route('logout'));
        $this->withSession(['url.intended' => route('pricing.checkout')])
            ->post(route('login.post'), ['email' => $user->email, 'password' => 'a-long-password'])
            ->assertRedirect(route('referral.status'))->assertSessionMissing('url.intended');
        $this->assertNull($user->fresh()->trial_ends_at);
        $this->actingAs($admin)->post(route('admin.referrals.review', $user), ['decision' => 'rejected'])->assertRedirect();
        $this->put(route('admin.referrals.mode'), ['mode' => 'public'])->assertRedirect();
        $this->actingAs($user->fresh())->get(route('referral.status'))->assertOk()->assertSee('Application declined');
        $this->postJson(route('payment.order'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.referrals.review', $user), ['decision' => 'reopen'])->assertRedirect();
        $this->assertSame('pending', $user->fresh()->referral_status);
    }

    public function test_google_signup_needs_a_referral_and_launch_releases_the_waiting_account(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'g-beta', 'name' => 'Maya', 'email' => self::DETAILS['email'], 'user' => ['email_verified' => true],
        ]));
        $this->get(route('auth.google.callback'))->assertRedirect(route('referral.status'));
        $this->get(route('referral.status'))->assertOk()->assertSee('Complete your application');
        $this->post(route('referral.submit'), self::REFERRAL)->assertRedirect(route('referral.status'));
        $this->post(route('referral.submit'), self::REFERRAL)->assertForbidden();
        $user = User::where('email', self::DETAILS['email'])->firstOrFail();
        $this->assertSame('pending', $user->referral_status);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->put(route('admin.referrals.mode'), ['mode' => 'public'])->assertRedirect();
        $this->actingAs($user)->get(route('pricing.index'))->assertOk();
        $this->assertTrue($user->fresh()->isTrialActive());
        $this->actingAs($admin)->put(route('admin.referrals.mode'), ['mode' => 'beta'])->assertRedirect();
        $this->actingAs($user->fresh())->get(route('pricing.index'))->assertOk();
    }

    public function test_existing_members_keep_access_but_cannot_review_or_change_launch_mode(): void
    {
        $user = User::factory()->subscribed('PRO')->create();
        $this->actingAs($user)->get(route('profile'))->assertOk();
        $this->get(route('admin.referrals.index'))->assertRedirect(route('dashboard'));
        $this->put(route('admin.referrals.mode'), ['mode' => 'public'])->assertRedirect(route('dashboard'));
        $this->post(route('admin.referrals.review', $user), ['decision' => 'approved'])->assertRedirect(route('dashboard'));
        $this->assertNull(AppSetting::get(ReferralAccess::MODE));
        $this->assertNull($user->fresh()->referral_status);
    }

    public function test_beta_email_code_signup_is_visible_to_admin_before_verification_and_can_resume_by_email_login(): void
    {
        Mail::fake();
        $this->post(route('register.post'), ['method' => 'email'] + self::DETAILS + self::REFERRAL)
            ->assertRedirect(route('email.verify'))
            ->assertSessionHas('success');

        $user = User::where('email', self::DETAILS['email'])->firstOrFail();
        $this->assertSame('pending', $user->referral_status);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->trial_ends_at);
        $this->get(route('email.verify'))->assertOk()->assertSee('Your referral request is saved');

        // Applicant drops their browser session before entering the code.
        $this->post(route('logout'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.referrals.index'))
            ->assertOk()
            ->assertSee('Maya Shah')
            ->assertSee('Asha Mehta')
            ->assertSee('Awaiting verification')
            ->assertSee('Waiting for email/mobile verification');
        $this->post(route('admin.referrals.review', $user), ['decision' => 'approved'])->assertSessionHas('error');

        // Later, applicant returns via Sign in -> Email code, verifies their email, and lands in review queue.
        $this->post(route('logout'));
        $this->travel(1)->minute();
        $this->post(route('login.code.send'), ['channel' => 'email', 'destination' => $user->email])
            ->assertRedirect(route('login.code'));
        $loginCode = Mail::sent(OtpCodeMail::class)->last()->code;
        $this->post(route('login.code.verify'), ['code' => $loginCode])->assertRedirect(route('referral.status'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($user->fresh()->trial_ends_at);
        $this->actingAs($admin)->post(route('admin.referrals.review', $user), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $user->fresh()->referral_status);
    }

    public function test_beta_email_code_signup_keeps_the_referral_when_email_sending_fails(): void
    {
        $this->mock(OtpService::class)
            ->shouldReceive('issue')
            ->once()
            ->andThrow(new RuntimeException('SMTP unavailable'));

        $this->post(route('register.post'), ['method' => 'email'] + self::DETAILS + self::REFERRAL)
            ->assertRedirect(route('email.verify'))
            ->assertSessionHas('error');

        $user = User::where('email', self::DETAILS['email'])->firstOrFail();
        $this->assertSame('pending', $user->referral_status);
        $this->assertSame('Asha Mehta', $user->referral_name);
        $this->assertSame('+919876543210', $user->referral_phone);
        $this->assertNull($user->email_verified_at);
    }

    public function test_a_missing_referral_migration_keeps_admin_access_and_prevents_incomplete_signups(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $migration = '2026_12_25_152115_add_referral_review_to_users_table';
        (require database_path("migrations/{$migration}.php"))->down();
        DB::table('migrations')->where('migration', $migration)->delete();

        $this->actingAs($admin)->get(route('admin.dashboard', ['status' => 'EXPIRED']))
            ->assertOk()->assertSee('Database update needed')->assertSee('referral_status')
            ->assertSee($migration)->assertDontSee('pending</span>', false);
        $this->get(route('admin.referrals.index'))->assertRedirect(route('admin.dashboard'));
        $this->put(route('admin.referrals.mode'), ['mode' => 'public'])->assertStatus(503);
        $this->post(route('logout'));

        Mail::fake();
        $this->post(route('register.post'), ['method' => 'email'] + self::DETAILS + self::REFERRAL)->assertStatus(503);
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('users', ['email' => self::DETAILS['email']]);
    }

    private function code(): string
    {
        Mail::assertSent(OtpCodeMail::class);

        return Mail::sent(OtpCodeMail::class)->first()->code;
    }
}
