<?php

declare(strict_types=1);

namespace CryptPays\Http;

use Closure;
use CryptPays\Config\ClientConfig;
use CryptPays\Exception\ApiException;
use CryptPays\Exception\HttpException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Exception\RateLimitException;
use CryptPays\Exception\TransportException;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use stdClass;

final readonly class ApiTransport
{
    private Closure $sleeper;

    private Closure $clock;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private ClientConfig $config,
        ?Closure $sleeper = null,
        ?Closure $clock = null,
    ) {
        $this->sleeper = $sleeper ?? static function (int $milliseconds): void {
            if ($milliseconds > 0) {
                usleep($milliseconds * 1_000);
            }
        };
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    public function getJson(string $path, array $query = []): array
    {
        $uri = $this->uri($path, $query);
        $response = $this->send(
            fn (): RequestInterface => $this->requestFactory
                ->createRequest('GET', $uri)
                ->withHeader('Accept', 'application/json')
                ->withHeader('User-Agent', $this->config->userAgent),
            true,
        );

        return $this->decodeJsonResponse($response);
    }

    /**
     * Payment creation is deliberately never retried, even when safe-read retries are enabled.
     *
     * @param  array<string, int|string>  $payload
     * @return array<string, mixed>
     */
    public function postJsonWithoutRetry(string $path, array $payload): array
    {
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new TransportException('The payment request could not be encoded.', 0, $exception);
        }

        $uri = $this->uri($path);
        $response = $this->send(
            function () use ($uri, $json): RequestInterface {
                $request = $this->requestFactory
                    ->createRequest('POST', $uri)
                    ->withHeader('Accept', 'application/json')
                    ->withHeader('Content-Type', 'application/json')
                    ->withHeader('User-Agent', $this->config->userAgent);

                return $request->withBody($this->streamFactory->createStream($json));
            },
            false,
        );

        return $this->decodeJsonResponse($response);
    }

    public function getText(string $path): string
    {
        $uri = $this->uri($path);
        $response = $this->send(
            fn (): RequestInterface => $this->requestFactory
                ->createRequest('GET', $uri)
                ->withHeader('Accept', 'text/plain')
                ->withHeader('User-Agent', $this->config->userAgent),
            true,
        );

        $this->assertSuccessful($response);

        return (string) $response->getBody();
    }

    /**
     * @param  Closure(): RequestInterface  $requestFactory
     */
    private function send(Closure $requestFactory, bool $safeToRetry): ResponseInterface
    {
        $attempt = 1;
        $nextDelayMilliseconds = null;

        while (true) {
            if ($attempt > 1) {
                ($this->sleeper)(
                    $nextDelayMilliseconds ?? $this->config->retryPolicy->delayBeforeAttempt($attempt),
                );
                $nextDelayMilliseconds = null;
            }

            try {
                $response = $this->httpClient->sendRequest($requestFactory());
            } catch (ClientExceptionInterface) {
                if ($safeToRetry && $attempt < $this->config->retryPolicy->maxAttempts) {
                    $attempt++;

                    continue;
                }

                throw new TransportException('The CryptPays request failed before receiving a response.');
            }

            if ($safeToRetry
                && $attempt < $this->config->retryPolicy->maxAttempts
                && $this->config->retryPolicy->retriesStatus($response->getStatusCode())) {
                $nextAttempt = $attempt + 1;
                $retryAfter = $this->retryAfterSeconds($response);

                if ($retryAfter !== null) {
                    $nextDelayMilliseconds = min(
                        $this->config->retryPolicy->maximumDelayMilliseconds,
                        max(
                            $this->config->retryPolicy->delayBeforeAttempt($nextAttempt),
                            $retryAfter * 1_000,
                        ),
                    );
                }

                $attempt = $nextAttempt;

                continue;
            }

            return $response;
        }
    }

    /** @return array<string, mixed> */
    private function decodeJsonResponse(ResponseInterface $response): array
    {
        $this->assertSuccessful($response);
        $body = (string) $response->getBody();

        try {
            $object = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MalformedResponseException('CryptPays returned malformed JSON.', 0, $exception);
        }

        if (! $object instanceof stdClass || ! is_array($data)) {
            throw new MalformedResponseException('CryptPays returned JSON with an unexpected top-level type.');
        }

        return $data;
    }

    private function assertSuccessful(ResponseInterface $response): void
    {
        $statusCode = $response->getStatusCode();
        if ($statusCode === 200) {
            return;
        }

        $retryAfter = $this->retryAfterSeconds($response);
        $body = (string) $response->getBody();

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data = null;
        }

        if (is_array($data)
            && isset($data['code'], $data['error'], $data['message'])
            && is_int($data['code'])
            && is_string($data['error'])
            && is_string($data['message'])) {
            $errors = isset($data['errors']) && is_array($data['errors']) ? $data['errors'] : [];

            throw new ApiException(
                $statusCode,
                $data['code'],
                $data['error'],
                $data['message'],
                $errors,
                $retryAfter,
            );
        }

        if ($statusCode === 429) {
            throw new RateLimitException($statusCode, $retryAfter);
        }

        throw new HttpException($statusCode, $retryAfter);
    }

    private function retryAfterSeconds(ResponseInterface $response): ?int
    {
        $value = trim($response->getHeaderLine('Retry-After'));

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            $seconds = filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 86_400],
            ]);

            return is_int($seconds) ? $seconds : null;
        }

        $date = DateTimeImmutable::createFromFormat(
            '!D, d M Y H:i:s \G\M\T',
            $value,
            new DateTimeZone('UTC'),
        );
        $parseErrors = DateTimeImmutable::getLastErrors();
        if (! $date instanceof DateTimeImmutable
            || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))
            || $date->format('D, d M Y H:i:s \G\M\T') !== $value) {
            return null;
        }

        $now = ($this->clock)();
        if (! is_int($now) || $now < 0) {
            return null;
        }

        return min(86_400, max(0, $date->getTimestamp() - $now));
    }

    /** @param array<string, scalar> $query */
    private function uri(string $path, array $query = []): string
    {
        $uri = $this->config->baseUri.'/'.ltrim($path, '/');

        if ($query !== []) {
            $uri .= '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $uri;
    }
}
