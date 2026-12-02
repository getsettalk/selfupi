<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * PSR-4 style autoloader. SelfUPI ships with zero Composer dependencies, so we
 * register our own loader for the single `SelfUpi\` namespace.
 */
final class Autoloader
{
    public static function register(string $baseDir, string $prefix = 'SelfUpi\\'): void
    {
        $baseDir = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $prefixLength = strlen($prefix);

        spl_autoload_register(static function (string $class) use ($baseDir, $prefix, $prefixLength): void {
            if (strncmp($class, $prefix, $prefixLength) !== 0) {
                return;
            }

            $relative = substr($class, $prefixLength);
            $path = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

            if (is_file($path)) {
                require $path;
            }
        });
    }
}
