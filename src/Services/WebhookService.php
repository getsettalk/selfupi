<?php

declare(strict_types=1);

namespace SelfUpi\Services;

use SelfUpi\Core\Config;
use SelfUpi\Core\Http;
use SelfUpi\Core\Logger;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\Order;
use SelfUpi\Models\WebhookDelivery;
use SelfUpi\Support\Money;
use SelfUpi\Support\Signature;

final class WebhookService
{
    /**
     * Test seam: lets the suite capture outbound deliveries instead of making
     * real HTTP calls. Production code never sets this.
     *
     * @var null|callable(string, string, array<string, string>, int): array{status:int, body:string, error:?string, duration_ms:int}
     */
    private static $transport = null;

    /** @param null|callable $transport */
    public static function useTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /**
     * Validation rule for a merchant-supplied webhook URL.
     *
     * Production demands https. A self-hoster who has explicitly set
     * ALLOW_PRIVATE_WEBHOOKS=true is developing locally, where http://localhost
     * is the only thing that works.
     */
    public static function urlRule(): string
    {
        return Config::bool('app.allow_private_webhooks') ? 'url' : 'https_url';
    }

    /**
     * Queues the payment.paid event for an order, if the merchant wants one.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $merchant
     */
    public static function queuePaid(array $order, array $merchant): ?int
    {
        $url = self::resolveUrl($order, $merchant);

        if ($url === null) {
            return null;
        }

        return WebhookDelivery::queue(
            (int) $merchant['id'],
            (int) $order['id'],
            'payment.paid',
            $url,
            self::payload($order, 'payment.paid')
        );
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $merchant
     */
    private static function resolveUrl(array $order, array $merchant): ?string
    {
        foreach ([$order['webhook_url'] ?? null, $merchant['webhook_url'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    public static function payload(array $order, string $event): array
    {
        return [
            'event' => $event,
            'order_id' => (string) $order['order_id'],
            'amount' => Money::toFloat((int) $order['amount_paise']),
            'amount_paise' => (int) $order['amount_paise'],
            'currency' => (string) $order['currency'],
            'status' => (string) $order['status'],
            'customer_name' => $order['customer_name'] ?? null,
            'utr' => $order['utr'] ?? null,
            'paid_at' => Order::iso($order['paid_at'] ?? null),
            'created_at' => Order::iso($order['created_at'] ?? null),
        ];
    }

    /**
     * Delivers one queued webhook. Returns true when it was accepted (2xx).
     *
     * @param array<string, mixed> $delivery
     */
    public static function deliver(array $delivery): bool
    {
        $id = (int) $delivery['id'];
        $attempts = (int) $delivery['attempts'] + 1;
        $maxAttempts = (int) $delivery['max_attempts'];

        $key = ApiKey::activeForMerchant((int) $delivery['merchant_id']);
        $secret = $key === null ? null : ApiKey::webhookSecret($key);

        if ($secret === null) {
            WebhookDelivery::markAttemptFailed($id, $maxAttempts, $maxAttempts, null, 'no_webhook_secret');

            return false;
        }

        $body = (string) $delivery['payload'];
        $signature = Signature::sign($body, $secret);

        $headers = [
            'Content-Type' => 'application/json',
            Signature::HEADER => $signature,
            'X-SelfUPI-Event' => (string) $delivery['event'],
            'X-SelfUPI-Delivery' => (string) $id,
        ];

        $timeout = Config::int('webhooks.timeout', 15);

        $response = self::$transport !== null
            ? (self::$transport)((string) $delivery['url'], $body, $headers, $timeout)
            : Http::request('POST', (string) $delivery['url'], $body, $headers, $timeout);

        $accepted = $response['error'] === null && $response['status'] >= 200 && $response['status'] < 300;

        if ($accepted) {
            WebhookDelivery::markSuccess($id, $response['status'], $response['body'], $attempts);

            return true;
        }

        WebhookDelivery::markAttemptFailed(
            $id,
            $attempts,
            $maxAttempts,
            $response['status'] === 0 ? null : $response['status'],
            $response['error'] ?? ('http_' . $response['status']),
            $response['body']
        );

        Logger::warning('Webhook delivery failed', [
            'delivery_id' => $id,
            'attempt' => $attempts,
            'status' => $response['status'],
            'error' => $response['error'],
        ]);

        return false;
    }

    /** Processes everything that is due. Returns [delivered, failed]. */
    public static function processQueue(int $limit = 25): array
    {
        $delivered = 0;
        $failed = 0;

        foreach (WebhookDelivery::due($limit) as $delivery) {
            if (self::deliver($delivery)) {
                $delivered++;
            } else {
                $failed++;
            }
        }

        return [$delivered, $failed];
    }
}
