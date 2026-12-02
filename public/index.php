<?php

declare(strict_types=1);

/**
 * SelfUPI front controller.
 *
 * Point your web server's document root at this `public/` directory. Everything
 * else in the project stays outside the web root.
 */

use SelfUpi\Core\App;
use SelfUpi\Core\Config;
use SelfUpi\Core\Migrator;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Http\Kernel;

$root = dirname(__DIR__);

require_once $root . '/src/Core/Autoloader.php';

SelfUpi\Core\Autoloader::register($root . '/src');

App::boot($root);

ini_set('display_errors', Config::bool('app.debug') ? '1' : '0');
error_reporting(E_ALL);

$request = Request::capture();

// Not installed yet? Everything goes to the one-time web installer.
if (Config::string('app.key') === '') {
    if ($request->path !== '/install') {
        Response::redirect('/install')->send();

        exit;
    }

    Kernel::handle($request)->send();

    exit;
}

// Apply any migrations that a `git pull` brought with it.
try {
    $migrator = new Migrator($root . '/database/migrations');

    if ($migrator->pending() !== []) {
        $migrator->run();
    }
} catch (Throwable $e) {
    \SelfUpi\Core\Logger::error('Migration on boot failed', ['message' => $e->getMessage()]);
}

Kernel::handle($request)->send();
