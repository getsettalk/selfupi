<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;
use SelfUpi\Support\Icon;
use SelfUpi\Support\Fmt;
use SelfUpi\Support\Money;

/** @var array<string, mixed> $merchant, $stats */
/** @var array<int, array<string, mixed>> $series, $recent, $pendingAttempts */
/** @var array<string, string> $issues */
/** @var bool $ready */

$peak = 1;
foreach ($series as $point) {
    $peak = max($peak, (int) $point['amount_paise']);
}
?>
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="muted">Verification: <?= View::e($verifierLabel) ?></p>
    </div>
    <a class="btn btn-sm" href="/create-link"><?= Icon::svg('plus-circle', 16) ?> New payment link</a>
</div>

<?php if (!$ready) : ?>
    <div class="alert alert-warning">
        <?= Icon::svg('alert', 18) ?>
        <div>
            <strong>Finish setting up before you take payments</strong>
            <ul>
                <?php foreach ($issues as $issue) : ?><li><?= View::e($issue) ?></li><?php endforeach; ?>
            </ul>
            <a class="btn btn-sm btn-secondary" href="/settings" style="margin-top:10px">Open settings</a>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-stats">
    <div class="stat">
        <div class="stat-top"><?= Icon::svg('rupee', 15) ?><span class="stat-label">Collected today</span></div>
        <div class="stat-value"><?= View::e(Money::format((int) $stats['today_amount_paise'])) ?></div>
        <div class="stat-sub"><?= (int) $stats['today_count'] ?> payment<?= $stats['today_count'] === 1 ? '' : 's' ?></div>
    </div>
    <div class="stat">
        <div class="stat-top"><?= Icon::svg('bank', 15) ?><span class="stat-label">All time</span></div>
        <div class="stat-value"><?= View::e(Money::format((int) $stats['paid_amount_paise'])) ?></div>
        <div class="stat-sub"><?= (int) $stats['paid_orders'] ?> paid orders</div>
    </div>
    <div class="stat">
        <div class="stat-top"><?= Icon::svg('clock', 15) ?><span class="stat-label">Waiting</span></div>
        <div class="stat-value"><?= (int) $stats['pending_orders'] ?></div>
        <div class="stat-sub">orders still open</div>
    </div>
    <div class="stat">
        <div class="stat-top"><?= Icon::svg('hourglass', 15) ?><span class="stat-label">To review</span></div>
        <div class="stat-value"><?= (int) $pendingAttemptCount ?></div>
        <div class="stat-sub">payment references</div>
    </div>
</div>

<?php if ($pendingAttempts !== []) : ?>
    <div class="card">
        <div class="card-head">
            <div><?= Icon::svg('hourglass', 17) ?><h2>References waiting for you</h2></div>
            <a class="btn btn-ghost btn-sm" href="/orders?status=pending">See all <?= Icon::svg('chevron-right', 15) ?></a>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Amount</th><th>Reference</th><th>Submitted</th><th class="right">Action</th></tr></thead>
                <tbody>
                <?php foreach ($pendingAttempts as $attempt) : ?>
                    <tr>
                        <td><a class="mono" href="/orders/<?= View::e($attempt['public_order_id']) ?>"><?= View::e($attempt['public_order_id']) ?></a></td>
                        <td class="tnum nowrap"><?= View::e(Money::format((int) $attempt['amount_paise'])) ?></td>
                        <td class="mono"><?= View::e($attempt['utr']) ?></td>
                        <td class="subtle nowrap"><?= View::e(Fmt::short($attempt['created_at'])) ?></td>
                        <td class="right nowrap">
                            <span class="row-tight" style="justify-content:flex-end">
                                <form method="post" action="/references/<?= (int) $attempt['id'] ?>/approve">
                                    <?= Csrf::field() ?>
                                    <button class="btn btn-ok btn-sm" type="submit"><?= Icon::svg('check', 14) ?> Approve</button>
                                </form>
                                <form method="post" action="/references/<?= (int) $attempt['id'] ?>/reject">
                                    <?= Csrf::field() ?>
                                    <button class="btn btn-ghost btn-sm" type="submit">Reject</button>
                                </form>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-2 grid-top">
    <div class="card">
        <div class="card-head"><div><?= Icon::svg('dashboard', 17) ?><h2>Last 14 days</h2></div></div>
        <div class="card-body">
            <div class="chart">
                <?php foreach ($series as $point) :
                    $amount = (int) $point['amount_paise'];
                    $height = $amount === 0 ? 3 : max(6, (int) round(($amount / $peak) * 100)); ?>
                    <div class="bar <?= $amount === 0 ? 'is-empty' : '' ?>"
                         title="<?= View::e($point['day'] . ' — ' . Money::format($amount)) ?>">
                        <span style="height:<?= $height ?>%"></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="chart-labels">
                <?php foreach ($series as $i => $point) : ?>
                    <span><?= $i % 2 === 0 ? View::e(substr((string) $point['day'], 8, 2)) : '' ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div><?= Icon::svg('passbook', 17) ?><h2>Recent orders</h2></div>
            <a class="btn btn-ghost btn-sm" href="/orders">Passbook <?= Icon::svg('chevron-right', 15) ?></a>
        </div>
        <div class="table-wrap">
            <?php if ($recent === []) : ?>
                <div class="table-empty">
                    <?= Icon::svg('passbook', 30) ?>
                    <p>No orders yet</p>
                    <span class="subtle"><a href="/create-link">Create your first payment link</a></span>
                </div>
            <?php else : ?>
                <table>
                    <thead><tr><th>Order</th><th>Amount</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $order) : ?>
                        <tr>
                            <td><a class="mono" href="/orders/<?= View::e($order['order_id']) ?>"><?= View::e($order['order_id']) ?></a></td>
                            <td class="tnum nowrap"><?= View::e(Money::format((int) $order['amount_paise'])) ?></td>
                            <td><span class="badge badge-<?= View::e($order['status']) ?>"><?= View::e($order['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
