<?php

declare(strict_types=1);

namespace CryptPays\Config;

use CryptPays\Exception\ConfigurationException;

final readonly class ClientConfig
{
    public const DEFAULT_BASE_URI = 'https://api.cryptpays.com/api';

    public string $baseUri;

    public RetryPolicy $retryPolicy;

    public function __construct(
        string $baseUri = self::DEFAULT_BASE_URI,
        public float $connectTimeoutSeconds = 5.0,
        public float $requestTimeoutSeconds = 15.0,
        public string $userAgent = 'cryptpays-sdk-php/0.1.0',
        ?RetryPolicy $retryPolicy = null,
        bool $allowInsecureHttp = false,
    ) {
        $normalizedBaseUri = rtrim($baseUri, '/');
        $parts = parse_url($normalizedBaseUri);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw new ConfigurationException('The CryptPays base URI must be an absolute HTTP(S) URI.');
        }

        if ($parts['scheme'] !== 'https' && ! ($allowInsecureHttp && $parts['scheme'] === 'http')) {
            throw new ConfigurationException('The CryptPays base URI must use HTTPS.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new ConfigurationException('The CryptPays base URI cannot contain credentials, a query, or a fragment.');
        }

        if ($connectTimeoutSeconds <= 0 || $requestTimeoutSeconds <= 0) {
            throw new ConfigurationException('HTTP timeouts must be greater than zero.');
        }

        if ($connectTimeoutSeconds > $requestTimeoutSeconds) {
            throw new ConfigurationException('The connect timeout cannot exceed the request timeout.');
        }

        if (trim($userAgent) === '') {
            throw new ConfigurationException('The user agent cannot be empty.');
        }

        $this->baseUri = $normalizedBaseUri;
        $this->retryPolicy = $retryPolicy ?? RetryPolicy::none();
    }
}
