<?php

declare(strict_types=1);

/**
 * Drop-in SelfUPI client for a PHP site. No dependencies.
 *
 *   $api = new SelfUpiClient('https://pay.yourhost.com', getenv('SELFUPI_KEY'));
 *   $order = $api->createOrder(499.00, 'Rahul', 'https://yoursite.com/selfupi-webhook.php');
 */
final class SelfUpiClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey
    ) {
    }

    /** @return array<string, mixed> */
    public function createOrder(
        float|string $amount,
        string $customerName = '',
        string $webhookUrl = '',
        string $idempotencyKey = ''
    ): array {
        $body = ['amount' => $amount];

        if ($customerName !== '') {
            $body['customer_name'] = $customerName;
        }

        if ($webhookUrl !== '') {
            $body['webhook_url'] = $webhookUrl;
        }

        if ($idempotencyKey !== '') {
            $body['idempotency_key'] = $idempotencyKey;
        }

        return $this->request('POST', '/api/v1/orders', $body);
    }

    /** @return array<string, mixed> */
    public function orderStatus(string $orderId): array
    {
        return $this->request('GET', '/api/v1/orders/' . rawurlencode($orderId));
    }

    /**
     * Verifies a webhook. Call it with the RAW request body — not the parsed
     * array — or the signature will never match.
     */
    public static function verifyWebhook(string $rawBody, string $signatureHeader, string $secret, int $tolerance = 300): bool
    {
        parse_str(str_replace(',', '&', $signatureHeader), $parts);

        $timestamp = (int) ($parts['t'] ?? 0);
        $given = (string) ($parts['v1'] ?? '');

        if ($timestamp === 0 || $given === '') {
            return false;
        }

        if ($tolerance > 0 && abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret), $given);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $handle = curl_init(rtrim($this->baseUrl, '/') . $path);

        $headers = ['X-API-Key: ' . $this->apiKey, 'Accept: application/json'];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $response = curl_exec($handle);
        $error = curl_error($handle);
        curl_close($handle);

        if ($response === false) {
            return ['ok' => false, 'error' => 'network_error', 'message' => $error];
        }

        $decoded = json_decode((string) $response, true);

        return is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'bad_response'];
    }
}
