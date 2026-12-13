# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [3.2.1] - 2026.12.13

### Fixed

- `regenerate()` no longer raises a PHP warning when headers have already been sent.
The session ID is not regenerated in this case, and the last regenerate time is only updated
when the session ID is successfully regenerated.

## [3.2.0] - 2026.12.07

### Added

- Added `sess_strict_mode` config key (default `true`) to enable PHP's `session.use_strict_mode`,
which rejects uninitialized session ID's.
- All handlers implement `SessionUpdateTimestampHandlerInterface` (`validateId` and `updateTimestamp` methods).
Session data fetched by `validateId` is reused by the following `read`, so strict mode does not add a
request to the session storage.
- Added PHPUnit tests, PHPStan analysis and a GitHub Actions workflow.

### Changed

- The session state is also checked using `session_status()`, so `regenerate()` and `destroy()` do nothing
after the session has been closed (e.g. using `session_write_close()`).
- Config values which cannot be converted to the expected type use the default value.
- Calling `start()` when a session is already active no longer re-registers the handler or cookie parameters.
- Expired sessions are checked before the session ID is regenerated.
- The `cookie_same_site` config value is normalized to `Lax`, `Strict` or `None`.
Unrecognized values default to `Lax`, which is how browsers treat them.
- `RedisHandler` and `PredisHandler` store sessions without expiration when `$max_lifetime` is `0`.
- `RedisHandler` and `PredisHandler` delete sessions using a single command.
- `PdoHandler::up()` creates a larger `id` column, a `mediumblob` `contents` column and an index on `last_active`.
Existing tables are not changed.
- `PdoHandler` quotes the table name, including `database.table` notation.
- `LocalHandler` creates its directory with `0700` permissions and session files with `0600` permissions.

### Fixed

- Fixed a `sess_lifetime` value of `0` destroying the session on every request and deleting all sessions during
garbage collection.
- Fixed `PdoHandler::write()` failing when emulated prepares are disabled.
- Fixed `PdoHandler::gc()` throwing a `PDOException` from `session_start()`.
- Fixed flash data being lost when `start()` is called more than once.
- Fixed flash data using dot notation having a different shape in the current and subsequent requests.
- Fixed errors when calling `get`, `has`, `set` or `forget` before a session is started.
- Fixed `RedisHandler::read()` relying on type coercion when a session does not exist.
- Fixed `LocalHandler` errors from concurrent requests, and partial reads while a session is being written.

### Security

- Handlers reject session ID's containing characters PHP does not generate.

## [3.1.2] - 2026.02.16

### Fixed

- Fixed `session_regenerate_id` bug from handlers not returning `true` from `destroy` method
- Fixed return type bugs

## [3.1.1] - 2026.01.08

### Fixed

- Updated handlers to ensure no errors are thrown if session does not exist when deleting
- Updated cookie deletion to ensure it is deleted in the same manner it is set

## 3.1.0 - 2026.01.03

### Added

- Added `RedisHandler`

## 3.0.1 - 2024.12.23

### Added

- Tested up to PHP v8.4.
- Updated GitHub issue templates.

## 3.0.0 - 2023.04.25

### Added

- Added `start()` method since sessions are no longer started when the `Session` class is instantiated.

### Changed

- Sessions will no longer be started when the `Session` class is instantiated. Instead, the `start()` method must be used.

## 2.1.0 - 2023.04.17

### Added

- Added `up()` method in `PdoHandler` to create required database table.

### Changed

- Renamed handlers to `LocalHandler` and `PdoHandler`.
- Miscellaneous code cleanup.

## [2.0.0] - 2023.01.26

### Added

- Added support for PHP 8.

### Removed

- Removed Flysystem handler

## [1.1.0] - 2021.03.19

### Added

- Added `cookie_same_site` config parameter.

## [1.0.1] - 2020.09.15

### Fixed

- Updated handler variable name in `Session` class.
- Updated documentation.

## [1.0.0] - 2020.09.14

### Added

- Initial release.