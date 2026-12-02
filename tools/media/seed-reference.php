<?php
// Creates one order and submits a buyer reference against it, so the dashboard
// has something waiting for the "merchant approves" recording.
declare(strict_types=1);

$root = $argv[1] ?? '';
require $root . '/src/Core/Autoloader.php';
SelfUpi\Core\Autoloader::register($root . '/src');
SelfUpi\Core\App::boot($root);

use SelfUpi\Models\Merchant;
use SelfUpi\Services\OrderService;

$merchant = Merchant::find(1);

$order = OrderService::create($merchant, [
    'amount_paise' => 34900,
    'customer_name' => 'Ananya Bose',
    'source' => 'api',
]);

$utr = (string) random_int(100000000000, 999999999999);
OrderService::submitReference($order, $merchant, $utr, null, '203.0.113.42');

fwrite(STDOUT, $order['order_id'] . ' ' . $utr . "\n");
