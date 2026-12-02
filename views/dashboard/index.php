<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;
use SelfUpi\Support\Money;

/** @var array<string, mixed> $merchant */
/** @var array<string, mixed> $stats */
/** @var array<int, array<string, mixed>> $series */
/** @var array<int, array<string, mixed>> $recent */
/** @var array<int, array<string, mixed>> $pendingAttempts */
/** @var array<string, string> $issues */
/** @var bool $ready */

$maxAmount = 1;
foreach ($series as $point) {
    $maxAmount = max($maxAmount, (int) $point['amount_paise']);
}
?>
<div class="page-head">
    <h1>Dashboard</h1>
    <p class="muted">Verification: <strong><?= View::e($verifierLabel) ?></strong></p>
</div>

<?php if (!$ready) : ?>
    <div class="alert alert-warning" style="margin-bottom:18px">
        <div>
            <strong>Finish setting up before you take payments.</strong>
            <ul style="margin:6px 0 0;padding-left:18px">
                <?php foreach ($issues as $issue) : ?><li><?= View::e($issue) ?></li><?php endforeach; ?>
            </ul>
            <a class="btn btn-sm" href="/settings" style="margin-top:10px">Open settings</a>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:20px">
    <div class="stat">
        <div class="stat-label">Collected today</div>
        <div class="stat-value"><?= View::e(Money::format((int) $stats['today_amount_paise'])) ?></div>
        <div class="stat-sub"><?= (int) $stats['today_count'] ?> payment<?= $stats['today_count'] === 1 ? '' : 's' ?></div>
    </div>
    <div class="stat">
        <div class="stat-label">Collected all time</div>
        <div class="stat-value"><?= View::e(Money::format((int) $stats['paid_amount_paise'])) ?></div>
        <div class="stat-sub"><?= (int) $stats['paid_orders'] ?> paid orders</div>
    </div>
    <div class="stat">
        <div class="stat-label">Waiting</div>
        <div class="stat-value"><?= (int) $stats['pending_orders'] ?></div>
        <div class="stat-sub">orders still open</div>
    </div>
    <div class="stat">
        <div class="stat-label">To review</div>
        <div class="stat-value"><?= (int) $pendingAttemptCount ?></div>
        <div class="stat-sub">payment references</div>
    </div>
</div>

<?php if ($pendingAttempts !== []) : ?>
    <div class="card" style="margin-bottom:20px">
        <div class="card-head">
            <h2>References waiting for you</h2>
            <a class="btn btn-ghost btn-sm" href="/orders?status=pending">See all</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>Order</th><th>Amount</th><th>UTR</th><th>Submitted</th><th class="right">Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($pendingAttempts as $attempt) : ?>
                    <tr>
                        <td><a class="mono" href="/orders/<?= View::e($attempt['public_order_id']) ?>"><?= View::e($attempt['public_order_id']) ?></a></td>
                        <td><?= View::e(Money::format((int) $attempt['amount_paise'])) ?></td>
                        <td class="mono"><?= View::e($attempt['utr']) ?></td>
                        <td class="subtle"><?= View::e($attempt['created_at']) ?></td>
                        <td class="right nowrap">
                            <form method="post" action="/references/<?= (int) $attempt['id'] ?>/approve" style="display:inline">
                                <?= Csrf::field() ?>
                                <button class="btn btn-success btn-sm" type="submit">Approve</button>
                            </form>
                            <form method="post" action="/references/<?= (int) $attempt['id'] ?>/reject" style="display:inline">
                                <?= Csrf::field() ?>
                                <button class="btn btn-ghost btn-sm" type="submit">Reject</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2>Last 14 days</h2></div>
        <div class="card-body">
            <div class="bar-chart">
                <?php foreach ($series as $point) :
                    $height = $maxAmount > 0 ? max(3, (int) round(((int) $point['amount_paise'] / $maxAmount) * 100)) : 3; ?>
                    <div class="bar" title="<?= View::e($point['day'] . ' — ' . Money::format((int) $point['amount_paise'])) ?>">
                        <span style="height:<?= $height ?>%"></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="chart-labels">
                <?php foreach ($series as $index => $point) : ?>
                    <span><?= $index % 2 === 0 ? View::e(substr((string) $point['day'], 8, 2)) : '' ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Recent orders</h2>
            <a class="btn btn-ghost btn-sm" href="/orders">Passbook</a>
        </div>
        <div class="table-wrap">
            <?php if ($recent === []) : ?>
                <p class="table-empty">No orders yet. <a href="/create-link">Create your first payment link.</a></p>
            <?php else : ?>
                <table>
                    <thead><tr><th>Order</th><th>Amount</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $order) : ?>
                        <tr>
                            <td><a class="mono" href="/orders/<?= View::e($order['order_id']) ?>"><?= View::e($order['order_id']) ?></a></td>
                            <td><?= View::e(Money::format((int) $order['amount_paise'])) ?></td>
                            <td><span class="badge badge-<?= View::e($order['status']) ?>"><?= View::e($order['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
