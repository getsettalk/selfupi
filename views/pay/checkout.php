<?php

use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var array<string, mixed> $payload */
/** @var array<string, mixed> $order */
/** @var array<string, mixed> $merchant */
/** @var bool $embedded */
/** @var int $pollInterval */

$status = (string) $order['status'];
$links = $payload['links'];

$apps = [
    ['key' => 'gpay',    'label' => 'GPay',    'mark' => 'G',  'class' => 'app-gpay'],
    ['key' => 'phonepe', 'label' => 'PhonePe', 'mark' => 'Pe', 'class' => 'app-phonepe'],
    ['key' => 'paytm',   'label' => 'Paytm',   'mark' => 'P',  'class' => 'app-paytm'],
    ['key' => 'bhim',    'label' => 'BHIM',    'mark' => 'B',  'class' => 'app-bhim'],
];
?>
<div class="checkout" id="checkout"
     data-order="<?= View::e($order['order_id']) ?>"
     data-status="<?= View::e($status) ?>"
     data-poll="<?= (int) $pollInterval ?>"
     data-embedded="<?= !empty($embedded) ? '1' : '0' ?>">

    <div class="checkout-head">
        <?php if (!empty($merchant['logo_path'])) : ?>
            <img class="checkout-logo" src="/media/logo/<?= View::e($merchant['logo_path']) ?>" alt="">
        <?php endif; ?>
        <div class="checkout-payee">Paying <?= View::e($payload['payee_name']) ?></div>
        <p class="checkout-amount"><?= View::e($payload['amount_display']) ?></p>
        <div class="checkout-order"><?= View::e($order['order_id']) ?></div>
    </div>

    <!-- ------------------------------------------------------ waiting ----- -->
    <div class="checkout-main" id="view-pending" <?= $status === 'pending' ? '' : 'hidden' ?>>
        <p class="expiry">
            <?= Icon::svg('clock', 15) ?>
            Expires in <span class="timer" id="timer" data-seconds="<?= (int) $payload['seconds_left'] ?>">--:--</span>
        </p>

        <div class="qr-frame"><?= $payload['qr_svg'] ?></div>

        <p class="scan-hint">Scan with any UPI app</p>

        <a class="btn btn-block" id="open-any-upi" href="<?= View::e($links['any']) ?>" style="margin-top:14px" hidden>
            <?= Icon::svg('phone', 17) ?> Open a UPI app on this phone
        </a>

        <div class="app-links">
            <?php foreach ($apps as $app) : ?>
                <a class="app-link" href="<?= View::e($links[$app['key']]) ?>">
                    <span class="app-mark <?= $app['class'] ?>"><?= View::e($app['mark']) ?></span>
                    <span><?= View::e($app['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="copy-row">
            <span class="value" id="upi-id"><?= View::e($payload['upi_id']) ?></span>
            <button class="btn btn-secondary btn-sm" type="button" data-copy="#upi-id">
                <?= Icon::svg('copy', 14) ?> Copy
            </button>
        </div>

        <?php if (!empty($payload['requires_reference'])) : ?>
            <form id="reference-form" novalidate style="margin-top:20px;padding-top:18px;border-top:1px solid var(--border)">
                <div class="field">
                    <label for="utr">Paid already? Enter the UPI reference</label>
                    <input type="text" id="utr" name="utr" inputmode="latin" autocomplete="off"
                           maxlength="24" placeholder="e.g. 412345678901" aria-describedby="utr-hint">
                    <p class="hint" id="utr-hint">
                        Your UPI app shows this as &ldquo;UPI transaction ID&rdquo; or &ldquo;UTR&rdquo; on the receipt.
                    </p>
                    <p class="error-text" id="utr-error" hidden></p>
                </div>
                <button class="btn btn-block" type="submit" id="reference-submit">Submit reference</button>
                <p class="hint center" style="margin-top:10px">
                    <?= View::e($payload['verifier_label']) ?> &mdash; the merchant confirms it, usually within minutes.
                </p>
            </form>
        <?php else : ?>
            <p class="scan-hint" style="margin-top:18px">
                <span class="spinner"></span>
                Waiting for payment &mdash; this page confirms on its own.
            </p>
        <?php endif; ?>

        <?php if (!empty($embedded)) : ?>
            <button class="btn btn-ghost btn-block" type="button" id="cancel-button" style="margin-top:10px">
                Cancel payment
            </button>
        <?php endif; ?>
    </div>

    <!-- -------------------------------------------- reference submitted ---- -->
    <div class="checkout-main" id="view-submitted" hidden>
        <div class="result result-wait">
            <div class="result-icon"><?= Icon::svg('hourglass', 30) ?></div>
            <h2>Reference received</h2>
            <p>The merchant is confirming your payment. Keep this page open &mdash; it updates on its own.</p>
        </div>
    </div>

    <!-- ---------------------------------------------------------- paid ----- -->
    <div class="checkout-main" id="view-paid" <?= $status === 'paid' ? '' : 'hidden' ?>>
        <div class="result result-paid">
            <div class="result-icon"><?= Icon::svg('check', 30) ?></div>
            <h2>Payment received</h2>
            <p><?= View::e($payload['amount_display']) ?> paid to <?= View::e($payload['payee_name']) ?>.</p>
            <p class="checkout-order" style="margin-top:10px"><?= View::e($order['order_id']) ?></p>
        </div>
    </div>

    <!-- ------------------------------------------------------- expired ----- -->
    <div class="checkout-main" id="view-expired" <?= in_array($status, ['expired', 'failed'], true) ? '' : 'hidden' ?>>
        <div class="result result-failed">
            <div class="result-icon"><?= Icon::svg('x-circle', 30) ?></div>
            <h2>This link expired</h2>
            <p>No payment was confirmed in time. Please go back and start a new payment.</p>
        </div>
    </div>
</div>

<script src="/assets/js/checkout-page.js?v=2"></script>
