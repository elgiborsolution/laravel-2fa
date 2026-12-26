<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Tests\TestCase;
use ESolution\Laravel2FA\Tests\TestUser;

class ThrottleResponseTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('2fa.ip_rate_limit.max_per_minute', 1);
    }

    public function test_429_keeps_laravels_body_off_and_becomes_the_envelope_on(): void
    {
        $this->actingAs(TestUser::create(['name' => 'u', 'email' => 'o@example.com', 'password' => 'x']));
        $this->postJson('2fa/validate', ['code' => '1'])->assertOk();

        $off = $this->postJson('2fa/validate', ['code' => '1'])->assertStatus(429)->assertHeader('Retry-After');
        // Laravel's default exception JSON (pretty-printed), as in 2.2.
        $this->assertSame(json_encode(['message' => 'Too Many Attempts.'], JSON_PRETTY_PRINT), $off->getContent());

        config(['elgibor.responses.envelope' => true]);
        $this->postJson('2fa/validate', ['code' => '1'])->assertStatus(429)->assertHeader('Retry-After')
            ->assertExactJson(['status' => 429, 'message' => 'Too Many Attempts.', 'data' => null, 'errors' => null]);
    }
}
