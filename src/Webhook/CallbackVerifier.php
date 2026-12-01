<?php

declare(strict_types=1);

namespace CryptPays\Webhook;

use Closure;
use CryptPays\Exception\CallbackVerificationException;
use CryptPays\Request\CallbackRequest;
use CryptPays\ValueObject\CallbackPublicKey;

final readonly class CallbackVerifier
{
    public const FRESHNESS_WINDOW_SECONDS = 300;

    private Closure $clock;

    public function __construct(
        private CallbackPublicKey $publicKey,
        private int $freshnessWindowSeconds = self::FRESHNESS_WINDOW_SECONDS,
        ?Closure $clock = null,
    ) {
        if ($freshnessWindowSeconds < 0 || $freshnessWindowSeconds > self::FRESHNESS_WINDOW_SECONDS) {
            throw new CallbackVerificationException(sprintf(
                'The callback freshness window must be between 0 and %d seconds.',
                self::FRESHNESS_WINDOW_SECONDS,
            ));
        }

        $this->clock = $clock ?? static fn (): int => time();
    }

    public function verify(CallbackRequest $request): VerifiedCallback
    {
        if (preg_match('/^(?:0|[1-9][0-9]*)$/D', $request->timestamp) !== 1
            || strlen($request->timestamp) > 19) {
            throw new CallbackVerificationException('The callback timestamp is missing or invalid.');
        }

        $timestamp = filter_var($request->timestamp, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]);

        if (! is_int($timestamp)) {
            throw new CallbackVerificationException('The callback timestamp is outside the supported range.');
        }

        $now = ($this->clock)();
        if (! is_int($now) || $now < 0) {
            throw new CallbackVerificationException('The callback verification clock returned an invalid timestamp.');
        }

        if (abs($now - $timestamp) > $this->freshnessWindowSeconds) {
            throw new CallbackVerificationException('The callback timestamp is outside the allowed freshness window.');
        }

        if ($request->signature === ''
            || strlen($request->signature) % 4 !== 0
            || preg_match('/^(?:[A-Za-z0-9+\/]{4})*(?:[A-Za-z0-9+\/]{2}==|[A-Za-z0-9+\/]{3}=)?$/D', $request->signature) !== 1) {
            throw new CallbackVerificationException('The callback signature is missing or is not strict base64.');
        }

        $signature = base64_decode($request->signature, true);
        if ($signature === false || $signature === '' || base64_encode($signature) !== $request->signature) {
            throw new CallbackVerificationException('The callback signature is missing or is not strict base64.');
        }

        $canonicalRequest = self::canonicalRequest($request);
        $verification = openssl_verify(
            $canonicalRequest,
            $signature,
            $this->publicKey->pem,
            OPENSSL_ALGO_SHA256,
        );

        if ($verification !== 1) {
            throw new CallbackVerificationException('The callback signature is invalid.');
        }

        return new VerifiedCallback($request, $canonicalRequest);
    }

    public static function canonicalRequest(CallbackRequest $request): string
    {
        return implode("\n", [
            'v1',
            $request->timestamp,
            strtoupper($request->method),
            strtolower($request->host),
            $request->requestTarget,
            $request->rawBody,
        ]);
    }
}
