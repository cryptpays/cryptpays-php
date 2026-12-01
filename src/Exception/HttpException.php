<?php

declare(strict_types=1);

namespace CryptPays\Exception;

class HttpException extends CryptPaysException
{
    public function __construct(
        public readonly int $statusCode,
        public readonly ?int $retryAfterSeconds = null,
        ?string $message = null,
        int $code = 0,
    ) {
        parent::__construct(
            $message ?? sprintf('CryptPays returned unexpected HTTP status %d.', $statusCode),
            $code === 0 ? $statusCode : $code,
        );
    }
}
