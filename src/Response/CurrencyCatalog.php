<?php

declare(strict_types=1);

namespace CryptPays\Response;

use ArrayIterator;
use Countable;
use CryptPays\Exception\MalformedResponseException;
use IteratorAggregate;
use Traversable;

/** @implements IteratorAggregate<string, Currency> */
final readonly class CurrencyCatalog implements Countable, IteratorAggregate
{
    /** @param array<string, Currency> $currencies */
    private function __construct(public array $currencies)
    {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        if (array_is_list($data) && $data !== []) {
            throw new MalformedResponseException('The currency catalog must be keyed by ticker.');
        }

        $currencies = [];
        foreach ($data as $ticker => $currency) {
            if (! is_string($ticker) || ! is_array($currency)) {
                throw new MalformedResponseException('The currency catalog contains an invalid entry.');
            }

            $parsed = Currency::fromArray($currency);
            if ($parsed->ticker !== $ticker) {
                throw new MalformedResponseException('A currency catalog key does not match its ticker.');
            }

            $currencies[$ticker] = $parsed;
        }

        return new self($currencies);
    }

    public function get(string $ticker): ?Currency
    {
        return $this->currencies[$ticker] ?? null;
    }

    public function count(): int
    {
        return count($this->currencies);
    }

    /** @return Traversable<string, Currency> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->currencies);
    }
}
