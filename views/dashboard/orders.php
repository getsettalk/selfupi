<?php

use SelfUpi\Core\View;
use SelfUpi\Support\Icon;
use SelfUpi\Support\Fmt;
use SelfUpi\Support\Money;

/** @var array<int, array<string, mixed>> $orders */
/** @var array<string, mixed> $filters */
/** @var int $page, $pages, $total */

$queryWithout = static function (array $filters, int $page): string {
    $params = array_filter([
        'status' => $filters['status'],
        'q' => $filters['search'],
        'from' => $filters['from'],
        'to' => $filters['to'],
        'page' => $page > 1 ? (string) $page : '',
    ], static fn ($v) => $v !== '' && $v !== null);

    return $params === [] ? '' : '?' . http_build_query($params);
};
?>
<div class="page-head row-between">
    <div>
        <h1>Passbook</h1>
        <p class="muted"><?= (int) $total ?> order<?= $total === 1 ? '' : 's' ?> <span class="subtle">&middot; times in <?= View::e(Fmt::zoneLabel()) ?></span></p>
    </div>
    <div class="row">
        <a class="btn btn-secondary btn-sm" href="/orders/export<?= View::e($queryWithout($filters, 1)) ?>"><?= Icon::svg('download', 16) ?> Export CSV</a>
        <a class="btn btn-sm" href="/create-link"><?= Icon::svg('plus-circle', 16) ?> New payment link</a>
    </div>
</div>

<div class="card" style="margin-bottom:18px">
    <div class="card-body">
        <form method="get" action="/orders" class="row" style="gap:10px">
            <div class="grow" style="min-width:180px">
                <label class="sr-only" for="q">Search</label>
                <input type="search" id="q" name="q" placeholder="Order id, customer or UTR"
                       value="<?= View::e($filters['search']) ?>">
            </div>
            <div>
                <label class="sr-only" for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach (['pending', 'paid', 'expired', 'failed'] as $value) : ?>
                        <option value="<?= $value ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= ucfirst($value) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="sr-only" for="from">From</label><input type="date" id="from" name="from" value="<?= View::e($filters['from']) ?>"></div>
            <div><label class="sr-only" for="to">To</label><input type="date" id="to" name="to" value="<?= View::e($filters['to']) ?>"></div>
            <button class="btn btn-secondary" type="submit"><?= Icon::svg('search', 16) ?> Filter</button>
            <a class="btn btn-ghost" href="/orders">Clear</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-wrap">
        <?php if ($orders === []) : ?>
            <div class="table-empty"><?= Icon::svg('search', 30) ?><p>Nothing matches this filter</p><span class="subtle">Try clearing the search or date range.</span></div>
        <?php else : ?>
            <table>
                <thead>
                <tr><th>Order</th><th>Customer</th><th>Amount</th><th>Status</th><th>UTR</th><th>Created</th></tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $order) : ?>
                    <tr>
                        <td><a class="mono" href="/orders/<?= View::e($order['order_id']) ?>"><?= View::e($order['order_id']) ?></a></td>
                        <td><?= View::e($order['customer_name'] ?: '—') ?></td>
                        <td class="nowrap"><?= View::e(Money::format((int) $order['amount_paise'])) ?></td>
                        <td><span class="badge badge-<?= View::e($order['status']) ?>"><?= View::e($order['status']) ?></span></td>
                        <td class="mono subtle"><?= View::e($order['utr'] ?: '—') ?></td>
                        <td class="subtle nowrap"><?= View::e(Fmt::short($order['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($pages > 1) : ?>
    <nav class="pagination" aria-label="Pages">
        <?php if ($page > 1) : ?><a href="/orders<?= View::e($queryWithout($filters, $page - 1)) ?>"><?= Icon::svg('chevron-left', 14) ?> Previous</a><?php endif; ?>
        <span class="is-current">Page <?= (int) $page ?> of <?= (int) $pages ?></span>
        <?php if ($page < $pages) : ?><a href="/orders<?= View::e($queryWithout($filters, $page + 1)) ?>">Next <?= Icon::svg('chevron-right', 14) ?></a><?php endif; ?>
    </nav>
<?php endif; ?>
