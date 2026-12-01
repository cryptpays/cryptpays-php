<?php

declare(strict_types=1);

use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CallbackRequest;
use CryptPays\ValueObject\CallbackPublicKey;
use CryptPays\Webhook\CallbackPayload;
use CryptPays\Webhook\CallbackVerifier;

/**
 * Application-owned payment identity stored when createPayment() succeeds.
 */
final readonly class ExpectedCryptPaysPayment
{
    public function __construct(
        public string $orderReference,
        public string $ticker,
        public string $addressIn,
        public string $addressOut,
    ) {
    }
}

/**
 * Implement this interface with a database transaction and row-level lock or
 * equivalent serialization. No SDK database implementation is implied.
 */
interface CallbackLifecycleTransaction
{
    public function assertExpectedPayment(
        ExpectedCryptPaysPayment $expected,
        CallbackPayload $payload,
    ): void;

    public function recordPendingUnlessConfirmed(string $uuid, CallbackPayload $payload): void;

    /**
     * Atomically record confirmed state and enqueue an application outbox job
     * only if this UUID has not already been confirmed.
     */
    public function confirmAndEnqueueFulfillmentOnce(string $uuid, CallbackPayload $payload): void;
}

interface CallbackLifecycleStore
{
    /** @param Closure(CallbackLifecycleTransaction): void $operation */
    public function transaction(Closure $operation): void;
}

/**
 * Returns 200 only after the application-owned transaction commits.
 * Verification, payload, or persistence exceptions must become non-200 responses.
 */
function handleCryptPaysCallback(
    CallbackRequest $request,
    CallbackTransport $storedTransport,
    CallbackPublicKey $cachedPublicKey,
    ExpectedCryptPaysPayment $expected,
    CallbackLifecycleStore $store,
): int {
    $payload = (new CallbackVerifier($cachedPublicKey))
        ->verify($request)
        ->payload($storedTransport);

    $orderReference = $payload->additional['order_id'] ?? null;
    if (! is_string($orderReference) || ! hash_equals($expected->orderReference, $orderReference)) {
        throw new RuntimeException('The verified callback order identity is invalid.');
    }

    $store->transaction(static function (CallbackLifecycleTransaction $transaction) use ($expected, $payload): void {
        $transaction->assertExpectedPayment($expected, $payload);

        if ($payload->isPending()) {
            $transaction->recordPendingUnlessConfirmed($payload->uuid, $payload);

            return;
        }

        $transaction->confirmAndEnqueueFulfillmentOnce($payload->uuid, $payload);
    });

    return 200;
}

/**
 * Capture the exact signed request values before framework parsing. The host is
 * trusted application configuration, never an arbitrary Host/forwarded header.
 */
function cryptPaysCallbackRequestFromGlobals(string $trustedExternalHostname): CallbackRequest
{
    $rawBody = file_get_contents('php://input');
    if (! is_string($rawBody)) {
        throw new RuntimeException('The raw callback body could not be read.');
    }

    return new CallbackRequest(
        method: $_SERVER['REQUEST_METHOD'] ?? '',
        host: $trustedExternalHostname,
        requestTarget: $_SERVER['REQUEST_URI'] ?? '',
        rawBody: $rawBody,
        timestamp: $_SERVER['HTTP_X_CRYPTPAY_TIMESTAMP'] ?? '',
        signature: $_SERVER['HTTP_X_CRYPTPAY_SIGNATURE'] ?? '',
    );
}
