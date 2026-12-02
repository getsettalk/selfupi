<?php

declare(strict_types=1);

use SelfUpi\Core\Auth;
use SelfUpi\Core\Db;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Http\Kernel;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\User;

/**
 * Creates a ready-to-trade merchant and returns everything the tests need.
 *
 * @return array{user: array<string, mixed>, merchant: array<string, mixed>, key: string, secret: string}
 */
function make_merchant(string $email = 'shop@example.test', string $verifier = 'manual'): array
{
    $userId = User::create($email, Auth::hash('a-long-enough-password'), 'Test Owner', 'merchant');
    $merchantId = Merchant::create($userId, 'Test Shop');

    Merchant::update($merchantId, [
        'upi_id' => 'testshop@okaxis',
        'payee_name' => 'Test Shop',
        'verifier' => $verifier,
    ]);

    $issued = ApiKey::issue($merchantId, 'Test key');

    return [
        'user' => User::find($userId) ?? [],
        'merchant' => Merchant::find($merchantId) ?? [],
        'key' => $issued['key'],
        'secret' => $issued['webhook_secret'],
    ];
}

/**
 * @param array<string, mixed> $body
 * @param array<string, string> $headers
 */
function api_call(string $method, string $path, array $body = [], array $headers = [], array $query = []): Response
{
    $json = $body === [] ? '' : (string) json_encode($body);

    $request = Request::create(
        $method,
        $path,
        $query,
        [],
        array_merge(['content-type' => 'application/json', 'accept' => 'application/json'], $headers),
        $json,
        '203.0.113.' . random_int(2, 250)
    );

    return Kernel::handle($request);
}

/** @return array<string, mixed> */
function json_body(Response $response): array
{
    $decoded = json_decode($response->body(), true);

    return is_array($decoded) ? $decoded : [];
}

/** Moves an order's expiry into the past without touching its status. */
function expire_order(string $orderId): void
{
    Db::run(
        'UPDATE orders SET expires_at = ? WHERE order_id = ?',
        [gmdate('Y-m-d H:i:s', time() - 60), $orderId]
    );
}
