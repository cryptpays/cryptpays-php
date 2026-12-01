<?php

declare(strict_types=1);

namespace CryptPays\Response;

use CryptPays\Enum\PaymentPriority;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Support\ResponseData;
use ValueError;

final readonly class PaymentLogs
{
    /**
     * @param  list<PaymentLogCallback>  $callbacks
     * @param  array<string, mixed>  $additional
     */
    private function __construct(
        public string $status,
        public string $addressIn,
        public string $addressOut,
        public string $callbackUrl,
        public bool $notifyPending,
        public int $notifyConfirmations,
        public PaymentPriority $priority,
        public array $callbacks,
        public array $additional,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $status = ResponseData::string($data, 'status', 'payment_logs');
        if ($status !== 'success') {
            throw new MalformedResponseException('payment_logs.status must be success.');
        }

        try {
            $priority = PaymentPriority::from(ResponseData::string($data, 'priority', 'payment_logs'));
        } catch (ValueError) {
            throw new MalformedResponseException('payment_logs.priority is not recognized.');
        }

        $callbacks = array_map(
            static fn (mixed $callback): PaymentLogCallback => PaymentLogCallback::fromArray(
                ResponseData::object($callback, 'payment_logs.callbacks[]'),
            ),
            ResponseData::list($data['callbacks'] ?? null, 'payment_logs.callbacks'),
        );

        return new self(
            $status,
            ResponseData::string($data, 'address_in', 'payment_logs'),
            ResponseData::string($data, 'address_out', 'payment_logs'),
            ResponseData::string($data, 'callback_url', 'payment_logs'),
            ResponseData::boolean($data, 'notify_pending', 'payment_logs'),
            ResponseData::integer($data, 'notify_confirmations', 'payment_logs'),
            $priority,
            $callbacks,
            ResponseData::additional(
                $data,
                'status',
                'address_in',
                'address_out',
                'callback_url',
                'notify_pending',
                'notify_confirmations',
                'priority',
                'callbacks',
            ),
        );
    }
}
