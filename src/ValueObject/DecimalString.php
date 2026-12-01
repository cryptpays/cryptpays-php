<?php

declare(strict_types=1);

namespace CryptPays\ValueObject;

use CryptPays\Exception\MalformedResponseException;
use Stringable;

final readonly class DecimalString implements Stringable
{
    public function __construct(public string $value)
    {
        if (preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $value) !== 1) {
            throw new MalformedResponseException('Expected a non-negative, non-scientific decimal string.');
        }
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function compareTo(self $other): int
    {
        [$integer, $fraction] = array_pad(explode('.', $this->value, 2), 2, '');
        [$otherInteger, $otherFraction] = array_pad(explode('.', $other->value, 2), 2, '');

        if (strlen($integer) !== strlen($otherInteger)) {
            return strlen($integer) <=> strlen($otherInteger);
        }

        $integerComparison = strcmp($integer, $otherInteger);
        if ($integerComparison !== 0) {
            return $integerComparison <=> 0;
        }

        $scale = max(strlen($fraction), strlen($otherFraction));
        $fractionComparison = strcmp(
            str_pad($fraction, $scale, '0'),
            str_pad($otherFraction, $scale, '0'),
        );

        return $fractionComparison <=> 0;
    }
}
