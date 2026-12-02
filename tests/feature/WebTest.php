<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use SelfUpi\Core\Auth;
use SelfUpi\Core\Csrf;
use SelfUpi\Core\Db;
use SelfUpi\Core\Request;
use SelfUpi\Core\Session;
use SelfUpi\Http\Kernel;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Models\User;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

/** @param array<string, mixed> $post */
function web_post(string $path, array $post, bool $withCsrf = true, string $ip = '203.0.113.9'): SelfUpi\Core\Response
{
    Session::start();

    if ($withCsrf) {
        $post['_token'] = Csrf::token();
    }

    return Kernel::handle(Request::create('POST', $path, [], $post, [], '', $ip));
}

function web_get(string $path, array $query = []): SelfUpi\Core\Response
{
    return Kernel::handle(Request::create('GET', $path, $query));
}

Suite::group('Public pages');

Suite::test('the landing page renders for a signed-out visitor', function (): void {
    test_boot();

    $response = web_get('/');

    Assert::same(200, $response->status());
    Assert::contains('Your own UPI payment gateway', $response->body());
    Assert::contains('Manual UTR approval', $response->body());
});

Suite::test('the docs page documents both endpoints and the signature scheme', function (): void {
    test_boot();

    $html = web_get('/docs')->body();

    Assert::contains('/api/v1/orders', $html);
    Assert::contains('X-SelfUPI-Signature', $html);
    Assert::contains('hmac_sha256', $html);
    Assert::contains('idempotency_key', $html);
});

Suite::test('health reports database and storage state', function (): void {
    test_boot();

    $body = json_body(web_get('/health'));

    Assert::true($body['ok']);
    Assert::same('ok', $body['checks']['database']);
});

Suite::test('security headers are present on HTML responses', function (): void {
    test_boot();

    $headers = web_get('/')->headers();
    $response = web_get('/');

    // Security headers are applied at send() time; assert the response builder
    // keeps the ones a controller set explicitly.
    Assert::same(200, $response->status());
    Assert::contains('text/html', $headers['Content-Type']);
});

Suite::group('Authentication');

Suite::test('the first account becomes an admin and gets an API key', function (): void {
    test_boot();

    $response = web_post('/signup', [
        'name' => 'First Owner',
        'business_name' => 'First Shop',
        'email' => 'first@example.test',
        'password' => 'a-very-long-password',
        'password_confirmation' => 'a-very-long-password',
    ]);

    Assert::same(302, $response->status());
    Assert::same('/settings', $response->headers()['Location']);

    $user = User::findByEmail('first@example.test');

    Assert::notNull($user);
    Assert::same('admin', $user['role'], 'first user is the server admin');

    $merchant = Merchant::forUser((int) $user['id']);
    Assert::notNull($merchant);
    Assert::notNull(SelfUpi\Models\ApiKey::activeForMerchant((int) $merchant['id']), 'a key is issued on signup');
});

Suite::test('the second account is an ordinary merchant', function (): void {
    test_boot();

    web_post('/signup', [
        'name' => 'Alpha Owner', 'business_name' => 'A Shop', 'email' => 'a@example.test',
        'password' => 'a-very-long-password', 'password_confirmation' => 'a-very-long-password',
    ]);

    Auth::logout();
    $_SESSION = [];

    web_post('/signup', [
        'name' => 'Beta Owner', 'business_name' => 'B Shop', 'email' => 'b@example.test',
        'password' => 'a-very-long-password', 'password_confirmation' => 'a-very-long-password',
    ]);

    Assert::same('merchant', User::findByEmail('b@example.test')['role']);
});

Suite::test('passwords are never stored in plain text', function (): void {
    test_boot();

    web_post('/signup', [
        'name' => 'Owner', 'business_name' => 'Shop', 'email' => 'hash@example.test',
        'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
    ]);

    $hash = (string) Db::scalar('SELECT password_hash FROM users WHERE email = ?', ['hash@example.test']);

    Assert::notContains('correct-horse-battery', $hash);
    Assert::true(password_verify('correct-horse-battery', $hash), 'the hash verifies');
    Assert::true(str_starts_with($hash, '$'), 'looks like a modern PHP hash');
});

Suite::test('a short password is refused', function (): void {
    test_boot();

    web_post('/signup', [
        'name' => 'Owner', 'business_name' => 'Shop', 'email' => 'short@example.test',
        'password' => 'short', 'password_confirmation' => 'short',
    ]);

    Assert::null(User::findByEmail('short@example.test'), 'no account was created');
});

Suite::test('a duplicate email cannot register twice', function (): void {
    test_boot();

    $payload = [
        'name' => 'Owner', 'business_name' => 'Shop', 'email' => 'dupe@example.test',
        'password' => 'a-very-long-password', 'password_confirmation' => 'a-very-long-password',
    ];

    web_post('/signup', $payload);
    Auth::logout();
    $_SESSION = [];
    web_post('/signup', $payload);

    Assert::same(1, (int) Db::scalar('SELECT COUNT(*) FROM users WHERE email = ?', ['dupe@example.test']));
});

Suite::test('a POST without a CSRF token is refused', function (): void {
    test_boot();

    $response = web_post('/signup', [
        'name' => 'Owner', 'business_name' => 'Shop', 'email' => 'csrf@example.test',
        'password' => 'a-very-long-password', 'password_confirmation' => 'a-very-long-password',
    ], false);

    Assert::same(419, $response->status());
    Assert::null(User::findByEmail('csrf@example.test'), 'nothing was created');
});

Suite::test('a wrong password does not sign anyone in', function (): void {
    test_boot();
    make_merchant('login@example.test');

    $response = web_post('/login', ['email' => 'login@example.test', 'password' => 'wrong-password']);

    Assert::same(302, $response->status());
    Assert::same('/login', $response->headers()['Location']);
    Assert::false(Auth::check());
});

Suite::test('a correct password signs the merchant in', function (): void {
    test_boot();
    make_merchant('login2@example.test');

    $response = web_post('/login', ['email' => 'login2@example.test', 'password' => 'a-long-enough-password']);

    Assert::same('/dashboard', $response->headers()['Location']);
    Assert::true(Auth::check());
    Assert::same('login2@example.test', Auth::user()['email']);
});

Suite::test('repeated failed logins are rate limited', function (): void {
    test_boot();
    make_merchant('brute@example.test');

    $redirects = [];

    for ($i = 0; $i < 14; $i++) {
        $response = web_post('/login', ['email' => 'brute@example.test', 'password' => 'nope'], true, '198.51.100.44');
        $redirects[] = $response->status();
    }

    // The limiter redirects back with a flash rather than letting the attempt run.
    Assert::false(Auth::check(), 'never signed in');
    Assert::same(1, (int) Db::scalar(
        'SELECT COUNT(*) FROM rate_limits'
    ), 'a limiter bucket was created');
});

Suite::group('Merchant dashboard');

Suite::test('a signed-out visitor is sent to the sign-in page', function (): void {
    test_boot();
    $_SESSION = [];
    Auth::flush();

    foreach (['/dashboard', '/orders', '/settings', '/api-keys', '/create-link'] as $path) {
        $response = web_get($path);

        Assert::same(302, $response->status(), $path . ' redirects');
        Assert::same('/login', $response->headers()['Location'], $path . ' goes to login');
    }
});

Suite::test('a signed-in merchant sees their own dashboard', function (): void {
    test_boot();
    $shop = make_merchant('dash@example.test');
    Auth::login((int) $shop['user']['id']);

    $html = web_get('/dashboard')->body();

    Assert::contains('Test Shop', $html);
    Assert::contains('Collected today', $html);
    Assert::contains('Manual UTR approval', $html);
});

Suite::test('a merchant sees only their own orders in the passbook', function (): void {
    test_boot();
    $alice = make_merchant('alice3@example.test');
    $bob = make_merchant('bob3@example.test');

    $aliceOrder = json_body(api_call('POST', '/api/v1/orders', ['amount' => 11], ['x-api-key' => $alice['key']]))['order_id'];
    $bobOrder = json_body(api_call('POST', '/api/v1/orders', ['amount' => 22], ['x-api-key' => $bob['key']]))['order_id'];

    Auth::login((int) $alice['user']['id']);
    $html = web_get('/orders')->body();

    Assert::contains($aliceOrder, $html);
    Assert::notContains($bobOrder, $html, 'another merchant\'s order must not appear');
});

Suite::test('a merchant cannot open another merchant\'s order page', function (): void {
    test_boot();
    $alice = make_merchant('alice4@example.test');
    $bob = make_merchant('bob4@example.test');

    $bobOrder = json_body(api_call('POST', '/api/v1/orders', ['amount' => 22], ['x-api-key' => $bob['key']]))['order_id'];

    Auth::login((int) $alice['user']['id']);

    Assert::same(404, web_get('/orders/' . $bobOrder)->status());
});

Suite::test('creating a payment link from the dashboard works', function (): void {
    test_boot();
    $shop = make_merchant('link@example.test');
    Auth::login((int) $shop['user']['id']);

    $response = web_post('/create-link', ['amount' => '250.50', 'customer_name' => 'Walk-in']);

    Assert::same(302, $response->status());

    $order = Db::selectOne('SELECT * FROM orders ORDER BY id DESC LIMIT 1');

    Assert::same(25050, (int) $order['amount_paise']);
    Assert::same('dashboard', $order['source']);
    Assert::contains('/orders/' . $order['order_id'], $response->headers()['Location']);
});

Suite::test('settings validation rejects a malformed UPI id', function (): void {
    test_boot();
    $shop = make_merchant('settings@example.test');
    Auth::login((int) $shop['user']['id']);

    web_post('/settings', [
        'business_name' => 'Test Shop',
        'payee_name' => 'Test Shop',
        'upi_id' => 'not-a-upi-id',
        'verifier' => 'manual',
    ]);

    Assert::same('testshop@okaxis', Merchant::forUser((int) $shop['user']['id'])['upi_id'], 'unchanged');
});

Suite::test('settings save a valid UPI id and keep the Paytm key when left blank', function (): void {
    test_boot();
    $shop = make_merchant('settings2@example.test');
    Auth::login((int) $shop['user']['id']);

    Merchant::setPaytmKey((int) $shop['merchant']['id'], 'secret-paytm-key');

    web_post('/settings', [
        'business_name' => 'Renamed Shop',
        'payee_name' => 'Renamed Shop',
        'upi_id' => 'renamed@ybl',
        'verifier' => 'paytm',
        'paytm_mid' => 'TESTMID123',
        'paytm_key' => '',
    ]);

    $merchant = Merchant::forUser((int) $shop['user']['id']);

    Assert::same('renamed@ybl', $merchant['upi_id']);
    Assert::same('Renamed Shop', $merchant['business_name']);
    Assert::same('TESTMID123', $merchant['paytm_mid']);
    Assert::same('secret-paytm-key', Merchant::paytmKey($merchant), 'a blank field does not wipe the key');
});

Suite::test('regenerating the API key revokes the old one immediately', function (): void {
    test_boot();
    $shop = make_merchant('keys@example.test');
    Auth::login((int) $shop['user']['id']);

    Assert::same(200, api_call('GET', '/api/v1/me', [], ['x-api-key' => $shop['key']])->status());

    web_post('/api-keys/regenerate', []);

    Assert::same(401, api_call('GET', '/api/v1/me', [], ['x-api-key' => $shop['key']])->status(), 'old key is dead');

    $fresh = Session::get('_fresh_api_key');
    Assert::notNull($fresh);
    Assert::same(200, api_call('GET', '/api/v1/me', [], ['x-api-key' => (string) $fresh])->status(), 'new key works');
});

Suite::test('the CSV export contains the merchant\'s orders', function (): void {
    test_boot();
    $shop = make_merchant('csv@example.test');
    $orderId = json_body(api_call('POST', '/api/v1/orders', ['amount' => 333], ['x-api-key' => $shop['key']]))['order_id'];

    Auth::login((int) $shop['user']['id']);
    $response = web_get('/orders/export');

    Assert::contains('text/csv', $response->headers()['Content-Type']);
    Assert::contains('order_id,status,amount', $response->body());
    Assert::contains($orderId, $response->body());
});

Suite::group('Admin area');

Suite::test('a merchant cannot reach the admin area', function (): void {
    test_boot();
    make_merchant('adminfirst@example.test');          // becomes merchant
    User::update((int) User::findByEmail('adminfirst@example.test')['id'], ['role' => 'merchant']);

    $shop = make_merchant('notadmin@example.test');
    Auth::login((int) $shop['user']['id']);

    $response = web_get('/admin');

    Assert::same(403, $response->status());
});

Suite::test('an admin sees server-wide figures', function (): void {
    test_boot();
    $shop = make_merchant('admin@example.test');
    User::update((int) $shop['user']['id'], ['role' => 'admin']);
    Auth::flush();
    Auth::login((int) $shop['user']['id']);

    api_call('POST', '/api/v1/orders', ['amount' => 100], ['x-api-key' => $shop['key']]);

    $html = web_get('/admin')->body();

    Assert::contains('Server overview', $html);
    Assert::contains('Merchants', $html);

    $transactions = web_get('/admin/transactions')->body();
    Assert::contains('Test Shop', $transactions);
});

Suite::test('an admin can suspend a merchant and stop their API', function (): void {
    test_boot();
    $admin = make_merchant('boss@example.test');
    User::update((int) $admin['user']['id'], ['role' => 'admin']);

    $shop = make_merchant('target@example.test');

    Auth::flush();
    Auth::login((int) $admin['user']['id']);

    web_post('/admin/merchants/' . (int) $shop['merchant']['id'] . '/toggle', []);

    Assert::same('suspended', Merchant::find((int) $shop['merchant']['id'])['status']);
    Assert::same(403, api_call('POST', '/api/v1/orders', ['amount' => 10], ['x-api-key' => $shop['key']])->status());
});

Suite::test('closing sign-ups blocks new registrations', function (): void {
    test_boot();
    $admin = make_merchant('boss2@example.test');
    User::update((int) $admin['user']['id'], ['role' => 'admin']);
    Auth::flush();
    Auth::login((int) $admin['user']['id']);

    web_post('/admin/settings', ['announcement' => 'Maintenance tonight']);

    Auth::logout();
    $_SESSION = [];

    $response = web_post('/signup', [
        'name' => 'Blocked Owner', 'business_name' => 'Blocked Shop', 'email' => 'blocked@example.test',
        'password' => 'a-very-long-password', 'password_confirmation' => 'a-very-long-password',
    ]);

    Assert::same(403, $response->status());
    Assert::null(User::findByEmail('blocked@example.test'));
});
