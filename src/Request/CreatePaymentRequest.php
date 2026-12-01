<?php

declare(strict_types=1);

namespace CryptPays\Request;

use CryptPays\Enum\CallbackTransport;
use CryptPays\Enum\PaymentPriority;
use CryptPays\Exception\InvalidArgumentException;

final readonly class CreatePaymentRequest
{
    public function __construct(
        public string $ticker,
        public string $callbackUrl,
        public string $addressOut,
        public bool $notifyPending = false,
        public ?int $confirmations = null,
        public CallbackTransport $callbackTransport = CallbackTransport::JsonPost,
        public PaymentPriority $priority = PaymentPriority::Default,
        public bool $convertToUsdt = false,
    ) {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/D', $ticker) !== 1) {
            throw new InvalidArgumentException('The ticker must be a canonical CryptPays ticker.');
        }

        $callbackParts = parse_url($callbackUrl);
        if (! is_array($callbackParts)
            || ! isset($callbackParts['scheme'], $callbackParts['host'])
            || ! in_array(strtolower($callbackParts['scheme']), ['http', 'https'], true)
            || isset($callbackParts['user'])
            || isset($callbackParts['pass'])
            || isset($callbackParts['fragment'])
            || strlen($callbackUrl) > 2_048) {
            throw new InvalidArgumentException('The callback URL must be an absolute HTTP(S) URL without credentials or a fragment.');
        }

        if ($addressOut === '' || strlen($addressOut) > 500) {
            throw new InvalidArgumentException('The payout address must contain between 1 and 500 bytes.');
        }

        if ($confirmations !== null && $confirmations < 1) {
            throw new InvalidArgumentException('Confirmations must be at least 1 when provided.');
        }
    }

    /** @return array<string, int|string> */
    public function toPayload(): array
    {
        $payload = [
            'callback_url' => $this->callbackUrl,
            'address_out' => $this->addressOut,
            'pending' => $this->notifyPending ? 1 : 0,
            'post' => $this->callbackTransport === CallbackTransport::Get ? 0 : 1,
            'json' => $this->callbackTransport === CallbackTransport::JsonPost ? 1 : 0,
            'priority' => $this->priority->value,
            'convert' => $this->convertToUsdt ? 1 : 0,
        ];

        if ($this->confirmations !== null) {
            $payload['confirmations'] = $this->confirmations;
        }

        return $payload;
    }
}
