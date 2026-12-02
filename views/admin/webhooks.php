<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; use SelfUpi\Support\Icon; ?>
<div class="page-head"><h1>Webhook deliveries</h1><p class="muted">Last 100 across all merchants.</p></div>

<div class="card">
    <div class="table-wrap">
        <?php if ($rows === []) : ?>
            <div class="table-empty"><?= Icon::svg('webhook', 28) ?><p>No webhooks have been queued</p></div>
        <?php else : ?>
            <table>
                <thead><tr><th>Order</th><th>Merchant</th><th>Status</th><th>Attempts</th><th>HTTP</th><th>Error</th><th class="right">Action</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td class="mono"><?= View::e($row['public_order_id']) ?></td>
                        <td><?= View::e($row['business_name']) ?></td>
                        <td><span class="badge badge-<?= View::e($row['status']) ?>"><?= View::e($row['status']) ?></span></td>
                        <td><?= (int) $row['attempts'] ?> / <?= (int) $row['max_attempts'] ?></td>
                        <td><?= View::e($row['response_code'] ?: '—') ?></td>
                        <td class="subtle" style="max-width:200px;overflow:hidden;text-overflow:ellipsis"><?= View::e($row['error'] ?: '—') ?></td>
                        <td class="right">
                            <form method="post" action="/admin/webhooks/<?= (int) $row['id'] ?>/retry">
                                <?= Csrf::field() ?>
                                <button class="btn btn-secondary btn-sm" type="submit"><?= Icon::svg('refresh', 14) ?> Retry</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
