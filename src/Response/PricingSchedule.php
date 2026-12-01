<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;

final readonly class PricingSchedule
{
    /**
     * @param  list<PricingTier>  $tiers
     * @param  array<string, mixed>  $additional
     */
    private function __construct(
        public string $volumeCurrency,
        public int $periodDays,
        public array $tiers,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $tiers = array_map(
            static fn (mixed $tier): PricingTier => PricingTier::fromArray(
                ResponseData::object($tier, 'pricing.tiers[]'),
            ),
            ResponseData::list($data['tiers'] ?? null, 'pricing.tiers'),
        );

        return new self(
            ResponseData::string($data, 'volume_currency', 'pricing'),
            ResponseData::integer($data, 'period_days', 'pricing'),
            $tiers,
            ResponseData::additional($data, 'volume_currency', 'period_days', 'tiers'),
        );
    }

    public function tierForVolume(DecimalString|string $volume): ?PricingTier
    {
        $decimalVolume = is_string($volume) ? new DecimalString($volume) : $volume;

        foreach ($this->tiers as $tier) {
            if ($tier->contains($decimalVolume)) {
                return $tier;
            }
        }

        return null;
    }
}
