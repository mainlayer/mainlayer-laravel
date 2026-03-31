<?php

namespace Mainlayer\Laravel\Exceptions;

use RuntimeException;
use Throwable;

class MainlayerApiException extends RuntimeException
{
    public function __construct(
        string $message,
        protected int $statusCode = 0,
        protected array $responseBody = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): array
    {
        return $this->responseBody;
    }
}
