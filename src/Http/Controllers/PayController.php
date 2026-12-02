<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Config;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\RateLimiter;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Validator;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Services\OrderService;
use SelfUpi\Support\QrCode;

/**
 * The hosted checkout that buyers see, plus the endpoints it polls.
 * Everything here is public: no session, no API key.
 */
final class PayController extends Controller
{
    public function show(Request $request, string $orderId): Response
    {
        [$order, $merchant] = $this->load($orderId);

        $order = OrderService::refresh($order);
        $payload = OrderService::checkoutPayload($order, $merchant);

        $embedded = $request->query('embed') === '1';

        $html = \SelfUpi\Core\View::page('pay.checkout', [
            'title' => 'Pay ' . $payload['amount_display'] . ' to ' . $payload['payee_name'],
            'payload' => $payload,
            'order' => $order,
            'merchant' => $merchant,
            'embedded' => $embedded,
            'pollInterval' => Config::int('checkout.poll_interval_ms', 3000),
        ], 'layouts.checkout');

        // The checkout exists to be framed by the merchant's own page.
        return Response::html($html)
            ->framableAnywhere()
            ->withHeader('Cache-Control', 'no-store');
    }

    /** JSON status for the polling loop on the checkout page. */
    public function status(Request $request, string $orderId): Response
    {
        [$order] = $this->load($orderId);

        $order = OrderService::refresh($order);

        return Response::json([
            'ok' => true,
            'order_id' => (string) $order['order_id'],
            'status' => (string) $order['status'],
            'seconds_left' => Order::secondsLeft($order),
            'paid_at' => Order::iso($order['paid_at'] ?? null),
        ])->withHeader('Cache-Control', 'no-store');
    }

    /** Buyer submits the UTR their bank showed them. */
    public function submitReference(Request $request, string $orderId): Response
    {
        [$order, $merchant] = $this->load($orderId);

        if (!RateLimiter::hit('ref:' . $request->ip, Config::int('limits.reference_per_hour', 15), 3600)) {
            throw new HttpException(429, 'Too many attempts. Please wait a few minutes.', 'rate_limited');
        }

        $validator = Validator::make($request->all(), [
            'utr' => 'required|trim|utr',
            'note' => 'nullable|trim|string|maxlen:120|no_control',
        ]);

        if ($validator->fails()) {
            return Response::apiError('invalid_request', $validator->firstError() ?? 'Check the reference number.', 400, [
                'errors' => $validator->firstErrors(),
            ]);
        }

        $data = $validator->validated();

        OrderService::submitReference(
            $order,
            $merchant,
            (string) $data['utr'],
            $data['note'] ?? null,
            $request->ip
        );

        $fresh = Order::findByOrderId($orderId) ?? $order;

        return Response::json([
            'ok' => true,
            'status' => (string) $fresh['status'],
            'message' => $fresh['status'] === Order::STATUS_PAID
                ? 'Payment confirmed.'
                : 'Reference received. The merchant will confirm it shortly.',
        ]);
    }

    /** Standalone QR image, handy for printing or emailing a link. */
    public function qr(Request $request, string $orderId): Response
    {
        [$order, $merchant] = $this->load($orderId);
        $payload = OrderService::checkoutPayload($order, $merchant);

        if ($request->query('format') === 'png') {
            $qr = QrCode::encode($payload['links']['any'], QrCode::ECC_M);

            return Response::file($qr->toPng(8, 4), 'image/png', null, 0)
                ->withHeader('Cache-Control', 'no-store');
        }

        return Response::make($payload['qr_svg'])
            ->withHeader('Content-Type', 'image/svg+xml')
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function load(string $orderId): array
    {
        $order = Order::findByOrderId($orderId);

        if ($order === null) {
            throw new HttpException(404, 'This payment link does not exist.', 'not_found');
        }

        $merchant = Merchant::find((int) $order['merchant_id']);

        if ($merchant === null) {
            throw new HttpException(404, 'This payment link is no longer available.', 'not_found');
        }

        return [$order, $merchant];
    }
}
