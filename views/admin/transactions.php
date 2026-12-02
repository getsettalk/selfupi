<?php use SelfUpi\Core\View; use SelfUpi\Support\Icon; use SelfUpi\Support\Fmt;
use SelfUpi\Support\Money; ?>
<div class="page-head row-between">
    <div><h1>Transactions</h1><p class="muted"><?= (int) $total ?> order<?= $total === 1 ? '' : 's' ?></p></div>
    <form method="get" action="/admin/transactions" class="row">
        <input type="search" name="q" placeholder="Order id, UTR or business" value="<?= View::e($search) ?>">
        <select name="status">
            <option value="">All</option>
            <?php foreach (['pending', 'paid', 'expired', 'failed'] as $value) : ?>
                <option value="<?= $value ?>" <?= $status === $value ? 'selected' : '' ?>><?= ucfirst($value) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-secondary" type="submit"><?= Icon::svg('search', 16) ?> Filter</button>
    </form>
</div>

<div class="card">
    <div class="table-wrap">
        <?php if ($rows === []) : ?>
            <div class="table-empty"><?= Icon::svg('search', 28) ?><p>Nothing matches</p></div>
        <?php else : ?>
            <table>
                <thead><tr><th>Order</th><th>Merchant</th><th>Amount</th><th>Status</th><th>UTR</th><th>Created</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td class="mono"><?= View::e($row['order_id']) ?></td>
                        <td><?= View::e($row['business_name']) ?></td>
                        <td class="nowrap tnum"><?= View::e(Money::format((int) $row['amount_paise'])) ?></td>
                        <td><span class="badge badge-<?= View::e($row['status']) ?>"><?= View::e($row['status']) ?></span></td>
                        <td class="mono subtle"><?= View::e($row['utr'] ?: '—') ?></td>
                        <td class="subtle nowrap"><?= View::e(Fmt::short($row['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($pages > 1) : ?>
    <nav class="pagination">
        <?php if ($page > 1) : ?><a href="/admin/transactions?page=<?= $page - 1 ?>&status=<?= urlencode($status) ?>&q=<?= urlencode($search) ?>">Previous</a><?php endif; ?>
        <span class="is-current"><?= (int) $page ?> / <?= (int) $pages ?></span>
        <?php if ($page < $pages) : ?><a href="/admin/transactions?page=<?= $page + 1 ?>&status=<?= urlencode($status) ?>&q=<?= urlencode($search) ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
