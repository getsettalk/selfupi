<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Db;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Session;
use SelfUpi\Core\Validator;
use SelfUpi\Models\ApiKey;
use SelfUpi\Models\AuditLog;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Models\Setting;
use SelfUpi\Models\User;
use SelfUpi\Models\WebhookDelivery;
use SelfUpi\Services\WebhookService;

final class AdminController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $this->requireAdmin();

        $totals = Db::selectOne(
            'SELECT COUNT(*) AS orders,
                    SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS paid,
                    SUM(CASE WHEN status = ? THEN amount_paise ELSE 0 END) AS volume
             FROM orders',
            [Order::STATUS_PAID, Order::STATUS_PAID]
        ) ?? [];

        return $this->view('admin.index', [
            'title' => 'Admin overview',
            'userCount' => User::count(),
            'merchantCount' => Merchant::count(),
            'orderCount' => (int) ($totals['orders'] ?? 0),
            'paidCount' => (int) ($totals['paid'] ?? 0),
            'volumePaise' => (int) ($totals['volume'] ?? 0),
            'failedWebhooks' => WebhookDelivery::countFailed(),
            'recentAudit' => AuditLog::recent(10),
            'signupsOpen' => Setting::bool('signups_open', true),
        ], 'layouts.admin');
    }

    public function merchants(Request $request): Response
    {
        $this->requireAdmin();

        $search = trim((string) $request->query('q', ''));
        $total = User::countFiltered($search);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = $this->page($request, $pages);

        return $this->view('admin.merchants', [
            'title' => 'Merchants',
            'rows' => User::paginate($page, self::PER_PAGE, $search),
            'search' => $search,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ], 'layouts.admin');
    }

    public function toggleMerchantStatus(Request $request, string $merchantId): Response
    {
        $admin = $this->requireAdmin();
        $merchant = Merchant::find((int) $merchantId);

        if ($merchant === null) {
            throw new HttpException(404, 'Merchant not found.', 'not_found');
        }

        $next = $merchant['status'] === 'active' ? 'suspended' : 'active';
        Merchant::update((int) $merchant['id'], ['status' => $next]);

        AuditLog::record('admin.merchant_status', (int) $admin['id'], (int) $merchant['id'], 'merchant', (string) $merchant['id'], ['status' => $next], $request->ip);
        Session::flash('success', 'Merchant is now ' . $next . '.');

        return $this->back($request, '/admin/merchants');
    }

    public function transactions(Request $request): Response
    {
        $this->requireAdmin();

        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $where = ['1 = 1'];
        $bindings = [];

        if (in_array($status, [Order::STATUS_PENDING, Order::STATUS_PAID, Order::STATUS_EXPIRED, Order::STATUS_FAILED], true)) {
            $where[] = 'o.status = ?';
            $bindings[] = $status;
        }

        if ($search !== '') {
            $where[] = '(o.order_id LIKE ? OR o.utr LIKE ? OR m.business_name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($bindings, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Db::scalar(
            'SELECT COUNT(*) FROM orders o JOIN merchants m ON m.id = o.merchant_id WHERE ' . $whereSql,
            $bindings
        );

        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = $this->page($request, $pages);

        $rows = Db::select(
            'SELECT o.*, m.business_name FROM orders o
             JOIN merchants m ON m.id = o.merchant_id
             WHERE ' . $whereSql . ' ORDER BY o.id DESC LIMIT ? OFFSET ?',
            array_merge($bindings, [self::PER_PAGE, ($page - 1) * self::PER_PAGE])
        );

        return $this->view('admin.transactions', [
            'title' => 'Transactions',
            'rows' => $rows,
            'status' => $status,
            'search' => $search,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ], 'layouts.admin');
    }

    public function webhooks(Request $request): Response
    {
        $this->requireAdmin();

        $rows = Db::select(
            'SELECT wd.*, o.order_id AS public_order_id, m.business_name
             FROM webhook_deliveries wd
             JOIN orders o ON o.id = wd.order_id
             JOIN merchants m ON m.id = wd.merchant_id
             ORDER BY wd.id DESC LIMIT 100'
        );

        return $this->view('admin.webhooks', [
            'title' => 'Webhook deliveries',
            'rows' => $rows,
        ], 'layouts.admin');
    }

    public function retryWebhook(Request $request, string $deliveryId): Response
    {
        $this->requireAdmin();
        $delivery = WebhookDelivery::find((int) $deliveryId);

        if ($delivery === null) {
            throw new HttpException(404, 'Delivery not found.', 'not_found');
        }

        WebhookDelivery::retryNow((int) $deliveryId);
        $sent = WebhookService::deliver(WebhookDelivery::find((int) $deliveryId) ?? $delivery);

        Session::flash($sent ? 'success' : 'error', $sent ? 'Delivered.' : 'Retry failed.');

        return $this->back($request, '/admin/webhooks');
    }

    public function audit(Request $request): Response
    {
        $this->requireAdmin();

        $total = AuditLog::count();
        $pages = max(1, (int) ceil($total / 50));
        $page = $this->page($request, $pages);

        return $this->view('admin.audit', [
            'title' => 'Audit log',
            'rows' => AuditLog::recent(50, ($page - 1) * 50),
            'page' => $page,
            'pages' => $pages,
        ], 'layouts.admin');
    }

    public function settings(Request $request): Response
    {
        $this->requireAdmin();

        return $this->view('admin.settings', [
            'title' => 'Server settings',
            'settings' => Setting::all(),
            'signupsOpen' => Setting::bool('signups_open', true),
        ], 'layouts.admin');
    }

    public function saveSettings(Request $request): Response
    {
        $admin = $this->requireAdmin();

        $validator = Validator::make($request->all(), [
            'signups_open' => 'nullable|bool',
            'announcement' => 'nullable|trim|string|maxlen:300|no_control',
        ]);

        if ($validator->fails()) {
            Session::flashErrors($validator->firstErrors());

            return $this->redirect('/admin/settings');
        }

        $data = $validator->validated();

        Setting::put('signups_open', !empty($data['signups_open']) ? '1' : '0');
        Setting::put('announcement', $data['announcement'] ?? null);

        AuditLog::record('admin.settings_updated', (int) $admin['id'], null, null, null, [], $request->ip);
        Session::flash('success', 'Server settings saved.');

        return $this->redirect('/admin/settings');
    }

    /** @return array<string, mixed> */
    private function requireAdmin(): array
    {
        $user = $this->requireUser();

        if ($user['role'] !== 'admin') {
            throw new HttpException(403, 'Admins only.', 'forbidden');
        }

        return $user;
    }
}
