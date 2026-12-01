<?php

declare(strict_types=1);

namespace CryptPays;

use Closure;
use CryptPays\Config\ClientConfig;
use CryptPays\Exception\InvalidArgumentException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Http\ApiTransport;
use CryptPays\Request\CreatePaymentRequest;
use CryptPays\Response\CurrencyCatalog;
use CryptPays\Response\CurrencyInfo;
use CryptPays\Response\Payment;
use CryptPays\Response\PaymentLogs;
use CryptPays\Response\PricingSchedule;
use CryptPays\ValueObject\CallbackPublicKey;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class CryptPaysClient
{
    private ApiTransport $transport;

    public function __construct(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ?ClientConfig $config = null,
        ?Closure $sleeper = null,
        ?Closure $clock = null,
    ) {
        $this->transport = new ApiTransport(
            $httpClient,
            $requestFactory,
            $streamFactory,
            $config ?? new ClientConfig(),
            $sleeper,
            $clock,
        );
    }

    public static function create(?ClientConfig $config = null): self
    {
        $resolvedConfig = $config ?? new ClientConfig();
        $httpFactory = new HttpFactory();

        return new self(
            new Client([
                'connect_timeout' => $resolvedConfig->connectTimeoutSeconds,
                'timeout' => $resolvedConfig->requestTimeoutSeconds,
                'allow_redirects' => false,
                'http_errors' => false,
            ]),
            $httpFactory,
            $httpFactory,
            $resolvedConfig,
        );
    }

    public function listCurrencies(): CurrencyCatalog
    {
        return CurrencyCatalog::fromArray($this->transport->getJson('cryptocurrencies'));
    }

    public function getCurrencyInfo(string $ticker): CurrencyInfo
    {
        return CurrencyInfo::fromArray($this->transport->getJson($this->tickerPath($ticker).'/info'));
    }

    public function createPayment(CreatePaymentRequest $request): Payment
    {
        $payment = Payment::fromArray(
            $this->transport->postJsonWithoutRetry(
                $this->tickerPath($request->ticker).'/create',
                $request->toPayload(),
            ),
        );

        if (! hash_equals($request->addressOut, $payment->addressOut)) {
            throw new MalformedResponseException('The returned payout address does not match the requested address.');
        }

        if (! hash_equals($request->callbackUrl, $payment->callbackUrl)) {
            throw new MalformedResponseException('The returned callback URL does not match the requested callback URL.');
        }

        return $payment;
    }

    public function getPricing(): PricingSchedule
    {
        return PricingSchedule::fromArray($this->transport->getJson('pricing'));
    }

    public function getCallbackPublicKey(): CallbackPublicKey
    {
        return new CallbackPublicKey($this->transport->getText('pubkey'));
    }

    /**
     * Server-side reconciliation only. The callback URL is a capability-sensitive identifier.
     */
    public function getPaymentLogs(string $ticker, string $callbackUrl): PaymentLogs
    {
        $this->assertCallbackUrl($callbackUrl);

        $logs = PaymentLogs::fromArray(
            $this->transport->getJson(
                $this->tickerPath($ticker).'/logs',
                ['callback' => $callbackUrl],
            ),
        );

        if (! hash_equals($callbackUrl, $logs->callbackUrl)) {
            throw new MalformedResponseException('The payment logs callback identity does not match the request.');
        }

        return $logs;
    }

    private function tickerPath(string $ticker): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/D', $ticker) !== 1) {
            throw new InvalidArgumentException('The ticker must be a canonical CryptPays ticker.');
        }

        return rawurlencode($ticker);
    }

    private function assertCallbackUrl(string $callbackUrl): void
    {
        $parts = parse_url($callbackUrl);

        if (! is_array($parts)
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || strlen($callbackUrl) > 2_048) {
            throw new InvalidArgumentException('The callback URL is invalid.');
        }
    }
}
