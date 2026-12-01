<?php

declare(strict_types=1);

namespace CryptPays\Config;

use CryptPays\Exception\ConfigurationException;

final readonly class RetryPolicy
{
    /** @var list<int> */
    public array $retryableStatusCodes;

    /**
     * @param  list<int>  $retryableStatusCodes
     */
    private function __construct(
        public int $maxAttempts,
        public int $initialDelayMilliseconds,
        public int $maximumDelayMilliseconds,
        array $retryableStatusCodes,
    ) {
        if ($maxAttempts < 1 || $maxAttempts > 5) {
            throw new ConfigurationException('Retry maxAttempts must be between 1 and 5.');
        }

        if ($initialDelayMilliseconds < 0 || $maximumDelayMilliseconds < $initialDelayMilliseconds) {
            throw new ConfigurationException('Retry delays are invalid.');
        }

        foreach ($retryableStatusCodes as $statusCode) {
            if ($statusCode < 400 || $statusCode > 599) {
                throw new ConfigurationException('Retry status codes must be HTTP error status codes.');
            }
        }

        $this->retryableStatusCodes = array_values(array_unique($retryableStatusCodes));
    }

    public static function none(): self
    {
        return new self(1, 0, 0, []);
    }

    /**
     * Applies only to SDK read operations. Payment creation always performs one attempt.
     *
     * @param  list<int>  $retryableStatusCodes
     */
    public static function safeReads(
        int $maxAttempts = 3,
        int $initialDelayMilliseconds = 100,
        int $maximumDelayMilliseconds = 1_000,
        array $retryableStatusCodes = [429, 502, 503, 504],
    ): self {
        return new self(
            $maxAttempts,
            $initialDelayMilliseconds,
            $maximumDelayMilliseconds,
            $retryableStatusCodes,
        );
    }

    public function retriesStatus(int $statusCode): bool
    {
        return in_array($statusCode, $this->retryableStatusCodes, true);
    }

    public function delayBeforeAttempt(int $attempt): int
    {
        if ($attempt <= 1 || $this->initialDelayMilliseconds === 0) {
            return 0;
        }

        $delay = $this->initialDelayMilliseconds * (2 ** ($attempt - 2));

        return min($delay, $this->maximumDelayMilliseconds);
    }
}
