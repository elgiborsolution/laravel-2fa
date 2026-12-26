<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class RoutesConfigTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('2fa.routes', ['enabled' => true, 'prefix' => '/auth/2fa/', 'middleware' => ['api', 'auth:api']]);
    }

    public function test_prefix_and_middleware_come_from_config_and_throttle_is_always_appended(): void
    {
        $route = Route::getRoutes()->getByName('2fa.create');

        $this->assertSame('auth/2fa/create', $route->uri());
        $this->assertSame(['api', 'auth:api', 'throttle:10,1'], $route->gatherMiddleware());
    }
}
