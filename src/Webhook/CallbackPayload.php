<?php

declare(strict_types=1);

namespace CryptPays\Webhook;

use CryptPays\Enum\CallbackLifecycle;
use CryptPays\Exception\CallbackPayloadException;
use CryptPays\Support\ResponseData;
use CryptPays\ValueObject\DecimalString;

final readonly class CallbackPayload
{
    /** @param array<string, mixed> $additional */
    private function __construct(
        public string $uuid,
        public string $addressIn,
        public string $addressOut,
        public ?string $transactionIdIn,
        public ?int $vout,
        public ?string $transactionIdOut,
        public int $confirmations,
        public DecimalString $valueCoin,
        public DecimalString $valueForwardedCoin,
        public DecimalString $feePercent,
        public DecimalString $feeCoin,
        public ?DecimalString $price,
        public string $coin,
        public string $result,
        public bool $pending,
        public CallbackLifecycle $lifecycle,
        public ?string $valueCoinConvert,
        public ?string $valueForwardedCoinConvert,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        try {
            $value = ResponseData::string($data, 'value', 'callback');
            $valueCoin = ResponseData::string($data, 'value_coin', 'callback');
            $valueForwarded = ResponseData::string($data, 'value_forwarded', 'callback');
            $valueForwardedCoin = ResponseData::string($data, 'value_forwarded_coin', 'callback');

            if ($value !== $valueCoin || $valueForwarded !== $valueForwardedCoin) {
                throw new CallbackPayloadException('Callback amount aliases do not match.');
            }

            $price = array_key_exists('price', $data)
                ? ResponseData::nullableString($data, 'price', 'callback')
                : null;

            $result = ResponseData::string($data, 'result', 'callback');
            $pending = ResponseData::flag($data, 'pending', 'callback');
            $lifecycle = match (true) {
                $pending && $result === CallbackLifecycle::Pending->value => CallbackLifecycle::Pending,
                ! $pending && $result === CallbackLifecycle::Confirmed->value => CallbackLifecycle::Confirmed,
                default => throw new CallbackPayloadException('The callback lifecycle fields are inconsistent.'),
            };

            $uuid = ResponseData::string($data, 'uuid', 'callback');
            $addressIn = ResponseData::string($data, 'address_in', 'callback');
            $addressOut = ResponseData::string($data, 'address_out', 'callback');
            $coin = ResponseData::string($data, 'coin', 'callback');
            $confirmations = ResponseData::integer($data, 'confirmations', 'callback');

            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $uuid) !== 1
                || $addressIn === ''
                || $addressOut === ''
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/D', $coin) !== 1
                || $confirmations < 0) {
                throw new CallbackPayloadException('The verified callback contains an invalid required field.');
            }

            $vout = array_key_exists('vout', $data) ? ResponseData::nullableInteger($data, 'vout', 'callback') : null;
            if ($vout !== null && $vout < 0) {
                throw new CallbackPayloadException('The verified callback contains an invalid output index.');
            }

            return new self(
                $uuid,
                $addressIn,
                $addressOut,
                ResponseData::optionalNullableString($data, 'txid_in', 'callback'),
                $vout,
                ResponseData::optionalNullableString($data, 'txid_out', 'callback'),
                $confirmations,
                new DecimalString($valueCoin),
                new DecimalString($valueForwardedCoin),
                new DecimalString(ResponseData::string($data, 'fee', 'callback')),
                new DecimalString(ResponseData::string($data, 'fee_coin', 'callback')),
                $price === null ? null : new DecimalString($price),
                $coin,
                $result,
                $pending,
                $lifecycle,
                array_key_exists('value_coin_convert', $data)
                    ? ResponseData::nullableString($data, 'value_coin_convert', 'callback')
                    : null,
                array_key_exists('value_forwarded_coin_convert', $data)
                    ? ResponseData::nullableString($data, 'value_forwarded_coin_convert', 'callback')
                    : null,
                ResponseData::additional(
                    $data,
                    'uuid',
                    'address_in',
                    'address_out',
                    'txid_in',
                    'vout',
                    'txid_out',
                    'confirmations',
                    'value',
                    'value_coin',
                    'value_forwarded',
                    'value_forwarded_coin',
                    'fee',
                    'fee_coin',
                    'price',
                    'coin',
                    'result',
                    'pending',
                    'value_coin_convert',
                    'value_forwarded_coin_convert',
                ),
            );
        } catch (CallbackPayloadException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new CallbackPayloadException('The verified callback payload is malformed.', 0, $exception);
        }
    }

    public function isConfirmed(): bool
    {
        return $this->lifecycle === CallbackLifecycle::Confirmed;
    }

    public function isPending(): bool
    {
        return $this->lifecycle === CallbackLifecycle::Pending;
    }
}
