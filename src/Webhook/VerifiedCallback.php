<?php

declare(strict_types=1);

namespace CryptPays\Webhook;

use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CallbackRequest;

final readonly class VerifiedCallback
{
    public function __construct(
        public CallbackRequest $request,
        public string $canonicalRequest,
    ) {
    }

    public function jsonPayload(): CallbackPayload
    {
        return $this->payload(CallbackTransport::JsonPost);
    }

    public function formPayload(): CallbackPayload
    {
        return $this->payload(CallbackTransport::FormPost);
    }

    public function getPayload(): CallbackPayload
    {
        return $this->payload(CallbackTransport::Get);
    }

    public function payload(CallbackTransport $transport): CallbackPayload
    {
        return VerifiedCallbackPayloadParser::parse($this->request, $transport);
    }
}
