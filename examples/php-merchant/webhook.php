<?php

declare(strict_types=1);

/**
 * Your webhook endpoint. Point `webhook_url` at this file.
 *
 * Rules that matter:
 *   1. Verify the signature against the RAW body.
 *   2. Be idempotent — the same event can arrive more than once.
 *   3. Answer 200 quickly; do slow work afterwards.
 */

require __DIR__ . '/selfupi.php';

$secret = getenv('SELFUPI_WEBHOOK_SECRET') ?: '';
$raw = (string) file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_SELFUPI_SIGNATURE'] ?? '';

if (!SelfUpiClient::verifyWebhook($raw, (string) $signature, $secret)) {
    http_response_code(401);
    exit('bad signature');
}

$event = json_decode($raw, true);

if (($event['event'] ?? '') === 'payment.paid') {
    // mark_order_paid() must be safe to call twice with the same order_id.
    // mark_order_paid($event['order_id'], $event['amount_paise']);
    error_log('SelfUPI: order ' . $event['order_id'] . ' paid (' . $event['amount'] . ' INR)');
}

http_response_code(200);
echo 'ok';
