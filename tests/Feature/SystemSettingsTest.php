<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\SystemSettings;
use App\Services\SupportDesk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'subscription_tier' => 'ELITE', 'subscription_status' => 'ACTIVE', 'subscription_ends_at' => now()->addYear()]);
    }

    public function test_only_admins_reach_the_settings_page(): void
    {
        $this->get(route('admin.settings.index'))->assertRedirect();
        $this->actingAs(User::factory()->subscribed('ELITE')->create())->get(route('admin.settings.index'))->assertRedirect();
        $this->actingAs(User::factory()->subscribed('ELITE')->create())->put(route('admin.settings.update', 'mail'), ['host' => 'evil.test'])->assertRedirect();
        $this->assertDatabaseCount('settings', 0);

        $this->actingAs($this->admin())->get(route('admin.settings.index', ['group' => 'ai']))->assertOk()
            ->assertSeeText('System settings')->assertSeeText('Groq API key')->assertSeeText('GROQ_API_KEY')
            ->assertSee(route('admin.payments.index'));
    }

    public function test_saved_values_replace_env_and_empty_fields_go_back_to_env(): void
    {
        config(['mail.mailers.smtp.host' => 'env-host.test', 'mail.mailers.smtp.port' => 2525]);
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['host' => 'smtp.gmail.com', 'port' => '587', 'mailer' => 'smtp'])
            ->assertRedirect(route('admin.settings.index', ['group' => 'mail']));

        $this->assertSame(['smtp.gmail.com', 587], [config('mail.mailers.smtp.host'), config('mail.mailers.smtp.port')]);
        $this->assertDatabaseHas('setting_groups', ['key' => 'mail', 'name' => 'Email (SMTP)']);
        $this->assertDatabaseHas('settings', ['key' => 'host', 'value' => 'smtp.gmail.com', 'is_secret' => false, 'updated_by' => $admin->id]);

        // The next request starts from the .env config again and the saved value is laid over it.
        config(['mail.mailers.smtp.host' => 'env-host.test']);
        app(SystemSettings::class)->applyToConfig();
        $this->assertSame('smtp.gmail.com', config('mail.mailers.smtp.host'));
    }

    public function test_emptying_a_field_removes_the_saved_value(): void
    {
        config(['mail.mailers.smtp.host' => 'env-host.test']);
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['host' => 'smtp.gmail.com']);
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['host' => '']);

        $this->assertDatabaseMissing('settings', ['key' => 'host']);
        $this->assertSame('env-host.test', config('mail.mailers.smtp.host'));
    }

    public function test_secrets_are_encrypted_never_shown_and_kept_when_left_empty(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['password' => 'abcdefghijklmnop']);

        $row = Setting::query()->where('key', 'password')->firstOrFail();
        $this->assertTrue($row->is_secret);
        $this->assertNotSame('abcdefghijklmnop', $row->value);
        $this->assertSame('abcdefghijklmnop', Crypt::decryptString($row->value));
        $this->assertSame('abcdefghijklmnop', config('mail.mailers.smtp.password'));

        $this->actingAs($admin)->get(route('admin.settings.index', ['group' => 'mail']))->assertOk()
            ->assertDontSee('abcdefghijklmnop')->assertSee('••••mnop');

        // Saving the form again with the secret left empty keeps it; ticking "remove" deletes it.
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['host' => 'smtp.gmail.com', 'password' => '']);
        $this->assertSame('abcdefghijklmnop', config('mail.mailers.smtp.password'));
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['clear' => ['password']]);
        $this->assertDatabaseMissing('settings', ['key' => 'password']);
    }

    public function test_a_secret_saved_under_another_app_key_falls_back_to_env(): void
    {
        config(['services.groq.key' => 'env-groq-key']);
        $this->actingAs($this->admin())->put(route('admin.settings.update', 'ai'), ['groq_key' => 'db-groq-key']);
        Setting::query()->where('key', 'groq_key')->update(['value' => 'not-decryptable']);

        app(SystemSettings::class)->applyToConfig();

        $this->assertSame('env-groq-key', config('services.groq.key'));
    }

    public function test_invalid_values_are_refused(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['mailer' => 'sendmail', 'port' => 'abc', 'from_address' => 'nope'])
            ->assertSessionHasErrors(['mailer', 'port', 'from_address']);
        $this->actingAs($admin)->put(route('admin.settings.update', 'support'), ['notification_emails' => 'ok@example.test, broken'])
            ->assertSessionHasErrors('notification_emails');
        $this->actingAs($admin)->put(route('admin.settings.update', 'nonsense'), [])->assertNotFound();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_the_sms_switch_follows_a_saved_driver(): void
    {
        $this->assertFalse(config('sms.available'));
        $this->actingAs($this->admin())->put(route('admin.settings.update', 'sms'), ['driver' => 'twilio']);
        $this->assertTrue(config('sms.available'));
    }

    public function test_support_addresses_are_shared_with_the_support_desk(): void
    {
        config(['support.notification_emails' => ['env@example.test']]);
        $admin = $this->admin();
        $desk = app(SupportDesk::class);
        $this->assertSame(['env@example.test'], $desk->notificationEmails());

        $this->actingAs($admin)->put(route('admin.settings.update', 'support'), ['notification_emails' => 'Team@Example.test, owner@example.test']);
        $this->assertSame(['Team@Example.test', 'owner@example.test'], $desk->notificationEmails());

        $desk->setNotificationEmails(['desk@example.test'], $admin);
        $this->assertDatabaseHas('settings', ['key' => 'notification_emails', 'value' => 'desk@example.test']);
        $this->assertSame(['desk@example.test'], $desk->notificationEmails());

        $desk->setNotificationEmails([]);
        $this->assertSame(['env@example.test'], $desk->notificationEmails());
    }

    public function test_env_values_can_be_copied_into_the_database(): void
    {
        config(['mail.mailers.smtp.host' => 'smtp.gmail.com', 'services.groq.key' => 'groq-secret', 'billing.seller.gstin' => null]);
        app(SystemSettings::class)->applyToConfig();
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.update', 'mail'), ['from_name' => 'Saved Name']);

        $this->actingAs($admin)->post(route('admin.settings.import-env'))->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('settings', ['key' => 'host', 'value' => 'smtp.gmail.com']);
        $this->assertDatabaseHas('settings', ['key' => 'from_name', 'value' => 'Saved Name']);
        $this->assertDatabaseMissing('settings', ['key' => 'seller_gstin']);
        $this->assertSame('groq-secret', Crypt::decryptString(Setting::query()->where('key', 'groq_key')->value('value')));

        $this->artisan('settings:import-env')->expectsOutputToContain('Copied 0 values')->assertSuccessful();
        $this->artisan('settings:import-env', ['--group' => 'nope'])->assertFailed();
    }

    public function test_the_admin_can_send_a_test_email(): void
    {
        $admin = $this->admin();
        config(['mail.default' => 'array']);
        Mail::fake();

        $this->actingAs($admin)->post(route('admin.settings.test-mail'))->assertRedirect()->assertSessionHas('success');
    }
}
