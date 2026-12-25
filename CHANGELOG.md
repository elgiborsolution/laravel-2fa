# Changelog

All notable changes to this package are documented here ([Keep a Changelog](https://keepachangelog.com/en/1.1.0/), [SemVer](https://semver.org/)).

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
