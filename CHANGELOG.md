<!--suppress MarkdownUnresolvedLinkLabel -->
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

## [4.0.0] - 2026.12.01

### Added

- Added `forgetAuthenticationHeaders` method to `InteractsWithApi` trait.

### Changed

- Updated minimum PHP requirement to `^8.5`.
- `reset()` now restores the default options for every handle instead of clearing them.
- Default connect timeout reduced from 60 to 10 seconds.
- `download()` now streams the file to the output instead of loading it into memory.
- Request methods now throw a `ClientException` when `$json_encode` is `true` and the data cannot be JSON encoded.
- `Async::execute()` now throws a `ClientException` if the cURL multi handle returns an error.
- Base URL, authentication headers and headers in the `InteractsWithApi` trait are now set per instance
  instead of being shared by all instances of the class.
- `InteractsWithApi::addRequest()` now throws an `ApiException` for a duplicate request ID, or if the data cannot be
  JSON encoded.

### Removed

- Removed `$memory_limit` parameter from `download()`.

### Fixed

- Fixed bug where response headers were included in the body of subsequent requests made with the same instance.
- Fixed bug where response headers from a previous request were merged into the headers of the next response.
- Fixed bug where `HEAD` requests could wait until timeout for a response body which is never sent.
- Fixed busy loop in `Async::execute()` when waiting for activity fails, and infinite loop on a cURL multi error.
- Fixed `TypeError` in `InteractsWithApi::forgetHeaders()` for a method with no headers.
- Fixed `TypeError` in `InteractsWithApi::getResponse()` when the response body is valid JSON but not an object or
  array. The body is now `null` in this case.
- Fixed `download()` sending an empty or invalid `Content-Length` header, and using the query string and
  redirecting URL in the filename.

### Security

- Fixed bug where cURL options (including the request method and headers such as `Authorization`) from a previous
  request were reused by subsequent requests made with the same `Client` or `Async` instance.
- Requests are now limited to the `http` and `https` protocols (including redirects) by default.
- Fixed bug where authentication headers set in the `InteractsWithApi` trait were shared by every instance of the
  class, allowing credentials to be used by unrelated requests in long-running processes.
- `download()` now sanitizes the filename in the `Content-Disposition` header.
- `download()` no longer changes the PHP `memory_limit` setting.

## [3.1.1] - 2026.01.22

### Fixed

- Fixed bug where request-specific headers were not overriding globally defined headers in `InteractsWithApi` trait.

## [3.1.0] - 2025.06.30

### Added

- Added `forgetHeaders` method in the `InteractsWithApi` trait.

## [3.0.1] - 2025.03.04

### Changed

- Updated private methods to static in `InteractsWithApi` trait.

### Fixed

- Bugfix in `getBody` method returning `null`.
- Bugfix in `addRequest` method not JSON-encoding data.

## [3.0.0] - 2025.01.15

### Added

- Added `InteractsWithApi` trait.

### Changed

- Minimum PHP requirement is now `^8.2`.
- Moved all exceptions to the `Bayfront\MultiCurl\Exceptions` namespace.
- Updated documentation.
 
## [2.2.1] - 2024.12.23

### Added

- Tested up to PHP v8.4.

## [2.2.0] - 2024.12.16

### Added

- Added memory limit parameter for `download` method.

### Changed

- General code cleanup.

## [2.1.0] - 2024.04.03

### Removed

- Removed `ClientException` being thrown in class constructors if the cURL PHP extension is not loaded.

## [2.0.0] - 2023.01.26

### Added

- Added support for PHP 8.

## [1.1.4] - 2021.03.19

### Fixed

- Fixed bug in `get` method not encoding URLs properly.

## [1.1.3] - 2020.11.27

### Added

- Added optional default value to return with `getBody` method.

## [1.1.2] - 2020.11.17

### Fixed

- Updated `_curlProcessResponse` method in `ClientParent` class to more reliably extract the response body.

## [1.1.1] - 2020.11.10

### Fixed

- Fixed `getBody()` not returning an array when `$json_encode = true`

## [1.1.0] - 2020.09.04

### Added

- Added support for `CONNECT`, `OPTIONS` and `TRACE` request methods.

## [1.0.0] - 2020.08.12

### Added

- Initial release.