<?php

declare(strict_types=1);

namespace SelfUpi\Support;

/**
 * Builds UPI deep links (NPCI "upi://pay" intent format).
 *
 * The order id travels in BOTH `tr` (transaction reference) and `tn` (note) so
 * that reconciliation works whichever field the bank echoes back.
 */
final class Upi
{
    /** @return array<string, string> */
    public static function params(
        string $upiId,
        string $payeeName,
        int $amountPaise,
        string $orderId,
        ?string $note = null
    ): array {
        $params = [
            'pa' => $upiId,
            'pn' => self::cleanName($payeeName),
            'am' => Money::toRupees($amountPaise),
            'cu' => 'INR',
            'tr' => $orderId,
            'tn' => self::cleanNote($note ?? $orderId),
        ];

        return $params;
    }

    public static function link(
        string $upiId,
        string $payeeName,
        int $amountPaise,
        string $orderId,
        ?string $note = null,
        string $scheme = 'upi'
    ): string {
        $params = self::params($upiId, $payeeName, $amountPaise, $orderId, $note);

        return $scheme . '://pay?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * App-specific schemes. Falls back to the generic upi:// link where the app
     * has no dedicated scheme.
     *
     * @return array<string, string>
     */
    public static function appLinks(
        string $upiId,
        string $payeeName,
        int $amountPaise,
        string $orderId,
        ?string $note = null
    ): array {
        $query = substr(self::link($upiId, $payeeName, $amountPaise, $orderId, $note), strlen('upi://pay?'));

        return [
            'any' => 'upi://pay?' . $query,
            'gpay' => 'tez://upi/pay?' . $query,
            'phonepe' => 'phonepe://pay?' . $query,
            'paytm' => 'paytmmp://pay?' . $query,
            'bhim' => 'bhim://pay?' . $query,
        ];
    }

    public static function isValidId(string $upiId): bool
    {
        return preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9._-]{1,48})@[a-zA-Z][a-zA-Z0-9]{1,30}$/', $upiId) === 1;
    }

    private static function cleanName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9 .&-]/', '', $name) ?? '';
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');

        return $name === '' ? 'Merchant' : mb_substr($name, 0, 50);
    }

    private static function cleanNote(string $note): string
    {
        $note = preg_replace('/[^A-Za-z0-9 ._-]/', '', $note) ?? '';

        return mb_substr(trim($note), 0, 50);
    }
}
