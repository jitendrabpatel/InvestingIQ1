<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SetUserPlanCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_lifetime_elite_preserves_admin_role_and_records_override(): void
    {
        $user = User::factory()->subscribed('PRO')->create(['role' => 'admin']);

        $this->artisan('user:set-plan', ['email' => $user->email, 'tier' => 'elite'])
            ->expectsOutputToContain('never (lifetime)')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'role' => 'admin', 'subscription_tier' => 'ELITE',
            'subscription_status' => 'ACTIVE', 'subscription_ends_at' => null,
        ]);
        $this->assertDatabaseCount('subscription_events', 1);
        $this->assertDatabaseHas('subscription_events', [
            'user_id' => $user->id, 'action' => 'admin_override', 'plan_tier' => 'ELITE',
            'billing_cycle' => 'MONTHLY', 'ends_at' => null, 'payment_id' => null,
        ]);
    }

    public function test_annual_plan_replaces_trial_and_expires_at_month_end(): void
    {
        $this->travelTo(now()->setDate(2028, 2, 29)->setTime(12, 0));
        $user = User::factory()->onTrial()->create();

        $this->artisan('user:set-plan', [
            'email' => $user->email, 'tier' => 'PRO', '--months' => '12', '--cycle' => 'annual',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'role' => 'pro', 'subscription_tier' => 'PRO',
            'subscription_status' => 'ACTIVE', 'billing_cycle' => 'ANNUAL',
            'subscription_ends_at' => '2029-02-28 12:00:00', 'trial_ends_at' => null,
        ]);
        $this->assertDatabaseHas('subscription_events', [
            'user_id' => $user->id, 'plan_tier' => 'PRO', 'billing_cycle' => 'ANNUAL',
            'ends_at' => '2029-02-28 12:00:00',
        ]);
    }

    #[TestWith(['tier', 'UNKNOWN', 'Unknown tier'])]
    #[TestWith(['--cycle', 'weekly', 'Unknown cycle'])]
    #[TestWith(['--months', '-1', 'Months must be'])]
    #[TestWith(['--months', 'oops', 'Months must be'])]
    #[TestWith(['email', 'missing@example.org', 'No user found'])]
    public function test_invalid_input_leaves_account_and_history_unchanged(string $key, string $value, string $message): void
    {
        $user = User::factory()->subscribed()->create();
        $before = $user->refresh()->getAttributes();

        $this->artisan('user:set-plan', ['email' => $user->email, 'tier' => 'ELITE', $key => $value])
            ->expectsOutputToContain($message)
            ->assertFailed();

        $this->assertSame($before, $user->refresh()->getAttributes());
        $this->assertDatabaseEmpty('subscription_events');
    }
}
