<?php

declare(strict_types=1);

/**
 * SelfUPI test runner — `php bin/selfupi test` or `php tests/run.php`.
 * Pass a filter to run a subset: `php tests/run.php qr`
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/TestCase.php';

use SelfUpi\Tests\Suite;

$filter = $argv[1] ?? '';
$start = microtime(true);

$files = array_merge(
    glob(__DIR__ . '/unit/*Test.php') ?: [],
    glob(__DIR__ . '/feature/*Test.php') ?: []
);

sort($files);

foreach ($files as $file) {
    if ($filter !== '' && !str_contains(strtolower(basename($file)), strtolower($filter))) {
        continue;
    }

    require $file;
}

test_cleanup();

$duration = round((microtime(true) - $start) * 1000);

fwrite(STDOUT, "\n" . str_repeat('─', 52) . "\n");

if (Suite::$failed > 0) {
    fwrite(STDOUT, "\n\033[31mFailures:\033[0m\n");

    foreach (Suite::$failures as $index => $failure) {
        fwrite(STDOUT, '  ' . ($index + 1) . ') ' . $failure . "\n\n");
    }
}

fwrite(STDOUT, sprintf(
    "%s  %d passed, %d failed  (%d ms)\033[0m\n",
    Suite::$failed === 0 ? "\033[32m✓" : "\033[31m✗",
    Suite::$passed,
    Suite::$failed,
    $duration
));

exit(Suite::$failed === 0 ? 0 : 1);
