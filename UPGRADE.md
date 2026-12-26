# Upgrade guide

## From 2.2 to 2.3

Nothing to change. Requires elgibor-solution/laravel-support ^1.0 (installed by composer), PHP ^8.3, Laravel 12 or 13.

### Config (optional)
A published `config/2fa.php` keeps working: the new `routes` key falls back to the package default.
```diff
+ 'routes' => [
+     'enabled' => true,
+     'prefix' => '2fa',
+     'middleware' => ['web', 'auth'],
+ ],
```
The throttle `throttle:<ip_rate_limit.max_per_minute>,1` is always appended in code.

### Responses (optional)
Unchanged by default. With `ELGIBOR_RESPONSE_ENVELOPE=true`:
```diff
- {"success": true}
+ {"status": 200, "message": "OK", "data": {"success": true}, "errors": null}
- {"message": "The code field is required.", "errors": {"code": ["The code field is required."]}}
+ {"status": 422, "message": "The code field is required.", "data": null, "errors": {"code": ["The code field is required."]}}
```
With the envelope on, unauthenticated requests to `/2fa/*` get a JSON 401 instead of a redirect to `login`.

### Commands
New `php artisan 2fa:install [--force]` publishes `config/2fa.php` and prints the next steps.

## 2.1.0

- Run `php artisan migrate`: it encrypts existing TOTP secrets with `APP_KEY`. Deploy code and migrate together; until the migration runs, users with a plain-text secret cannot verify TOTP. Rotating `APP_KEY` requires `APP_PREVIOUS_KEYS` to keep secrets readable.
- The resend cooldown now uses the cache. Use a cache store with atomic `add` (redis, memcached, database) in multi-server setups.
- Requires PHP ^8.3 and Laravel 12/13.

## 2.0.0

- Run `php artisan migrate` (adds `two_fa_settings.totp_last_counter` and `totp_pending_secret`).
- If you call `validate()` with a purpose other than `null`/`'login'` for TOTP users, they now need a sent code for it.
- Set `destinations` in `config/2fa.php` if your user model doesn't use `email` / `phone`.
- Frontends: stop sending `destination` to `/2fa/create`; send `code` to `/2fa/disable` and to `/2fa/init-totp` when re-enrolling; send the same `purpose` to `/create` and `/validate`.
- TOTP previously failed with "Class not found" (the helper classes weren't autoloadable). It works now.

