<?php

declare(strict_types=1);

namespace CryptPays\Tests\Unit;

use CryptPays\Exception\CallbackPayloadException;
use CryptPays\Exception\CallbackVerificationException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Request\CallbackRequest;
use CryptPays\Tests\Fixtures\GoldenCallbackVector;
use CryptPays\ValueObject\CallbackPublicKey;
use CryptPays\Webhook\CallbackVerifier;
use CryptPays\Webhook\VerifiedCallback;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallbackVerifierTest extends TestCase
{
    public function test_golden_rsa_sha256_vector_verifies_and_parses_only_after_verification(): void
    {
        $request = $this->goldenRequest();
        $verifier = $this->verifier((int) GoldenCallbackVector::TIMESTAMP);

        $verified = $verifier->verify($request);
        $payload = $verified->jsonPayload();

        self::assertSame(
            "v1\n1735689600\nPOST\nmerchant.example\n/payments/callback?order_id=abc%2B123\n".GoldenCallbackVector::BODY,
            $verified->canonicalRequest,
        );
        self::assertTrue($payload->isConfirmed());
        self::assertSame('100.00', (string) $payload->valueCoin);
        self::assertSame('98.80', (string) $payload->valueForwardedCoin);
        self::assertSame('bep20_usdt', $payload->coin);
    }

    #[DataProvider('validBoundaryProvider')]
    public function test_timestamp_window_includes_both_three_hundred_second_boundaries(int $now): void
    {
        self::assertInstanceOf(
            VerifiedCallback::class,
            $this->verifier($now)->verify($this->goldenRequest()),
        );
    }

    /** @return array<string, array{int}> */
    public static function validBoundaryProvider(): array
    {
        $timestamp = (int) GoldenCallbackVector::TIMESTAMP;

        return [
            'past boundary' => [$timestamp + 300],
            'future boundary' => [$timestamp - 300],
        ];
    }

    #[DataProvider('staleBoundaryProvider')]
    public function test_timestamp_outside_window_is_rejected(int $now): void
    {
        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('freshness');

        $this->verifier($now)->verify($this->goldenRequest());
    }

    public function test_freshness_window_cannot_exceed_the_backend_limit(): void
    {
        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('between 0 and 300 seconds');

        new CallbackVerifier(
            new CallbackPublicKey(GoldenCallbackVector::PUBLIC_KEY),
            freshnessWindowSeconds: 301,
        );
    }

    /** @return array<string, array{int}> */
    public static function staleBoundaryProvider(): array
    {
        $timestamp = (int) GoldenCallbackVector::TIMESTAMP;

        return [
            'past outside' => [$timestamp + 301],
            'future outside' => [$timestamp - 301],
        ];
    }

    public function test_tampering_any_raw_body_byte_invalidates_signature(): void
    {
        $request = new CallbackRequest(
            GoldenCallbackVector::METHOD,
            GoldenCallbackVector::HOST,
            GoldenCallbackVector::REQUEST_TARGET,
            GoldenCallbackVector::BODY."\n",
            GoldenCallbackVector::TIMESTAMP,
            GoldenCallbackVector::SIGNATURE,
        );

        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('signature is invalid');

        $this->verifier((int) GoldenCallbackVector::TIMESTAMP)->verify($request);
    }

    public function test_malformed_base64_is_rejected_strictly(): void
    {
        $request = new CallbackRequest(
            GoldenCallbackVector::METHOD,
            GoldenCallbackVector::HOST,
            GoldenCallbackVector::REQUEST_TARGET,
            GoldenCallbackVector::BODY,
            GoldenCallbackVector::TIMESTAMP,
            'not+base64!',
        );

        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('strict base64');

        $this->verifier((int) GoldenCallbackVector::TIMESTAMP)->verify($request);
    }

    public function test_hostname_with_port_is_rejected_before_canonicalization(): void
    {
        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('hostname');

        new CallbackRequest(
            'POST',
            'merchant.example:443',
            '/callback',
            '',
            GoldenCallbackVector::TIMESTAMP,
            GoldenCallbackVector::SIGNATURE,
        );
    }

    public function test_private_key_material_is_rejected_without_echoing_it(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($key);
        self::assertTrue(openssl_pkey_export($key, $privateKey));

        try {
            new CallbackPublicKey($privateKey);
            self::fail('Expected private key material to be rejected.');
        } catch (MalformedResponseException $exception) {
            self::assertStringNotContainsString('PRIVATE KEY', $exception->getMessage());
            self::assertStringNotContainsString(substr($privateKey, 100, 20), $exception->getMessage());
        }
    }

    public function test_public_key_with_appended_private_material_is_rejected(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($key);
        self::assertTrue(openssl_pkey_export($key, $privateKey));

        $this->expectException(MalformedResponseException::class);

        new CallbackPublicKey(GoldenCallbackVector::PUBLIC_KEY."\n".$privateKey);
    }

    public function test_non_rsa_and_malformed_public_keys_are_rejected(): void
    {
        $ecKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ]);
        self::assertNotFalse($ecKey);
        $details = openssl_pkey_get_details($ecKey);
        self::assertIsArray($details);

        $rejected = 0;
        foreach ([$details['key'], '-----BEGIN PUBLIC KEY-----\ninvalid\n-----END PUBLIC KEY-----'] as $pem) {
            try {
                new CallbackPublicKey($pem);
                self::fail('Expected unsupported public-key material to be rejected.');
            } catch (MalformedResponseException) {
                $rejected++;
            }
        }

        self::assertSame(2, $rejected);
    }

    public function test_structurally_wrapped_but_invalid_public_key_is_rejected(): void
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .base64_encode('not a DER public key')
            ."\n-----END PUBLIC KEY-----\n";

        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessage('invalid callback public key');

        new CallbackPublicKey($pem);
    }

    public function test_valid_public_key_can_be_exported_as_a_string(): void
    {
        $key = new CallbackPublicKey(GoldenCallbackVector::PUBLIC_KEY);

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, (string) $key);
    }

    public function test_timestamp_outside_the_platform_integer_range_is_rejected(): void
    {
        $request = new CallbackRequest(
            GoldenCallbackVector::METHOD,
            GoldenCallbackVector::HOST,
            GoldenCallbackVector::REQUEST_TARGET,
            GoldenCallbackVector::BODY,
            '9999999999999999999',
            GoldenCallbackVector::SIGNATURE,
        );

        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('supported range');

        $this->verifier((int) GoldenCallbackVector::TIMESTAMP)->verify($request);
    }

    public function test_invalid_verification_clock_fails_closed(): void
    {
        $verifier = new CallbackVerifier(
            new CallbackPublicKey(GoldenCallbackVector::PUBLIC_KEY),
            clock: static fn (): int => -1,
        );

        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('clock');

        $verifier->verify($this->goldenRequest());
    }

    public function test_psr_request_adapter_preserves_raw_target_and_body(): void
    {
        $psrRequest = new Request(
            'POST',
            'https://merchant.example'.GoldenCallbackVector::REQUEST_TARGET,
            [
                'X-CryptPay-Timestamp' => GoldenCallbackVector::TIMESTAMP,
                'X-CryptPay-Signature' => GoldenCallbackVector::SIGNATURE,
            ],
            GoldenCallbackVector::BODY,
        );

        $request = CallbackRequest::fromPsrRequest($psrRequest);

        self::assertSame(GoldenCallbackVector::REQUEST_TARGET, $request->requestTarget);
        self::assertSame(GoldenCallbackVector::BODY, $request->rawBody);
        self::assertInstanceOf(
            VerifiedCallback::class,
            $this->verifier((int) GoldenCallbackVector::TIMESTAMP)->verify($request),
        );
    }

    public function test_verified_but_malformed_json_cannot_become_typed_payload(): void
    {
        $verified = new VerifiedCallback(
            new CallbackRequest('POST', 'merchant.example', '/callback', '{', '1', 'signature'),
            'canonical',
        );

        $this->expectException(CallbackPayloadException::class);

        $verified->jsonPayload();
    }

    public function test_payload_errors_are_distinct_from_signature_verification_errors(): void
    {
        self::assertSame(
            \CryptPays\Exception\CryptPaysException::class,
            get_parent_class(CallbackPayloadException::class),
        );
    }

    private function verifier(int $now): CallbackVerifier
    {
        return new CallbackVerifier(
            new CallbackPublicKey(GoldenCallbackVector::PUBLIC_KEY),
            clock: static fn (): int => $now,
        );
    }

    private function goldenRequest(): CallbackRequest
    {
        return new CallbackRequest(
            GoldenCallbackVector::METHOD,
            GoldenCallbackVector::HOST,
            GoldenCallbackVector::REQUEST_TARGET,
            GoldenCallbackVector::BODY,
            GoldenCallbackVector::TIMESTAMP,
            GoldenCallbackVector::SIGNATURE,
        );
    }
}
