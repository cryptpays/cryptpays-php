<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;

final readonly class PricingTier
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public DecimalString $volumeFrom,
        public ?DecimalString $volumeTo,
        public DecimalString $feePercent,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $volumeTo = ResponseData::nullableString($data, 'volume_to', 'pricing_tier');

        return new self(
            new DecimalString(ResponseData::string($data, 'volume_from', 'pricing_tier')),
            $volumeTo === null ? null : new DecimalString($volumeTo),
            new DecimalString(ResponseData::string($data, 'fee_percent', 'pricing_tier')),
            ResponseData::additional($data, 'volume_from', 'volume_to', 'fee_percent'),
        );
    }

    public function contains(DecimalString $volume): bool
    {
        return $volume->compareTo($this->volumeFrom) >= 0
            && ($this->volumeTo === null || $volume->compareTo($this->volumeTo) < 0);
    }
}
