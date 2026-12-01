<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;

final readonly class PaymentLogCallback
{
    /**
     * @param  list<CallbackDeliveryAttempt>  $deliveryAttempts
     * @param  array<string, mixed>  $additional
     */
    private function __construct(
        public string $uuid,
        public ?string $transactionIdIn,
        public ?int $vout,
        public ?string $transactionIdOut,
        public DecimalString $valueCoin,
        public DecimalString $valueForwardedCoin,
        public int $confirmations,
        public ?string $lastUpdate,
        public string $result,
        public DecimalString $feePercent,
        public DecimalString $feeCoin,
        public ?DecimalString $price,
        public string $coin,
        public array $deliveryAttempts,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $price = ResponseData::nullableString($data, 'price', 'payment_log.callbacks[]');
        $attempts = array_map(
            static fn (mixed $attempt): CallbackDeliveryAttempt => CallbackDeliveryAttempt::fromArray(
                ResponseData::object($attempt, 'payment_log.callbacks[].logs[]'),
            ),
            ResponseData::list($data['logs'] ?? null, 'payment_log.callbacks[].logs'),
        );

        return new self(
            ResponseData::string($data, 'uuid', 'payment_log.callbacks[]'),
            ResponseData::nullableString($data, 'txid_in', 'payment_log.callbacks[]'),
            array_key_exists('vout', $data)
                ? ResponseData::nullableInteger($data, 'vout', 'payment_log.callbacks[]')
                : null,
            ResponseData::nullableString($data, 'txid_out', 'payment_log.callbacks[]'),
            new DecimalString(ResponseData::string($data, 'value_coin', 'payment_log.callbacks[]')),
            new DecimalString(ResponseData::string($data, 'value_forwarded_coin', 'payment_log.callbacks[]')),
            ResponseData::integer($data, 'confirmations', 'payment_log.callbacks[]'),
            ResponseData::nullableString($data, 'last_update', 'payment_log.callbacks[]'),
            ResponseData::string($data, 'result', 'payment_log.callbacks[]'),
            new DecimalString(ResponseData::string($data, 'fee_percent', 'payment_log.callbacks[]')),
            new DecimalString(ResponseData::string($data, 'fee_coin', 'payment_log.callbacks[]')),
            $price === null ? null : new DecimalString($price),
            ResponseData::string($data, 'coin', 'payment_log.callbacks[]'),
            $attempts,
            ResponseData::additional(
                $data,
                'uuid',
                'txid_in',
                'vout',
                'txid_out',
                'value_coin',
                'value_forwarded_coin',
                'confirmations',
                'last_update',
                'result',
                'fee_percent',
                'fee_coin',
                'price',
                'coin',
                'logs',
            ),
        );
    }
}
