<?php

declare(strict_types=1);

namespace CryptPays\Request;

use CryptPays\Exception\CallbackVerificationException;
use Psr\Http\Message\RequestInterface;

final readonly class CallbackRequest
{
    public function __construct(
        public string $method,
        public string $host,
        public string $requestTarget,
        public string $rawBody,
        public string $timestamp,
        public string $signature,
    ) {
        if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $method) !== 1) {
            throw new CallbackVerificationException('The callback HTTP method is invalid.');
        }

        if ($host === '' || $host !== trim($host) || preg_match('/[\s\/@?#]/', $host) === 1) {
            throw new CallbackVerificationException('The callback hostname is invalid.');
        }

        $normalizedHost = strtolower($host);
        $isIpAddress = filter_var($normalizedHost, FILTER_VALIDATE_IP) !== false;
        $hostLabels = explode('.', $normalizedHost);
        $validHostLabels = array_filter(
            $hostLabels,
            static fn (string $label): bool => strlen($label) >= 1
                && strlen($label) <= 63
                && preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D', $label) === 1,
        );
        $isHostname = strlen($normalizedHost) <= 253
            && ! str_contains($normalizedHost, ':')
            && count($validHostLabels) === count($hostLabels);

        if (! $isIpAddress && ! $isHostname) {
            throw new CallbackVerificationException('The callback hostname is invalid.');
        }

        if (! str_starts_with($requestTarget, '/')
            || str_contains($requestTarget, '#')
            || preg_match('/[\r\n\x00]/', $requestTarget) === 1) {
            throw new CallbackVerificationException('The callback request target is invalid.');
        }
    }

    public static function fromPsrRequest(RequestInterface $request): self
    {
        return new self(
            $request->getMethod(),
            $request->getUri()->getHost(),
            $request->getRequestTarget(),
            (string) $request->getBody(),
            $request->getHeaderLine('X-CryptPay-Timestamp'),
            $request->getHeaderLine('X-CryptPay-Signature'),
        );
    }
}
