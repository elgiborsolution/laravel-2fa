<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Helpers\TOTP;
use ESolution\Laravel2FA\Models\TwoFASetting;
use ESolution\Laravel2FA\Tests\TestCase;
use ESolution\Laravel2FA\Tests\TestUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Golden responses of every endpoint, recorded from 2.2.0 (before the envelope existed).
 * With the envelope off the package must answer byte-identically (status + raw body).
 * The random TOTP secret is replaced by SECRET before comparing.
 * Re-record only on purpose: RECORD_LEGACY=1 vendor/bin/phpunit --filter LegacyResponsesTest
 */
class LegacyResponsesTest extends TestCase
{
    public const FIXTURE = __DIR__.'/../Fixtures/legacy/responses.json';

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        // Routes are registered at boot with this throttle; the scenario sends more than 10 requests.
        $app['config']->set('2fa.ip_rate_limit.max_per_minute', 1000);
        $app['config']->set('app.debug', false);
        $app['config']->set('2fa.cooldown_seconds_between_requests', 60);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_off_mode_answers_byte_identically_to_the_legacy_release(): void
    {
        $actual = $this->scenario();

        if (env('RECORD_LEGACY')) {
            // The fixture is the 2.2 contract: never overwrite it in CI, and never let a recording run pass.
            $this->assertEmpty(env('CI'), 'RECORD_LEGACY must not be set in CI');
            @mkdir(dirname(self::FIXTURE), 0777, true);
            file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $this->markTestIncomplete('Recorded '.self::FIXTURE.'; review the diff, then rerun without RECORD_LEGACY.');
        }

        $expected = json_decode(file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys($expected), array_keys($actual), 'same cases');
        foreach ($expected as $case => $response) {
            $this->assertSame($response, $actual[$case], "legacy response changed: {$case}");
        }
    }

    /**
     * Same scenario with ELGIBOR_RESPONSE_ENVELOPE on: every response is the legacy one converted by the
     * design's mechanical rule (old success body -> data, error -> message + errors, 5xx hidden).
     */
    public function test_on_mode_converts_every_legacy_response_by_the_mechanical_rule(): void
    {
        config(['elgibor.responses.envelope' => true]);
        $legacy = json_decode(file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);

        foreach ($this->scenario() as $case => $response) {
            $this->assertSame($legacy[$case]['status'], $response['status'], "status unchanged: {$case}");
            $this->assertSame(self::envelopeOf($legacy[$case]), json_decode($response['body'], true), "envelope: {$case}");
        }
    }

    /** @param  array{status: int, body: string}  $legacy */
    private static function envelopeOf(array $legacy): array
    {
        $status = $legacy['status'];
        $old = json_decode($legacy['body'], true);

        if ($status < 300) {
            return ['status' => $status, 'message' => Response::$statusTexts[$status], 'data' => $old, 'errors' => null];
        }

        $message = $status >= 500 ? 'Server error.' : ($old['message'] ?? Response::$statusTexts[$status]);

        return ['status' => $status, 'message' => $message, 'data' => null, 'errors' => $old['errors'] ?? null];
    }

    public function test_on_mode_web_routes_answer_json_401_instead_of_redirecting(): void
    {
        Route::get('login', fn () => 'login')->name('login');
        $this->post('2fa/validate', ['code' => '123456'])->assertRedirect('login'); // off: Laravel's login redirect

        config(['elgibor.responses.envelope' => true]);
        $this->post('2fa/validate', ['code' => '123456'])
            ->assertStatus(401)->assertExactJson(['status' => 401, 'message' => 'Unauthenticated.', 'data' => null, 'errors' => null]);
    }

    public function test_on_mode_keeps_host_routes_unchanged(): void
    {
        config(['elgibor.responses.envelope' => true]);
        Route::middleware(['web', 'auth'])->post('host/secure', fn () => ['ok' => true]);

        $this->postJson('host/secure')->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
    }

    /**
     * Calls every endpoint (success and error shapes) in a fixed order with a fixed clock.
     *
     * @return array<string, array{status: int, body: string}>
     */
    protected function scenario(): array
    {
        $out = [];
        $secret = null;
        $rec = function (string $case, TestResponse $r) use (&$out, &$secret): TestResponse {
            $body = (string) $r->getContent();
            $out[$case] = ['status' => $r->getStatusCode(), 'body' => $secret ? str_replace($secret, 'SECRET', $body) : $body];

            return $r;
        };

        $rec('unauthenticated_401', $this->postJson('2fa/validate', ['code' => '123456']));

        $user = TestUser::create(['name' => 'u', 'email' => 'owner@example.com', 'password' => 'x']);
        $this->actingAs($user);

        // TOTP enrollment
        $init = $this->postJson('2fa/init-totp', ['label' => 'golden']);
        $secret = $init->json('secret') ?? $init->json('data.secret');
        $rec('init_totp_200', $init);
        $rec('confirm_totp_422', $this->postJson('2fa/confirm-totp', []));
        $rec('confirm_totp_false_200', $this->postJson('2fa/confirm-totp', ['code' => $this->wrong(TOTP::now($secret))]));
        $rec('confirm_totp_200', $this->postJson('2fa/confirm-totp', ['code' => TOTP::now($secret)]));
        $rec('init_totp_422_code_required', $this->postJson('2fa/init-totp', []));
        $rec('init_totp_422_invalid_code', $this->postJson('2fa/init-totp', ['code' => $this->wrong(TOTP::now($secret))]));

        // Validate
        $rec('validate_422', $this->postJson('2fa/validate', []));
        $rec('validate_false_200', $this->postJson('2fa/validate', ['code' => '000000', 'purpose' => 'phone']));

        // Self-generated codes
        $rec('create_200', $this->postJson('2fa/create', ['channel' => 'email', 'purpose' => 'phone']));
        $rec('create_422_channel', $this->postJson('2fa/create', ['channel' => 'pigeon']));
        $rec('validate_200', $this->postJson('2fa/validate', ['code' => $this->lastCode(), 'purpose' => 'phone']));
        config(['2fa.destinations.email' => 'missing_attribute']);
        $rec('create_422_no_destination', $this->postJson('2fa/create', ['channel' => 'email']));
        config(['2fa.destinations.email' => 'email']);
        // Cooldown (60s, set at boot) started with create_200: RuntimeException -> Laravel's 500.
        $rec('create_500_cooldown', $this->postJson('2fa/create', ['channel' => 'email', 'purpose' => 'cooldown']));

        // Disable
        $rec('disable_422_invalid_code', $this->postJson('2fa/disable', ['code' => '000000']));
        TwoFASetting::where('user_id', (string) $user->id)->update(['locked_until' => null, 'totp_last_counter' => null]);
        $rec('disable_200', $this->postJson('2fa/disable', ['code' => TOTP::now($secret)]));

        return $out;
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }
}
