<?php

declare(strict_types=1);

namespace SelfUpi\Support;

use SelfUpi\Core\App;
use SelfUpi\Core\Config;
use SelfUpi\Core\Http;

/**
 * Deployment self-checks.
 *
 * The one mistake that really hurts on shared hosting is serving the project
 * root instead of public/, which puts .env and the SQLite database one URL away.
 * Some hosts will not let you move the document root at all, so SelfUPI ships
 * .htaccess rules for that case — and these checks tell you whether they took.
 */
final class Security
{
    public const ROOT_IS_PUBLIC = 'public';
    public const ROOT_IS_PROJECT = 'project';
    public const ROOT_UNKNOWN = 'unknown';

    /** Where the web server is pointed, as far as PHP can tell. */
    public static function documentRootMode(): string
    {
        $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';

        if (!is_string($docRoot) || $docRoot === '') {
            return self::ROOT_UNKNOWN;
        }

        $docRoot = realpath($docRoot);
        $project = realpath(App::root());
        $public = realpath(App::root() . '/public');

        if ($docRoot === false || $project === false || $public === false) {
            return self::ROOT_UNKNOWN;
        }

        if ($docRoot === $public) {
            return self::ROOT_IS_PUBLIC;
        }

        if ($docRoot === $project) {
            return self::ROOT_IS_PROJECT;
        }

        return self::ROOT_UNKNOWN;
    }

    /**
     * Asks this install's own public URL for the files that must never be
     * served. Needs outbound HTTP; returns null for anything it could not test.
     *
     * @return array<string, bool|null> path => true when it is reachable
     */
    public static function probeExposedPaths(): array
    {
        $base = rtrim(Config::string('app.url'), '/');
        $results = [];

        $paths = ['/.env', '/composer.json', '/src/Core/Db.php', '/bin/selfupi'];

        $sqlite = Config::string('db.sqlite_path');
        $project = realpath(App::root());

        if (Config::string('db.driver') === 'sqlite' && $sqlite !== '' && $project !== false) {
            $real = realpath($sqlite);

            if ($real !== false && str_starts_with($real, $project . DIRECTORY_SEPARATOR)) {
                $paths[] = '/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($project) + 1));
            }
        }

        foreach ($paths as $path) {
            $response = Http::request('GET', $base . $path, null, [], 10, false);

            if ($response['error'] !== null && $response['status'] === 0) {
                $results[$path] = null;   // could not test
                continue;
            }

            // 200 with a body means the file came back. Anything else is fine.
            $results[$path] = $response['status'] === 200 && trim($response['body']) !== '';
        }

        return $results;
    }

    /**
     * Problems worth shouting about, in plain language.
     *
     * @return array<int, string>
     */
    public static function warnings(): array
    {
        $warnings = [];

        if (self::documentRootMode() === self::ROOT_IS_PROJECT) {
            $warnings[] = 'The web server is serving the project folder, not public/. '
                . 'The bundled .htaccess should be blocking the rest — confirm with '
                . '`php bin/selfupi doctor --probe`, or by opening ' . rtrim(Config::string('app.url'), '/') . '/.env '
                . 'in a browser. It must not download.';
        }

        if (Config::bool('app.debug')) {
            $warnings[] = 'APP_DEBUG is on, so errors show stack traces to visitors. Turn it off in production.';
        }

        if (Config::bool('app.allow_private_webhooks')) {
            $warnings[] = 'ALLOW_PRIVATE_WEBHOOKS is on. That is a development flag; it lets webhooks reach private addresses.';
        }

        if (!Config::bool('app.force_https') && str_starts_with(Config::string('app.url'), 'https://')) {
            $warnings[] = 'APP_URL is https but FORCE_HTTPS is off, so session cookies are not marked secure.';
        }

        return $warnings;
    }
}
