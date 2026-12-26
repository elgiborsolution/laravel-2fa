<?php

namespace ESolution\Laravel2FA\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use ESolution\Laravel2FA\Models\TwoFACode;
use ESolution\Laravel2FA\Models\TwoFASetting;
use ESolution\Laravel2FA\Models\TwoFALog;
use ESolution\Laravel2FA\Helpers\Base32;
use ESolution\Laravel2FA\Helpers\TOTP;

class TwoFAService
{
    protected array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    protected function codeHash(string $code): string
    {
        $key = config('app.key');
        return hash_hmac('sha256', $code, $key);
    }

    protected function randomNumeric(int $length): string
    {
        $min = 10 ** ($length - 1);
        $max = (10 ** $length) - 1;
        return (string) random_int($min, $max);
    }

    protected function logEvent($userId, string $event, array $meta = []): void
    {
        TwoFALog::create([
            'user_id' => (string)$userId,
            'event' => $event,
            'ip' => request()->ip(),
            'user_agent' => substr((string)request()->userAgent(), 0, 255),
            'meta' => $meta,
        ]);
    }

    public function isEnabled($userId): bool
    {
        return (bool) TwoFASetting::where('user_id', (string)$userId)->value('enabled');
    }

    public function initTotp($userId, ?string $label = null): array
    {
        $secret = Base32::randomSecret(20);
        $issuer = $this->config['issuer'] ?? 'Laravel';
        $label = $label ?: ('user-'.$userId);
        $uri = TOTP::otpauthUri($secret, $label, $issuer);
        // Stage the new secret; the active one (and enabled flag) stay until confirmTotp succeeds.
        TwoFASetting::updateOrCreate(['user_id' => (string)$userId], [
            'totp_pending_secret' => $secret,
        ]);
        $this->logEvent($userId, 'init_totp', ['label' => $label]);
        return ['secret' => $secret, 'otpauth_uri' => $uri];
    }

    public function confirmTotp($userId, string $code): bool
    {
        $setting = TwoFASetting::where('user_id', (string)$userId)->first();
        // pending secret; or a pre-upgrade enrollment that was never confirmed
        $secret = $setting?->totp_pending_secret ?: (($setting && !$setting->enabled) ? $setting->totp_secret : null);
        if (!$secret) return false;
        $counter = TOTP::match($secret, $code, 6, 30, 'sha1', $this->config['totp_drift'] ?? 30);
        if ($counter !== null) {
            $setting->enabled = true;
            $setting->method = 'totp';
            $setting->totp_secret = $secret;
            $setting->totp_pending_secret = null;
            $setting->totp_last_counter = $counter;
            $setting->save();
            $this->logEvent($userId, 'confirm_totp_success');
            return true;
        }
        $this->logEvent($userId, 'confirm_totp_failed');
        $this->handleFailedAttempt($userId);
        return false;
    }

    public function disable($userId): void
    {
        TwoFASetting::where('user_id', (string)$userId)->update([
            'enabled' => false, 'method' => null
        ]);
        $this->logEvent($userId, '2fa_disabled');
    }

    public function createSelfGenerated($userId, string $channel, string $destination, ?string $purpose = null): array
    {
        $length = $this->config['code_length'] ?? 6;
        $ttl = (int)($this->config['self_generated_ttl'] ?? 300);
        $cooldown = (int)($this->config['cooldown_seconds_between_requests'] ?? 30);

        // Cooldown: Cache::add is atomic, so concurrent requests can't both pass and send.
        if ($cooldown > 0 && !Cache::add('2fa:send-cooldown:'.$userId, true, $cooldown)) {
            throw new \RuntimeException('Too many requests. Please wait a moment.');
        }

        // Generate unique active code
        $code = $this->randomNumeric($length);
        $exists = TwoFACode::whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where(function($q) use ($code) {
                $q->where('code_plain', $code)->orWhere('code_hash', $this->codeHash($code));
            })->exists();
        if ($exists) {
            // regenerate once
            $code = $this->randomNumeric($length);
        }

        // Only the newest code is valid, so attempts can't be spread across several live codes.
        TwoFACode::where('user_id', (string)$userId)->where('purpose', $purpose)
            ->whereNull('used_at')->where('expires_at', '>', now())
            ->update(['expires_at' => now()]);

        $record = new TwoFACode();
        $record->user_id = (string)$userId;
        $record->purpose = $purpose;
        $record->channel = $channel;
        $record->destination = $destination;
        $record->attempts = 0;
        $record->max_attempts = (int)($this->config['max_attempts'] ?? 5);
        $record->expires_at = now()->addSeconds($ttl);
        $record->ip = request()->ip();
        $record->user_agent = substr((string)request()->userAgent(), 0, 255);
        if (($this->config['hash_codes'] ?? true) === true) {
            $record->code_hash = $this->codeHash($code);
        } else {
            $record->code_plain = $code;
        }
        $record->save();

        // Send via channel
        $context = ['subject' => 'Your 2FA Code', 'purpose' => $purpose, 'ttl' => $ttl, 'code' => $code];

        $message = "Your verification code is {$code}. It will expire in {$ttl} seconds.";
        $this->sendMessage($channel, $destination, $message, $context);

        $this->logEvent($userId, 'self_code_created', ['channel' => $channel, 'purpose' => $purpose]);
        return ['id' => $record->id, 'expires_at' => $record->expires_at, 'ttl' => $ttl];
    }

    protected function sendMessage(string $channel, string $to, string $message, array $context = []): void
    {
        $binding = match ($channel) {
            'email' => '2fa.sender.email',
            'sms' => '2fa.sender.sms',
            'whatsapp' => '2fa.sender.whatsapp',
            default => null
        };
        if (!$binding) throw new \RuntimeException('Invalid channel');
        $sender = App::make($binding);
        if (!is_callable($sender)) {
            throw new \RuntimeException("Sender for channel {$channel} is not configured.");
        }
        $sender($to, $message, $context);
    }

    public function validate($userId, string $code, ?string $purpose = null): bool
    {
        $setting = TwoFASetting::where('user_id', (string)$userId)->first();
        if ($setting && $setting->locked_until && now()->lessThan($setting->locked_until)) {
            $this->logEvent($userId, 'validate_locked');
            return false;
        }

        // TOTP proves "the account owner", so it is accepted only for login-type
        // checks. Other purposes (e.g. verifying a new phone) need the sent code.
        if (($purpose === null || $purpose === 'login') && $setting && $setting->enabled && $setting->method === 'totp' && $setting->totp_secret) {
            $counter = TOTP::match($setting->totp_secret, $code, 6, 30, 'sha1', $this->config['totp_drift'] ?? 30);
            // Accept a time-step once: the conditional UPDATE lets only one concurrent request win,
            // and rejects replay of an already-accepted (or older) step.
            $ok = $counter !== null && TwoFASetting::whereKey($setting->getKey())
                ->where(fn ($q) => $q->whereNull('totp_last_counter')->orWhere('totp_last_counter', '<', $counter))
                ->update(['totp_last_counter' => $counter]) === 1;
            $this->logEvent($userId, $ok ? 'totp_validate_success' : 'totp_validate_failed');
            if (!$ok) $this->handleFailedAttempt($userId);
            return $ok;
        }

        // Self-generated
        // Look up the user's current code (not by the submitted value) so every
        // wrong guess counts against that code's max_attempts.
        $record = TwoFACode::where('user_id', (string)$userId)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->orderByDesc('id')->first();

        if (!$record) {
            $this->logEvent($userId, 'validate_failed_no_active_code');
            $this->handleFailedAttempt($userId);
            return false;
        }

        if (now()->greaterThan($record->expires_at)) {
            $this->logEvent($userId, 'validate_failed_expired');
            $this->handleFailedAttempt($userId);
            return false;
        }

        // Claim one attempt atomically before comparing, so concurrent guesses
        // can't exceed max_attempts or overwrite each other's count.
        $claimed = TwoFACode::whereKey($record->id)->whereNull('used_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->increment('attempts');

        if (!$claimed) {
            // Used meanwhile (e.g. a double submit): just fail, don't lock the owner out.
            if (TwoFACode::whereKey($record->id)->whereNotNull('used_at')->exists()) {
                return false;
            }
            $this->logEvent($userId, 'validate_failed_max_attempts');
            $this->lockUser($userId);
            return false;
        }

        $match = ($record->code_plain && hash_equals($record->code_plain, $code))
              || ($record->code_hash && hash_equals($record->code_hash, $this->codeHash($code)));

        // Single use: only one concurrent request can mark the code used.
        if ($match && TwoFACode::whereKey($record->id)->whereNull('used_at')->update(['used_at' => now()])) {
            $this->logEvent($userId, 'self_code_validate_success');
            return true;
        }

        $this->logEvent($userId, 'self_code_validate_failed');
        if ((int) TwoFACode::whereKey($record->id)->value('attempts') >= $record->max_attempts) {
            $this->lockUser($userId);
        }
        return false;
    }

    protected function handleFailedAttempt($userId): void
    {
        $setting = TwoFASetting::firstOrCreate(['user_id' => (string)$userId], []);
        $recentFails = TwoFALog::where('user_id', (string)$userId)
            ->where('event', 'like', '%failed%')
            ->where('created_at', '>', now()->subMinutes(10))
            ->count();
        if ($recentFails >= ($this->config['max_attempts'] ?? 5)) {
            $this->lockUser($userId);
        }
    }

    protected function lockUser($userId): void
    {
        $minutes = (int)($this->config['lock_minutes_after_max'] ?? 15);
        TwoFASetting::updateOrCreate(['user_id' => (string)$userId], [
            'locked_until' => now()->addMinutes($minutes),
        ]);
        $this->logEvent($userId, 'user_locked', ['minutes' => $minutes]);
    }
}
