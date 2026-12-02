<?php
// Approves the newest pending reference — stands in for the merchant clicking
// "Approve" in their dashboard while the recording is running.
declare(strict_types=1);

$root = $argv[1] ?? '';

if ($root === '' || !is_dir($root)) {
    fwrite(STDERR, "usage: php approve.php /path/to/selfupi\n");
    exit(1);
}

require $root . '/src/Core/Autoloader.php';
SelfUpi\Core\Autoloader::register($root . '/src');
SelfUpi\Core\App::boot($root);

$attempt = SelfUpi\Core\Db::selectOne(
    'SELECT id FROM payment_attempts WHERE status = ? ORDER BY id DESC LIMIT 1',
    ['pending']
);

if ($attempt === null) {
    fwrite(STDERR, "no pending reference to approve\n");
    exit(1);
}

$ok = SelfUpi\Services\OrderService::acceptReference((int) $attempt['id'], 1, 'approved during the demo recording');
fwrite(STDOUT, $ok ? "approved #{$attempt['id']}\n" : "could not approve #{$attempt['id']}\n");
exit($ok ? 0 : 1);
