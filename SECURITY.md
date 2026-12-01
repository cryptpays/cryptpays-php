# Security policy

## Supported versions

The `0.1.x` line is pre-stable and receives security fixes while it is the current development line. A formal long-term support policy will be defined before `1.0.0`.

## Reporting a vulnerability

Report suspected vulnerabilities privately to [security@cryptpays.com](mailto:security@cryptpays.com). Do not open a public issue containing exploit details, callback URLs, merchant data, transaction records, credentials, wallet material, or production configuration.

The domain is configured to accept mail, but the project owner must still confirm end-to-end delivery to this mailbox before publication. This policy does not promise a response time, remediation deadline, or bug bounty.

Include the affected SDK version, a minimal local reproduction, expected impact, and any suggested mitigation. Use synthetic values and redact capability-bearing callback URLs.

## Security boundaries

This package:

- calls only the verified public Merchant API surface;
- contains no authentication, production credentials, private keys, mnemonics, or blockchain signing;
- never calls Admin, provider-webhook, private Node, wallet, broadcast, payout, or infrastructure APIs;
- does not automatically retry payment creation;
- validates the exact returned payout address and callback identity;
- treats every monetary value as a decimal string;
- verifies callbacks over the exact raw method, hostname, request target, body and timestamp;
- accepts only supported RSA public-key PEM material and strict canonical Base64 signatures;
- parses GET, form POST, and JSON POST callback values only after signature verification;
- rejects duplicate or conflicting callback parameters and inconsistent lifecycle fields;
- does not log requests, responses, callback URLs, or callback payloads;
- performs no telemetry.

Applications remain responsible for secret-safe logging, trusted proxy configuration, durable callback idempotency, order validation, authorization around payment logs, dependency updates, public-key caching, and returning HTTP 200 only after successful durable processing.

Do not construct application logic from framework-parsed query, form, or JSON data before verification. Capture the raw body and exact request target first, verify them, then use the matching `VerifiedCallback` parser. Treat `$payload->additional` as authenticated but application-defined/additive data, not as a reason to weaken required-field validation.

Treat `ClientConfig::baseUri`, payment callback URLs, and payout addresses as trusted server-side configuration or validated merchant data, never as arbitrary end-user input. A custom base URI directs the injected HTTP client to that host; the SDK does not provide a general-purpose URL fetcher and does not dereference callback URLs itself. CryptPays also validates callback destinations server-side.

An injected PSR-18 client may have its own logging or tracing middleware. Configure it to redact request URIs, query strings, and bodies because payment-log queries contain the complete capability-bearing callback URL.

## Callback URL confidentiality

The callback URL is both a payment identity and the lookup input for payment logs. Generate a high-entropy, unguessable per-order reference. Keep the complete URL server-side, redact it from logs and traces, and never expose payment-log lookup through an unauthenticated browser or mobile endpoint.

## Dependency and release integrity

Review Composer dependency advisories and the release diff before tagging. Publication, Packagist registration, signing, and the included MIT license remain subject to project-owner approval. This repository does not contain release credentials or automated publishing configuration.
