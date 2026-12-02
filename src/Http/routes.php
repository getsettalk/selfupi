<?php

declare(strict_types=1);

use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Router;
use SelfUpi\Http\Controllers\AdminController;
use SelfUpi\Http\Controllers\ApiKeysController;
use SelfUpi\Http\Controllers\AuthController;
use SelfUpi\Http\Controllers\DashboardController;
use SelfUpi\Http\Controllers\InstallController;
use SelfUpi\Http\Controllers\OrdersController;
use SelfUpi\Http\Controllers\PageController;
use SelfUpi\Http\Controllers\PayController;
use SelfUpi\Http\Controllers\PublicApiController;
use SelfUpi\Http\Controllers\SettingsController;

return static function (Router $router): void {
    // ----------------------------------------------------------- public pages
    $router->group(['session'], static function (Router $router): void {
        $router->get('/', [PageController::class, 'home'], 'home');
        $router->get('/docs', [PageController::class, 'docs'], 'docs');
        $router->get('/health', [PageController::class, 'health'], 'health');
        $router->get('/media/logo/{name}', [PageController::class, 'logo'], 'logo');
    });

    // --------------------------------------------------------- web installer
    // Both routes answer 404 once the install is finished.
    $router->group(['session', 'csrf'], static function (Router $router): void {
        $router->get('/install', [InstallController::class, 'show'], 'install');
        $router->post('/install', [InstallController::class, 'run']);
    });

    // ------------------------------------------------------------------ auth
    $router->group(['session', 'csrf'], static function (Router $router): void {
        $router->get('/login', [AuthController::class, 'showLogin'], 'login');
        $router->post('/login', [AuthController::class, 'login']);
        $router->get('/signup', [AuthController::class, 'showSignup'], 'signup');
        $router->post('/signup', [AuthController::class, 'signup']);
        $router->post('/logout', [AuthController::class, 'logout'], 'logout');
        $router->get('/forgot-password', [AuthController::class, 'showForgot'], 'forgot');
        $router->post('/forgot-password', [AuthController::class, 'sendReset']);
        $router->get('/reset-password', [AuthController::class, 'showReset'], 'reset');
        $router->post('/reset-password', [AuthController::class, 'resetPassword']);
    });

    // ------------------------------------------------------------- merchant
    $router->group(['session', 'csrf', 'auth'], static function (Router $router): void {
        $router->get('/dashboard', [DashboardController::class, 'index'], 'dashboard');

        $router->get('/orders', [OrdersController::class, 'index'], 'orders');
        $router->get('/orders/export', [OrdersController::class, 'export'], 'orders.export');
        $router->get('/orders/{orderId:ORD[A-Z0-9]{12}}', [OrdersController::class, 'show'], 'orders.show');

        $router->get('/create-link', [OrdersController::class, 'showCreateLink'], 'links.create');
        $router->post('/create-link', [OrdersController::class, 'createLink']);

        $router->post('/references/{attemptId:\d+}/approve', [OrdersController::class, 'approveAttempt']);
        $router->post('/references/{attemptId:\d+}/reject', [OrdersController::class, 'rejectAttempt']);
        $router->post('/webhooks/{deliveryId:\d+}/retry', [OrdersController::class, 'retryWebhook']);

        $router->get('/settings', [SettingsController::class, 'index'], 'settings');
        $router->post('/settings', [SettingsController::class, 'save']);

        $router->get('/api-keys', [ApiKeysController::class, 'index'], 'api-keys');
        $router->post('/api-keys/regenerate', [ApiKeysController::class, 'regenerate']);
        $router->post('/api-keys/rotate-secret', [ApiKeysController::class, 'rotateSecret']);
    });

    // ---------------------------------------------------------------- admin
    $router->group(['session', 'csrf', 'admin'], static function (Router $router): void {
        $router->get('/admin', [AdminController::class, 'index'], 'admin');
        $router->get('/admin/merchants', [AdminController::class, 'merchants'], 'admin.merchants');
        $router->post('/admin/merchants/{merchantId:\d+}/toggle', [AdminController::class, 'toggleMerchantStatus']);
        $router->get('/admin/transactions', [AdminController::class, 'transactions'], 'admin.transactions');
        $router->get('/admin/webhooks', [AdminController::class, 'webhooks'], 'admin.webhooks');
        $router->post('/admin/webhooks/{deliveryId:\d+}/retry', [AdminController::class, 'retryWebhook']);
        $router->get('/admin/audit', [AdminController::class, 'audit'], 'admin.audit');
        $router->get('/admin/settings', [AdminController::class, 'settings'], 'admin.settings');
        $router->post('/admin/settings', [AdminController::class, 'saveSettings']);
    });

    // ------------------------------------------------------- hosted checkout
    $router->get('/pay/{orderId:ORD[A-Z0-9]{12}}', [PayController::class, 'show'], 'pay');
    $router->get('/pay/{orderId:ORD[A-Z0-9]{12}}/status', [PayController::class, 'status']);
    $router->post('/pay/{orderId:ORD[A-Z0-9]{12}}/reference', [PayController::class, 'submitReference']);
    $router->get('/pay/{orderId:ORD[A-Z0-9]{12}}/qr', [PayController::class, 'qr']);

    // ------------------------------------------------------------- public API
    $router->group(['api'], static function (Router $router): void {
        $router->post('/api/v1/orders', [PublicApiController::class, 'createOrder']);
        $router->get('/api/v1/orders', [PublicApiController::class, 'listOrders']);
        $router->get('/api/v1/orders/{orderId:ORD[A-Z0-9]{12}}', [PublicApiController::class, 'orderStatus']);
        $router->get('/api/v1/me', [PublicApiController::class, 'me']);

        // Drop-in compatible aliases for integrations written against the
        // create-order / order-status style used by hosted UPI gateways.
        $router->post('/api/public/v1/create-order', [PublicApiController::class, 'createOrder']);
        $router->get('/api/public/v1/order-status', [PublicApiController::class, 'orderStatus']);

        $router->any('/api/{anything:.*}', static fn (Request $request): Response => Response::apiError(
            'not_found',
            'No such API endpoint.',
            404
        ));
    });
};
