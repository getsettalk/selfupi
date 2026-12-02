<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use SelfUpi\Core\Config;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

Suite::group('Public API — authentication');

Suite::test('a request without a key is rejected', function (): void {
    test_boot();
    make_merchant();

    $response = api_call('POST', '/api/v1/orders', ['amount' => 100]);

    Assert::same(401, $response->status());
    Assert::same('invalid_api_key', json_body($response)['error']);
});

Suite::test('a wrong key is rejected and does not leak which part is wrong', function (): void {
    test_boot();
    $shop = make_merchant();

    $response = api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => 'supi_live_totallywrongkey']);

    Assert::same(401, $response->status());
    Assert::same('invalid_api_key', json_body($response)['error']);

    // A key with the right prefix but wrong body is equally rejected.
    $mangled = substr($shop['key'], 0, -4) . 'XXXX';
    Assert::same(401, api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $mangled])->status());
});

Suite::test('a suspended merchant cannot create orders', function (): void {
    test_boot();
    $shop = make_merchant();

    Merchant::update((int) $shop['merchant']['id'], ['status' => 'suspended']);

    $response = api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]);

    Assert::same(403, $response->status());
    Assert::same('merchant_inactive', json_body($response)['error']);
});

Suite::test('/api/v1/me confirms a working key', function (): void {
    test_boot();
    $shop = make_merchant();

    $body = json_body(api_call('GET', '/api/v1/me', [], ['x-api-key' => $shop['key']]));

    Assert::true($body['ok']);
    Assert::same('Test Shop', $body['merchant']['business_name']);
    Assert::same('testshop@okaxis', $body['merchant']['upi_id']);
    Assert::true($body['merchant']['ready']);
    Assert::same(substr($shop['key'], 0, 16), $body['api_key']['prefix']);
});

Suite::group('Public API — creating orders');

Suite::test('a valid order is created with a payment url', function (): void {
    test_boot();
    $shop = make_merchant();

    $response = api_call('POST', '/api/v1/orders', [
        'amount' => 1499.50,
        'customer_name' => 'Rahul Sharma',
        'note' => 'Order #42',
    ], ['x-api-key' => $shop['key']]);

    Assert::same(201, $response->status());

    $body = json_body($response);

    Assert::true($body['ok']);
    Assert::same(1, preg_match('/^ORD[A-Z0-9]{12}$/', $body['order_id']), 'order id format');
    Assert::same(149950, $body['amount_paise']);
    Assert::same(1499.5, $body['amount']);
    Assert::same('pending', $body['status']);
    Assert::same('Rahul Sharma', $body['customer_name']);
    Assert::same(Config::string('app.url') . '/pay/' . $body['order_id'], $body['payment_url']);
    Assert::notNull($body['expires_at']);
});

Suite::test('internal columns never appear in the API response', function (): void {
    test_boot();
    $shop = make_merchant();

    $body = json_body(api_call('POST', '/api/v1/orders', ['amount' => 10], ['x-api-key' => $shop['key']]));

    foreach (['id', 'merchant_id', 'api_key_id', 'provider_response', 'idempotency_key', 'metadata'] as $leak) {
        Assert::false(array_key_exists($leak, $body), $leak . ' must not be exposed');
    }
});

Suite::test('amount validation is strict', function (): void {
    test_boot();
    $shop = make_merchant();

    foreach ([
        ['amount' => 0],
        ['amount' => -5],
        ['amount' => '1.999'],
        ['amount' => 'free'],
        [],
    ] as $payload) {
        $response = api_call('POST', '/api/v1/orders', $payload, ['x-api-key' => $shop['key']]);

        Assert::same(400, $response->status(), 'payload ' . json_encode($payload));
        Assert::true(in_array(json_body($response)['error'], ['invalid_amount', 'invalid_request'], true));
    }
});

Suite::test('amounts outside the merchant range are refused', function (): void {
    test_boot();
    $shop = make_merchant();

    Merchant::update((int) $shop['merchant']['id'], ['min_amount_paise' => 10000, 'max_amount_paise' => 500000]);

    Assert::same(400, api_call('POST', '/api/v1/orders', ['amount' => 50], ['x-api-key' => $shop['key']])->status());
    Assert::same(400, api_call('POST', '/api/v1/orders', ['amount' => 9999], ['x-api-key' => $shop['key']])->status());
    Assert::same(201, api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']])->status());
});

Suite::test('a non-https webhook url is refused', function (): void {
    test_boot();
    $shop = make_merchant();

    $response = api_call('POST', '/api/v1/orders', [
        'amount' => 100,
        'webhook_url' => 'http://example.com/hook',
    ], ['x-api-key' => $shop['key']]);

    Assert::same(400, $response->status());
    Assert::same('invalid_webhook_url', json_body($response)['error']);
});

Suite::test('malformed JSON is reported as invalid_json', function (): void {
    test_boot();
    $shop = make_merchant();

    $request = SelfUpi\Core\Request::create(
        'POST',
        '/api/v1/orders',
        [],
        [],
        ['content-type' => 'application/json', 'x-api-key' => $shop['key']],
        '{"amount": 100,,,}'
    );

    $response = SelfUpi\Http\Kernel::handle($request);

    Assert::same(400, $response->status());
    Assert::same('invalid_json', json_body($response)['error']);
});

Suite::test('a merchant without a UPI id cannot create orders', function (): void {
    test_boot();
    $shop = make_merchant();

    Merchant::update((int) $shop['merchant']['id'], ['upi_id' => null]);

    $response = api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]);

    Assert::same(400, $response->status());
    Assert::same('UPI_NOT_CONFIGURED', json_body($response)['error']);
});

Suite::test('the same idempotency key returns the same order', function (): void {
    test_boot();
    $shop = make_merchant();

    $first = json_body(api_call('POST', '/api/v1/orders', [
        'amount' => 250,
        'idempotency_key' => 'cart-991',
    ], ['x-api-key' => $shop['key']]));

    $second = json_body(api_call('POST', '/api/v1/orders', [
        'amount' => 250,
        'idempotency_key' => 'cart-991',
    ], ['x-api-key' => $shop['key']]));

    Assert::same($first['order_id'], $second['order_id'], 'no duplicate order');
    Assert::same(1, (int) SelfUpi\Core\Db::scalar('SELECT COUNT(*) FROM orders'));
});

Suite::group('Public API — reading orders');

Suite::test('order status is readable and reports expiry', function (): void {
    test_boot();
    $shop = make_merchant();

    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]))['order_id'];

    $body = json_body(api_call('GET', '/api/v1/orders/' . $orderId, [], ['x-api-key' => $shop['key']]));
    Assert::same('pending', $body['order']['status']);

    expire_order($orderId);

    $body = json_body(api_call('GET', '/api/v1/orders/' . $orderId, [], ['x-api-key' => $shop['key']]));
    Assert::same('expired', $body['order']['status'], 'a stale order expires when read');
});

Suite::test('one merchant cannot read another merchant\'s order', function (): void {
    test_boot();
    $alice = make_merchant('alice@example.test');
    $bob = make_merchant('bob@example.test');

    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $alice['key']]))['order_id'];

    $response = api_call('GET', '/api/v1/orders/' . $orderId, [], ['x-api-key' => $bob['key']]);

    Assert::same(404, $response->status());
    Assert::same('not_found', json_body($response)['error']);
});

Suite::test('the compatibility aliases work', function (): void {
    test_boot();
    $shop = make_merchant();

    $created = json_body(api_call('POST', '/api/public/v1/create-order', ['amount' => 75], ['x-api-key' => $shop['key']]));
    Assert::true($created['ok']);

    $status = json_body(api_call(
        'GET',
        '/api/public/v1/order-status',
        [],
        ['x-api-key' => $shop['key']],
        ['order_id' => $created['order_id']]
    ));

    Assert::same($created['order_id'], $status['order']['order_id']);
});

Suite::test('the order list is scoped to the key', function (): void {
    test_boot();
    $alice = make_merchant('alice2@example.test');
    $bob = make_merchant('bob2@example.test');

    api_call('POST', '/api/v1/orders', ['amount' => 10], ['x-api-key' => $alice['key']]);
    api_call('POST', '/api/v1/orders', ['amount' => 20], ['x-api-key' => $alice['key']]);
    api_call('POST', '/api/v1/orders', ['amount' => 30], ['x-api-key' => $bob['key']]);

    $aliceList = json_body(api_call('GET', '/api/v1/orders', [], ['x-api-key' => $alice['key']]));
    $bobList = json_body(api_call('GET', '/api/v1/orders', [], ['x-api-key' => $bob['key']]));

    Assert::same(2, $aliceList['total']);
    Assert::same(1, $bobList['total']);
});

Suite::test('unknown API paths answer with JSON, not HTML', function (): void {
    test_boot();

    $response = api_call('GET', '/api/v1/nope');

    Assert::same(404, $response->status());
    Assert::same('not_found', json_body($response)['error']);
    Assert::contains('application/json', $response->headers()['Content-Type']);
});

Suite::test('the API rate limit kicks in and reports 429', function (): void {
    test_boot();
    $shop = make_merchant();

    $config = SelfUpi\Core\Config::get('limits');
    $all = require dirname(__DIR__, 2) . '/config/config.php';
    $all['app']['key'] = 'base64:' . base64_encode(str_repeat("\x11", 32));
    $all['db']['driver'] = 'sqlite';
    $all['db']['sqlite_path'] = SELFUPI_TEST_DB;
    $all['limits']['api_per_minute'] = 3;
    SelfUpi\Core\Config::set($all);

    $statuses = [];

    for ($i = 0; $i < 5; $i++) {
        $statuses[] = api_call('GET', '/api/v1/me', [], ['x-api-key' => $shop['key']])->status();
    }

    Assert::same(200, $statuses[0]);
    Assert::same(429, $statuses[4], 'limit enforced per key');
});
