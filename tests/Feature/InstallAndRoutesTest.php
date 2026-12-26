<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

class InstallAndRoutesTest extends TestCase
{
    public function test_install_is_idempotent_and_force_overwrites(): void
    {
        $target = config_path('2fa.php');
        File::delete($target);

        try {
            $this->artisan('2fa:install')->expectsOutputToContain('2fa.sender.sms')->assertSuccessful();
            $this->assertFileExists($target);

            file_put_contents($target, "<?php return ['edited' => true];\n");
            $this->artisan('2fa:install')->assertSuccessful();
            $this->assertStringContainsString('edited', (string) file_get_contents($target));

            $this->artisan('2fa:install', ['--force' => true])->assertSuccessful();
            $this->assertStringNotContainsString('edited', (string) file_get_contents($target));
        } finally {
            File::delete($target);
        }
    }

    public function test_default_routes_keep_the_2_2_urls_names_and_middleware(): void
    {
        $route = Route::getRoutes()->getByName('2fa.validate');

        $this->assertSame('2fa/validate', $route->uri());
        $this->assertSame(['web', 'auth', 'throttle:10,1'], $route->gatherMiddleware());
    }
}
