<?php

declare(strict_types=1);

namespace CryptPays\Tests\Unit;

use CryptPays\Exception\MalformedResponseException;
use CryptPays\Response\PricingSchedule;
use CryptPays\ValueObject\DecimalString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PricingScheduleTest extends TestCase
{
    #[DataProvider('volumeProvider')]
    public function test_tier_selection_uses_exact_inclusive_lower_and_exclusive_upper_bounds(
        string $volume,
        string $expectedFee,
    ): void {
        $tier = $this->schedule()->tierForVolume($volume);

        self::assertNotNull($tier);
        self::assertSame($expectedFee, (string) $tier->feePercent);
    }

    /** @return array<string, array{string, string}> */
    public static function volumeProvider(): array
    {
        return [
            'zero' => ['0', '1.00'],
            'equivalent decimal scale' => ['0.000', '1.00'],
            'below boundary' => ['9999.999999999999999999', '1.00'],
            'exact boundary' => ['10000.00', '0.75'],
            'large exact value' => ['999999999999999999.999999999999999999', '0.75'],
        ];
    }

    public function test_tier_selection_accepts_a_typed_decimal_value(): void
    {
        $tier = $this->schedule()->tierForVolume(new DecimalString('10000'));

        self::assertNotNull($tier);
        self::assertSame('0.75', (string) $tier->feePercent);
    }

    public function test_invalid_volume_is_rejected_without_float_coercion(): void
    {
        $this->expectException(MalformedResponseException::class);

        $this->schedule()->tierForVolume('1e4');
    }

    private function schedule(): PricingSchedule
    {
        return PricingSchedule::fromArray([
            'volume_currency' => 'USDT',
            'period_days' => 30,
            'tiers' => [
                [
                    'volume_from' => '0.00',
                    'volume_to' => '10000.00',
                    'fee_percent' => '1.00',
                ],
                [
                    'volume_from' => '10000.00',
                    'volume_to' => null,
                    'fee_percent' => '0.75',
                ],
            ],
        ]);
    }
}
