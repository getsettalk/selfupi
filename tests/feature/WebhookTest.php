<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use SelfUpi\Models\ApiKey;
use SelfUpi\Models\Order;
use SelfUpi\Models\WebhookDelivery;
use SelfUpi\Services\OrderService;
use SelfUpi\Services\WebhookService;
use SelfUpi\Support\Signature;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;
use SelfUpi\Verifiers\VerificationResult;

/**
 * @return array{order_id: string, shop: array<string, mixed>}
 */
function paid_order_with_webhook(string $url = 'https://merchant.example/hook'): array
{
    $shop = make_merchant('hooks' . random_int(1000, 9999) . '@example.test');

    $orderId = json_body(api_call('POST', '/api/v1/orders', [
        'amount' => 1200,
        'customer_name' => 'Priya',
        'webhook_url' => $url,
    ], ['x-api-key' => $shop['key']]))['order_id'];

    $order = Order::findByOrderId($orderId);
    OrderService::markPaid($order, $shop['merchant'], VerificationResult::paid('412345678901'));

    return ['order_id' => $orderId, 'shop' => $shop];
}

Suite::group('Webhooks');

Suite::test('a paid order queues a signed payment.paid delivery', function (): void {
    test_boot();
    $context = paid_order_with_webhook();

    $order = Order::findByOrderId($context['order_id']);
    $deliveries = WebhookDelivery::forOrder((int) $order['id']);

    Assert::same(1, count($deliveries));

    $payload = json_decode($deliveries[0]['payload'], true);

    Assert::same('payment.paid', $payload['event']);
    Assert::same($context['order_id'], $payload['order_id']);
    Assert::equals(1200, $payload['amount'], 'JSON numbers lose the .0, so compare loosely');
    Assert::same(120000, $payload['amount_paise']);
    Assert::same('paid', $payload['status']);
    Assert::same('412345678901', $payload['utr']);
    Assert::same('Priya', $payload['customer_name']);
    Assert::notNull($payload['paid_at']);
});

Suite::test('no webhook is queued when the merchant has not configured one', function (): void {
    test_boot();
    $shop = make_merchant();

    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];
    $order = Order::findByOrderId($orderId);

    OrderService::markPaid($order, $shop['merchant'], VerificationResult::paid('999999999999'));

    Assert::same(0, count(WebhookDelivery::forOrder((int) $order['id'])));
});

Suite::test('the order webhook_url overrides the account default', function (): void {
    test_boot();
    $shop = make_merchant();

    SelfUpi\Models\Merchant::update((int) $shop['merchant']['id'], ['webhook_url' => 'https://default.example/hook']);
    $merchant = SelfUpi\Models\Merchant::find((int) $shop['merchant']['id']);

    $orderId = json_body(api_call('POST', '/api/v1/orders', [
        'amount' => 100,
        'webhook_url' => 'https://per-order.example/hook',
    ], ['x-api-key' => $shop['key']]))['order_id'];

    $order = Order::findByOrderId($orderId);
    OrderService::markPaid($order, $merchant, VerificationResult::paid('123123123123'));

    Assert::same('https://per-order.example/hook', WebhookDelivery::forOrder((int) $order['id'])[0]['url']);
});

Suite::test('the delivery carries a signature the receiver can verify', function (): void {
    test_boot();
    $context = paid_order_with_webhook();
    $captured = null;

    WebhookService::useTransport(function (string $url, string $body, array $headers) use (&$captured): array {
        $captured = compact('url', 'body', 'headers');

        return ['status' => 200, 'body' => 'ok', 'error' => null, 'duration_ms' => 12];
    });

    [$delivered, $failed] = WebhookService::processQueue();
    WebhookService::useTransport(null);

    Assert::same(1, $delivered);
    Assert::same(0, $failed);
    Assert::notNull($captured);

    $secret = ApiKey::webhookSecret(ApiKey::activeForMerchant((int) $context['shop']['merchant']['id']));

    Assert::true(
        Signature::verify($captured['body'], $captured['headers'][Signature::HEADER], (string) $secret),
        'the receiver can verify the signature with the shown secret'
    );

    Assert::same('payment.paid', $captured['headers']['X-SelfUPI-Event']);
    Assert::same('application/json', $captured['headers']['Content-Type']);
});

Suite::test('a receiver using the wrong secret rejects the delivery', function (): void {
    test_boot();
    paid_order_with_webhook();
    $captured = null;

    WebhookService::useTransport(function (string $url, string $body, array $headers) use (&$captured): array {
        $captured = compact('body', 'headers');

        return ['status' => 200, 'body' => 'ok', 'error' => null, 'duration_ms' => 1];
    });

    WebhookService::processQueue();
    WebhookService::useTransport(null);

    Assert::false(
        Signature::verify($captured['body'], $captured['headers'][Signature::HEADER], 'whsec_someone_elses'),
        'a wrong secret must not verify'
    );
});

Suite::test('a 500 from the receiver schedules a retry with backoff', function (): void {
    test_boot();
    $context = paid_order_with_webhook();

    WebhookService::useTransport(static fn (): array => ['status' => 500, 'body' => 'boom', 'error' => null, 'duration_ms' => 3]);

    [$delivered, $failed] = WebhookService::processQueue();
    WebhookService::useTransport(null);

    Assert::same(0, $delivered);
    Assert::same(1, $failed);

    $delivery = WebhookDelivery::forOrder((int) Order::findByOrderId($context['order_id'])['id'])[0];

    Assert::same('pending', $delivery['status'], 'still queued for another attempt');
    Assert::same(1, (int) $delivery['attempts']);
    Assert::same(500, (int) $delivery['response_code']);
    Assert::notNull($delivery['next_attempt_at']);
    Assert::true(strtotime((string) $delivery['next_attempt_at'] . ' UTC') > time(), 'retry is in the future');
});

Suite::test('a delivery gives up after the configured attempts', function (): void {
    test_boot();
    $context = paid_order_with_webhook();

    WebhookService::useTransport(static fn (): array => ['status' => 0, 'body' => '', 'error' => 'timeout', 'duration_ms' => 15000]);

    $orderRow = Order::findByOrderId($context['order_id']);

    for ($attempt = 0; $attempt < 8; $attempt++) {
        $delivery = WebhookDelivery::forOrder((int) $orderRow['id'])[0];

        if ($delivery['status'] !== 'pending') {
            break;
        }

        WebhookDelivery::retryNow((int) $delivery['id']);
        WebhookService::processQueue();
    }

    WebhookService::useTransport(null);

    $final = WebhookDelivery::forOrder((int) $orderRow['id'])[0];

    Assert::same('failed', $final['status']);
    Assert::same(6, (int) $final['attempts'], 'exactly max_attempts tries');
    Assert::null($final['next_attempt_at']);
    Assert::contains('timeout', (string) $final['error']);
});

Suite::test('a delivery that is already due is not sent twice by one pass', function (): void {
    test_boot();
    paid_order_with_webhook();
    $calls = 0;

    WebhookService::useTransport(function () use (&$calls): array {
        $calls++;

        return ['status' => 200, 'body' => 'ok', 'error' => null, 'duration_ms' => 1];
    });

    WebhookService::processQueue();
    WebhookService::processQueue();
    WebhookService::useTransport(null);

    Assert::same(1, $calls, 'a delivered webhook leaves the queue');
});

Suite::test('rotating the secret changes the signature for later deliveries', function (): void {
    test_boot();
    $context = paid_order_with_webhook();

    $merchantId = (int) $context['shop']['merchant']['id'];
    $oldSecret = ApiKey::webhookSecret(ApiKey::activeForMerchant($merchantId));
    $newSecret = ApiKey::rotateSecret((int) ApiKey::activeForMerchant($merchantId)['id']);

    Assert::true($oldSecret !== $newSecret, 'the secret actually changed');

    $captured = null;
    WebhookService::useTransport(function (string $url, string $body, array $headers) use (&$captured): array {
        $captured = compact('body', 'headers');

        return ['status' => 200, 'body' => 'ok', 'error' => null, 'duration_ms' => 1];
    });

    WebhookService::processQueue();
    WebhookService::useTransport(null);

    Assert::true(Signature::verify($captured['body'], $captured['headers'][Signature::HEADER], $newSecret), 'new secret verifies');
    Assert::false(Signature::verify($captured['body'], $captured['headers'][Signature::HEADER], (string) $oldSecret), 'old secret does not');
});
