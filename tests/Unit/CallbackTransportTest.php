<?php

declare(strict_types=1);

namespace CryptPays\Tests\Unit;

use CryptPays\Enum\CallbackLifecycle;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Exception\CallbackPayloadException;
use CryptPays\Exception\CallbackVerificationException;
use CryptPays\Request\CallbackRequest;
use CryptPays\Tests\Fixtures\ConformanceFixture;
use CryptPays\ValueObject\CallbackPublicKey;
use CryptPays\Webhook\CallbackPayload;
use CryptPays\Webhook\CallbackVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallbackTransportTest extends TestCase
{
    #[DataProvider('transportVectorProvider')]
    public function test_signed_transport_vectors_verify_and_parse(string $vectorId): void
    {
        $fixture = ConformanceFixture::load();
        $vector = $this->vector($fixture, $vectorId);
        $verified = $this->fixtureVerifier($fixture)->verify($this->fixtureRequest($fixture, $vector));
        $payload = $verified->payload(CallbackTransport::from($vector['transport']));

        self::assertSame($vector['canonical_sha256'], hash('sha256', $verified->canonicalRequest));
        self::assertSame('123e4567-e89b-42d3-a456-426614174000', $payload->uuid);
        self::assertSame('order-001', $payload->additional['order_id']);
        self::assertSame('additive-field', $payload->additional['fixture_note']);

        if ($vector['expected_lifecycle'] === 'pending') {
            self::assertTrue($payload->isPending());
            self::assertFalse($payload->isConfirmed());
            self::assertSame(CallbackLifecycle::Pending, $payload->lifecycle);
            self::assertNull($payload->transactionIdOut);
            self::assertSame('0.000000000000000001', (string) $payload->valueCoin);
        } else {
            self::assertTrue($payload->isConfirmed());
            self::assertFalse($payload->isPending());
            self::assertSame(CallbackLifecycle::Confirmed, $payload->lifecycle);
            self::assertSame('100.000000000000000001', (string) $payload->valueCoin);
        }
    }

    /** @return array<string, array{string}> */
    public static function transportVectorProvider(): array
    {
        return [
            'JSON POST' => ['json-confirmed'],
            'GET' => ['get-pending'],
            'form POST' => ['form-confirmed'],
        ];
    }

    public function test_pending_and_confirmed_share_uuid_and_confirmed_first_is_valid(): void
    {
        $fixture = ConformanceFixture::load();
        $confirmedFirst = $this->verifiedFixturePayload($fixture, 'form-confirmed');
        $delayedPending = $this->verifiedFixturePayload($fixture, 'get-pending');
        $confirmed = $this->verifiedFixturePayload($fixture, 'json-confirmed');

        self::assertSame($delayedPending->uuid, $confirmed->uuid);
        self::assertSame($confirmed->uuid, $confirmedFirst->uuid);
        self::assertTrue($delayedPending->isPending());
        self::assertTrue($confirmed->isConfirmed());
        self::assertTrue($confirmedFirst->isConfirmed());
    }

    public function test_repeated_confirmed_delivery_is_parsed_as_the_same_event_without_side_effects(): void
    {
        $fixture = ConformanceFixture::load();
        $first = $this->verifiedFixturePayload($fixture, 'json-confirmed');
        $second = $this->verifiedFixturePayload($fixture, 'json-confirmed');

        self::assertSame($first->uuid, $second->uuid);
        self::assertSame($first->result, $second->result);
        self::assertTrue($second->isConfirmed());
    }

    #[DataProvider('strictSignatureProvider')]
    public function test_non_canonical_signature_encodings_are_rejected(string $fixtureKey): void
    {
        $fixture = ConformanceFixture::load();
        $vector = $this->vector($fixture, 'json-confirmed');
        $request = $this->fixtureRequest($fixture, $vector);
        $request = new CallbackRequest(
            $request->method,
            $request->host,
            $request->requestTarget,
            $request->rawBody,
            $request->timestamp,
            $fixture['callbacks']['invalid_signature_inputs'][$fixtureKey],
        );

        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('strict base64');

        $this->fixtureVerifier($fixture)->verify($request);
    }

    /** @return array<string, array{string}> */
    public static function strictSignatureProvider(): array
    {
        return [
            'missing padding' => ['missing_padding'],
            'unexpected whitespace' => ['unexpected_whitespace'],
            'malformed alphabet' => ['malformed'],
        ];
    }

    #[DataProvider('invalidTimestampProvider')]
    public function test_non_canonical_timestamp_syntax_is_rejected(string $timestamp): void
    {
        $fixture = ConformanceFixture::load();
        $vector = $this->vector($fixture, 'json-confirmed');
        $request = $this->fixtureRequest($fixture, $vector);
        $request = new CallbackRequest(
            $request->method,
            $request->host,
            $request->requestTarget,
            $request->rawBody,
            $timestamp,
            $request->signature,
        );

        $this->expectException(CallbackVerificationException::class);
        $this->fixtureVerifier($fixture)->verify($request);
    }

    /** @return array<string, array{string}> */
    public static function invalidTimestampProvider(): array
    {
        return [
            'leading zero' => ['01796083200'],
            'leading plus' => ['+1796083200'],
            'whitespace' => ['1796083200 '],
            'too long' => ['12345678901234567890'],
        ];
    }

    public function test_tampered_request_target_is_rejected_before_parsing(): void
    {
        $fixture = ConformanceFixture::load();
        $vector = $this->vector($fixture, 'json-confirmed');
        $request = $this->fixtureRequest($fixture, $vector);
        $tampered = new CallbackRequest(
            $request->method,
            $request->host,
            $request->requestTarget.'&extra=1',
            $request->rawBody,
            $request->timestamp,
            $request->signature,
        );

        $this->expectException(CallbackVerificationException::class);
        $this->expectExceptionMessage('signature is invalid');

        $this->fixtureVerifier($fixture)->verify($tampered);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function test_authenticated_ambiguous_or_malformed_payloads_are_rejected(
        CallbackTransport $transport,
        string $target,
        string $body,
        string $expectedMessage,
    ): void {
        $verified = $this->verifySynthetic($transport, $target, $body);

        $this->expectException(CallbackPayloadException::class);
        $this->expectExceptionMessage($expectedMessage);

        $verified->payload($transport);
    }

    /** @return array<string, array{CallbackTransport, string, string, string}> */
    public static function invalidPayloadProvider(): array
    {
        $fixture = ConformanceFixture::load();
        $confirmed = $fixture['callbacks']['payloads']['confirmed'];
        $json = json_encode($confirmed, JSON_THROW_ON_ERROR);
        $form = http_build_query($confirmed, '', '&');

        $invalidLifecycle = $confirmed;
        $invalidLifecycle['result'] = 'pending';

        return [
            'duplicate query parameter' => [
                CallbackTransport::Get,
                '/callback?uuid=first&uuid=second',
                '',
                'duplicate parameter',
            ],
            'malformed percent encoding' => [
                CallbackTransport::Get,
                '/callback?uuid=%ZZ',
                '',
                'invalid encoding',
            ],
            'query and JSON conflict' => [
                CallbackTransport::JsonPost,
                '/callback?uuid=application-reference',
                $json,
                'conflicting fields',
            ],
            'duplicate form parameter' => [
                CallbackTransport::FormPost,
                '/callback',
                $form.'&uuid=second',
                'duplicate parameter',
            ],
            'duplicate JSON field' => [
                CallbackTransport::JsonPost,
                '/callback',
                '{"uuid":"duplicate",'.substr($json, 1),
                'duplicate JSON field',
            ],
            'invalid lifecycle combination' => [
                CallbackTransport::JsonPost,
                '/callback',
                json_encode($invalidLifecycle, JSON_THROW_ON_ERROR),
                'lifecycle fields are inconsistent',
            ],
        ];
    }

    public function test_transport_parser_rejects_method_mismatch(): void
    {
        $fixture = ConformanceFixture::load();
        $body = json_encode($fixture['callbacks']['payloads']['confirmed'], JSON_THROW_ON_ERROR);
        $verified = $this->verifySynthetic(CallbackTransport::Get, '/callback', $body, method: 'GET');

        $this->expectException(CallbackPayloadException::class);
        $verified->jsonPayload();
    }

    public function test_authenticated_get_callback_requires_an_empty_body(): void
    {
        $fixture = ConformanceFixture::load();
        $target = '/callback?'.http_build_query($fixture['callbacks']['payloads']['confirmed'], '', '&');
        $verified = $this->verifySynthetic(CallbackTransport::Get, $target, 'unexpected-body');

        $this->expectException(CallbackPayloadException::class);
        $this->expectExceptionMessage('empty body');

        $verified->getPayload();
    }

    public function test_authenticated_json_callback_requires_a_top_level_object(): void
    {
        $verified = $this->verifySynthetic(CallbackTransport::JsonPost, '/callback', '[]');

        $this->expectException(CallbackPayloadException::class);
        $this->expectExceptionMessage('JSON object');

        $verified->jsonPayload();
    }

    #[DataProvider('invalidUrlEncodedFieldProvider')]
    public function test_authenticated_url_encoded_fields_fail_closed(
        string $target,
        string $expectedMessage,
    ): void {
        $verified = $this->verifySynthetic(CallbackTransport::Get, $target, '');

        $this->expectException(CallbackPayloadException::class);
        $this->expectExceptionMessage($expectedMessage);

        $verified->getPayload();
    }

    /** @return array<string, array{string, string}> */
    public static function invalidUrlEncodedFieldProvider(): array
    {
        $fixture = ConformanceFixture::load();
        $negativeInteger = $fixture['callbacks']['payloads']['confirmed'];
        $negativeInteger['confirmations'] = '-1';
        $overflowingInteger = $fixture['callbacks']['payloads']['confirmed'];
        $overflowingInteger['confirmations'] = '999999999999999999999999999999';

        return [
            'empty parameter name' => ['/callback?=value', 'invalid parameter name'],
            'control character parameter name' => ['/callback?%00=value', 'invalid parameter name'],
            'negative integer' => [
                '/callback?'.http_build_query($negativeInteger, '', '&'),
                'malformed integer',
            ],
            'out-of-range integer' => [
                '/callback?'.http_build_query($overflowingInteger, '', '&'),
                'out-of-range integer',
            ],
        ];
    }

    public function test_json_parser_preserves_nested_additive_data_and_escaped_keys(): void
    {
        $fixture = ConformanceFixture::load();
        $payload = $fixture['callbacks']['payloads']['confirmed'];
        $payload['escaped"key'] = [
            'nested' => ['text' => 'quoted "value" with \\ slash'],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        $verified = $this->verifySynthetic(
            CallbackTransport::JsonPost,
            '/callback?order_id=order-001&&',
            $body,
        );

        $parsed = $verified->jsonPayload();

        self::assertSame($payload['escaped"key'], $parsed->additional['escaped"key']);
        self::assertSame('order-001', $parsed->additional['order_id']);
    }

    /** @param array<string, mixed> $fixture */
    private function fixtureVerifier(array $fixture): CallbackVerifier
    {
        return new CallbackVerifier(
            new CallbackPublicKey($fixture['callbacks']['public_key_pem']),
            clock: static fn (): int => (int) $fixture['callbacks']['timestamp'],
        );
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @param  array<string, mixed>  $vector
     */
    private function fixtureRequest(array $fixture, array $vector): CallbackRequest
    {
        $body = base64_decode($vector['raw_body_base64'], true);
        self::assertIsString($body);

        return new CallbackRequest(
            $vector['method'],
            $vector['host'],
            $vector['request_target'],
            $body,
            $fixture['callbacks']['timestamp'],
            $vector['signature'],
        );
    }

    /** @param array<string, mixed> $fixture */
    private function verifiedFixturePayload(array $fixture, string $vectorId): CallbackPayload
    {
        $vector = $this->vector($fixture, $vectorId);

        return $this->fixtureVerifier($fixture)
            ->verify($this->fixtureRequest($fixture, $vector))
            ->payload(CallbackTransport::from($vector['transport']));
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @return array<string, mixed>
     */
    private function vector(array $fixture, string $vectorId): array
    {
        foreach ($fixture['callbacks']['vectors'] as $vector) {
            if ($vector['id'] === $vectorId) {
                return $vector;
            }
        }

        self::fail(sprintf('Unknown callback vector %s.', $vectorId));
    }

    private function verifySynthetic(
        CallbackTransport $transport,
        string $target,
        string $body,
        string $method = 'POST',
    ): \CryptPays\Webhook\VerifiedCallback {
        if ($transport === CallbackTransport::Get) {
            $method = 'GET';
        }

        $timestamp = '1796083200';
        $host = 'merchant.example';
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);

        $requestWithoutSignature = new CallbackRequest($method, $host, $target, $body, $timestamp, 'placeholder');
        self::assertTrue(openssl_sign(
            CallbackVerifier::canonicalRequest($requestWithoutSignature),
            $signature,
            $key,
            OPENSSL_ALGO_SHA256,
        ));

        $request = new CallbackRequest($method, $host, $target, $body, $timestamp, base64_encode($signature));

        return (new CallbackVerifier(
            new CallbackPublicKey($details['key']),
            clock: static fn (): int => (int) $timestamp,
        ))->verify($request);
    }
}
