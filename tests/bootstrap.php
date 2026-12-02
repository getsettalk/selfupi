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

/**
 * The suite runs on SQLite by default. Set SELFUPI_TEST_DRIVER=mysql (plus the
 * usual SELFUPI_TEST_DB_* variables) to run exactly the same tests against
 * MySQL/MariaDB — that is how portability regressions get caught.
 */
function test_driver(): string
{
    return getenv('SELFUPI_TEST_DRIVER') === 'mysql' ? 'mysql' : 'sqlite';
}

/** Boots (or re-boots) the application with a clean database. */
function test_boot(): void
{
    $root = dirname(__DIR__);

    Db::disconnect();
    App::reset();
    App::boot($root);

    $config = require $root . '/config/config.php';
    $config['app']['key'] = 'base64:' . base64_encode(str_repeat("\x11", 32));
    $config['app']['url'] = 'http://selfupi.test';
    $config['app']['debug'] = true;
    $config['app']['allow_private_webhooks'] = false;
    $config['app']['log_path'] = sys_get_temp_dir() . '/selfupi-test-logs';

    if (test_driver() === 'mysql') {
        $config['db']['driver'] = 'mysql';
        $config['db']['host'] = getenv('SELFUPI_TEST_DB_HOST') ?: '127.0.0.1';
        $config['db']['port'] = (int) (getenv('SELFUPI_TEST_DB_PORT') ?: 3306);
        $config['db']['database'] = getenv('SELFUPI_TEST_DB_NAME') ?: 'selfupi_test';
        $config['db']['username'] = getenv('SELFUPI_TEST_DB_USER') ?: 'root';
        $config['db']['password'] = getenv('SELFUPI_TEST_DB_PASS') ?: '';

        Config::set($config);
        Db::disconnect();
        test_drop_all_tables();
    } else {
        @unlink(SELFUPI_TEST_DB);
        @unlink(SELFUPI_TEST_DB . '-wal');
        @unlink(SELFUPI_TEST_DB . '-shm');

        $config['db']['driver'] = 'sqlite';
        $config['db']['sqlite_path'] = SELFUPI_TEST_DB;

        Config::set($config);
        Db::disconnect();
    }

    (new Migrator($root . '/database/migrations'))->run();

    SelfUpi\Models\Setting::flushCache();
    SelfUpi\Core\Auth::flush();
    $_SESSION = [];
}

/** MySQL has no "delete the file" reset, so the schema is dropped instead. */
function test_drop_all_tables(): void
{
    $database = Config::get('db.database');
    $tables = Db::select(
        'SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?',
        [$database]
    );

    if ($tables === []) {
        return;
    }

    Db::connect()->exec('SET FOREIGN_KEY_CHECKS = 0');

    foreach ($tables as $row) {
        Db::connect()->exec('DROP TABLE IF EXISTS ' . Db::quoteIdentifier((string) $row['t']));
    }

    Db::connect()->exec('SET FOREIGN_KEY_CHECKS = 1');
}

function test_cleanup(): void
{
    if (test_driver() === 'mysql') {
        try {
            test_drop_all_tables();
        } catch (\Throwable) {
            // nothing to clean up
        }
    }

    Db::disconnect();
    @unlink(SELFUPI_TEST_DB);
    @unlink(SELFUPI_TEST_DB . '-wal');
    @unlink(SELFUPI_TEST_DB . '-shm');
}
