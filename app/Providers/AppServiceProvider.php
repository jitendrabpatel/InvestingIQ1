<?php

namespace App\Providers;

use App\Services\Auth\PasskeyLoginResponse;
use App\Services\Brokers\BrokerManager;
use App\Services\FeatureAccess;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\RazorpayGateway;
use App\Services\Settings\SystemSettings;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\TwilioSmsGateway;
use App\Support\ResilientMySqlConnector;
use Illuminate\Database\Connectors\MariaDbConnector;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        foreach (['mysql' => MySqlConnector::class, 'mariadb' => MariaDbConnector::class] as $name => $driver) {
            $this->app->scoped('db.connector.'.$name, fn (): ResilientMySqlConnector => new ResilientMySqlConnector(
                $this->app->make($driver), ! $this->app->runningInConsole(),
            ));
        }

        $this->app->singleton(FeatureAccess::class);
        $this->app->singleton(SystemSettings::class);
        // Subscription payments go through Razorpay; another gateway can be bound here instead.
        $this->app->bind(PaymentGateway::class, RazorpayGateway::class);
        $this->app->singleton(BrokerManager::class);
        $this->app->bind(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->bind(SmsGateway::class, fn (): SmsGateway => match (config('sms.driver')) {
            'twilio' => new TwilioSmsGateway((string) config('sms.twilio.sid'), (string) config('sms.twilio.token'), (string) config('sms.twilio.from')),
            default => new LogSmsGateway,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings saved in Admin > System Settings replace their .env values.
        $this->app->make(SystemSettings::class)->applyToConfig();

        // @feature('key') ... @endfeature
        // Read from config (not env) so it still works once `php artisan config:cache` has run.
        if ($proxies = (string) config('app.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        Blade::if('feature', fn (string $feature): bool => app(FeatureAccess::class)->allows($feature, auth()->user()));
    }
}
