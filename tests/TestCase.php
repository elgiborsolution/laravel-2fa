<?php

namespace ESolution\Laravel2FA\Tests;

use ElgiborSolution\Support\SupportServiceProvider;
use ESolution\Laravel2FA\Laravel2FAServiceProvider;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Orchestra\Testbench\TestCase as BaseTestCase;

class TestCase extends BaseTestCase
{
    /** @var array<int, array{to: string, message: string}> */
    public array $sent = [];

    protected function getPackageProviders($app)
    {
        return [SupportServiceProvider::class, Laravel2FAServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('auth.providers.users.model', TestUser::class);
        $app['config']->set('2fa.cooldown_seconds_between_requests', 0);

        $test = $this;
        $app->singleton('2fa.sender.email', fn () => function (string $to, string $message) use ($test) {
            $test->sent[] = ['to' => $to, 'message' => $message];
        });
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadLaravelMigrations();
        $this->artisan('migrate', ['--path' => realpath(__DIR__.'/../database/migrations'), '--realpath' => true])->run();
    }

    protected function lastCode(): string
    {
        preg_match('/code is (\d+)/', end($this->sent)['message'], $m);

        return $m[1];
    }
}

class TestUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}
