<?php

declare(strict_types=1);

namespace CryptPays\Support;

use CryptPays\Exception\MalformedResponseException;

final class ResponseData
{
    /** @return array<string, mixed> */
    public static function object(mixed $value, string $context): array
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new MalformedResponseException(sprintf('%s must be a JSON object.', $context));
        }

        return $value;
    }

    /** @return list<mixed> */
    public static function list(mixed $value, string $context): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new MalformedResponseException(sprintf('%s must be a JSON array.', $context));
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    public static function string(array $data, string $key, string $context): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value)) {
            throw new MalformedResponseException(sprintf('%s.%s must be a string.', $context, $key));
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    public static function nullableString(array $data, string $key, string $context): ?string
    {
        if (! array_key_exists($key, $data)) {
            throw new MalformedResponseException(sprintf('%s.%s is required.', $context, $key));
        }

        $value = $data[$key] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw new MalformedResponseException(sprintf('%s.%s must be a string or null.', $context, $key));
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    public static function optionalNullableString(array $data, string $key, string $context): ?string
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }

        return self::nullableString($data, $key, $context);
    }

    /** @param array<string, mixed> $data */
    public static function integer(array $data, string $key, string $context): int
    {
        $value = $data[$key] ?? null;

        if (! is_int($value)) {
            throw new MalformedResponseException(sprintf('%s.%s must be an integer.', $context, $key));
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    public static function nullableInteger(array $data, string $key, string $context): ?int
    {
        if (! array_key_exists($key, $data)) {
            throw new MalformedResponseException(sprintf('%s.%s is required.', $context, $key));
        }

        $value = $data[$key] ?? null;

        if ($value !== null && ! is_int($value)) {
            throw new MalformedResponseException(sprintf('%s.%s must be an integer or null.', $context, $key));
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    public static function boolean(array $data, string $key, string $context): bool
    {
        $value = $data[$key] ?? null;

        if (! is_bool($value)) {
            throw new MalformedResponseException(sprintf('%s.%s must be a boolean.', $context, $key));
        }

        return $value;
    }

    /** @param array<string, mixed> $data */
    public static function flag(array $data, string $key, string $context): bool
    {
        $value = $data[$key] ?? null;

        if ($value !== 0 && $value !== 1) {
            throw new MalformedResponseException(sprintf('%s.%s must be 0 or 1.', $context, $key));
        }

        return $value === 1;
    }

    /** @param array<string, mixed> $data */
    public static function decimal(array $data, string $key, string $context): string
    {
        return self::string($data, $key, $context);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function additional(array $data, string ...$knownKeys): array
    {
        return array_diff_key($data, array_fill_keys($knownKeys, true));
    }
}
