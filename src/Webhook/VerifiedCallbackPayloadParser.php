<?php

declare(strict_types=1);

namespace CryptPays\Webhook;

use CryptPays\Enum\CallbackTransport;
use CryptPays\Exception\CallbackPayloadException;
use CryptPays\Request\CallbackRequest;
use JsonException;
use stdClass;

final class VerifiedCallbackPayloadParser
{
    /** @var list<string> */
    private const INTEGER_FIELDS = ['confirmations', 'pending', 'vout'];

    public static function parse(CallbackRequest $request, CallbackTransport $transport): CallbackPayload
    {
        $method = strtoupper($request->method);
        $query = self::parseQuery($request->requestTarget);

        $data = match ($transport) {
            CallbackTransport::Get => self::parseGet($request, $method, $query),
            CallbackTransport::FormPost => self::parseFormPost($request, $method, $query),
            CallbackTransport::JsonPost => self::parseJsonPost($request, $method, $query),
        };

        return CallbackPayload::fromArray($data);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private static function parseGet(CallbackRequest $request, string $method, array $query): array
    {
        if ($method !== 'GET' || $request->rawBody !== '') {
            throw new CallbackPayloadException('A verified GET callback must use GET with an empty body.');
        }

        return self::normalizeIntegerFields($query);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private static function parseFormPost(CallbackRequest $request, string $method, array $query): array
    {
        self::assertPost($method);

        return self::normalizeIntegerFields(self::mergeWithoutConflicts(
            $query,
            self::parseUrlEncoded($request->rawBody, 'callback form body'),
        ));
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private static function parseJsonPost(CallbackRequest $request, string $method, array $query): array
    {
        self::assertPost($method);

        try {
            $object = json_decode($request->rawBody, false, 512, JSON_THROW_ON_ERROR);
            $data = json_decode($request->rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new CallbackPayloadException('The verified callback body is not valid JSON.', 0, $exception);
        }

        if (! $object instanceof stdClass || ! is_array($data) || array_is_list($data)) {
            throw new CallbackPayloadException('The verified callback body must be a JSON object.');
        }

        self::assertUniqueTopLevelJsonKeys($request->rawBody);

        return self::mergeWithoutConflicts($query, $data);
    }

    private static function assertPost(string $method): void
    {
        if ($method !== 'POST') {
            throw new CallbackPayloadException('A verified POST callback must use POST.');
        }
    }

    /** @return array<string, string> */
    private static function parseQuery(string $requestTarget): array
    {
        $queryStart = strpos($requestTarget, '?');

        return $queryStart === false
            ? []
            : self::parseUrlEncoded(substr($requestTarget, $queryStart + 1), 'callback query');
    }

    /** @return array<string, string> */
    private static function parseUrlEncoded(string $encoded, string $context): array
    {
        $parameters = [];

        foreach (explode('&', $encoded) as $pair) {
            if ($pair === '') {
                continue;
            }

            if (str_contains($pair, ';') || preg_match('/%(?![0-9A-Fa-f]{2})/', $pair) === 1) {
                throw new CallbackPayloadException(sprintf('The verified %s contains invalid encoding.', $context));
            }

            [$encodedName, $encodedValue] = array_pad(explode('=', $pair, 2), 2, '');
            $name = urldecode($encodedName);
            $value = urldecode($encodedValue);

            if ($name === '' || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
                throw new CallbackPayloadException(sprintf('The verified %s contains an invalid parameter name.', $context));
            }

            if (array_key_exists($name, $parameters)) {
                throw new CallbackPayloadException(sprintf('The verified %s contains a duplicate parameter.', $context));
            }

            $parameters[$name] = $value;
        }

        return $parameters;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private static function mergeWithoutConflicts(array $query, array $body): array
    {
        if (array_intersect_key($query, $body) !== []) {
            throw new CallbackPayloadException('The verified callback query and body contain conflicting fields.');
        }

        return array_merge($query, $body);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalizeIntegerFields(array $data): array
    {
        foreach (self::INTEGER_FIELDS as $field) {
            if (! array_key_exists($field, $data) || is_int($data[$field])) {
                continue;
            }

            $value = $data[$field];
            if (! is_string($value) || preg_match('/^(?:0|[1-9][0-9]*)$/D', $value) !== 1) {
                throw new CallbackPayloadException('The verified callback contains a malformed integer field.');
            }

            $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if (! is_int($integer)) {
                throw new CallbackPayloadException('The verified callback contains an out-of-range integer field.');
            }

            $data[$field] = $integer;
        }

        return $data;
    }

    private static function assertUniqueTopLevelJsonKeys(string $json): void
    {
        $length = strlen($json);
        $index = 0;
        self::skipWhitespace($json, $index, $length);
        $index++;
        $keys = [];

        while ($index < $length) {
            self::skipWhitespace($json, $index, $length);
            if (($json[$index] ?? null) === '}') {
                return;
            }

            $keyToken = self::readJsonString($json, $index, $length);

            try {
                $key = json_decode($keyToken, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new CallbackPayloadException('The verified callback body contains an invalid JSON field name.', 0, $exception);
            }

            if (! is_string($key) || array_key_exists($key, $keys)) {
                throw new CallbackPayloadException('The verified callback body contains a duplicate JSON field.');
            }
            $keys[$key] = true;

            self::skipWhitespace($json, $index, $length);
            $index++;
            self::skipJsonValue($json, $index, $length);
            self::skipWhitespace($json, $index, $length);

            if (($json[$index] ?? null) === ',') {
                $index++;

                continue;
            }

            return;
        }
    }

    private static function readJsonString(string $json, int &$index, int $length): string
    {
        $start = $index;
        $index++;
        $escaped = false;

        while ($index < $length) {
            $character = $json[$index++];
            if ($escaped) {
                $escaped = false;

                continue;
            }

            if ($character === '\\') {
                $escaped = true;

                continue;
            }

            if ($character === '"') {
                return substr($json, $start, $index - $start);
            }
        }

        throw new CallbackPayloadException('The verified callback body contains an invalid JSON field name.');
    }

    private static function skipJsonValue(string $json, int &$index, int $length): void
    {
        $nestedDepth = 0;
        $inString = false;
        $escaped = false;

        while ($index < $length) {
            $character = $json[$index];

            if ($inString) {
                $index++;
                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($character === '"') {
                $inString = true;
            } elseif ($character === '{' || $character === '[') {
                $nestedDepth++;
            } elseif ($character === '}' || $character === ']') {
                if ($nestedDepth === 0) {
                    return;
                }
                $nestedDepth--;
            } elseif ($character === ',' && $nestedDepth === 0) {
                return;
            }

            $index++;
        }
    }

    private static function skipWhitespace(string $json, int &$index, int $length): void
    {
        while ($index < $length && str_contains(" \t\r\n", $json[$index])) {
            $index++;
        }
    }
}
