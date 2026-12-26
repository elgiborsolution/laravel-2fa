<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class RoutesDisabledTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('2fa.routes.enabled', false);
    }

    public function test_disabled_routes_register_nothing(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('2fa.validate'));
    }
}
