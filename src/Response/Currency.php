<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;

final readonly class Currency
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public string $name,
        public string $ticker,
        public ?DecimalString $minimum,
        public int $decimals,
        public string $type,
        public string $assetName,
        public string $symbol,
        public string $networkKey,
        public string $networkName,
        public ?string $networkStandard,
        public string $networkFamily,
        public bool $isMainnet,
        public int $confirmationsRequired,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $minimum = ResponseData::nullableString($data, 'minimum', 'currency');

        return new self(
            ResponseData::string($data, 'name', 'currency'),
            ResponseData::string($data, 'ticker', 'currency'),
            $minimum === null ? null : new DecimalString($minimum),
            ResponseData::integer($data, 'decimals', 'currency'),
            ResponseData::string($data, 'type', 'currency'),
            ResponseData::string($data, 'asset_name', 'currency'),
            ResponseData::string($data, 'symbol', 'currency'),
            ResponseData::string($data, 'network_key', 'currency'),
            ResponseData::string($data, 'network_name', 'currency'),
            ResponseData::nullableString($data, 'network_standard', 'currency'),
            ResponseData::string($data, 'network_family', 'currency'),
            ResponseData::boolean($data, 'is_mainnet', 'currency'),
            ResponseData::integer($data, 'confirmations_required', 'currency'),
            ResponseData::additional(
                $data,
                'name',
                'ticker',
                'minimum',
                'decimals',
                'type',
                'asset_name',
                'symbol',
                'network_key',
                'network_name',
                'network_standard',
                'network_family',
                'is_mainnet',
                'confirmations_required',
            ),
        );
    }
}
