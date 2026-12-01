<?php

declare(strict_types=1);

namespace CryptPays\Tests\Unit;

use CryptPays\Config\ClientConfig;
use CryptPays\Config\RetryPolicy;
use CryptPays\CryptPaysClient;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Exception\ApiException;
use CryptPays\Exception\HttpException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Request\CreatePaymentRequest;
use CryptPays\Tests\Fixtures\ConformanceFixture;
use CryptPays\Tests\Fixtures\GoldenCallbackVector;
use CryptPays\Tests\Support\MockHttpClient;
use CryptPays\Tests\Support\TestClientException;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CryptPaysClientTest extends TestCase
{
    public function test_currency_discovery_and_information_preserve_decimal_strings(): void
    {
        $http = new MockHttpClient([
            $this->jsonResponse([
                'bep20_usdt' => $this->currencyFixture(),
            ]),
            $this->jsonResponse([
                'ticker' => 'bep20_usdt',
                'status' => 'active',
                'minimum_transaction' => '1.250000000000000000',
                'confirmations_required' => 12,
                'fee_percent' => '1.00',
            ]),
        ]);
        $client = $this->client($http);

        $catalog = $client->listCurrencies();
        $info = $client->getCurrencyInfo('bep20_usdt');

        self::assertCount(1, $catalog);
        self::assertSame('1.250000000000000000', (string) $catalog->get('bep20_usdt')?->minimum);
        self::assertSame('1.250000000000000000', (string) $info->minimumTransaction);
        self::assertSame('1.00', (string) $info->feePercent);
        self::assertSame('/api/cryptocurrencies', $http->requests[0]->getUri()->getPath());
        self::assertSame('/api/bep20_usdt/info', $http->requests[1]->getUri()->getPath());
    }

    public function test_conformance_catalog_supports_nullable_minimums_and_additive_fields(): void
    {
        $fixture = ConformanceFixture::load();
        $http = new MockHttpClient([
            $this->jsonResponse($fixture['api']['catalog_response']),
            $this->jsonResponse($fixture['api']['currency_info_nullable_minimum']),
        ]);
        $client = $this->client($http);

        $currency = $client->listCurrencies()->get('bep20_usdt');
        $info = $client->getCurrencyInfo('bep20_usdt');

        self::assertNotNull($currency);
        self::assertNull($currency->minimum);
        self::assertNull($info->minimumTransaction);
        self::assertSame('preserved', $currency->additional['additive_catalog_field']);
        self::assertSame('preserved', $info->additional['additive_info_field']);
    }

    public function test_payment_creation_uses_json_and_validates_returned_identities(): void
    {
        $callbackUrl = 'https://merchant.example/callback?order=secret-token';
        $addressOut = '0x1111111111111111111111111111111111111111';
        $http = new MockHttpClient([
            $this->jsonResponse($this->paymentFixture($callbackUrl, $addressOut)),
        ]);
        $client = $this->client($http);

        $payment = $client->createPayment(new CreatePaymentRequest(
            'bep20_usdt',
            $callbackUrl,
            $addressOut,
            notifyPending: true,
            callbackTransport: CallbackTransport::JsonPost,
            convertToUsdt: true,
        ));

        $request = $http->requests[0];
        $payload = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('POST', $request->getMethod());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(1, $payload['pending']);
        self::assertSame(1, $payload['post']);
        self::assertSame(1, $payload['json']);
        self::assertSame(1, $payload['convert']);
        self::assertSame($addressOut, $payment->addressOut);
        self::assertSame($callbackUrl, $payment->callbackUrl);
        self::assertSame('1.250000000000000000', (string) $payment->minimumTransactionCoin);
    }

    public function test_compatible_payment_reuse_is_returned_without_mutation(): void
    {
        $callbackUrl = 'https://merchant.example/callback?order=one-time-capability';
        $addressOut = '0x1111111111111111111111111111111111111111';
        $response = $this->jsonResponse($this->paymentFixture($callbackUrl, $addressOut));
        $http = new MockHttpClient([$response, $response]);
        $client = $this->client($http);
        $request = new CreatePaymentRequest('bep20_usdt', $callbackUrl, $addressOut);

        $first = $client->createPayment($request);
        $second = $client->createPayment($request);

        self::assertSame($first->addressIn, $second->addressIn);
        self::assertSame((string) $first->minimumTransactionCoin, (string) $second->minimumTransactionCoin);
        self::assertCount(2, $http->requests);
    }

    public function test_payment_creation_is_never_automatically_retried(): void
    {
        $http = new MockHttpClient([
            new Response(503),
            $this->jsonResponse($this->paymentFixture(
                'https://merchant.example/callback?order=secret',
                '0x1111111111111111111111111111111111111111',
            )),
        ]);
        $client = $this->client(
            $http,
            new ClientConfig(retryPolicy: RetryPolicy::safeReads()),
        );

        try {
            $client->createPayment(new CreatePaymentRequest(
                'bep20_usdt',
                'https://merchant.example/callback?order=secret',
                '0x1111111111111111111111111111111111111111',
            ));
            self::fail('Expected payment creation to fail.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->statusCode);
        }

        self::assertCount(1, $http->requests);
    }

    public function test_safe_read_retry_policy_is_explicit_and_bounded(): void
    {
        $http = new MockHttpClient([
            new TestClientException('temporary network failure'),
            new Response(429, ['Retry-After' => '5']),
            $this->jsonResponse([
                'volume_currency' => 'USDT',
                'period_days' => 30,
                'tiers' => [[
                    'volume_from' => '0.00',
                    'volume_to' => null,
                    'fee_percent' => '1.00',
                ]],
            ]),
        ]);
        $delays = [];
        $client = $this->client(
            $http,
            new ClientConfig(retryPolicy: RetryPolicy::safeReads(3, 10, 20)),
            static function (int $milliseconds) use (&$delays): void {
                $delays[] = $milliseconds;
            },
        );

        $pricing = $client->getPricing();

        self::assertSame('USDT', $pricing->volumeCurrency);
        self::assertSame('1.00', (string) $pricing->tiers[0]->feePercent);
        self::assertCount(3, $http->requests);
        self::assertSame([10, 20], $delays);
    }

    public function test_safe_read_retry_honors_http_date_retry_after(): void
    {
        $fixture = ConformanceFixture::load();
        $http = new MockHttpClient([
            new Response(429, ['Retry-After' => $fixture['retry_after']['http_date']]),
            $this->jsonResponse([
                'volume_currency' => 'USDT',
                'period_days' => 30,
                'tiers' => [[
                    'volume_from' => '0.00',
                    'volume_to' => null,
                    'fee_percent' => '1.00',
                ]],
            ]),
        ]);
        $delays = [];
        $client = $this->client(
            $http,
            new ClientConfig(retryPolicy: RetryPolicy::safeReads(2, 10, 20_000)),
            static function (int $milliseconds) use (&$delays): void {
                $delays[] = $milliseconds;
            },
            static fn (): int => $fixture['retry_after']['reference_unix'],
        );

        $client->getPricing();

        self::assertSame([17_000], $delays);
        self::assertCount(2, $http->requests);
    }

    public function test_structured_api_errors_become_typed_exceptions_without_request_uri_leakage(): void
    {
        $callbackUrl = 'https://merchant.example/callback?secret=do-not-log';
        $http = new MockHttpClient([
            $this->jsonResponse([
                'status' => 'error',
                'code' => 1201,
                'error' => 'PAYMENT_NOT_FOUND',
                'message' => 'No payment was found for secret=server-supplied-sensitive-value.',
            ], 404),
        ]);
        $client = $this->client($http);

        try {
            $client->getPaymentLogs('bep20_usdt', $callbackUrl);
            self::fail('Expected a typed API exception.');
        } catch (ApiException $exception) {
            self::assertSame(1201, $exception->apiCode);
            self::assertSame('PAYMENT_NOT_FOUND', $exception->error);
            self::assertStringContainsString('server-supplied-sensitive-value', $exception->apiMessage);
            self::assertStringNotContainsString('do-not-log', $exception->getMessage());
            self::assertStringNotContainsString('server-supplied-sensitive-value', $exception->getMessage());
            self::assertStringNotContainsString('PAYMENT_NOT_FOUND', $exception->getMessage());
        }

        self::assertStringContainsString('callback=https%3A%2F%2Fmerchant.example%2Fcallback%3Fsecret%3Ddo-not-log', (string) $http->requests[0]->getUri());
    }

    public function test_malformed_json_and_numeric_money_are_rejected(): void
    {
        $malformedClient = $this->client(new MockHttpClient([
            new Response(200, ['Content-Type' => 'application/json'], '{'),
        ]));

        try {
            $malformedClient->getPricing();
            self::fail('Expected malformed JSON to fail.');
        } catch (MalformedResponseException $exception) {
            self::assertStringContainsString('malformed JSON', $exception->getMessage());
        }

        $numericMoneyClient = $this->client(new MockHttpClient([
            $this->jsonResponse([
                'ticker' => 'bep20_usdt',
                'status' => 'active',
                'minimum_transaction' => 1.25,
                'confirmations_required' => 12,
                'fee_percent' => '1.00',
            ]),
        ]));

        $this->expectException(MalformedResponseException::class);
        $numericMoneyClient->getCurrencyInfo('bep20_usdt');
    }

    public function test_mismatched_returned_payout_address_fails_closed(): void
    {
        $callbackUrl = 'https://merchant.example/callback?order=sensitive';
        $http = new MockHttpClient([
            $this->jsonResponse($this->paymentFixture(
                $callbackUrl,
                '0x2222222222222222222222222222222222222222',
            )),
        ]);

        $this->expectException(MalformedResponseException::class);
        $this->expectExceptionMessage('payout address');

        $this->client($http)->createPayment(new CreatePaymentRequest(
            'bep20_usdt',
            $callbackUrl,
            '0x1111111111111111111111111111111111111111',
        ));
    }

    public function test_mismatched_returned_callback_identity_fails_closed_without_disclosure(): void
    {
        $callbackUrl = 'https://merchant.example/callback?order=sensitive-capability';
        $http = new MockHttpClient([
            $this->jsonResponse($this->paymentFixture(
                'https://merchant.example/callback?order=other-capability',
                '0x1111111111111111111111111111111111111111',
            )),
        ]);

        try {
            $this->client($http)->createPayment(new CreatePaymentRequest(
                'bep20_usdt',
                $callbackUrl,
                '0x1111111111111111111111111111111111111111',
            ));
            self::fail('Expected callback identity mismatch to fail.');
        } catch (MalformedResponseException $exception) {
            self::assertStringContainsString('callback URL', $exception->getMessage());
            self::assertStringNotContainsString('sensitive-capability', $exception->getMessage());
            self::assertStringNotContainsString('other-capability', $exception->getMessage());
        }
    }

    public function test_pricing_public_key_and_payment_logs_are_typed(): void
    {
        $callbackUrl = 'https://merchant.example/callback?order=capability%2Bvalue';
        $http = new MockHttpClient([
            $this->jsonResponse([
                'volume_currency' => 'USDT',
                'period_days' => 30,
                'tiers' => [[
                    'volume_from' => '0.00',
                    'volume_to' => '10000.00',
                    'fee_percent' => '1.00',
                ]],
            ]),
            new Response(200, ['Content-Type' => 'text/plain'], GoldenCallbackVector::PUBLIC_KEY),
            $this->jsonResponse($this->logsFixture($callbackUrl)),
        ]);
        $client = $this->client($http);

        $pricing = $client->getPricing();
        $publicKey = $client->getCallbackPublicKey();
        $logs = $client->getPaymentLogs('bitcoin_btc', $callbackUrl);

        self::assertSame(30, $pricing->periodDays);
        self::assertStringContainsString('BEGIN PUBLIC KEY', $publicKey->pem);
        self::assertSame(1, $logs->callbacks[0]->vout);
        self::assertSame('0.000970000000000000', (string) $logs->callbacks[0]->valueForwardedCoin);
        self::assertSame(200, $logs->callbacks[0]->deliveryAttempts[0]->responseStatus);
        self::assertStringContainsString('callback=https%3A%2F%2Fmerchant.example%2Fcallback%3Forder%3Dcapability%252Bvalue', (string) $http->requests[2]->getUri());
    }

    private function client(
        MockHttpClient $httpClient,
        ?ClientConfig $config = null,
        ?\Closure $sleeper = null,
        ?\Closure $clock = null,
    ): CryptPaysClient {
        $factory = new HttpFactory();

        return new CryptPaysClient($httpClient, $factory, $factory, $config, $sleeper, $clock);
    }

    /** @param array<string, mixed> $payload */
    private function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /** @return array<string, mixed> */
    private function currencyFixture(): array
    {
        return [
            'name' => 'Tether USD (BEP-20)',
            'ticker' => 'bep20_usdt',
            'minimum' => '1.250000000000000000',
            'decimals' => 18,
            'type' => 'token',
            'asset_name' => 'Tether USD',
            'symbol' => 'USDT',
            'network_key' => 'bsc',
            'network_name' => 'BNB Smart Chain',
            'network_standard' => 'BEP-20',
            'network_family' => 'evm',
            'is_mainnet' => true,
            'confirmations_required' => 12,
        ];
    }

    /** @return array<string, mixed> */
    private function paymentFixture(string $callbackUrl, string $addressOut): array
    {
        return [
            'address_in' => '0x2222222222222222222222222222222222222222',
            'address_out' => $addressOut,
            'callback_url' => $callbackUrl,
            'priority' => 'default',
            'minimum_transaction_coin' => '1.250000000000000000',
            'status' => 'success',
        ];
    }

    /** @return array<string, mixed> */
    private function logsFixture(string $callbackUrl): array
    {
        return [
            'status' => 'success',
            'address_in' => 'bc1qexampledepositaddress0000000000000000000',
            'address_out' => 'bc1qexamplemerchantaddress000000000000000000',
            'callback_url' => $callbackUrl,
            'notify_pending' => false,
            'notify_confirmations' => 3,
            'priority' => 'default',
            'callbacks' => [[
                'uuid' => '9ab63121-41f8-4c56-9c28-c78e9b44b487',
                'txid_in' => str_repeat('a', 64),
                'vout' => 1,
                'txid_out' => str_repeat('b', 64),
                'value_coin' => '0.001000000000000000',
                'value_forwarded_coin' => '0.000970000000000000',
                'confirmations' => 3,
                'last_update' => '2026-10-21T00:00:00.000000Z',
                'result' => 'done',
                'fee_percent' => '1.00',
                'fee_coin' => '0.000030000000000000',
                'price' => null,
                'coin' => 'bitcoin_btc',
                'logs' => [[
                    'request_url' => $callbackUrl,
                    'responses' => 'ok',
                    'response_status' => 200,
                    'next_try' => null,
                    'pending' => 0,
                    'confirmed' => 1,
                ]],
            ]],
        ];
    }
}
