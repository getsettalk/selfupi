<?php

declare(strict_types=1);

namespace SelfUpi\Verifiers;

/**
 * A payment verifier answers one question: has THIS order been paid?
 *
 * Add your own by implementing this interface and registering it in
 * VerifierRegistry::register(). Nothing else in SelfUPI needs to change.
 */
interface VerifierInterface
{
    /** Stable identifier stored on merchants and orders. */
    public function key(): string;

    /** Human-readable name for the dashboard. */
    public function label(): string;

    /** One line explaining what the merchant needs for this verifier. */
    public function description(): string;

    /** True when a background worker can poll for payment without buyer input. */
    public function supportsAutomaticCheck(): bool;

    /** True when the checkout should ask the buyer for a UTR. */
    public function requiresBuyerReference(): bool;

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $merchant
     */
    public function check(array $order, array $merchant): VerificationResult;

    /**
     * Configuration problems that stop this verifier working, as field => message.
     *
     * @param array<string, mixed> $merchant
     * @return array<string, string>
     */
    public function configurationIssues(array $merchant): array;
}
