<?php

declare(strict_types=1);

namespace SelfUpi\Services;

use SelfUpi\Core\Config;
use SelfUpi\Core\Db;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Logger;
use SelfUpi\Models\AuditLog;
use SelfUpi\Models\Merchant;
use SelfUpi\Models\Order;
use SelfUpi\Models\PaymentAttempt;
use SelfUpi\Support\Money;
use SelfUpi\Support\QrCode;
use SelfUpi\Support\Upi;
use SelfUpi\Verifiers\VerificationResult;
use SelfUpi\Verifiers\VerifierRegistry;

final class OrderService
{
    /**
     * @param array<string, mixed> $merchant
     * @param array<string, mixed> $input  amount_paise, customer_name, note, webhook_url, source, api_key_id, idempotency_key
     * @return array<string, mixed>
     */
    public static function create(array $merchant, array $input): array
    {
        if (!Merchant::isReadyToAcceptPayments($merchant)) {
            throw new HttpException(
                400,
                'This account cannot accept payments yet. Add a UPI ID (and the verifier credentials) in Settings.',
                'UPI_NOT_CONFIGURED'
            );
        }

        $amountPaise = (int) $input['amount_paise'];
        $min = (int) ($merchant['min_amount_paise'] ?? 100);
        $max = (int) ($merchant['max_amount_paise'] ?? 10000000);

        if ($amountPaise < $min || $amountPaise > $max) {
            throw new HttpException(
                400,
                'Amount must be between ' . Money::format($min) . ' and ' . Money::format($max) . '.',
                'invalid_amount'
            );
        }

        $idempotencyKey = $input['idempotency_key'] ?? null;

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $existing = Order::findByIdempotencyKey((int) $merchant['id'], $idempotencyKey);

            if ($existing !== null) {
                return $existing;
            }
        }

        $ttl = max(60, min(3600, (int) ($merchant['order_ttl_seconds'] ?? 300)));

        $order = Order::create([
            'order_id' => Order::generateOrderId(),
            'merchant_id' => (int) $merchant['id'],
            'api_key_id' => $input['api_key_id'] ?? null,
            'amount_paise' => $amountPaise,
            'currency' => 'INR',
            'customer_name' => $input['customer_name'] ?? null,
            'customer_email' => $input['customer_email'] ?? null,
            'customer_phone' => $input['customer_phone'] ?? null,
            'note' => $input['note'] ?? null,
            'status' => Order::STATUS_PENDING,
            'source' => $input['source'] ?? 'api',
            'link_type' => $input['link_type'] ?? 'one_time',
            'verifier' => (string) ($merchant['verifier'] ?? 'manual'),
            'webhook_url' => $input['webhook_url'] ?? null,
            'idempotency_key' => is_string($idempotencyKey) && $idempotencyKey !== '' ? $idempotencyKey : null,
            'metadata' => isset($input['metadata']) ? (string) json_encode($input['metadata'], JSON_UNESCAPED_SLASHES) : null,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $ttl),
        ]);

        AuditLog::record(
            'order.created',
            null,
            (int) $merchant['id'],
            'order',
            (string) $order['order_id'],
            ['amount_paise' => $amountPaise, 'source' => $order['source']]
        );

        return $order;
    }

    /**
     * Refreshes an order's status: expires it if the window has passed, or asks
     * the verifier whether it has been paid.
     *
     * @param array<string, mixed> $order
     * @return array<string, mixed> the (possibly updated) order
     */
    public static function refresh(array $order): array
    {
        if ($order['status'] !== Order::STATUS_PENDING) {
            return $order;
        }

        $merchant = Merchant::find((int) $order['merchant_id']);

        if ($merchant === null) {
            return $order;
        }

        $verifier = VerifierRegistry::get((string) $order['verifier']);
        $result = $verifier->check($order, $merchant);

        Order::touchChecked((int) $order['id']);

        if ($result->isPaid()) {
            self::markPaid($order, $merchant, $result);

            return Order::find((int) $order['id']) ?? $order;
        }

        if ($result->state === VerificationResult::FAILED && Order::isExpired($order)) {
            Order::markExpired((int) $order['id']);

            return Order::find((int) $order['id']) ?? $order;
        }

        if (Order::isExpired($order)) {
            Order::markExpired((int) $order['id']);

            return Order::find((int) $order['id']) ?? $order;
        }

        return Order::find((int) $order['id']) ?? $order;
    }

    /**
     * The single place where an order becomes paid. Queues the webhook only for
     * the transition that actually happened, so duplicates never fire.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $merchant
     */
    public static function markPaid(array $order, array $merchant, VerificationResult $result): bool
    {
        $changed = Db::transaction(static fn (): bool => Order::markPaid(
            (int) $order['id'],
            $result->utr,
            $result->providerTxnId,
            $result->rawResponse === null ? null : mb_substr($result->rawResponse, 0, 4000)
        ));

        if (!$changed) {
            return false;
        }

        $fresh = Order::find((int) $order['id']) ?? $order;

        WebhookService::queuePaid($fresh, $merchant);

        AuditLog::record(
            'order.paid',
            null,
            (int) $merchant['id'],
            'order',
            (string) $fresh['order_id'],
            ['amount_paise' => (int) $fresh['amount_paise'], 'utr' => $result->utr]
        );

        Logger::info('Order marked paid', [
            'order_id' => $fresh['order_id'],
            'verifier' => $fresh['verifier'],
        ]);

        return true;
    }

    /**
     * Buyer submits the UPI reference they got from their bank.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $merchant
     */
    public static function submitReference(array $order, array $merchant, string $utr, ?string $note, ?string $ip): array
    {
        if ($order['status'] !== Order::STATUS_PENDING) {
            throw new HttpException(409, 'This order is no longer waiting for payment.', 'order_not_pending');
        }

        if (Order::isExpired($order)) {
            Order::markExpired((int) $order['id']);

            throw new HttpException(409, 'This payment link has expired. Please start again.', 'order_expired');
        }

        $duplicate = PaymentAttempt::findByUtr((int) $merchant['id'], $utr);

        if ($duplicate !== null && (int) $duplicate['order_id'] !== (int) $order['id']) {
            throw new HttpException(409, 'This reference number has already been used for another order.', 'utr_already_used');
        }

        if ($duplicate !== null) {
            return $duplicate;
        }

        $attemptId = PaymentAttempt::create((int) $order['id'], (int) $merchant['id'], $utr, $note, $ip);

        AuditLog::record(
            'payment.reference_submitted',
            null,
            (int) $merchant['id'],
            'order',
            (string) $order['order_id'],
            ['utr' => $utr],
            $ip
        );

        if (!empty($merchant['manual_auto_approve'])) {
            self::acceptReference($attemptId, (int) $merchant['user_id'], 'auto-approved by merchant setting');
        }

        return PaymentAttempt::find($attemptId) ?? [];
    }

    /** Merchant (or auto-approve) accepts a reference and the order becomes paid. */
    public static function acceptReference(int $attemptId, int $reviewerUserId, ?string $note = null): bool
    {
        $attempt = PaymentAttempt::find($attemptId);

        if ($attempt === null || $attempt['status'] !== PaymentAttempt::STATUS_PENDING) {
            return false;
        }

        $order = Order::find((int) $attempt['order_id']);
        $merchant = Merchant::find((int) $attempt['merchant_id']);

        if ($order === null || $merchant === null) {
            return false;
        }

        PaymentAttempt::review($attemptId, PaymentAttempt::STATUS_ACCEPTED, $reviewerUserId, $note);

        return self::markPaid($order, $merchant, VerificationResult::paid((string) $attempt['utr']));
    }

    public static function rejectReference(int $attemptId, int $reviewerUserId, ?string $note = null): bool
    {
        $attempt = PaymentAttempt::find($attemptId);

        if ($attempt === null || $attempt['status'] !== PaymentAttempt::STATUS_PENDING) {
            return false;
        }

        PaymentAttempt::review($attemptId, PaymentAttempt::STATUS_REJECTED, $reviewerUserId, $note);

        AuditLog::record(
            'payment.reference_rejected',
            $reviewerUserId,
            (int) $attempt['merchant_id'],
            'payment_attempt',
            (string) $attemptId,
            ['utr' => $attempt['utr']]
        );

        return true;
    }

    /**
     * Everything the checkout page needs: UPI links and the QR image.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $merchant
     * @return array<string, mixed>
     */
    public static function checkoutPayload(array $order, array $merchant): array
    {
        $upiId = (string) ($merchant['upi_id'] ?? '');
        $payeeName = (string) ($merchant['payee_name'] ?: $merchant['business_name']);
        $amountPaise = (int) $order['amount_paise'];
        $orderId = (string) $order['order_id'];

        $links = Upi::appLinks($upiId, $payeeName, $amountPaise, $orderId);
        $qr = QrCode::encode($links['any'], QrCode::ECC_M);

        $verifier = VerifierRegistry::get((string) $order['verifier']);

        return [
            'order' => Order::toPublicArray($order),
            'payee_name' => $payeeName,
            'upi_id' => $upiId,
            'amount_display' => Money::format($amountPaise),
            'links' => $links,
            'qr_svg' => $qr->toSvg(Config::int('qr.module_size', 6), 2),
            'seconds_left' => Order::secondsLeft($order),
            'requires_reference' => $verifier->requiresBuyerReference(),
            'verifier_label' => $verifier->label(),
        ];
    }

    public static function paymentUrl(string $orderId): string
    {
        return rtrim(Config::string('app.url'), '/') . '/pay/' . $orderId;
    }
}
