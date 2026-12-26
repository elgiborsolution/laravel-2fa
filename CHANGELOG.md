# Changelog

All notable changes to this package are documented here ([Keep a Changelog](https://keepachangelog.com/en/1.1.0/), [SemVer](https://semver.org/)).

## [2.2.0] - 2026-12-26

### Added
- `docs/openapi.json`: OpenAPI 3.1 spec of the five `/2fa/*` routes, generated with dedoc/scramble (dev-only dependency, pinned `0.13.55`) via `tools/openapi.php`.
- `composer openapi` (regenerate) and `composer openapi:check` (fail on drift; runs in CI on PHP 8.4 / Laravel 13).
- PHPDoc summaries and `#[BodyParameter('code')]` attributes on `TwoFAController` for the spec (attributes are inert at runtime).

## [2.1.1] - 2026-12-26

### Added
- `AGENTS.md`, `CLAUDE.md` and `llms.txt` describing the package for developers and AI agents (docs only, no code change).

## [2.1.0] - 2026-12-26

### Security
- TOTP secrets (`totp_secret`, `totp_pending_secret`) are encrypted at rest with the app key (`encrypted` cast). A new migration encrypts existing plain-text secrets; it is idempotent.
- A TOTP code is accepted at most once even under concurrent requests (atomic conditional update of `totp_last_counter`).
- The resend cooldown for sent codes (email/SMS/WhatsApp) is enforced with an atomic cache lock, so concurrent requests cannot send more than one code per cooldown window.

### Changed
- Requires PHP ^8.3 and Laravel 12/13 (the versions CI tests).
- Run `php artisan migrate`. See README › Upgrading.

## [2.0.0] - 2026-12-25

### Security
- `POST /2fa/create` sends only to the user's destination on file (`destinations` config); request `destination` ignored.
- `POST /2fa/disable` and `POST /2fa/init-totp` require a valid code while 2FA is enabled; re-enrollment is staged until confirmed.
- Every wrong guess counts against the current code; `purpose` enforced; new code expires the previous one.
- Attempt counting is atomic, so concurrent wrong guesses cannot exceed `max_attempts`.
- TOTP replay protection; TOTP accepted only for `purpose` null/`login`.
- `/2fa/*` routes throttled.

### Fixed
- TOTP helpers (`Base32`, `TOTP`) are now autoloadable; TOTP previously failed with "Class not found".

### Added
- Laravel 12/13 support, test suite (Testbench) and CI.

### Changed (breaking)
- Run migrations (`totp_last_counter`, `totp_pending_secret`). See README › Upgrading.
