<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Exception\MalformedResponseException;
use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;

final readonly class CurrencyInfo
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public string $ticker,
        public string $status,
        public ?DecimalString $minimumTransaction,
        public int $confirmationsRequired,
        public DecimalString $feePercent,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $minimum = ResponseData::nullableString($data, 'minimum_transaction', 'currency_info');

        $status = ResponseData::string($data, 'status', 'currency_info');
        if ($status !== 'active') {
            throw new MalformedResponseException('currency_info.status must be active.');
        }

        return new self(
            ResponseData::string($data, 'ticker', 'currency_info'),
            $status,
            $minimum === null ? null : new DecimalString($minimum),
            ResponseData::integer($data, 'confirmations_required', 'currency_info'),
            new DecimalString(ResponseData::string($data, 'fee_percent', 'currency_info')),
            ResponseData::additional(
                $data,
                'ticker',
                'status',
                'minimum_transaction',
                'confirmations_required',
                'fee_percent',
            ),
        );
    }
}
