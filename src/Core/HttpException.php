<?php

declare(strict_types=1);

namespace SelfUpi\Core;

class HttpException extends \RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        private readonly int $statusCode,
        string $message = '',
        private readonly string $errorCode = 'error',
        private readonly array $extra = []
    ) {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function extra(): array
    {
        return $this->extra;
    }
}
