<?php

declare(strict_types=1);

namespace CryptPays\Tests\Unit;

use CryptPays\Config\ClientConfig;
use CryptPays\CryptPaysClient;
use CryptPays\Exception\ApiException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Request\CreatePaymentRequest;
use CryptPays\Response\CurrencyCatalog;
use CryptPays\Response\CurrencyInfo;
use CryptPays\Response\Payment;
use CryptPays\Tests\Fixtures\ConformanceFixture;
use CryptPays\Tests\Support\MockHttpClient;
use CryptPays\ValueObject\DecimalString;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ConformanceFixtureTest extends TestCase
{
    public function test_api_success_fixtures_match_typed_contracts(): void
    {
        $fixture = ConformanceFixture::load();
        $catalog = CurrencyCatalog::fromArray($fixture['api']['catalog_response']);
        $info = CurrencyInfo::fromArray($fixture['api']['currency_info_nullable_minimum']);
        $created = Payment::fromArray($fixture['api']['payment_creation_response']);
        $reused = Payment::fromArray($fixture['api']['payment_reuse_response']);

        self::assertNull($catalog->get('bep20_usdt')?->minimum);
        self::assertNull($info->minimumTransaction);
        self::assertNull($created->minimumTransactionCoin);
        self::assertSame($created->addressIn, $reused->addressIn);
        self::assertSame('preserved', $created->additional['additive_payment_field']);
    }

    public function test_structured_error_fixture_preserves_details_but_sanitizes_printable_message(): void
    {
        $fixture = ConformanceFixture::load();
        $error = $fixture['api']['structured_error'];
        $http = new MockHttpClient([
            new Response(
                $error['http_status'],
                ['Content-Type' => 'application/json'],
                json_encode($error['body'], JSON_THROW_ON_ERROR),
            ),
        ]);
        $factory = new HttpFactory();
        $client = new CryptPaysClient($http, $factory, $factory, new ClientConfig());

        try {
            $client->getCurrencyInfo('bep20_usdt');
            self::fail('Expected the structured error fixture to fail.');
        } catch (ApiException $exception) {
            self::assertSame(422, $exception->statusCode);
            self::assertSame(1001, $exception->apiCode);
            self::assertSame('VALIDATION_ERROR', $exception->error);
            self::assertSame($error['body']['errors'], $exception->validationErrors);
            self::assertStringNotContainsString($exception->apiMessage, $exception->getMessage());
            self::assertStringNotContainsString($exception->error, $exception->getMessage());
        }
    }

    public function test_decimal_boundary_fixture_never_uses_float_coercion(): void
    {
        $fixture = ConformanceFixture::load();

        self::assertSame(
            $fixture['api']['decimal_boundaries']['smallest'],
            (string) new DecimalString($fixture['api']['decimal_boundaries']['smallest']),
        );
        self::assertSame(
            $fixture['api']['decimal_boundaries']['large'],
            (string) new DecimalString($fixture['api']['decimal_boundaries']['large']),
        );

        $rejected = 0;
        foreach ($fixture['api']['decimal_boundaries']['invalid'] as $invalid) {
            try {
                new DecimalString($invalid);
                self::fail('Expected an invalid decimal fixture to fail.');
            } catch (\TypeError|MalformedResponseException) {
                $rejected++;
            }
        }

        self::assertSame(3, $rejected);
    }

    public function test_payment_fixture_validates_creation_identity_and_reuse(): void
    {
        $fixture = ConformanceFixture::load();
        $response = new Response(
            200,
            ['Content-Type' => 'application/json'],
            json_encode($fixture['api']['payment_creation_response'], JSON_THROW_ON_ERROR),
        );
        $http = new MockHttpClient([$response, $response]);
        $factory = new HttpFactory();
        $client = new CryptPaysClient($http, $factory, $factory, new ClientConfig());
        $request = new CreatePaymentRequest(
            'bep20_usdt',
            'https://merchant.example/callback?order_id=opaque-001',
            'merchant-address',
        );

        $created = $client->createPayment($request);
        $reused = $client->createPayment($request);

        self::assertSame($created->addressIn, $reused->addressIn);
        self::assertNull($reused->minimumTransactionCoin);
        self::assertCount(2, $http->requests);
    }

    public function test_payment_response_rejects_unknown_priority_and_non_success_status(): void
    {
        $fixture = ConformanceFixture::load();
        $invalidPriority = $fixture['api']['payment_creation_response'];
        $invalidPriority['priority'] = 'urgent';
        $invalidStatus = $fixture['api']['payment_creation_response'];
        $invalidStatus['status'] = 'pending';
        $rejected = 0;

        foreach ([$invalidPriority, $invalidStatus] as $response) {
            try {
                Payment::fromArray($response);
                self::fail('Expected an invalid payment response to be rejected.');
            } catch (MalformedResponseException) {
                $rejected++;
            }
        }

        self::assertSame(2, $rejected);
    }
}
