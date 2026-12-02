<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use SelfUpi\Core\Db;
use SelfUpi\Core\Request;
use SelfUpi\Http\Kernel;
use SelfUpi\Models\Order;
use SelfUpi\Models\PaymentAttempt;
use SelfUpi\Models\WebhookDelivery;
use SelfUpi\Services\OrderService;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

Suite::group('Hosted checkout');

Suite::test('the checkout page renders the amount, payee and a QR', function (): void {
    test_boot();
    $shop = make_merchant();

    $orderId = json_body(api_call('POST', '/api/v1/orders', [
        'amount' => 1499,
        'customer_name' => 'Rahul',
    ], ['x-api-key' => $shop['key']]))['order_id'];

    $response = Kernel::handle(Request::create('GET', '/pay/' . $orderId));
    $html = $response->body();

    Assert::same(200, $response->status());
    Assert::contains('₹1,499.00', $html);
    Assert::contains('Test Shop', $html);
    Assert::contains('<svg', $html, 'QR is inlined');
    Assert::contains($orderId, $html);
    Assert::contains('testshop@okaxis', $html);
    Assert::contains('upi://pay?', $html, 'generic UPI link present');
    Assert::contains('tez://upi/pay?', $html, 'Google Pay link present');
});

Suite::test('the checkout page is framable and uncached, other pages are not framable', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 10], ['x-api-key' => $shop['key']]))['order_id'];

    $checkout = Kernel::handle(Request::create('GET', '/pay/' . $orderId, ['embed' => '1']));

    Assert::same('no-store', $checkout->headers()['Cache-Control'] ?? '');

    $security = (new ReflectionMethod($checkout, 'securityHeaders'));
    $security->setAccessible(true);
    $headers = $security->invoke($checkout);

    Assert::false(isset($headers['X-Frame-Options']), 'the checkout must not block framing');
    Assert::same('frame-ancestors *', $headers['Content-Security-Policy'] ?? '');

    // An ordinary page keeps the default clickjacking protection.
    $home = Kernel::handle(Request::create('GET', '/'));
    $homeHeaders = (new ReflectionMethod($home, 'securityHeaders'));
    $homeHeaders->setAccessible(true);

    Assert::same('SAMEORIGIN', $homeHeaders->invoke($home)['X-Frame-Options'] ?? '');
});

Suite::test('an unknown order id gives a 404 page, not a stack trace', function (): void {
    test_boot();

    $response = Kernel::handle(Request::create('GET', '/pay/ORDZZZZZZZZZZZZ'));

    Assert::same(404, $response->status());
    Assert::notContains('Stack trace', $response->body());
});

Suite::test('the QR endpoint serves SVG and PNG', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 10], ['x-api-key' => $shop['key']]))['order_id'];

    $svg = Kernel::handle(Request::create('GET', '/pay/' . $orderId . '/qr'));
    Assert::contains('image/svg+xml', $svg->headers()['Content-Type']);
    Assert::contains('<svg', $svg->body());

    if (function_exists('imagecreatetruecolor')) {
        $png = Kernel::handle(Request::create('GET', '/pay/' . $orderId . '/qr', ['format' => 'png']));
        Assert::same('image/png', $png->headers()['Content-Type']);
        Assert::same("\x89PNG", substr($png->body(), 0, 4));
    }
});

Suite::test('the status endpoint reports a live countdown', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 10], ['x-api-key' => $shop['key']]))['order_id'];

    $body = json_body(Kernel::handle(Request::create('GET', '/pay/' . $orderId . '/status')));

    Assert::same('pending', $body['status']);
    Assert::true($body['seconds_left'] > 0 && $body['seconds_left'] <= 300, 'countdown within the TTL');
});

Suite::group('Manual verification flow');

Suite::test('a buyer reference is stored and waits for approval', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 500], ['x-api-key' => $shop['key']]))['order_id'];

    $response = api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '412345678901']);
    $body = json_body($response);

    Assert::same(200, $response->status());
    Assert::true($body['ok']);
    Assert::same('pending', $body['status'], 'not paid on the buyer\'s word alone');

    $order = Order::findByOrderId($orderId);
    Assert::same('pending', $order['status']);
    Assert::same(1, PaymentAttempt::countPendingForMerchant((int) $shop['merchant']['id']));
});

Suite::test('a malformed UTR is rejected with a helpful message', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 500], ['x-api-key' => $shop['key']]))['order_id'];

    foreach (['123', 'abc-def-ghi', str_repeat('9', 30), ''] as $bad) {
        $response = api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => $bad]);

        Assert::same(400, $response->status(), 'rejects ' . var_export($bad, true));
        Assert::same('invalid_request', json_body($response)['error']);
    }
});

Suite::test('the same UTR cannot be reused for a second order', function (): void {
    test_boot();
    $shop = make_merchant();

    $first = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];
    $second = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];

    Assert::same(200, api_call('POST', '/pay/' . $first . '/reference', ['utr' => '999888777666'])->status());

    $response = api_call('POST', '/pay/' . $second . '/reference', ['utr' => '999888777666']);

    Assert::same(409, $response->status());
    Assert::same('utr_already_used', json_body($response)['error']);
});

Suite::test('submitting the same UTR twice for the SAME order is harmless', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];

    api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '111222333444']);
    $response = api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '111222333444']);

    Assert::same(200, $response->status());
    Assert::same(1, (int) Db::scalar('SELECT COUNT(*) FROM payment_attempts'));
});

Suite::test('a reference cannot be submitted after the link expires', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];

    expire_order($orderId);

    $response = api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '412345678901']);

    Assert::same(409, $response->status());
    Assert::same('order_expired', json_body($response)['error']);
    Assert::same('expired', Order::findByOrderId($orderId)['status']);
});

Suite::test('approving a reference pays the order exactly once and queues one webhook', function (): void {
    test_boot();
    $shop = make_merchant();

    $orderId = json_body(api_call('POST', '/api/v1/orders', [
        'amount' => 750,
        'webhook_url' => 'https://merchant.example/hook',
    ], ['x-api-key' => $shop['key']]))['order_id'];

    api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '412345678901']);

    $attempt = PaymentAttempt::latestForOrder((int) Order::findByOrderId($orderId)['id']);

    $paid = OrderService::acceptReference((int) $attempt['id'], (int) $shop['user']['id']);
    Assert::true($paid, 'first approval pays the order');

    $order = Order::findByOrderId($orderId);
    Assert::same('paid', $order['status']);
    Assert::same('412345678901', $order['utr']);
    Assert::notNull($order['paid_at']);

    Assert::same(1, count(WebhookDelivery::forOrder((int) $order['id'])), 'exactly one webhook queued');

    // A second approval must do nothing at all.
    Assert::false(OrderService::acceptReference((int) $attempt['id'], (int) $shop['user']['id']), 'no double pay');
    Assert::same(1, count(WebhookDelivery::forOrder((int) $order['id'])), 'still one webhook');
});

Suite::test('rejecting a reference leaves the order pending', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];

    api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '412345678901']);
    $attempt = PaymentAttempt::latestForOrder((int) Order::findByOrderId($orderId)['id']);

    Assert::true(OrderService::rejectReference((int) $attempt['id'], (int) $shop['user']['id']));
    Assert::same('pending', Order::findByOrderId($orderId)['status']);
    Assert::same(0, count(WebhookDelivery::forOrder((int) Order::findByOrderId($orderId)['id'])));
});

Suite::test('auto-approve pays immediately when the merchant opts in', function (): void {
    test_boot();
    $shop = make_merchant();

    SelfUpi\Models\Merchant::update((int) $shop['merchant']['id'], ['manual_auto_approve' => 1]);

    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];
    $body = json_body(api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '412345678901']));

    Assert::same('paid', $body['status']);
    Assert::same('paid', Order::findByOrderId($orderId)['status']);
});

Suite::test('a paid order stays paid even after its expiry passes', function (): void {
    test_boot();
    $shop = make_merchant();
    SelfUpi\Models\Merchant::update((int) $shop['merchant']['id'], ['manual_auto_approve' => 1]);

    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];
    api_call('POST', '/pay/' . $orderId . '/reference', ['utr' => '412345678901']);

    expire_order($orderId);
    Order::expireOverdue();

    Assert::same('paid', Order::findByOrderId($orderId)['status'], 'the sweeper only touches pending orders');
});

Suite::test('the reference endpoint is rate limited per IP', function (): void {
    test_boot();
    $shop = make_merchant();
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];

    $statuses = [];

    for ($i = 0; $i < 18; $i++) {
        $request = Request::create(
            'POST',
            '/pay/' . $orderId . '/reference',
            [],
            [],
            ['content-type' => 'application/json'],
            json_encode(['utr' => 'AAAA' . str_pad((string) $i, 8, '0', STR_PAD_LEFT)]),
            '198.51.100.7'
        );

        $statuses[] = Kernel::handle($request)->status();
    }

    Assert::true(in_array(429, $statuses, true), 'the limiter eventually says 429');
});
