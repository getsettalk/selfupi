<?php

declare(strict_types=1);

namespace SelfUpi\Http\Controllers;

use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Models\PaymentAttempt;
use SelfUpi\Models\WebhookDelivery;
use SelfUpi\Verifiers\VerifierRegistry;

final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $merchant = $this->requireMerchant();
        $merchantId = (int) $merchant['id'];

        $verifier = VerifierRegistry::get((string) $merchant['verifier']);

        return $this->view('dashboard.index', [
            'title' => 'Dashboard',
            'merchant' => $merchant,
            'stats' => Order::statsForMerchant($merchantId),
            'series' => Order::dailySeries($merchantId, 14),
            'recent' => Order::paginateForMerchant($merchantId, 1, 8),
            'pendingAttempts' => PaymentAttempt::pendingForMerchant($merchantId, 5),
            'pendingAttemptCount' => PaymentAttempt::countPendingForMerchant($merchantId),
            'issues' => $verifier->configurationIssues($merchant),
            'ready' => Merchant::isReadyToAcceptPayments($merchant),
            'verifierLabel' => $verifier->label(),
            'webhooks' => WebhookDelivery::recentForMerchant($merchantId, 5),
        ]);
    }
}
