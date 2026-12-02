<?php

declare(strict_types=1);

namespace SelfUpi\Verifiers;

use SelfUpi\Models\PaymentAttempt;

/**
 * Manual verification: the buyer pays with any UPI app, enters the 12-digit UTR
 * on the checkout page, and the merchant accepts or rejects the claim.
 *
 * Works for every merchant with no bank integration at all, which is why it is
 * the default. Nothing is marked paid without a human (or an explicit
 * auto-approve setting) saying so.
 */
final class ManualVerifier implements VerifierInterface
{
    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Manual UTR approval';
    }

    public function description(): string
    {
        return 'The buyer enters the UPI reference (UTR) after paying and you approve it from the dashboard. No bank API needed.';
    }

    public function supportsAutomaticCheck(): bool
    {
        return false;
    }

    public function requiresBuyerReference(): bool
    {
        return true;
    }

    public function check(array $order, array $merchant): VerificationResult
    {
        $accepted = PaymentAttempt::acceptedForOrder((int) $order['id']);

        if ($accepted !== null) {
            return VerificationResult::paid((string) $accepted['utr']);
        }

        $latest = PaymentAttempt::latestForOrder((int) $order['id']);

        if ($latest === null) {
            return VerificationResult::pending('Waiting for the buyer to submit a UPI reference.');
        }

        if ($latest['status'] === PaymentAttempt::STATUS_REJECTED) {
            return VerificationResult::failed('The submitted reference was rejected.');
        }

        return VerificationResult::pending('Reference submitted, waiting for the merchant to approve.');
    }

    public function configurationIssues(array $merchant): array
    {
        $issues = [];

        if (empty($merchant['upi_id'])) {
            $issues['upi_id'] = 'Add the UPI ID that should receive the money.';
        }

        return $issues;
    }
}
