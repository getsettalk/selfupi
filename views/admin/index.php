<?php use SelfUpi\Core\View; use SelfUpi\Support\Money; ?>
<div class="page-head"><h1>Server overview</h1></div>

<div class="grid grid-4" style="margin-bottom:20px">
    <div class="stat"><div class="stat-label">Users</div><div class="stat-value"><?= (int) $userCount ?></div></div>
    <div class="stat"><div class="stat-label">Merchants</div><div class="stat-value"><?= (int) $merchantCount ?></div></div>
    <div class="stat"><div class="stat-label">Paid orders</div><div class="stat-value"><?= (int) $paidCount ?></div><div class="stat-sub">of <?= (int) $orderCount ?> total</div></div>
    <div class="stat"><div class="stat-label">Volume processed</div><div class="stat-value"><?= View::e(Money::format((int) $volumePaise)) ?></div></div>
</div>

<?php if ($failedWebhooks > 0) : ?>
    <div class="alert alert-warning" style="margin-bottom:20px">
        <span><?= (int) $failedWebhooks ?> webhook deliveries have exhausted their retries.
        <a href="/admin/webhooks">Review them</a>.</span>
    </div>
<?php endif; ?>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2>Recent activity</h2><a class="btn btn-ghost btn-sm" href="/admin/audit">Full log</a></div>
        <div class="table-wrap">
            <?php if ($recentAudit === []) : ?>
                <p class="table-empty">Nothing logged yet.</p>
            <?php else : ?>
                <table>
                    <thead><tr><th>Action</th><th>Who</th><th>When</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentAudit as $row) : ?>
                        <tr>
                            <td class="mono"><?= View::e($row['action']) ?></td>
                            <td class="subtle"><?= View::e($row['user_email'] ?: 'system') ?></td>
                            <td class="subtle nowrap"><?= View::e($row['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Server state</h2></div>
        <div class="card-body">
            <dl class="kv">
                <dt>Sign-ups</dt>
                <dd><span class="badge badge-<?= $signupsOpen ? 'paid' : 'expired' ?>"><?= $signupsOpen ? 'open' : 'closed' ?></span></dd>
                <dt>PHP</dt><dd><?= View::e(PHP_VERSION) ?></dd>
                <dt>Database</dt><dd><?= View::e(\SelfUpi\Core\Db::driver()) ?></dd>
                <dt>Health</dt><dd><a href="/health">/health</a></dd>
            </dl>
            <a class="btn btn-secondary btn-sm" style="margin-top:12px" href="/admin/settings">Server settings</a>
        </div>
    </div>
</div>
