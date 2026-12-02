<?php

declare(strict_types=1);

use SelfUpi\Core\Crypto;
use SelfUpi\Core\Str;
use SelfUpi\Support\Money;
use SelfUpi\Support\Signature;
use SelfUpi\Support\Upi;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

Suite::group('Money');

Suite::test('rupees convert to paise without float drift', function (): void {
    Assert::same(100, Money::toPaise('1'));
    Assert::same(149900, Money::toPaise('1499'));
    Assert::same(1, Money::toPaise('0.01'));
    Assert::same(1999, Money::toPaise('19.99'));
    Assert::same(10, Money::toPaise('0.1'));
    Assert::same(70, Money::toPaise('0.70'));
    Assert::same(820, Money::toPaise(8.20));
    Assert::same(10000000, Money::toPaise('100000'));
});

Suite::test('the classic 0.1 + 0.2 float problem does not reach the database', function (): void {
    Assert::same(30, Money::toPaise('0.1') + Money::toPaise('0.2'));
    Assert::same('0.30', Money::toRupees(30));
});

Suite::test('invalid amounts are rejected', function (): void {
    foreach (['', 'abc', '1.999', '-5', '1,000', '1.2.3', ' 1 0 '] as $bad) {
        Assert::throws(InvalidArgumentException::class, static fn () => Money::toPaise($bad), 'rejects ' . var_export($bad, true));
    }
});

Suite::test('paise render back as rupee strings', function (): void {
    Assert::same('1.00', Money::toRupees(100));
    Assert::same('0.05', Money::toRupees(5));
    Assert::same('1499.00', Money::toRupees(149900));
    Assert::same(1499.0, Money::toFloat(149900));
});

Suite::test('amounts format with Indian digit grouping', function (): void {
    Assert::same('₹1,499.00', Money::format(149900));
    Assert::same('₹12,34,567.89', Money::format(123456789));
    Assert::same('₹100.00', Money::format(10000));
    Assert::same('1,00,000.00', Money::format(10000000, false));
});

Suite::group('UPI links');

Suite::test('the order id travels in both tr and tn', function (): void {
    $link = Upi::link('shop@okaxis', 'Test Shop', 149900, 'ORDABC123456789');

    Assert::contains('pa=shop%40okaxis', $link);
    Assert::contains('am=1499.00', $link);
    Assert::contains('cu=INR', $link);
    Assert::contains('tr=ORDABC123456789', $link);
    Assert::contains('tn=ORDABC123456789', $link);
    Assert::true(str_starts_with($link, 'upi://pay?'), 'uses the upi scheme');
});

Suite::test('payee names are sanitised for UPI apps', function (): void {
    $params = Upi::params('a@b', "Ravi's  Shop™ <script>", 100, 'ORDAAAAAAAAAAAA');

    Assert::same('Ravis Shop script', $params['pn']);
    Assert::notContains('<', $params['pn']);
    Assert::notContains("'", $params['pn']);

    $empty = Upi::params('a@b', '₹₹₹', 100, 'ORDAAAAAAAAAAAA');
    Assert::same('Merchant', $empty['pn'], 'falls back when nothing survives');
});

Suite::test('app specific deep links carry the same query', function (): void {
    $links = Upi::appLinks('shop@okaxis', 'Shop', 100, 'ORDAAAAAAAAAAAA');

    foreach (['any', 'gpay', 'phonepe', 'paytm', 'bhim'] as $key) {
        Assert::contains('tr=ORDAAAAAAAAAAAA', $links[$key], $key . ' carries the reference');
    }

    Assert::true(str_starts_with($links['gpay'], 'tez://'), 'gpay scheme');
    Assert::true(str_starts_with($links['phonepe'], 'phonepe://'), 'phonepe scheme');
});

Suite::test('UPI id validation accepts real handles and rejects junk', function (): void {
    foreach (['name@okaxis', 'some.one@ybl', 'shop-1_2@paytm', '9876543210@upi'] as $good) {
        Assert::true(Upi::isValidId($good), $good . ' should be valid');
    }

    foreach (['', 'nohandle', '@okaxis', 'name@', 'a b@okaxis', 'name@ok axis', 'name@@okaxis'] as $bad) {
        Assert::false(Upi::isValidId($bad), var_export($bad, true) . ' should be invalid');
    }
});

Suite::group('Webhook signatures');

Suite::test('a signature verifies against the same body and secret', function (): void {
    $body = '{"event":"payment.paid","order_id":"ORDABC123456789"}';
    $header = Signature::sign($body, 'whsec_test');

    Assert::contains('t=', $header);
    Assert::contains(',v1=', $header);
    Assert::true(Signature::verify($body, $header, 'whsec_test'));
});

Suite::test('a tampered body or wrong secret fails verification', function (): void {
    $body = '{"amount":100}';
    $header = Signature::sign($body, 'whsec_test');

    Assert::false(Signature::verify('{"amount":10000}', $header, 'whsec_test'), 'tampered body');
    Assert::false(Signature::verify($body, $header, 'whsec_other'), 'wrong secret');
    Assert::false(Signature::verify($body, 'garbage', 'whsec_test'), 'malformed header');
    Assert::false(Signature::verify($body, 't=abc,v1=xyz', 'whsec_test'), 'non-numeric timestamp');
});

Suite::test('replaying an old timestamp is rejected inside the tolerance window', function (): void {
    $body = '{"x":1}';
    $old = Signature::sign($body, 'whsec_test', time() - 4000);

    Assert::false(Signature::verify($body, $old, 'whsec_test', 300), 'stale signature rejected');
    Assert::true(Signature::verify($body, $old, 'whsec_test', 0), 'tolerance 0 disables the check');
});

Suite::test('swapping the timestamp invalidates the signature', function (): void {
    $body = '{"x":1}';
    $header = Signature::sign($body, 'whsec_test', 1700000000);
    $swapped = preg_replace('/^t=\d+/', 't=' . time(), $header) ?? '';

    Assert::false(Signature::verify($body, $swapped, 'whsec_test'), 'timestamp is inside the signed payload');
});

Suite::group('Crypto and identifiers');

Suite::test('encryption round-trips and detects tampering', function (): void {
    $key = 'base64:' . base64_encode(str_repeat("\x07", 32));
    $cipher = Crypto::encrypt('paytm-merchant-key', $key);

    Assert::same('paytm-merchant-key', Crypto::decrypt($cipher, $key));
    Assert::null(Crypto::decrypt($cipher, 'base64:' . base64_encode(str_repeat("\x08", 32))), 'wrong key');
    Assert::null(Crypto::decrypt('not base64 at all!!', $key), 'garbage input');

    $raw = base64_decode(substr($cipher, 0), true);
    $tampered = base64_encode(substr((string) $raw, 0, -1) . chr(ord(substr((string) $raw, -1)) ^ 0xFF));
    Assert::null(Crypto::decrypt($tampered, $key), 'flipped ciphertext byte is detected by the MAC');
});

Suite::test('order ids are 15 characters and unique enough', function (): void {
    $seen = [];

    for ($i = 0; $i < 500; $i++) {
        $id = Str::orderId();
        Assert::same(15, strlen($id));
        Assert::same(1, preg_match('/^ORD[A-Z0-9]{12}$/', $id), 'format of ' . $id);
        $seen[$id] = true;
    }

    Assert::same(500, count($seen), 'no collisions in 500 draws');
});

Suite::test('masking hides everything but the prefix', function (): void {
    $masked = Str::mask('supi_live_abcdefghijklmnop', 10);

    Assert::true(str_starts_with($masked, 'supi_live_'));
    Assert::notContains('abcdefgh', $masked);
});

Suite::group('Display formatting');

Suite::test('timestamps render in the configured timezone, not UTC', function (): void {
    test_boot();

    SelfUpi\Support\Fmt::flush();

    // 04:02 UTC is 09:32 in Asia/Kolkata (+05:30), the default for this app.
    Assert::same('02 Dec 2026, 9:32 am', SelfUpi\Support\Fmt::moment('2026-12-02 04:02:37'));
    Assert::same('02 Dec 2026', SelfUpi\Support\Fmt::day('2026-12-02 04:02:37'));
    Assert::contains('UTC+05:30', SelfUpi\Support\Fmt::zoneLabel());
});

Suite::test('missing or unparseable timestamps fall back instead of crashing', function (): void {
    foreach ([null, '', '   ', 'not a date', 0, []] as $bad) {
        Assert::same('—', SelfUpi\Support\Fmt::moment($bad), 'moment(' . json_encode($bad) . ')');
        Assert::same('—', SelfUpi\Support\Fmt::short($bad));
        Assert::same('never', SelfUpi\Support\Fmt::relative($bad, 'never'));
    }
});

Suite::test('relative times read naturally in both directions', function (): void {
    Assert::same('moments ago', SelfUpi\Support\Fmt::relative(gmdate('Y-m-d H:i:s', time() - 30)));
    Assert::same('5 minutes ago', SelfUpi\Support\Fmt::relative(gmdate('Y-m-d H:i:s', time() - 310)));
    Assert::same('1 hour ago', SelfUpi\Support\Fmt::relative(gmdate('Y-m-d H:i:s', time() - 3700)));
    Assert::same('2 days ago', SelfUpi\Support\Fmt::relative(gmdate('Y-m-d H:i:s', time() - 2 * 86400)));
    Assert::same('in 4 minutes', SelfUpi\Support\Fmt::relative(gmdate('Y-m-d H:i:s', time() + 280)));
});

Suite::group('Icons');

Suite::test('every icon renders inheritable, accessible SVG', function (): void {
    foreach (SelfUpi\Support\Icon::names() as $name) {
        $svg = SelfUpi\Support\Icon::svg($name);

        Assert::contains('<svg', $svg, $name);
        Assert::contains('stroke="currentColor"', $svg, $name . ' inherits colour');
        Assert::contains('aria-hidden="true"', $svg, $name . ' is decorative');
        Assert::contains('viewBox="0 0 24 24"', $svg, $name . ' uses the shared grid');
        Assert::notContains('<script', $svg, $name);
    }
});

Suite::test('an unknown icon degrades instead of breaking the page', function (): void {
    Assert::contains('<svg', SelfUpi\Support\Icon::svg('no-such-icon'));
    Assert::false(SelfUpi\Support\Icon::exists('no-such-icon'));
    Assert::true(SelfUpi\Support\Icon::exists('check'));
});

Suite::test('the interface carries no emoji', function (): void {
    $pattern = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u';
    $offenders = [];

    $files = array_merge(
        glob(dirname(__DIR__, 2) . '/views/*/*.php') ?: [],
        glob(dirname(__DIR__, 2) . '/public/assets/js/*.js') ?: [],
        [dirname(__DIR__, 2) . '/public/checkout.js']
    );

    foreach ($files as $file) {
        if (preg_match($pattern, (string) file_get_contents($file)) === 1) {
            $offenders[] = basename($file);
        }
    }

    Assert::same([], $offenders, 'emoji found in: ' . implode(', ', $offenders));
});

Suite::group('Outbound URL screening');

Suite::test('obvious internal hostnames are refused without a resolver', function (): void {
    foreach ([
        'localhost', 'LOCALHOST', 'router', 'db', 'intranet',
        'api.local', 'service.internal', 'box.lan', 'foo.localhost',
        'merchant.test', 'thing.home.arpa',
    ] as $host) {
        Assert::true(SelfUpi\Core\Http::isPrivateHostname($host), $host . ' is internal');
    }

    foreach (['example.com', 'pay.merchant.co.in', 'a.b.example.org', '203.0.113.9'] as $host) {
        Assert::false(SelfUpi\Core\Http::isPrivateHostname($host), $host . ' is not internal');
    }
});

Suite::test('private and loopback webhook targets are blocked', function (): void {
    test_boot();

    foreach ([
        'http://127.0.0.1/hook',
        'https://10.0.0.5/hook',
        'https://192.168.1.10/hook',
        'https://169.254.169.254/latest/meta-data',
        'https://[::1]/hook',
        'https://localhost/hook',
        'ftp://example.com/hook',
        'file:///etc/passwd',
        'not a url at all',
    ] as $url) {
        Assert::false(SelfUpi\Core\Http::isPublicUrl($url), $url . ' must be blocked');
    }
});

Suite::test('the development flag opens private targets deliberately', function (): void {
    test_boot();

    $config = require dirname(__DIR__, 2) . '/config/config.php';
    $config['app']['key'] = 'base64:' . base64_encode(str_repeat("\x11", 32));
    $config['app']['allow_private_webhooks'] = true;
    $config['db']['driver'] = 'sqlite';
    $config['db']['sqlite_path'] = SELFUPI_TEST_DB;
    SelfUpi\Core\Config::set($config);

    Assert::true(SelfUpi\Core\Http::isPublicUrl('http://127.0.0.1:8899/hook'), 'allowed in development');

    test_boot();
    Assert::false(SelfUpi\Core\Http::isPublicUrl('http://127.0.0.1:8899/hook'), 'blocked again by default');
});

Suite::group('Deployment self-checks');

Suite::test('the document root mode is reported honestly', function (): void {
    test_boot();

    $root = SelfUpi\Core\App::root();

    $_SERVER['DOCUMENT_ROOT'] = $root . '/public';
    Assert::same(SelfUpi\Support\Security::ROOT_IS_PUBLIC, SelfUpi\Support\Security::documentRootMode());

    $_SERVER['DOCUMENT_ROOT'] = $root;
    Assert::same(SelfUpi\Support\Security::ROOT_IS_PROJECT, SelfUpi\Support\Security::documentRootMode());

    $_SERVER['DOCUMENT_ROOT'] = '/var/www/somewhere-else';
    Assert::same(SelfUpi\Support\Security::ROOT_UNKNOWN, SelfUpi\Support\Security::documentRootMode());

    unset($_SERVER['DOCUMENT_ROOT']);
    Assert::same(SelfUpi\Support\Security::ROOT_UNKNOWN, SelfUpi\Support\Security::documentRootMode());
});

Suite::test('serving the project root raises a warning', function (): void {
    test_boot();

    $_SERVER['DOCUMENT_ROOT'] = SelfUpi\Core\App::root();
    $warnings = implode(' | ', SelfUpi\Support\Security::warnings());

    Assert::contains('not public/', $warnings, 'the exposed-root case is called out');

    $_SERVER['DOCUMENT_ROOT'] = SelfUpi\Core\App::root() . '/public';
    $clean = implode(' | ', SelfUpi\Support\Security::warnings());

    Assert::notContains('not public/', $clean, 'a correct document root is quiet');
    unset($_SERVER['DOCUMENT_ROOT']);
});

Suite::test('development flags are flagged, not hidden', function (): void {
    test_boot();

    $config = require dirname(__DIR__, 2) . '/config/config.php';
    $config['app']['key'] = 'base64:' . base64_encode(str_repeat("\x11", 32));
    $config['app']['url'] = 'https://pay.example.com';
    $config['app']['debug'] = true;
    $config['app']['force_https'] = false;
    $config['app']['allow_private_webhooks'] = true;
    $config['db']['driver'] = 'sqlite';
    $config['db']['sqlite_path'] = SELFUPI_TEST_DB;
    SelfUpi\Core\Config::set($config);

    $warnings = implode(' | ', SelfUpi\Support\Security::warnings());

    Assert::contains('APP_DEBUG', $warnings);
    Assert::contains('ALLOW_PRIVATE_WEBHOOKS', $warnings);
    Assert::contains('FORCE_HTTPS', $warnings);

    test_boot();
});

Suite::test('every shipped .htaccess denies what it should', function (): void {
    $root = dirname(__DIR__, 2);

    foreach (['src', 'views', 'config', 'database', 'tests', 'bin', 'storage', 'tools'] as $directory) {
        $file = $root . '/' . $directory . '/.htaccess';

        Assert::true(is_file($file), $directory . '/.htaccess exists');
        Assert::contains('Require all denied', (string) file_get_contents($file), $directory . ' denies access');
    }

    $rootRules = (string) file_get_contents($root . '/.htaccess');

    foreach (['src', 'storage', 'config', 'database', 'bin', 'examples', 'tests', 'tools'] as $directory) {
        Assert::contains($directory, $rootRules, 'root .htaccess mentions ' . $directory);
    }

    Assert::contains('public/$1', $rootRules, 'root .htaccess forwards into public/');
    Assert::contains('\.env', $rootRules, 'root .htaccess denies .env');
});

Suite::group('Stylesheet contract');

Suite::test('the hidden attribute actually hides, whatever the class sets', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');

    // Without this rule, `element.hidden = true` is silently ignored on
    // anything the stylesheet gives a display value to — buttons, for one.
    Assert::same(
        1,
        preg_match('/\[hidden\]\s*\{[^}]*display:\s*none\s*!important/i', $css),
        'app.css must force [hidden] { display: none !important }'
    );
});

Suite::test('views that toggle visibility use the hidden attribute, not a class', function (): void {
    $root = dirname(__DIR__, 2);
    $checkout = (string) file_get_contents($root . '/views/pay/checkout.php');

    foreach (['view-pending', 'view-submitted', 'view-paid', 'view-expired', 'open-any-upi'] as $id) {
        Assert::contains('id="' . $id . '"', $checkout, $id . ' exists for the checkout script to drive');
    }

    $js = (string) file_get_contents($root . '/public/assets/js/checkout-page.js');

    Assert::contains('pointer: coarse', $js, 'the phone-only control is gated on a touch pointer');
    Assert::notContains("'ontouchstart' in window", $js, 'ontouchstart is true on touch laptops too');
});
