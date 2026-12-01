# Contributing to the CryptPays PHP SDK

Thank you for helping improve the official PHP integration for the public CryptPays Merchant API.

## Scope

Contributions must stay within the documented public Merchant API. Do not add Admin or private gateway endpoints, wallet keys, signing, blockchain broadcasting, production credentials, telemetry, automatic payment fulfilment, or undocumented financial behavior.

API behavior, monetary values, callback fields, and retry semantics must not be inferred. Open an issue before proposing a public-contract change that is not already documented.

## Development setup

Requirements are PHP 8.2 or newer, Composer 2, JSON, and OpenSSL. Install development dependencies from the repository root:

```bash
composer install
```

All tests must remain deterministic and offline. Use mocked PSR-18 responses, synthetic addresses, synthetic callback data, and synthetic verification keys. Never use production credentials, real payments, customer data, or live blockchain transactions.

## Required checks

Run these checks before submitting a change:

```bash
composer validate --strict
composer test
composer analyse
composer format:check
composer test:coverage
composer test:coverage:check
composer audit --locked
```

Changes to security-sensitive callback parsing or verification require regression tests for valid input, tampering, malformed encoding, exact raw bytes, timestamp boundaries, and sensitive error-message handling. Payment-creation changes must preserve the no-automatic-retry guarantee and exact returned-identity validation.

## Compatibility and public API changes

Keep PHP 8.2, 8.3, and 8.4 compatibility. Preserve decimal strings for money and rates. Prefer additive typed response changes and retain unknown additive API fields where the existing contract does so.

Public breaking changes require maintainer review and an appropriate semantic-versioning decision. Avoid unrelated refactoring in security or financial-contract changes.

## Pull requests

Keep each pull request focused. Explain the verified contract or defect, security implications, compatibility impact, and tests added. Do not commit `vendor/`, Composer lockfiles, coverage output, caches, environment files, credentials, or local paths.

By contributing, you agree that your contribution may be distributed under this repository's MIT license.

## Security reports

Do not report vulnerabilities through public issues or pull requests. Follow [SECURITY.md](SECURITY.md) and send sensitive details privately.
