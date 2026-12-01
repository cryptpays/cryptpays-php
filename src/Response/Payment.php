<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Enum\PaymentPriority;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;
use ValueError;

final readonly class Payment
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public string $addressIn,
        public string $addressOut,
        public string $callbackUrl,
        public PaymentPriority $priority,
        public ?DecimalString $minimumTransactionCoin,
        public string $status,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $priority = ResponseData::string($data, 'priority', 'payment');

        try {
            $priorityValue = PaymentPriority::from($priority);
        } catch (ValueError) {
            throw new MalformedResponseException('payment.priority is not recognized.');
        }

        $minimum = ResponseData::nullableString($data, 'minimum_transaction_coin', 'payment');

        $status = ResponseData::string($data, 'status', 'payment');
        if ($status !== 'success') {
            throw new MalformedResponseException('payment.status must be success.');
        }

        return new self(
            ResponseData::string($data, 'address_in', 'payment'),
            ResponseData::string($data, 'address_out', 'payment'),
            ResponseData::string($data, 'callback_url', 'payment'),
            $priorityValue,
            $minimum === null ? null : new DecimalString($minimum),
            $status,
            ResponseData::additional(
                $data,
                'address_in',
                'address_out',
                'callback_url',
                'priority',
                'minimum_transaction_coin',
                'status',
            ),
        );
    }
}
