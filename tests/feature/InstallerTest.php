<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use SelfUpi\Core\Config;
use SelfUpi\Core\Request;
use SelfUpi\Http\Kernel;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

Suite::group('Web installer');

Suite::test('the installer closes itself once a user exists', function (): void {
    test_boot();
    make_merchant('installed@example.test');

    $response = Kernel::handle(Request::create('GET', '/install'));

    Assert::same(404, $response->status(), 'the installer must not stay reachable');
});

Suite::test('the installer POST is also closed after install', function (): void {
    test_boot();
    make_merchant('installed2@example.test');

    $response = Kernel::handle(Request::create('POST', '/install', [], ['_token' => 'x']));

    Assert::true(in_array($response->status(), [404, 419], true), 'closed or CSRF-rejected, never executed');
});

Suite::test('the installer is open while no user exists', function (): void {
    test_boot();

    // Pretend APP_KEY has not been written yet.
    $config = require dirname(__DIR__, 2) . '/config/config.php';
    $config['app']['key'] = '';
    $config['db']['driver'] = 'sqlite';
    $config['db']['sqlite_path'] = SELFUPI_TEST_DB;
    Config::set($config);

    $response = Kernel::handle(Request::create('GET', '/install'));

    Assert::same(200, $response->status());
    Assert::contains('Install SelfUPI', $response->body());
    Assert::contains('ext-pdo', $response->body(), 'environment checks are shown');

    test_boot(); // restore config for later tests
});
