<?php

declare(strict_types=1);

namespace SelfUpi\Verifiers;

final class VerificationResult
{
    public const PAID = 'paid';
    public const PENDING = 'pending';
    public const FAILED = 'failed';
    public const UNAVAILABLE = 'unavailable';

    private function __construct(
        public readonly string $state,
        public readonly ?string $utr = null,
        public readonly ?string $providerTxnId = null,
        public readonly ?string $rawResponse = null,
        public readonly ?string $message = null
    ) {
    }

    public static function paid(?string $utr = null, ?string $providerTxnId = null, ?string $raw = null): self
    {
        return new self(self::PAID, $utr, $providerTxnId, $raw);
    }

    public static function pending(?string $message = null, ?string $raw = null): self
    {
        return new self(self::PENDING, null, null, $raw, $message);
    }

    public static function failed(?string $message = null, ?string $raw = null): self
    {
        return new self(self::FAILED, null, null, $raw, $message);
    }

    public static function unavailable(string $message): self
    {
        return new self(self::UNAVAILABLE, null, null, null, $message);
    }

    public function isPaid(): bool
    {
        return $this->state === self::PAID;
    }
}
