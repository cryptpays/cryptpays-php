# Changelog

All notable changes to this project will be documented in this file.

The format follows Keep a Changelog, and releases use Semantic Versioning.

## [Unreleased]

### Documentation

- Replace pre-publication installation wording with the released Packagist command and links to the official SDK guide, integrations directory, and public changelog.

## [0.1.0] - 2026-12-01

### Added

- PSR-18/PSR-17 interoperable Merchant API client with a configured Guzzle default.
- Typed currency catalog, currency information, pricing, payment creation, callback public key, and server-side payment-log responses.
- Immutable payment creation request with explicit callback transport and priority values.
- Exact payout-address and callback-identity validation on create responses.
- Decimal-string value objects for all monetary and percentage fields.
- Explicit bounded retries for safe reads, disabled by default and prohibited for payment creation.
- RSA-SHA256 callback verification using exact raw request components and an inclusive 300-second freshness window.
- Authenticated typed parsing for GET, form POST, and JSON POST callbacks.
- Typed pending/confirmed callback lifecycle helpers.
- Language-neutral synthetic Merchant API and callback conformance fixtures.
- HTTP-date `Retry-After` handling for bounded safe-read retries.
- Exact-decimal public pricing-tier selection helpers.
- Framework-neutral quick-start, callback lifecycle, transport, reconciliation, and exception examples.
- Optional application-side address-only QR recipe using `chillerlan/php-qrcode` 6.x.
- PHPStan level 8, PSR-12-compatible PHP CS Fixer rules, and PHPUnit coverage configuration.
- Mocked HTTP, malformed response, API error, payment reuse, retry-boundary, golden signature, timestamp-boundary, and callback-transport tests.

### Changed

- Callback signatures now require canonical padded Base64 and canonical timestamp syntax.
- Callback request targets, trusted hostnames, RSA public keys, duplicate fields, lifecycle fields, and required payload identities fail closed under stricter validation.
- Printable API exception messages no longer include server-supplied identifiers or messages; structured details remain explicitly accessible.
- Composer release archives exclude tests, CI configuration, and development-only tooling while retaining merchant documentation and examples.
