# Merchant examples

These examples use synthetic addresses and callback references. They do not perform a real payment in the SDK test suite. Install the released package from [Packagist](https://packagist.org/packages/cryptpays/sdk-php) and see the [official PHP SDK documentation](https://docs.cryptpays.com/sdk-php.html) for the maintained integration guide.

## Currency discovery

```php
$catalog = $client->listCurrencies();

foreach ($catalog as $ticker => $currency) {
    printf("%s: %s on %s\n", $ticker, $currency->assetName, $currency->networkName);
}

$selected = $catalog->get('bep20_usdt');
if ($selected === null) {
    throw new RuntimeException('The selected asset is not currently enabled.');
}
```

Always select from the live catalog. Do not hardcode availability.

## Create a JSON-callback payment

```php
use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CreatePaymentRequest;

$request = new CreatePaymentRequest(
    ticker: $selected->ticker,
    callbackUrl: 'https://merchant.example/cryptpays/callback?order_id=opaque-random-reference',
    addressOut: '0x1111111111111111111111111111111111111111',
    notifyPending: true,
    callbackTransport: CallbackTransport::JsonPost,
);

$payment = $client->createPayment($request);
echo $payment->addressIn;
```

The gateway does not register an expected order amount. Display the current nullable minimum separately, and apply the merchant's own order policy using decimal-safe arithmetic.

## Address reuse

```php
$first = $client->createPayment($request);
$reconciled = $client->createPayment($request); // Same exact identity and configuration.

assert($first->addressIn === $reconciled->addressIn);
```

The exact callback URL controls reuse within a compatible address family. Repeating creation does not change the stored destination, confirmations, priority, transport, pending setting, conversion setting, or minimum snapshot. Payment creation is never automatically retried; repeat it deliberately only when reconciling an uncertain result with the same exact request.

## Verify callback transports

Construct `CallbackRequest` from the trusted external hostname, exact raw request target, exact raw body, timestamp, and signature. Verify first, then use the parser matching the transport stored with payment creation:

```php
$verified = (new CallbackVerifier($cachedPublicKey))->verify($callbackRequest);

$payload = match ($storedTransport) {
    CallbackTransport::JsonPost => $verified->jsonPayload(),
    CallbackTransport::Get => $verified->getPayload(),
    CallbackTransport::FormPost => $verified->formPayload(),
};
```

JSON POST is recommended. GET uses an empty body and authenticates callback fields in the exact query. Form POST authenticates its exact URL-encoded body. Safe application reference fields from the registered callback URL are available through `$payload->additional` for all transports.

The complete framework-neutral reference handler is in [`examples/callback-handler.php`](../examples/callback-handler.php). Its persistence interfaces are illustrative application contracts, not SDK migrations or executable financial processing.

## Pending and confirmed lifecycle

```php
if ($payload->isPending()) {
    // Persist informational state unless this UUID is already confirmed.
    // Never fulfill here.
}

if ($payload->isConfirmed()) {
    // In one durable transaction, lock/serialize the UUID, validate the stored
    // payment identity, record confirmed state once, and enqueue fulfillment once.
}
```

Pending and confirmed deliberately share one UUID. Correct persistence must handle pending then confirmed, confirmed first, duplicate pending, duplicate confirmed, delayed pending after confirmation, concurrent confirmed delivery, and a failed transaction followed by retry. Return exact HTTP 200 only after the durable transaction commits.

## Pricing metadata

```php
$pricing = $client->getPricing();
$advertisedTier = $pricing->tierForVolume('12500.00');

if ($advertisedTier !== null) {
    echo (string) $advertisedTier->feePercent;
}
```

The lookup uses exact decimal strings with inclusive lower and exclusive upper bounds. It selects only the public schedule tier for the caller-supplied rolling USDT volume. It does not calculate the merchant's authoritative rolling volume, guarantee the actual callback percentage, estimate network costs, or predict settlement. The confirmed callback's `fee` and `fee_coin` remain authoritative for that payment.

## Secure payment-log reconciliation

```php
$logs = $client->getPaymentLogs($selected->ticker, $request->callbackUrl);

foreach ($logs->callbacks as $callback) {
    // Reconcile server-side using typed decimal strings and transaction identity.
}
```

The complete callback URL is capability-sensitive. Keep this operation on a trusted server and redact the URL from application, proxy, tracing, and exception telemetry.

## API and network exceptions

```php
use CryptPays\Exception\ApiException;
use CryptPays\Exception\HttpException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Exception\TransportException;

try {
    $payment = $client->createPayment($request);
} catch (ApiException $exception) {
    // Structured details are explicit properties and may contain sensitive data.
    $apiCode = $exception->apiCode;
    $validationErrors = $exception->validationErrors;
} catch (TransportException $exception) {
    // Creation outcome may be uncertain. Do not blindly retry with changed data.
} catch (HttpException $exception) {
    $retryAfter = $exception->retryAfterSeconds;
} catch (MalformedResponseException $exception) {
    // The gateway response did not match the verified typed contract.
}
```

Safe-read retries are bounded, disabled by default, and support integer or HTTP-date `Retry-After`. They never apply to payment creation.

## Public-key refresh

Cache a validated RSA public key outside the callback hot path. On verification failure, an application may perform one controlled refresh from its configured CryptPays origin and then require verification to succeed. CryptPays currently provides no key ID, key set, history, or documented overlap window, so never use an unsigned fallback or blindly trust an on-demand key after an invalid callback.
