<?php

namespace ESolution\Laravel2FA;

use ElgiborSolution\Support\Config\LegacyConfig;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Mail;
use ESolution\Laravel2FA\Services\TwoFAService;

class Laravel2FAServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/2fa.php', '2fa');
        // Only this install command (and laravel-support's maintenance commands) may run with legacy config.
        LegacyConfig::installCommand('2fa', '2fa:install');

        $this->app->singleton(TwoFAService::class, function ($app) {
            return new TwoFAService(config('2fa'));
        });

        // Fallback senders (email provided; sms/whatsapp null by default)
        $this->app->singleton('2fa.sender.email', function ($app) {
            return function(string $to, string $message, array $context = []) {
                Mail::raw($message, function($m) use ($to, $context) {
                    $m->to($to)->subject($context['subject'] ?? 'Your 2FA Code');
                });
            };
        });
        // These should be bound by the host app (examples in README)
        $this->app->singleton('2fa.sender.sms', fn($app) => null);
        $this->app->singleton('2fa.sender.whatsapp', fn($app) => null);
    }

    public function boot(): void
    {
        // Routes. A config cached under 2.2 has no `routes` key (2fa had no route config): use the defaults.
        // An existing `routes` array without `prefix` stays strict (PackageRoutes raises).
        if (! is_array(config('2fa.routes'))) {
            config(['2fa.routes' => ['enabled' => true, 'prefix' => '2fa', 'middleware' => ['web', 'auth']]]);
        }
        $this->loadRoutesFrom(__DIR__.'/routes/2fa.php');

        // Migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Config publish
        $this->publishes([__DIR__.'/../config/2fa.php' => config_path('2fa.php')], '2fa-config');
        $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], '2fa-migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\InstallCommand::class]);
        }
    }
}
