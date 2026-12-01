<?php

declare(strict_types=1);

namespace CryptPays\Tests\Unit;

use CryptPays\Config\ClientConfig;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Exception\ConfigurationException;
use CryptPays\Exception\InvalidArgumentException;
use CryptPays\Request\CreatePaymentRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigurationAndRequestTest extends TestCase
{
    public function test_secure_base_uri_is_required_by_default(): void
    {
        $this->expectException(ConfigurationException::class);

        new ClientConfig('http://api.example.test/api');
    }

    public function test_insecure_uri_requires_an_explicit_local_testing_override(): void
    {
        $config = new ClientConfig('http://127.0.0.1:8080/api/', allowInsecureHttp: true);

        self::assertSame('http://127.0.0.1:8080/api', $config->baseUri);
    }

    public function test_timeout_values_are_explicit_configuration(): void
    {
        $config = new ClientConfig(
            connectTimeoutSeconds: 2.5,
            requestTimeoutSeconds: 8.0,
        );

        self::assertSame(2.5, $config->connectTimeoutSeconds);
        self::assertSame(8.0, $config->requestTimeoutSeconds);
    }

    public function test_json_post_is_the_safe_explicit_callback_default(): void
    {
        $request = new CreatePaymentRequest(
            'bep20_usdt',
            'https://merchant.example/callback?id=random',
            '0x1111111111111111111111111111111111111111',
        );

        self::assertSame(CallbackTransport::JsonPost, $request->callbackTransport);
        self::assertSame(1, $request->toPayload()['post']);
        self::assertSame(1, $request->toPayload()['json']);
    }

    public function test_ticker_cannot_escape_the_public_merchant_route(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CreatePaymentRequest(
            '../admin',
            'https://merchant.example/callback?id=random',
            '0x1111111111111111111111111111111111111111',
        );
    }

    #[DataProvider('invalidPaymentRequestProvider')]
    public function test_payment_request_rejects_unsafe_or_invalid_values(
        string $callbackUrl,
        string $addressOut,
        ?int $confirmations,
        string $expectedMessage,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        new CreatePaymentRequest(
            'bep20_usdt',
            $callbackUrl,
            $addressOut,
            confirmations: $confirmations,
        );
    }

    /** @return array<string, array{string, string, ?int, string}> */
    public static function invalidPaymentRequestProvider(): array
    {
        return [
            'callback credentials' => [
                'https://user:password@merchant.example/callback',
                'merchant-address',
                null,
                'callback URL',
            ],
            'empty payout address' => [
                'https://merchant.example/callback',
                '',
                null,
                'payout address',
            ],
            'zero confirmations' => [
                'https://merchant.example/callback',
                'merchant-address',
                0,
                'Confirmations',
            ],
        ];
    }

    public function test_explicit_confirmations_are_serialized_without_coercion(): void
    {
        $request = new CreatePaymentRequest(
            'bitcoin_btc',
            'https://merchant.example/callback?id=random',
            'bc1qsyntheticmerchantaddress',
            confirmations: 3,
            callbackTransport: CallbackTransport::Get,
        );

        self::assertSame(3, $request->toPayload()['confirmations']);
        self::assertSame(0, $request->toPayload()['post']);
        self::assertSame(0, $request->toPayload()['json']);
    }
}
