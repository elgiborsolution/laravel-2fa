<?php

namespace ESolution\Laravel2FA\Tests\Feature;

use ESolution\Laravel2FA\Helpers\Base32;
use ESolution\Laravel2FA\Helpers\TOTP;
use ESolution\Laravel2FA\Models\TwoFACode;
use ESolution\Laravel2FA\Models\TwoFASetting;
use ESolution\Laravel2FA\Services\TwoFAService;
use ESolution\Laravel2FA\Tests\TestCase;
use ESolution\Laravel2FA\Tests\TestUser;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class TwoFASecurityTest extends TestCase
{
    private function user(): TestUser
    {
        return TestUser::create(['name' => 'u', 'email' => 'owner@example.com', 'password' => 'x']);
    }

    public function test_code_is_sent_to_address_on_file_not_request_destination(): void
    {
        $this->actingAs($this->user())
            ->postJson('2fa/create', ['channel' => 'email', 'destination' => 'attacker@evil.test'])
            ->assertOk();

        $this->assertSame('owner@example.com', end($this->sent)['to']);
    }

    public function test_create_fails_when_no_destination_on_file(): void
    {
        config(['2fa.destinations.email' => 'missing_attribute']);

        $this->actingAs($this->user())->postJson('2fa/create', ['channel' => 'email'])->assertStatus(422);
        $this->assertSame([], $this->sent);
    }

    public function test_wrong_guesses_burn_the_current_code(): void
    {
        $user = $this->user();
        $svc = app(TwoFAService::class);
        $svc->createSelfGenerated($user->id, 'email', $user->email, 'login');
        $code = $this->lastCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($svc->validate($user->id, $wrong, 'login'));
        }

        // clear the account lock: the code itself must be burned
        TwoFASetting::where('user_id', (string) $user->id)->update(['locked_until' => null]);
        $this->assertFalse($svc->validate($user->id, $code, 'login'));
    }

    public function test_concurrent_guesses_cannot_exceed_or_reset_the_attempt_limit(): void
    {
        $user = $this->user();
        $svc = app(TwoFAService::class);
        $svc->createSelfGenerated($user->id, 'email', $user->email, 'login');
        $code = $this->lastCode();

        // Concurrent requests use up every attempt after this one has read the code row.
        TwoFACode::retrieved(function (TwoFACode $row) {
            TwoFACode::whereKey($row->id)->update(['attempts' => $row->max_attempts]);
        });

        $this->assertFalse($svc->validate($user->id, $code, 'login'));
        $row = TwoFACode::where('user_id', (string) $user->id)->first();
        $this->assertSame(5, (int) $row->attempts, 'count not overwritten by a stale save');
        $this->assertNull($row->used_at);
    }

    public function test_double_submit_of_correct_code_succeeds_once_without_locking(): void
    {
        $user = $this->user();
        $svc = app(TwoFAService::class);
        $svc->createSelfGenerated($user->id, 'email', $user->email, 'login');
        $code = $this->lastCode();

        // A concurrent request marks the code used after this one has read it.
        TwoFACode::retrieved(function (TwoFACode $row) {
            TwoFACode::whereKey($row->id)->update(['used_at' => now()]);
        });

        $this->assertFalse($svc->validate($user->id, $code, 'login'));
        $this->assertNull(TwoFASetting::where('user_id', (string) $user->id)->value('locked_until'));
    }

    public function test_purpose_must_match(): void
    {
        $user = $this->user();
        $svc = app(TwoFAService::class);
        $svc->createSelfGenerated($user->id, 'email', $user->email, 'login');
        $code = $this->lastCode();

        $this->assertFalse($svc->validate($user->id, $code, 'withdrawal'));
        $this->assertTrue($svc->validate($user->id, $code, 'login'));
        $this->assertFalse($svc->validate($user->id, $code, 'login'), 'single use');
    }

    public function test_new_code_expires_previous_one(): void
    {
        $user = $this->user();
        $svc = app(TwoFAService::class);
        $svc->createSelfGenerated($user->id, 'email', $user->email);
        $first = $this->lastCode();
        $svc->createSelfGenerated($user->id, 'email', $user->email);
        $second = $this->lastCode();

        if ($first !== $second) {
            $this->assertFalse($svc->validate($user->id, $first));
        }
        $this->assertTrue($svc->validate($user->id, $second));
    }

    private function enableTotp(TestUser $user): string
    {
        $secret = $this->actingAs($user)->postJson('2fa/init-totp')->assertOk()->json('secret');
        // confirm with the previous step's code so the current step is still unused
        $prev = TOTP::at($secret, intdiv(time(), 30) - 1);
        $this->actingAs($user)->postJson('2fa/confirm-totp', ['code' => $prev])->assertJson(['success' => true]);

        return $secret;
    }

    public function test_totp_works_and_cannot_be_replayed(): void
    {
        $user = $this->user();
        $secret = $this->enableTotp($user);
        $svc = app(TwoFAService::class);

        $now = TOTP::now($secret);
        $this->assertTrue($svc->validate($user->id, $now));
        $this->assertFalse($svc->validate($user->id, $now), 'replay rejected');
    }

    public function test_disable_requires_valid_code_when_enabled(): void
    {
        $user = $this->user();
        $secret = $this->enableTotp($user);

        $this->actingAs($user)->postJson('2fa/disable')->assertStatus(422);
        $this->actingAs($user)->postJson('2fa/disable', ['code' => '000000'])->assertStatus(422);
        $this->assertTrue((bool) TwoFASetting::where('user_id', (string) $user->id)->value('enabled'));

        $this->actingAs($user)->postJson('2fa/disable', ['code' => TOTP::now($secret)])->assertOk();
        $this->assertFalse((bool) TwoFASetting::where('user_id', (string) $user->id)->value('enabled'));
    }

    public function test_reenroll_requires_valid_code_when_enabled(): void
    {
        $user = $this->user();
        $this->enableTotp($user);

        $this->actingAs($user)->postJson('2fa/init-totp')->assertStatus(422);
        $this->assertTrue((bool) TwoFASetting::where('user_id', (string) $user->id)->value('enabled'));
    }

    public function test_reenroll_keeps_2fa_on_until_confirmed(): void
    {
        $user = $this->user();
        $old = $this->enableTotp($user);

        $new = $this->actingAs($user)->postJson('2fa/init-totp', ['code' => TOTP::now($old)])->assertOk()->json('secret');
        $setting = TwoFASetting::where('user_id', (string) $user->id)->first();
        $this->assertTrue($setting->enabled, 'still enabled while re-enrolling');
        $this->assertSame($old, $setting->totp_secret);

        $this->actingAs($user)->postJson('2fa/confirm-totp', ['code' => TOTP::now($new)])->assertJson(['success' => true]);
        $this->assertSame($new, TwoFASetting::where('user_id', (string) $user->id)->value('totp_secret'));
    }

    public function test_confirm_without_pending_enrollment_fails(): void
    {
        $user = $this->user();
        $secret = $this->enableTotp($user);

        $this->actingAs($user)->postJson('2fa/confirm-totp', ['code' => TOTP::now($secret)])->assertJson(['success' => false]);
    }

    public function test_totp_not_accepted_for_non_login_purpose(): void
    {
        $user = $this->user();
        $secret = $this->enableTotp($user);

        $this->assertFalse(app(TwoFAService::class)->validate($user->id, TOTP::now($secret), 'verify-phone'));
    }

    public function test_totp_secret_is_encrypted_at_rest(): void
    {
        $user = $this->user();
        $secret = $this->enableTotp($user);

        $raw = DB::table('two_fa_settings')->where('user_id', (string) $user->id)->value('totp_secret');
        $this->assertNotSame($secret, $raw);
        $this->assertSame($secret, Crypt::decryptString($raw));
        $this->assertSame($secret, TwoFASetting::where('user_id', (string) $user->id)->first()->totp_secret);
    }

    public function test_rewrap_migration_encrypts_plaintext_secrets_idempotently(): void
    {
        DB::table('two_fa_settings')->insert([
            ['user_id' => '1', 'totp_secret' => 'PLAINSECRET', 'totp_pending_secret' => 'PLAINPENDING'],
            ['user_id' => '2', 'totp_secret' => Crypt::encryptString('ALREADYENC'), 'totp_pending_secret' => null],
        ]);
        $migration = require __DIR__.'/../../database/migrations/2026_12_26_000000_encrypt_totp_secrets_in_two_fa_settings_table.php';

        $migration->up();
        $migration->up(); // second run must not double-encrypt

        $one = TwoFASetting::where('user_id', '1')->first();
        $this->assertSame('PLAINSECRET', $one->totp_secret);
        $this->assertSame('PLAINPENDING', $one->totp_pending_secret);
        $this->assertSame('ALREADYENC', TwoFASetting::where('user_id', '2')->first()->totp_secret);
        $this->assertNull(TwoFASetting::where('user_id', '2')->first()->totp_pending_secret);
        $this->assertNotSame('PLAINSECRET', DB::table('two_fa_settings')->where('user_id', '1')->value('totp_secret'));
    }

    public function test_totp_code_accepted_only_once_under_concurrency(): void
    {
        $user = $this->user();
        $secret = $this->enableTotp($user);
        $svc = app(TwoFAService::class);
        $now = TOTP::now($secret);

        // Another request accepts the same code between our read and our write.
        $raced = false;
        TwoFASetting::retrieved(function () use (&$raced, $user) {
            if ($raced) return;
            $raced = true;
            DB::table('two_fa_settings')->where('user_id', (string) $user->id)
                ->update(['totp_last_counter' => intdiv(time(), 30)]);
        });

        $this->assertFalse($svc->validate($user->id, $now), 'code already accepted by the concurrent request');
    }

    public function test_concurrent_otp_requests_send_only_once(): void
    {
        config(['2fa.cooldown_seconds_between_requests' => 30]);
        $user = $this->user();
        $svc = app(TwoFAService::class);

        // A second request arrives while the first is still creating its code.
        $nested = null;
        TwoFACode::creating(function () use (&$nested, $svc, $user) {
            if ($nested !== null) return;
            $nested = 'sent';
            try {
                $svc->createSelfGenerated($user->id, 'email', $user->email);
            } catch (\RuntimeException $e) {
                $nested = 'blocked';
            }
        });

        $svc->createSelfGenerated($user->id, 'email', $user->email);

        $this->assertSame('blocked', $nested);
        $this->assertCount(1, $this->sent);
        $this->expectException(\RuntimeException::class);
        $svc->createSelfGenerated($user->id, 'email', $user->email);
    }

    public function test_base32_roundtrip(): void
    {
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Base32::decode(Base32::encode($bytes)));
    }
}
