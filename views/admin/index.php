<?php use SelfUpi\Core\View; use SelfUpi\Support\Icon; use SelfUpi\Support\Fmt;
use SelfUpi\Support\Money; ?>
<div class="page-head"><h1>Server overview</h1></div>

<div class="grid grid-stats">
    <div class="stat"><div class="stat-top"><?= Icon::svg('users', 15) ?><span class="stat-label">Users</span></div><div class="stat-value"><?= (int) $userCount ?></div></div>
    <div class="stat"><div class="stat-top"><?= Icon::svg('bank', 15) ?><span class="stat-label">Merchants</span></div><div class="stat-value"><?= (int) $merchantCount ?></div></div>
    <div class="stat"><div class="stat-top"><?= Icon::svg('check-circle', 15) ?><span class="stat-label">Paid orders</span></div><div class="stat-value"><?= (int) $paidCount ?></div><div class="stat-sub">of <?= (int) $orderCount ?> total</div></div>
    <div class="stat"><div class="stat-top"><?= Icon::svg('rupee', 15) ?><span class="stat-label">Volume processed</span></div><div class="stat-value"><?= View::e(Money::format((int) $volumePaise)) ?></div></div>
</div>

<?php foreach (SelfUpi\Support\Security::warnings() as $warning) : ?>
    <div class="alert alert-warning">
        <?= Icon::svg('alert', 18) ?><span><?= View::e($warning) ?></span>
    </div>
<?php endforeach; ?>

<?php if ($failedWebhooks > 0) : ?>
    <div class="alert alert-warning">
        <?= Icon::svg('alert', 18) ?><span><?= (int) $failedWebhooks ?> webhook deliveries have exhausted their retries.
        <a href="/admin/webhooks">Review them</a>.</span>
    </div>
<?php endif; ?>

<div class="grid grid-2 grid-top">
    <div class="card">
        <div class="card-head"><div><?= Icon::svg('history', 17) ?><h2>Recent activity</h2></div><a class="btn btn-ghost btn-sm" href="/admin/audit">Full log <?= Icon::svg('chevron-right', 15) ?></a></div>
        <div class="table-wrap">
            <?php if ($recentAudit === []) : ?>
                <div class="table-empty"><?= Icon::svg('history', 28) ?><p>Nothing logged yet</p></div>
            <?php else : ?>
                <table>
                    <thead><tr><th>Action</th><th>Who</th><th>When</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentAudit as $row) : ?>
                        <tr>
                            <td class="mono"><?= View::e($row['action']) ?></td>
                            <td class="subtle"><?= View::e($row['user_email'] ?: 'system') ?></td>
                            <td class="subtle nowrap"><?= View::e(Fmt::short($row['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><?= Icon::svg('server', 17) ?><h2>Server state</h2></div></div>
        <div class="card-body">
            <dl class="kv">
                <dt>Sign-ups</dt>
                <dd><span class="badge badge-<?= $signupsOpen ? 'paid' : 'expired' ?>"><?= $signupsOpen ? 'open' : 'closed' ?></span></dd>
                <dt>PHP</dt><dd><?= View::e(PHP_VERSION) ?></dd>
                <dt>Database</dt><dd><?= View::e(\SelfUpi\Core\Db::driver()) ?></dd>
                <dt>Health</dt><dd><a href="/health">/health</a></dd>
            </dl>
            <a class="btn btn-secondary btn-sm" style="margin-top:14px" href="/admin/settings"><?= Icon::svg('settings', 15) ?> Server settings</a>
        </div>
    </div>
</div>
