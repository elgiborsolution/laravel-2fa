# elgibor-solution/laravel-2fa

Two-factor authentication for Laravel: authenticator-app TOTP and self-generated one-time codes delivered by email (built-in), SMS or WhatsApp (app-provided senders).

## Install

```bash
composer require elgibor-solution/laravel-2fa
php artisan 2fa:install                            # publishes config/2fa.php (idempotent, --force overwrites), prints next steps
php artisan migrate
```

- Publish tags: `2fa-config` (config/2fa.php), `2fa-migrations` (database/migrations).
- Migrations are auto-loaded (`loadMigrationsFrom`); publishing them is optional.
- Requires `APP_KEY` (codes are HMAC-hashed and TOTP secrets encrypted with it). Rotating it needs `APP_PREVIOUS_KEYS`.
- SMS/WhatsApp need a sender bound by the app (see Public API); email uses `Mail::raw()`.
- Requires elgibor-solution/laravel-support ^1.0 (routes via `PackageRoutes::api('2fa', ...)`, optional response envelope).
- Used by elgibor-solution/laravel-authentication as its default second factor (adapter lives in that package).

## Public API

- `ESolution\Laravel2FA\Services\TwoFAService` (singleton) and facade `TwoFA` (alias auto-registered):
  - `isEnabled($userId): bool`
  - `initTotp($userId, ?string $label = null): array` → `['secret', 'otpauth_uri']`; stages `totp_pending_secret`, current secret stays active.
  - `confirmTotp($userId, string $code): bool` → enables TOTP (method `totp`) with the pending secret.
  - `disable($userId): void`
  - `createSelfGenerated($userId, string $channel, string $destination, ?string $purpose = null): array` → `['id', 'expires_at', 'ttl']`; throws `RuntimeException` on cooldown or missing sender.
  - `validate($userId, string $code, ?string $purpose = null): bool` → TOTP (only for purpose null/`login`) or the user's newest sent code for that purpose.
- Senders: container bindings `2fa.sender.email`, `2fa.sender.sms`, `2fa.sender.whatsapp`, each a callable `function (string $to, string $message, array $context): void` (`$context`: `subject`, `purpose`, `ttl`, `code`). sms/whatsapp default to null.
- Middleware `Http\Middleware\Enforce2FA` (not registered by the package): aborts 423 while the user's 2FA is locked.
- Models: `TwoFASetting`, `TwoFACode`, `TwoFALog` (tables from `2fa.tables`).

OpenAPI 3.1 spec of these routes: `docs/openapi.json`.

Routes (prefix `routes.prefix` = `2fa`, middleware `routes.middleware` = `web`, `auth` + `throttle:<ip_rate_limit.max_per_minute>,1` appended in code; names `2fa.*`; marked laravel-support API routes):

| Method | Path | Ability | Purpose |
| --- | --- | --- | --- |
| POST | /2fa/init-totp | auth (valid `code` if 2FA enabled) | Start/re-enroll TOTP, returns secret + otpauth URI |
| POST | /2fa/confirm-totp | auth | Enable TOTP with `code` |
| POST | /2fa/disable | auth (valid `code` if 2FA enabled) | Disable 2FA |
| POST | /2fa/create | auth | Send a code (`channel`, `purpose?`) to the destination on file |
| POST | /2fa/validate | auth | Validate `code` (`purpose?`), returns `{success}` |

Responses: envelope off (default) = byte-identical 2.2 bodies; `ELGIBOR_RESPONSE_ENVELOPE=true` = `{status, message, data: <old body>, errors}` and envelope errors (JSON 401 instead of the `login` redirect).

## Config (`config/2fa.php`)

- `channels`: enabled flags per channel (not read by this package's code; laravel-authentication uses it to pick the login channel).
- `destinations`: user attribute holding each channel's destination (`email`, `phone`).
- `code_length`: digits of sent codes (6).
- `self_generated_ttl`: code expiry in seconds (`TWO_FA_TTL`, 300).
- `max_attempts`: wrong guesses per code, and failures per 10 min before lock (5).
- `lock_minutes_after_max`: lock duration (15).
- `ip_rate_limit.max_per_minute`: route throttle (10); `burst` is not used.
- `cooldown_seconds_between_requests`: minimum seconds between sent codes per user (30).
- `hash_codes`: store codes HMAC-hashed (true).
- `totp_drift`: allowed TOTP clock drift in seconds (30).
- `issuer`: issuer in the otpauth URI (`APP_NAME`).
- `tables`: `codes`, `settings`, `logs` table names.
- `routes`: `enabled` (true; false registers no routes), `prefix` (`2fa`), `middleware` (`['web', 'auth']`).

## Permissions

None. All routes act only on the authenticated user's own 2FA; no ability checks.

## Events

No Laravel events. Every action writes a row to `two_fa_logs` (`user_id`, `event`, `ip`, `user_agent`, `meta`), e.g. `init_totp`, `confirm_totp_success`, `self_code_created`, `self_code_validate_failed`, `totp_validate_success`, `2fa_disabled`. No webhooks.

## Testing in apps

- No fake yet. Bind `2fa.sender.email` (or sms/whatsapp) to a closure that records `$context['code']`, then submit that code (the package's own tests do this).
- Set `2fa.cooldown_seconds_between_requests` to 0 and use the `array` cache in tests.
- For TOTP, compute a code with `ESolution\Laravel2FA\Helpers\TOTP` from the secret returned by `initTotp()`.

## Invariants (do not break)

- Codes from `random_int`, stored hashed (HMAC-SHA256 with `APP_KEY`), expiring, single use, attempt-limited; attempts claimed atomically.
- Requesting a new code expires the previous live code for the same purpose.
- TOTP secrets encrypted at rest; each TOTP time-step accepted once (atomic conditional update of `totp_last_counter`).
- TOTP is accepted only for purpose null/`login`.
- `/2fa/create` sends only to the destination on file, never to a request-supplied address.
- Disabling or re-enrolling while enabled requires a valid code.
- Resend cooldown uses atomic `Cache::add`.
- Both envelope modes: off = byte-identical legacy bodies (golden fixtures `tests/Fixtures/legacy/responses.json`, never re-record to make a test pass); on = mechanical rule (old body -> `data`).
- Default routes keep URI, name and middleware (`web`, `auth`, throttle) of 2.2.
- Released migrations are immutable: schema changes go in a new, rerun-safe migration.

## Working on this repo

- `composer install`, `composer test` (PHPUnit + Orchestra Testbench; tests in `tests/Feature`, base `tests/TestCase.php`), `composer validate --strict`, `composer audit`, `composer analyse` (PHPStan level 5 + `phpstan-baseline.neon`), `vendor/bin/esol-lint readme README.md`.
- CI (`.github/workflows/ci.yml`): PHP 8.3/8.4 x Laravel 12/13; PHPStan, README lint and `openapi:check` in the 8.4/13 cell.
- `composer openapi` regenerates `docs/openapi.json` (dedoc/scramble via Testbench, `tools/openapi.php`); `composer openapi:check` fails if it is stale (CI, PHP 8.4/Laravel 13 cell). Rerun after changing routes, controllers, validation rules or models.
- CHANGELOG.md (Keep a Changelog) entry per change; SemVer; tags have no prefix (e.g. `2.1.1`). New config key/command = minor, docs-only = patch, breaking = major. Upgrade steps go in UPGRADE.md.
