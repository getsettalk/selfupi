<?php

declare(strict_types=1);

/**
 * Test bootstrap: boots the app against a throwaway SQLite database so the
 * suite never touches a real install.
 */

use SelfUpi\Core\App;
use SelfUpi\Core\Config;
use SelfUpi\Core\Db;
use SelfUpi\Core\Migrator;

$root = dirname(__DIR__);

require_once $root . '/src/Core/Autoloader.php';

SelfUpi\Core\Autoloader::register($root . '/src');

if (!defined('SELFUPI_TEST_DB')) {
    define('SELFUPI_TEST_DB', sys_get_temp_dir() . '/selfupi-test-' . getmypid() . '.sqlite');
}

/** Boots (or re-boots) the application with a clean database. */
function test_boot(): void
{
    $root = dirname(__DIR__);

    @unlink(SELFUPI_TEST_DB);
    @unlink(SELFUPI_TEST_DB . '-wal');
    @unlink(SELFUPI_TEST_DB . '-shm');

    Db::disconnect();
    App::reset();
    App::boot($root);

    $config = require $root . '/config/config.php';
    $config['app']['key'] = 'base64:' . base64_encode(str_repeat("\x11", 32));
    $config['app']['url'] = 'http://selfupi.test';
    $config['app']['debug'] = true;
    $config['app']['allow_private_webhooks'] = false;
    $config['app']['log_path'] = sys_get_temp_dir() . '/selfupi-test-logs';
    $config['db']['driver'] = 'sqlite';
    $config['db']['sqlite_path'] = SELFUPI_TEST_DB;

    Config::set($config);

    Db::disconnect();
    (new Migrator($root . '/database/migrations'))->run();

    SelfUpi\Models\Setting::flushCache();
    SelfUpi\Core\Auth::flush();
    $_SESSION = [];
}

function test_cleanup(): void
{
    Db::disconnect();
    @unlink(SELFUPI_TEST_DB);
    @unlink(SELFUPI_TEST_DB . '-wal');
    @unlink(SELFUPI_TEST_DB . '-shm');
}
