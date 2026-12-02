<?php

use SelfUpi\Core\View;

/** @var array<string, mixed> $payload */
/** @var array<string, mixed> $order */
/** @var array<string, mixed> $merchant */
/** @var bool $embedded */
/** @var int $pollInterval */

$status = (string) $order['status'];
$links = $payload['links'];
$apps = [
    ['key' => 'gpay', 'label' => 'GPay', 'glyph' => 'G'],
    ['key' => 'phonepe', 'label' => 'PhonePe', 'glyph' => 'Pe'],
    ['key' => 'paytm', 'label' => 'Paytm', 'glyph' => 'P'],
    ['key' => 'bhim', 'label' => 'BHIM', 'glyph' => 'B'],
];
?>
<div class="checkout" id="checkout"
     data-order="<?= View::e($order['order_id']) ?>"
     data-status="<?= View::e($status) ?>"
     data-poll="<?= (int) $pollInterval ?>"
     data-embedded="<?= !empty($embedded) ? '1' : '0' ?>">

    <div class="checkout-head">
        <?php if (!empty($merchant['logo_path'])) : ?>
            <img src="/media/logo/<?= View::e($merchant['logo_path']) ?>" alt=""
                 style="width:44px;height:44px;object-fit:contain;border-radius:10px">
        <?php endif; ?>
        <div class="checkout-payee">Paying <?= View::e($payload['payee_name']) ?></div>
        <p class="checkout-amount"><?= View::e($payload['amount_display']) ?></p>
        <div class="subtle mono"><?= View::e($order['order_id']) ?></div>
    </div>

    <!-- ------------------------------------------------------- waiting view -->
    <div class="checkout-main" id="view-pending" <?= $status === 'pending' ? '' : 'hidden' ?>>
        <p class="center subtle" style="margin-bottom:14px">
            Expires in <span class="timer" id="timer" data-seconds="<?= (int) $payload['seconds_left'] ?>">--:--</span>
        </p>

        <div class="qr-frame"><?= $payload['qr_svg'] ?></div>

        <p class="center subtle" style="margin:14px 0 0">Scan with any UPI app</p>

        <a class="btn btn-block" id="open-any-upi" href="<?= View::e($links['any']) ?>" style="margin-top:14px" hidden>
            Open a UPI app on this phone
        </a>

        <div class="app-links">
            <?php foreach ($apps as $app) : ?>
                <a class="app-link" href="<?= View::e($links[$app['key']]) ?>">
                    <span class="glyph" aria-hidden="true"><?= View::e($app['glyph']) ?></span>
                    <span><?= View::e($app['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="copy-row">
            <span class="value" id="upi-id"><?= View::e($payload['upi_id']) ?></span>
            <button class="btn btn-secondary btn-sm" type="button" data-copy="#upi-id">Copy UPI ID</button>
        </div>

        <?php if (!empty($payload['requires_reference'])) : ?>
            <form id="reference-form" class="card" style="margin-top:18px" novalidate>
                <div class="card-body">
                    <label for="utr">Paid already? Enter the UPI reference / UTR</label>
                    <input type="text" id="utr" name="utr" inputmode="latin" autocomplete="off"
                           maxlength="24" placeholder="e.g. 412345678901" aria-describedby="utr-hint">
                    <p class="hint" id="utr-hint">
                        Your UPI app shows this as “UPI transaction ID” or “UTR” on the payment receipt.
                    </p>
                    <p class="error-text" id="utr-error" hidden></p>
                    <button class="btn btn-block" type="submit" id="reference-submit" style="margin-top:10px">
                        Submit reference
                    </button>
                    <p class="hint center" style="margin-top:8px">
                        <?= View::e($payload['verifier_label']) ?> — the merchant confirms it, usually within minutes.
                    </p>
                </div>
            </form>
        <?php else : ?>
            <p class="center subtle" style="margin-top:18px">
                <span class="spinner" aria-hidden="true"></span>
                Waiting for payment — this page confirms automatically.
            </p>
        <?php endif; ?>

        <?php if (!empty($embedded)) : ?>
            <button class="btn btn-ghost btn-block" type="button" id="cancel-button" style="margin-top:10px">
                Cancel payment
            </button>
        <?php endif; ?>
    </div>

    <!-- --------------------------------------------------- reference pending -->
    <div class="checkout-main" id="view-submitted" hidden>
        <div class="result">
            <div class="result-icon" style="background:var(--info-soft);color:var(--info)" aria-hidden="true">⏳</div>
            <h2>Reference received</h2>
            <p class="muted" id="submitted-message">
                The merchant is confirming your payment. Keep this page open — it updates on its own.
            </p>
        </div>
    </div>

    <!-- ----------------------------------------------------------- paid view -->
    <div class="checkout-main" id="view-paid" <?= $status === 'paid' ? '' : 'hidden' ?>>
        <div class="result result-paid">
            <div class="result-icon" aria-hidden="true">✓</div>
            <h2>Payment received</h2>
            <p class="muted"><?= View::e($payload['amount_display']) ?> paid to <?= View::e($payload['payee_name']) ?>.</p>
            <p class="subtle mono"><?= View::e($order['order_id']) ?></p>
        </div>
    </div>

    <!-- -------------------------------------------------------- expired view -->
    <div class="checkout-main" id="view-expired" <?= in_array($status, ['expired', 'failed'], true) ? '' : 'hidden' ?>>
        <div class="result result-failed">
            <div class="result-icon" aria-hidden="true">×</div>
            <h2>This link expired</h2>
            <p class="muted">No payment was confirmed in time. Please go back and start a new payment.</p>
        </div>
    </div>
</div>

<script src="/assets/js/checkout-page.js?v=1"></script>
