<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class ValidationException extends HttpException
{
    /** @param array<string, string> $errors */
    public function __construct(
        private readonly array $errors,
        string $message = 'The submitted data is not valid.',
        string $errorCode = 'invalid_request',
        int $status = 400
    ) {
        parent::__construct($status, $message, $errorCode, ['errors' => $errors]);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
