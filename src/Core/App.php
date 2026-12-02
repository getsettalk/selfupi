<?php

declare(strict_types=1);

namespace SelfUpi\Core;

use SelfUpi\Verifiers\VerifierRegistry;

final class App
{
    private static bool $booted = false;

    private static string $root = '';

    public static function boot(string $root): void
    {
        if (self::$booted) {
            return;
        }

        self::$root = rtrim($root, '/');

        require_once self::$root . '/src/Core/Autoloader.php';
        Autoloader::register(self::$root . '/src');

        Env::load(self::$root . '/.env');
        Config::set(require self::$root . '/config/config.php');

        date_default_timezone_set('UTC');

        View::setBasePath(self::$root . '/views');
        View::share('appName', Config::string('app.name', 'SelfUPI'));
        View::share('appUrl', Config::string('app.url'));

        VerifierRegistry::bootDefaults();

        self::$booted = true;
    }

    public static function root(): string
    {
        return self::$root;
    }

    public static function isInstalled(): bool
    {
        if (Config::string('app.key') === '') {
            return false;
        }

        try {
            $migrator = new Migrator(self::$root . '/database/migrations');

            if ($migrator->pending() !== []) {
                return false;
            }

            return (int) Db::scalar('SELECT COUNT(*) FROM users') > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Test helper. */
    public static function reset(): void
    {
        self::$booted = false;
    }
}
