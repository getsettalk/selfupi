<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;
use SelfUpi\Support\Money;

/** @var array<string, mixed> $order */
/** @var array<int, array<string, mixed>> $attempts */
/** @var array<int, array<string, mixed>> $webhooks */
/** @var string $paymentUrl */
?>
<div class="page-head row-between">
    <div>
        <h1 class="mono" style="font-size:1.4rem"><?= View::e($order['order_id']) ?></h1>
        <p class="muted">
            <span class="badge badge-<?= View::e($order['status']) ?>"><?= View::e($order['status']) ?></span>
            created <?= View::e($order['created_at']) ?> UTC
        </p>
    </div>
    <a class="btn btn-secondary btn-sm" href="/orders">Back to passbook</a>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2>Order</h2></div>
        <div class="card-body">
            <dl class="kv">
                <dt>Amount</dt><dd><?= View::e(Money::format((int) $order['amount_paise'])) ?></dd>
                <dt>Customer</dt><dd><?= View::e($order['customer_name'] ?: '—') ?></dd>
                <dt>Note</dt><dd><?= View::e($order['note'] ?: '—') ?></dd>
                <dt>Source</dt><dd><?= View::e($order['source']) ?></dd>
                <dt>Verifier</dt><dd><?= View::e($order['verifier']) ?></dd>
                <dt>UTR</dt><dd class="mono"><?= View::e($order['utr'] ?: '—') ?></dd>
                <dt>Expires</dt><dd><?= View::e($order['expires_at']) ?> UTC</dd>
                <dt>Paid at</dt><dd><?= View::e($order['paid_at'] ?: '—') ?></dd>
                <dt>Last checked</dt><dd><?= View::e($order['last_checked_at'] ?: '—') ?></dd>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Share this link</h2></div>
        <div class="card-body">
            <div class="copy-row">
                <span class="value" id="payment-url"><?= View::e($paymentUrl) ?></span>
                <button class="btn btn-secondary btn-sm" type="button" data-copy="#payment-url">Copy</button>
            </div>
            <div style="margin-top:16px;text-align:center">
                <div class="qr-frame"><img src="/pay/<?= View::e($order['order_id']) ?>/qr" alt="Payment QR code" width="210" height="210"></div>
            </div>
            <a class="btn btn-secondary btn-block" style="margin-top:14px" href="<?= View::e($paymentUrl) ?>" target="_blank" rel="noopener">
                Open checkout page
            </a>
        </div>
    </div>
</div>

<div class="card" style="margin-top:20px">
    <div class="card-head"><h2>Payment references</h2></div>
    <div class="table-wrap">
        <?php if ($attempts === []) : ?>
            <p class="table-empty">No reference has been submitted for this order.</p>
        <?php else : ?>
            <table>
                <thead><tr><th>UTR</th><th>Status</th><th>Submitted</th><th>Reviewed</th><th class="right">Action</th></tr></thead>
                <tbody>
                <?php foreach ($attempts as $attempt) : ?>
                    <tr>
                        <td class="mono"><?= View::e($attempt['utr']) ?></td>
                        <td><span class="badge badge-<?= View::e($attempt['status']) ?>"><?= View::e($attempt['status']) ?></span></td>
                        <td class="subtle"><?= View::e($attempt['created_at']) ?></td>
                        <td class="subtle"><?= View::e($attempt['reviewed_at'] ?: '—') ?></td>
                        <td class="right nowrap">
                            <?php if ($attempt['status'] === 'pending') : ?>
                                <form method="post" action="/references/<?= (int) $attempt['id'] ?>/approve" style="display:inline">
                                    <?= Csrf::field() ?>
                                    <button class="btn btn-success btn-sm" type="submit">Approve</button>
                                </form>
                                <form method="post" action="/references/<?= (int) $attempt['id'] ?>/reject" style="display:inline">
                                    <?= Csrf::field() ?>
                                    <button class="btn btn-ghost btn-sm" type="submit">Reject</button>
                                </form>
                            <?php else : ?>
                                <span class="subtle">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:20px">
    <div class="card-head"><h2>Webhook deliveries</h2></div>
    <div class="table-wrap">
        <?php if ($webhooks === []) : ?>
            <p class="table-empty">No webhook was queued for this order.</p>
        <?php else : ?>
            <table>
                <thead><tr><th>Event</th><th>Status</th><th>Attempts</th><th>HTTP</th><th>URL</th><th class="right">Action</th></tr></thead>
                <tbody>
                <?php foreach ($webhooks as $delivery) : ?>
                    <tr>
                        <td class="mono"><?= View::e($delivery['event']) ?></td>
                        <td><span class="badge badge-<?= View::e($delivery['status']) ?>"><?= View::e($delivery['status']) ?></span></td>
                        <td><?= (int) $delivery['attempts'] ?> / <?= (int) $delivery['max_attempts'] ?></td>
                        <td><?= View::e($delivery['response_code'] ?: '—') ?></td>
                        <td class="subtle" style="max-width:260px;overflow:hidden;text-overflow:ellipsis"><?= View::e($delivery['url']) ?></td>
                        <td class="right">
                            <form method="post" action="/webhooks/<?= (int) $delivery['id'] ?>/retry">
                                <?= Csrf::field() ?>
                                <button class="btn btn-secondary btn-sm" type="submit">Retry now</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script src="/assets/js/app.js?v=1"></script>
