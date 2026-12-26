<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Laravel2FAServiceProvider;
use ESolution\Laravel2FA\Tests\TestCase;
use Illuminate\Support\Facades\Route;

/** A config cached under 2.2 (mergeConfigFrom is skipped when cached) has no `2fa.routes` key at all. */
class CachedLegacyConfigTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $config = $app['config']->get('2fa');
        unset($config['routes']);
        $app['config']->set('2fa', $config);
    }

    public function test_missing_routes_key_registers_the_default_routes(): void
    {
        $route = Route::getRoutes()->getByName('2fa.validate');

        $this->assertSame('2fa/validate', $route->uri());
        $this->assertSame(['web', 'auth', 'throttle:10,1'], $route->gatherMiddleware());
        $this->postJson('2fa/validate', ['code' => '1'])->assertStatus(401);
    }

    public function test_missing_routes_key_does_not_throw_in_route_cache(): void
    {
        $this->app['config']->set('2fa.routes', null);
        $argv = $_SERVER['argv'] ?? null;
        $_SERVER['argv'] = ['artisan', 'route:cache'];
        try {
            (new Laravel2FAServiceProvider($this->app))->boot();
        } finally {
            $_SERVER['argv'] = $argv;
        }

        $this->assertSame('2fa', config('2fa.routes.prefix'));
    }

    public function test_routes_array_without_prefix_stays_strict(): void
    {
        $this->app['config']->set('2fa.routes', ['enabled' => true, 'middleware' => ['web']]);
        $argv = $_SERVER['argv'] ?? null;
        $_SERVER['argv'] = ['artisan', 'route:cache'];
        $this->expectException(\ElgiborSolution\Support\Exceptions\LegacyConfigException::class);
        try {
            (new Laravel2FAServiceProvider($this->app))->boot();
        } finally {
            $_SERVER['argv'] = $argv;
        }
    }

    public function test_strict_path_only_warns_in_the_declared_install_command(): void
    {
        $this->app['config']->set('2fa.routes', ['enabled' => true, 'middleware' => ['web']]);
        $boot = function (string $command): void {
            $argv = $_SERVER['argv'] ?? null;
            $_SERVER['argv'] = ['artisan', $command];
            try {
                (new Laravel2FAServiceProvider($this->app))->boot();
            } finally {
                $_SERVER['argv'] = $argv;
            }
        };

        \Illuminate\Support\Facades\Log::spy();
        $boot('2fa:install');
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once();

        foreach (['other:install', 'route:cache'] as $command) {
            try {
                $boot($command);
                $this->fail("expected LegacyConfigException in {$command}");
            } catch (\ElgiborSolution\Support\Exceptions\LegacyConfigException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
