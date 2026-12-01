<?php

declare(strict_types=1);

namespace CryptPays\Exception;

final class ApiException extends HttpException
{
    /** @var array<string, mixed> */
    public readonly array $validationErrors;

    /**
     * @param  array<string, mixed>  $validationErrors
     */
    public function __construct(
        int $statusCode,
        public readonly int $apiCode,
        public readonly string $error,
        public readonly string $apiMessage,
        array $validationErrors = [],
        ?int $retryAfterSeconds = null,
    ) {
        $this->validationErrors = $validationErrors;
        parent::__construct(
            $statusCode,
            $retryAfterSeconds,
            sprintf('CryptPays API request failed with API code %d.', $apiCode),
            $apiCode,
        );
    }
}
