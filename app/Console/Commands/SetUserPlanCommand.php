<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Set a user's subscription tier and expiry by hand, for support and admin accounts. This is the clean
 * way to grant or correct a plan without touching the database directly: it keeps an admin's role,
 * sets a matching plan role for everyone else, clears any trial, and records an audit event.
 *
 *   php artisan user:set-plan admin@algodhara.com ELITE            # Elite, never expires
 *   php artisan user:set-plan jo@example.com PRO --months=12       # Pro for a year
 */
class SetUserPlanCommand extends Command
{
    protected $signature = 'user:set-plan
                            {email : The user\'s email address}
                            {tier : PRO (Stocks) or ELITE (Stocks + Mutual Funds)}
                            {--months=0 : Months until expiry; 0 means no expiry (lifetime)}
                            {--cycle=MONTHLY : Billing cycle label to store (MONTHLY or ANNUAL)}';

    protected $description = "Set a user's subscription tier, status and expiry (0 months = no expiry)";

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $tier = strtoupper((string) $this->argument('tier'));
        $cycle = strtoupper((string) $this->option('cycle'));
        $months = filter_var($this->option('months'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($months === false) {
            $this->error('Months must be a non-negative integer.');

            return self::FAILURE;
        }

        if (! array_key_exists($tier, (array) config('plans.plans'))) {
            $this->error("Unknown tier '{$tier}'. Use one of: ".implode(', ', array_keys((array) config('plans.plans'))).'.');

            return self::FAILURE;
        }
        if (! in_array($cycle, ['MONTHLY', 'ANNUAL'], true)) {
            $this->error("Unknown cycle '{$cycle}'. Use MONTHLY or ANNUAL.");

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $this->error("No user found with email '{$email}'.");

            return self::FAILURE;
        }

        $endsAt = $months > 0 ? now()->addMonthsNoOverflow($months) : null;

        $this->line("User     : {$user->name} <{$user->email}> (id {$user->id})");
        $this->line('Was      : '.($user->subscription_tier ?? '—').' / '.($user->subscription_status ?? '—').' / ends '.($user->subscription_ends_at?->toDateString() ?? 'never'));
        $this->line("Now       : {$tier} / ACTIVE / ends ".($endsAt?->toDateString() ?? 'never (lifetime)'));

        DB::transaction(function () use ($user, $tier, $cycle, $endsAt): void {
            $user->forceFill([
                // Admins keep their admin role and all-access; everyone else gets the matching plan role.
                'role' => $user->isAdmin() ? $user->role : strtolower($tier),
                'subscription_tier' => $tier,
                'subscription_status' => 'ACTIVE',
                'billing_cycle' => $cycle,
                'subscription_ends_at' => $endsAt,
                'trial_ends_at' => null,
            ])->save();

            DB::table('subscription_events')->insert([
                'user_id' => $user->id,
                'action' => 'admin_override',
                'plan_tier' => $tier,
                'billing_cycle' => $cycle,
                'ends_at' => $endsAt,
                'payment_id' => null,
                'notes' => 'Set with artisan user:set-plan'.($endsAt === null ? ' (no expiry)' : ''),
                'created_at' => now(),
            ]);
        });

        $this->info('Done. '.($user->isAdmin() ? 'Admin role and full access were kept.' : "Role set to '".strtolower($tier)."'."));

        return self::SUCCESS;
    }
}
