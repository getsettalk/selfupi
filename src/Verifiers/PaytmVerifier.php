<?php

declare(strict_types=1);

namespace SelfUpi\Verifiers;

use SelfUpi\Core\Config;
use SelfUpi\Core\Http;
use SelfUpi\Core\Logger;
use SelfUpi\Models\Merchant;

/**
 * Automatic verification through a Paytm for Business merchant account, using
 * Paytm's Transaction Status API (v3/order/status).
 *
 * Requirements for the merchant: MID and merchant key from the Paytm business
 * dashboard. SelfUPI stores the key encrypted and never shows it again.
 *
 * NOTE FOR SELF-HOSTERS: this driver is written to Paytm's published checksum
 * scheme but cannot be exercised end-to-end without live credentials. The
 * request building, checksum and response mapping are unit-tested with
 * fixtures; please run one real ₹1 order before you rely on it.
 */
final class PaytmVerifier implements VerifierInterface
{
    private const STATUS_URL_PRODUCTION = 'https://securegw.paytm.in/v3/order/status';
    private const STATUS_URL_STAGING = 'https://securegw-stage.paytm.in/v3/order/status';

    /** @var null|callable(string, string, array<string, string>): array{status:int, body:string, error:?string, duration_ms:int} */
    private $transport;

    /** @param null|callable $transport injected by tests */
    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport;
    }

    public function key(): string
    {
        return 'paytm';
    }

    public function label(): string
    {
        return 'Paytm for Business (automatic)';
    }

    public function description(): string
    {
        return 'SelfUPI asks Paytm whether the order reference was paid. Needs your Paytm MID and merchant key.';
    }

    public function supportsAutomaticCheck(): bool
    {
        return true;
    }

    public function requiresBuyerReference(): bool
    {
        return false;
    }

    public function check(array $order, array $merchant): VerificationResult
    {
        $mid = (string) ($merchant['paytm_mid'] ?? '');
        $key = Merchant::paytmKey($merchant);

        if ($mid === '' || $key === null || $key === '') {
            return VerificationResult::unavailable('Paytm MID or merchant key is missing.');
        }

        $body = [
            'mid' => $mid,
            'orderId' => (string) $order['order_id'],
        ];

        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES);
        $checksum = self::generateSignature($json, $key);

        $payload = (string) json_encode([
            'body' => $body,
            'head' => ['signature' => $checksum],
        ], JSON_UNESCAPED_SLASHES);

        $url = $this->statusUrl($merchant);

        $response = $this->send($url, $payload);

        if ($response['error'] !== null || $response['status'] !== 200) {
            Logger::warning('Paytm status check failed', [
                'order_id' => $order['order_id'],
                'http_status' => $response['status'],
                'error' => $response['error'],
            ]);

            return VerificationResult::unavailable('Paytm did not answer (HTTP ' . $response['status'] . ').');
        }

        return self::interpret($response['body'], (int) $order['amount_paise']);
    }

    /** Exposed for tests: maps a raw Paytm response to a verification result. */
    public static function interpret(string $rawBody, int $expectedPaise): VerificationResult
    {
        $decoded = json_decode($rawBody, true);

        if (!is_array($decoded) || !isset($decoded['body']) || !is_array($decoded['body'])) {
            return VerificationResult::unavailable('Paytm response could not be read.');
        }

        $body = $decoded['body'];
        $resultInfo = is_array($body['resultInfo'] ?? null) ? $body['resultInfo'] : [];
        $status = (string) ($resultInfo['resultStatus'] ?? '');
        $code = (string) ($resultInfo['resultCode'] ?? '');

        $txnAmount = $body['txnAmount'] ?? null;
        $paidPaise = $txnAmount === null ? null : (int) round(((float) $txnAmount) * 100);

        if ($status === 'TXN_SUCCESS') {
            if ($paidPaise !== null && $paidPaise !== $expectedPaise) {
                return VerificationResult::failed(
                    'Paytm reports a different amount for this order.',
                    $rawBody
                );
            }

            return VerificationResult::paid(
                isset($body['bankTxnId']) ? (string) $body['bankTxnId'] : null,
                isset($body['txnId']) ? (string) $body['txnId'] : null,
                $rawBody
            );
        }

        if ($status === 'TXN_FAILURE') {
            // 331 = "No record found" — the buyer simply has not paid yet.
            if ($code === '331') {
                return VerificationResult::pending('No payment recorded yet.', $rawBody);
            }

            return VerificationResult::failed((string) ($resultInfo['resultMsg'] ?? 'Payment failed.'), $rawBody);
        }

        return VerificationResult::pending((string) ($resultInfo['resultMsg'] ?? 'Payment is still pending.'), $rawBody);
    }

    /** @param array<string, mixed> $merchant */
    private function statusUrl(array $merchant): string
    {
        $custom = (string) ($merchant['paytm_status_url'] ?? '');

        if ($custom !== '' && filter_var($custom, FILTER_VALIDATE_URL) !== false) {
            return $custom;
        }

        return Config::bool('paytm.staging') ? self::STATUS_URL_STAGING : self::STATUS_URL_PRODUCTION;
    }

    /** @return array{status:int, body:string, error:?string, duration_ms:int} */
    private function send(string $url, string $payload): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($url, $payload, ['Content-Type' => 'application/json']);
        }

        return Http::request('POST', $url, $payload, ['Content-Type' => 'application/json'], 20);
    }

    // --------------------------------------------------------------- checksum

    /**
     * Paytm's checksum: AES-128-CBC( sha256(payload|salt) . "|" . salt ).
     * The IV below is the fixed value published in Paytm's own SDKs.
     */
    public static function generateSignature(string $payload, string $key, ?string $salt = null): string
    {
        $salt ??= substr(bin2hex(random_bytes(4)), 0, 4);
        $hash = hash('sha256', $payload . '|' . $salt);

        return self::encrypt($hash . '|' . $salt, $key);
    }

    public static function verifySignature(string $payload, string $key, string $signature): bool
    {
        $decrypted = self::decrypt($signature, $key);

        if ($decrypted === null) {
            return false;
        }

        $position = strrpos($decrypted, '|');

        if ($position === false) {
            return false;
        }

        $salt = substr($decrypted, $position + 1);
        $expected = hash('sha256', $payload . '|' . $salt) . '|' . $salt;

        return hash_equals($expected, $decrypted);
    }

    private static function encrypt(string $input, string $key): string
    {
        $encrypted = openssl_encrypt($input, 'AES-128-CBC', $key, 0, '@@@@&&&&####$$$$');

        return $encrypted === false ? '' : $encrypted;
    }

    private static function decrypt(string $input, string $key): ?string
    {
        $decrypted = openssl_decrypt($input, 'AES-128-CBC', $key, 0, '@@@@&&&&####$$$$');

        return $decrypted === false ? null : $decrypted;
    }

    public function configurationIssues(array $merchant): array
    {
        $issues = [];

        if (empty($merchant['upi_id'])) {
            $issues['upi_id'] = 'Add the UPI ID that should receive the money.';
        }

        if (empty($merchant['paytm_mid'])) {
            $issues['paytm_mid'] = 'Add your Paytm MID.';
        }

        if (Merchant::paytmKey($merchant) === null) {
            $issues['paytm_key'] = 'Add your Paytm merchant key.';
        }

        return $issues;
    }
}
