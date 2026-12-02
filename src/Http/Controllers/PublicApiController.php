<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Config;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Validator;
use SelfUpi\Services\WebhookService;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Services\OrderService;
use SelfUpi\Support\Money;

/**
 * The merchant-facing REST API.
 *
 *   POST /api/v1/orders              create an order
 *   GET  /api/v1/orders/{order_id}   read its status
 *
 * Authentication: X-API-Key header. Keys are hashed at rest.
 */
final class PublicApiController extends Controller
{
    public function createOrder(Request $request): Response
    {
        [$merchant, $apiKey] = $this->authenticate($request);

        if ($request->body !== '' && !$request->jsonIsValid()) {
            throw new HttpException(400, 'Request body is not valid JSON.', 'invalid_json');
        }

        $validator = Validator::make($request->all(), [
            'amount' => 'required|amount',
            'customer_name' => 'nullable|trim|string|maxlen:80|no_control',
            'customer_email' => 'nullable|trim|lower|email',
            'customer_phone' => 'nullable|trim|regex:/^[0-9+\- ]{6,20}$/',
            'note' => 'nullable|trim|string|maxlen:120|no_control',
            'webhook_url' => 'nullable|trim|' . WebhookService::urlRule() . '|maxlen:400',
            'link_type' => 'nullable|in:one_time',
            'idempotency_key' => 'nullable|trim|string|maxlen:80|no_control',
        ]);

        if ($validator->fails()) {
            $errors = $validator->firstErrors();
            $code = isset($errors['amount']) ? 'invalid_amount'
                : (isset($errors['webhook_url']) ? 'invalid_webhook_url' : 'invalid_request');

            return Response::apiError($code, $validator->firstError() ?? 'Invalid request.', 400, ['errors' => $errors]);
        }

        $data = $validator->validated();

        $idempotencyKey = $data['idempotency_key'] ?? $request->header('idempotency-key');

        $order = OrderService::create($merchant, [
            'amount_paise' => (int) $data['amount'],
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => $data['customer_email'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'note' => $data['note'] ?? null,
            'webhook_url' => $data['webhook_url'] ?? null,
            'link_type' => $data['link_type'] ?? 'one_time',
            'source' => 'api',
            'api_key_id' => (int) $apiKey['id'],
            'idempotency_key' => is_string($idempotencyKey) ? $idempotencyKey : null,
        ]);

        return Response::json(array_merge(
            ['ok' => true],
            Order::toPublicArray($order),
            ['payment_url' => OrderService::paymentUrl((string) $order['order_id'])]
        ), 201);
    }

    public function orderStatus(Request $request, ?string $orderId = null): Response
    {
        [$merchant] = $this->authenticate($request);

        $orderId ??= (string) $request->query('order_id', '');

        if (preg_match('/^ORD[A-Z0-9]{12}$/', $orderId) !== 1) {
            throw new HttpException(400, 'Provide a valid order_id.', 'invalid_request');
        }

        $order = Order::findForMerchant($orderId, (int) $merchant['id']);

        if ($order === null) {
            throw new HttpException(404, 'No order with that id belongs to this key.', 'not_found');
        }

        $order = OrderService::refresh($order);

        return Response::json([
            'ok' => true,
            'order' => Order::toPublicArray($order),
        ]);
    }

    /** Lists recent orders — useful for reconciliation jobs. */
    public function listOrders(Request $request): Response
    {
        [$merchant] = $this->authenticate($request);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));
        $status = (string) $request->query('status', '');

        $filters = $status === '' ? [] : ['status' => $status];

        $orders = Order::paginateForMerchant((int) $merchant['id'], $page, $perPage, $filters);
        $total = Order::countForMerchant((int) $merchant['id'], $filters);

        return Response::json([
            'ok' => true,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'orders' => array_map([Order::class, 'toPublicArray'], $orders),
        ]);
    }

    /** Lets an integrator confirm their key and see the account state. */
    public function me(Request $request): Response
    {
        [$merchant, $apiKey] = $this->authenticate($request);

        return Response::json([
            'ok' => true,
            'merchant' => [
                'business_name' => (string) $merchant['business_name'],
                'upi_id' => $merchant['upi_id'] ?? null,
                'verifier' => (string) $merchant['verifier'],
                'ready' => Merchant::isReadyToAcceptPayments($merchant),
                'order_ttl_seconds' => (int) $merchant['order_ttl_seconds'],
                'min_amount' => Money::toFloat((int) $merchant['min_amount_paise']),
                'max_amount' => Money::toFloat((int) $merchant['max_amount_paise']),
                'default_webhook_url' => $merchant['webhook_url'] ?? null,
            ],
            'api_key' => [
                'prefix' => (string) $apiKey['prefix'],
                'label' => (string) $apiKey['label'],
                'created_at' => Order::iso($apiKey['created_at']),
            ],
            'api_version' => 'v1',
            'checkout_script' => rtrim(Config::string('app.url'), '/') . '/checkout.js',
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function authenticate(Request $request): array
    {
        $key = (string) $request->header('x-api-key', '');

        if ($key === '') {
            $key = (string) ($request->bearerToken() ?? '');
        }

        if ($key === '') {
            throw new HttpException(401, 'Send your key in the X-API-Key header.', 'invalid_api_key');
        }

        $apiKey = ApiKey::resolve($key);

        if ($apiKey === null) {
            throw new HttpException(401, 'This API key is not valid.', 'invalid_api_key');
        }

        $merchant = Merchant::find((int) $apiKey['merchant_id']);

        if ($merchant === null || $merchant['status'] !== 'active') {
            throw new HttpException(403, 'This merchant account is not active.', 'merchant_inactive');
        }

        ApiKey::touchUsed((int) $apiKey['id']);

        return [$merchant, $apiKey];
    }
}
