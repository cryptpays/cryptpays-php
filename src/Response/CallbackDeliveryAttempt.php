<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Support\ResponseData;

final readonly class CallbackDeliveryAttempt
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public string $requestUrl,
        public ?string $response,
        public ?int $responseStatus,
        public ?string $nextTry,
        public bool $pending,
        public bool $confirmed,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            ResponseData::string($data, 'request_url', 'payment_log.callbacks[].logs[]'),
            ResponseData::nullableString($data, 'responses', 'payment_log.callbacks[].logs[]'),
            ResponseData::nullableInteger($data, 'response_status', 'payment_log.callbacks[].logs[]'),
            ResponseData::nullableString($data, 'next_try', 'payment_log.callbacks[].logs[]'),
            ResponseData::flag($data, 'pending', 'payment_log.callbacks[].logs[]'),
            ResponseData::flag($data, 'confirmed', 'payment_log.callbacks[].logs[]'),
            ResponseData::additional(
                $data,
                'request_url',
                'responses',
                'response_status',
                'next_try',
                'pending',
                'confirmed',
            ),
        );
    }
}
