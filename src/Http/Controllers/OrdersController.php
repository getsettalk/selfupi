<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\HttpException;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Session;
use SelfUpi\Core\Validator;
use SelfUpi\Models\Order;
use SelfUpi\Models\PaymentAttempt;
use SelfUpi\Models\WebhookDelivery;
use SelfUpi\Services\OrderService;
use SelfUpi\Support\Money;

final class OrdersController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $merchant = $this->requireMerchant();
        $merchantId = (int) $merchant['id'];

        $filters = [
            'status' => (string) $request->query('status', ''),
            'search' => trim((string) $request->query('q', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        foreach (['from', 'to'] as $dateField) {
            if ($filters[$dateField] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$dateField]) !== 1) {
                $filters[$dateField] = '';
            }
        }

        $total = Order::countForMerchant($merchantId, $filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = $this->page($request, $pages);

        return $this->view('dashboard.orders', [
            'title' => 'Passbook',
            'merchant' => $merchant,
            'orders' => Order::paginateForMerchant($merchantId, $page, self::PER_PAGE, $filters),
            'filters' => $filters,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'pendingAttemptCount' => PaymentAttempt::countPendingForMerchant($merchantId),
        ]);
    }

    public function show(Request $request, string $orderId): Response
    {
        $merchant = $this->requireMerchant();
        $order = Order::findForMerchant($orderId, (int) $merchant['id']);

        if ($order === null) {
            throw new HttpException(404, 'Order not found.', 'not_found');
        }

        return $this->view('dashboard.order', [
            'title' => 'Order ' . $order['order_id'],
            'merchant' => $merchant,
            'order' => $order,
            'attempts' => PaymentAttempt::forOrder((int) $order['id']),
            'webhooks' => WebhookDelivery::forOrder((int) $order['id']),
            'paymentUrl' => OrderService::paymentUrl((string) $order['order_id']),
        ]);
    }

    public function showCreateLink(Request $request): Response
    {
        $merchant = $this->requireMerchant();

        return $this->view('dashboard.create_link', [
            'title' => 'New payment link',
            'merchant' => $merchant,
            'minAmount' => Money::toRupees((int) $merchant['min_amount_paise']),
            'maxAmount' => Money::toRupees((int) $merchant['max_amount_paise']),
        ]);
    }

    public function createLink(Request $request): Response
    {
        $merchant = $this->requireMerchant();

        $validator = Validator::make($request->all(), [
            'amount' => 'required|amount',
            'customer_name' => 'nullable|trim|string|maxlen:80|no_control',
            'note' => 'nullable|trim|string|maxlen:120|no_control',
        ]);

        if ($validator->fails()) {
            Session::flashErrors($validator->firstErrors(), $request->all());

            return $this->redirect('/create-link');
        }

        $data = $validator->validated();

        $order = OrderService::create($merchant, [
            'amount_paise' => (int) $data['amount'],
            'customer_name' => $data['customer_name'] ?? null,
            'note' => $data['note'] ?? null,
            'source' => 'dashboard',
        ]);

        Session::flash('success', 'Payment link created.');

        return $this->redirect('/orders/' . $order['order_id']);
    }

    public function approveAttempt(Request $request, string $attemptId): Response
    {
        $user = $this->requireUser();
        $merchant = $this->requireMerchant();

        $attempt = PaymentAttempt::find((int) $attemptId);

        if ($attempt === null || (int) $attempt['merchant_id'] !== (int) $merchant['id']) {
            throw new HttpException(404, 'Reference not found.', 'not_found');
        }

        $done = OrderService::acceptReference((int) $attemptId, (int) $user['id'], 'approved from dashboard');

        Session::flash($done ? 'success' : 'error', $done
            ? 'Payment confirmed and the webhook has been queued.'
            : 'That reference could not be approved (it may already be handled).');

        return $this->back($request, '/orders');
    }

    public function rejectAttempt(Request $request, string $attemptId): Response
    {
        $user = $this->requireUser();
        $merchant = $this->requireMerchant();

        $attempt = PaymentAttempt::find((int) $attemptId);

        if ($attempt === null || (int) $attempt['merchant_id'] !== (int) $merchant['id']) {
            throw new HttpException(404, 'Reference not found.', 'not_found');
        }

        OrderService::rejectReference((int) $attemptId, (int) $user['id'], 'rejected from dashboard');
        Session::flash('success', 'Reference rejected.');

        return $this->back($request, '/orders');
    }

    public function retryWebhook(Request $request, string $deliveryId): Response
    {
        $merchant = $this->requireMerchant();
        $delivery = WebhookDelivery::find((int) $deliveryId);

        if ($delivery === null || (int) $delivery['merchant_id'] !== (int) $merchant['id']) {
            throw new HttpException(404, 'Delivery not found.', 'not_found');
        }

        WebhookDelivery::retryNow((int) $deliveryId);
        $sent = \SelfUpi\Services\WebhookService::deliver(WebhookDelivery::find((int) $deliveryId) ?? $delivery);

        Session::flash($sent ? 'success' : 'error', $sent ? 'Webhook delivered.' : 'Webhook retry failed — see the delivery log.');

        return $this->back($request, '/orders');
    }

    /** CSV export of the current filter. */
    public function export(Request $request): Response
    {
        $merchant = $this->requireMerchant();

        $filters = [
            'status' => (string) $request->query('status', ''),
            'search' => trim((string) $request->query('q', '')),
        ];

        $rows = Order::paginateForMerchant((int) $merchant['id'], 1, 5000, $filters);

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new HttpException(500, 'Could not build the export.', 'server_error');
        }

        fputcsv($handle, ['order_id', 'status', 'amount', 'currency', 'customer_name', 'utr', 'created_at', 'paid_at']);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['order_id'],
                $row['status'],
                Money::toRupees((int) $row['amount_paise']),
                $row['currency'],
                $row['customer_name'],
                $row['utr'],
                $row['created_at'],
                $row['paid_at'],
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return Response::file($csv, 'text/csv; charset=utf-8', 'selfupi-orders-' . gmdate('Y-m-d') . '.csv');
    }
}
