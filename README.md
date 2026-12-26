# elgibor-solution/laravel-2fa

Two-Factor Authentication package for Laravel that supports:
- **Google Authenticator (TOTP)**
- **Self-generated one-time codes** with configurable expiry
- **Delivery via Email (built-in), SMS, or WhatsApp** (user-provided callbacks)
- Built-in **fraud protection**: attempt limits, cooldowns, per-user lock

## Requirements
- PHP 8.3+
- Laravel 12 or 13

## Installation

```bash
composer require elgibor-solution/laravel-2fa
```

Publish config and (optionally) migrations:

```bash
php artisan vendor:publish --provider="ESolution\Laravel2FA\Laravel2FAServiceProvider" --tag=2fa-config
php artisan vendor:publish --provider="ESolution\Laravel2FA\Laravel2FAServiceProvider" --tag=2fa-migrations
php artisan migrate
```

## Configuration

`config/2fa.php`

- `channels.email/sms/whatsapp` — enable built-in email sender; provide SMS/WhatsApp callbacks.
- `self_generated_ttl` — expiry (seconds) for self-generated codes.
- `code_length` — digits for self-generated codes.
- `max_attempts`, `lock_minutes_after_max` — fraud control.
- `cooldown_seconds_between_requests` — min time between code requests.
- `totp_drift` — allowed time drift for TOTP.
- `issuer` — shown in Google Authenticator.
- `tables` — override table names if needed.

### Binding SMS / WhatsApp senders

In `AppServiceProvider@boot()` or any service provider:

```php
use Illuminate\Support\Facades\App;

// SMS
App::singleton('2fa.sender.sms', function () {
    return function (string $to, string $message, array $context = []) {
        // Integrate your SMS gateway here
        // Example: Sms::to($to)->send($message);
    };
});

// WhatsApp
App::singleton('2fa.sender.whatsapp', function () {
    return function (string $to, string $message, array $context = []) {
        // Integrate your WhatsApp provider here
        // Example: WhatsApp::sendText($to, $message);
    };
});
```

Email is supported out of the box via `Mail::raw()`.

## Routes

These routes are auto-registered under `/2fa` with `web,auth` middleware and a
per-minute throttle per user (`ip_rate_limit.max_per_minute`, default 10).

- `POST /2fa/init-totp` → Start TOTP setup. Returns `{ secret, otpauth_uri }`. If 2FA is already enabled, body must include a valid `code`. The new secret is only staged: the current one stays active until `/confirm-totp` succeeds.
- `POST /2fa/confirm-totp` → Enable TOTP (body: `code`).
- `POST /2fa/disable` → Disable 2FA for the authenticated user (body: `code`, required while 2FA is enabled).
- `POST /2fa/create` → Generate self code and send it to the user's own email/phone (body: `channel, purpose?`). The destination comes from the user attribute in `config('2fa.destinations')`; any `destination` sent in the request is ignored.
- `POST /2fa/validate` → Validate any code (body: `code, purpose?`). `purpose` must match the one used in `/create`.

> **Verifying a new phone number or email?** Don't use `/2fa/create` for that. Call
> `TwoFA::createSelfGenerated($user->id, 'sms', $newPhone, 'verify-phone')` from your own
> controller, after checking the user is allowed to change it.

## Using the Facade

```php
use TwoFA;

// Start TOTP enrollment
$resp = TwoFA::initTotp($user->id); // ['secret' => '...', 'otpauth_uri' => '...']

// Confirm and enable TOTP
$ok = TwoFA::confirmTotp($user->id, $request->code);

// Disable 2FA
TwoFA::disable($user->id);

// Create a self-generated code and deliver it
$res = TwoFA::createSelfGenerated($user->id, 'sms', $user->phone, 'login');

// Validate a code (works for TOTP or self-generated depending on user settings)
$isValid = TwoFA::validate($user->id, $request->code, 'login');
```

### Generating a QR Code for Google Authenticator

`initTotp()` returns an `otpauth://` URI. Render a QR code on your frontend using any QR library (e.g., JavaScript QR libraries). Users can scan that QR with Google Authenticator.

## Fraud & Security

- **Hashed codes** at rest (HMAC-SHA256 with `APP_KEY`). Set `hash_codes=false` to store plaintext (not recommended).
- **Per-code attempt limit** (config `max_attempts`). Every wrong guess counts against the user's current code; requesting a new code expires the previous one. Attempts are counted atomically in the database, so parallel guesses cannot exceed the limit, and a code can be used only once.
- **TOTP replay protection**: an accepted TOTP code (time-step) cannot be used again.
- **TOTP only for login checks**: `validate()` accepts an authenticator code only when `purpose` is `null` or `'login'`. Any other purpose (e.g. `verify-phone`) requires the code that was sent.
- **Codes go only to the destination on file** (`destinations` config), never to an address supplied by the caller.
- **Disabling or re-enrolling 2FA requires a valid code** while 2FA is enabled.
- **Cooldown** between requests (`cooldown_seconds_between_requests`).
- **Temporary account lock** after too many failures (`lock_minutes_after_max`). Lock status is tracked in `two_fa_settings.locked_until`.
- **Trade-off: lockout by an attacker.** The cooldown and the account lock are per user, not per client. Someone who can trigger code requests or submit guesses for an account (e.g. knows its password) can keep the owner from getting a fresh code for `cooldown_seconds_between_requests` (30 s) and lock 2FA for `lock_minutes_after_max` (15 min). This is the price of limiting guessing; watch `two_fa_logs` for repeated `user_locked` events and reset `locked_until` for a verified owner if needed.
- **IP & User-Agent logging** for every action in `two_fa_logs`.

> Tip: Add additional monitoring or alerts by listening to model events or querying `two_fa_logs`.

## Middleware

An optional middleware `ESolution\Laravel2FA\Http\Middleware\Enforce2FA` is included. It blocks requests if the account is currently locked. Register it in `app/Http/Kernel.php` and apply where needed.

```php
protected $routeMiddleware = [
    // ...
    'enforce2fa' => \ESolution\Laravel2FA\Http\Middleware\Enforce2FA::class,
];
```

## Upgrading

### 2.1.0

- Run `php artisan migrate`: it encrypts existing TOTP secrets with `APP_KEY`. Deploy code and migrate together; until the migration runs, users with a plain-text secret cannot verify TOTP. Rotating `APP_KEY` requires `APP_PREVIOUS_KEYS` to keep secrets readable.
- The resend cooldown now uses the cache. Use a cache store with atomic `add` (redis, memcached, database) in multi-server setups.
- Requires PHP ^8.3 and Laravel 12/13.

### 2.0.0

- Run `php artisan migrate` (adds `two_fa_settings.totp_last_counter` and `totp_pending_secret`).
- If you call `validate()` with a purpose other than `null`/`'login'` for TOTP users, they now need a sent code for it.
- Set `destinations` in `config/2fa.php` if your user model doesn't use `email` / `phone`.
- Frontends: stop sending `destination` to `/2fa/create`; send `code` to `/2fa/disable` and to `/2fa/init-totp` when re-enrolling; send the same `purpose` to `/create` and `/validate`.
- TOTP previously failed with "Class not found" (the helper classes weren't autoloadable). It works now.

## Database

- `two_fa_settings`: per-user status, method (`totp` or `self`), secret, lock.
- `two_fa_codes`: self-generated codes, expiry, attempts, delivery channel.
- `two_fa_logs`: audit log of events.

## Testing Locally

- Enable mail logging (e.g., `MAIL_MAILER=log`) to see email messages in logs.
- For SMS/WhatsApp, just bind callbacks that `Log::info()` the outbound text.

---

## Support & Hiring

Need professional help or want to move faster? **Hire the E-Solution / Elgibor team** for integration, audits, or custom features.  
📧 **info@elgibor-solution.com**

---

## Donations

If this package saves you time, consider supporting development ❤️

- **Ko‑fi**: [![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/U7U21L7D5J)

---

## License

Apache-2.0
