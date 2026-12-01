# Callback verification

CryptPays callbacks are authenticated with RSA-SHA256. Verification must use the exact raw request components and must finish before JSON, form, or query values are trusted.

## Headers

Every signed callback includes:

- `X-CryptPay-Signature`: strict base64 encoding of the RSA-SHA256 signature.
- `X-CryptPay-Timestamp`: decimal Unix timestamp used in the signature.

Reject missing, malformed, stale, future-out-of-window, or invalid signatures. The accepted timestamp window is inclusive: an absolute difference of exactly 300 seconds is valid; 301 seconds is invalid.

## Canonical request

Join these six values with a single line-feed byte (`\n`) and no trailing line feed:

```text
v1
{timestamp}
{UPPERCASE_METHOD}
{lowercase_hostname_without_scheme_or_port}
{exact_path_and_query}
{exact_raw_body}
```

`v1` is the callback signature format version, not an HTTP API route version.

Important invariants:

- Use the externally signed hostname in lowercase, without scheme or port.
- Preserve the original request target, including query ordering, repeated keys, percent escapes, and literal plus signs.
- GET callbacks have an empty raw body.
- For JSON or form POST, capture the byte-exact body before middleware parses or reserializes it.
- Do not sort query fields or JSON keys.
- Do not follow a verification failure with an unsigned fallback path.

## SDK verification

```php
use CryptPays\Request\CallbackRequest;
use CryptPays\Webhook\CallbackVerifier;

$publicKey = $client->getCallbackPublicKey();
$verifier = new CallbackVerifier($publicKey);

$request = new CallbackRequest(
    method: $rawMethod,
    host: $externalHostname,
    requestTarget: $exactRequestTarget,
    rawBody: $rawBody,
    timestamp: $timestampHeader,
    signature: $signatureHeader,
);

$verified = $verifier->verify($request);
$payload = $verified->jsonPayload(); // Recommended transport.
```

For a PSR-7 request whose URI and body still preserve the externally signed values:

```php
$verified = $verifier->verify(CallbackRequest::fromPsrRequest($psrRequest));
```

Reverse proxies must preserve the external host and exact path/query. Do not use an internal upstream hostname for canonicalization.

## Authenticated transport parsing

The gateway supports three callback transports. Select the parser from the callback transport stored with the payment creation request; do not infer it from unverified request data.

```php
use CryptPays\Enum\CallbackTransport;

$payload = match ($storedTransport) {
    CallbackTransport::JsonPost => $verified->jsonPayload(),
    CallbackTransport::FormPost => $verified->formPayload(),
    CallbackTransport::Get => $verified->getPayload(),
};
```

| Transport | Authenticated callback fields | Application references |
| --- | --- | --- |
| GET | Exact signed request-target query; empty body required | Safe retained callback-URL query pairs precede callback fields |
| Form POST | Exact signed `application/x-www-form-urlencoded` body | Safe retained callback-URL query pairs remain in the request target |
| JSON POST | Exact signed JSON object body | Safe retained callback-URL query pairs remain in the request target |

The parsers retain application references and unknown additive callback fields in `$payload->additional`. Decimal values remain strings. GET/form integer fields are converted only where the verified contract defines integers (`confirmations`, `pending`, and optional `vout`). Optional null fields can be absent from GET/form because the gateway's `http_build_query` serialization omits nulls.

Parsing fails closed on duplicate parameters, malformed percent escapes, semicolon ambiguity, duplicate top-level JSON keys, and a field appearing in both the query and POST body. Empty query separators retained by the gateway are ignored. JSON POST is recommended.

## Public-key handling

`GET /api/pubkey` returns the current PEM-encoded RSA public key. It is public verification material, not a shared secret.

- Fetch and cache it outside the callback hot path with an application-managed bounded TTL.
- Validate and store only a public RSA key; the SDK rejects non-RSA or malformed material.
- On signature failure, a controlled one-time key refresh can accommodate rotation, but never accept an unverifiable callback.
- Do not ship a stale hardcoded key indefinitely.
- CryptPays currently exposes no key identifier or documented overlap guarantee, so key-refresh behavior must fail closed.

## Lifecycle and idempotency

Pending and confirmed callbacks share the same UUID:

- `result="pending"`, `pending=1`: informational only; never fulfill.
- `result="sent"`, `pending=0`: confirmed merchant event; eligible for fulfillment after business validation.

Persist lifecycle state in shared durable storage. Use UUID plus stage, or an equivalent allowed state transition, so a pending event does not suppress the later confirmed event. Repeated confirmed deliveries must fulfill only once.

A correct transaction must also handle confirmed-first delivery, duplicate pending, delayed pending after confirmation, concurrent confirmed requests, and a transaction failure followed by retry. The SDK exposes lifecycle state but deliberately provides no database table, lock, credit, or fulfillment implementation.

Before fulfillment, validate at least:

- callback/order identity;
- expected canonical ticker;
- destination payout address stored at creation;
- incoming transaction identity (`txid_in` plus `vout` for UTXO assets);
- decimal-string amounts according to the merchant’s own order policy.

Only exact HTTP 200 acknowledges delivery. Return it after the durable transaction commits. Other statuses, including 201, 202, 204 and redirects, are treated as failed delivery and can be retried by CryptPays.

CryptPays performs up to six delivery attempts: immediately, then after approximately 5, 15, 30, 60 and 120 minutes. Payload data remains stable for a lifecycle stage while timestamp and signature are regenerated for each attempt.
