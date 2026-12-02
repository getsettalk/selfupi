<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; use SelfUpi\Support\Icon; ?>
<div class="page-head row-between">
    <div><h1>Merchants</h1><p class="muted"><?= (int) $total ?> account<?= $total === 1 ? '' : 's' ?></p></div>
    <form method="get" action="/admin/merchants" class="row">
        <input type="search" name="q" placeholder="Email, name or business" value="<?= View::e($search) ?>">
        <button class="btn btn-secondary" type="submit"><?= Icon::svg('search', 16) ?> Search</button>
    </form>
</div>

<div class="card">
    <div class="table-wrap">
        <?php if ($rows === []) : ?>
            <div class="table-empty"><?= Icon::svg('users', 28) ?><p>No accounts match</p></div>
        <?php else : ?>
            <table>
                <thead><tr><th>Business</th><th>User</th><th>UPI ID</th><th>Role</th><th>Status</th><th class="right">Action</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td><strong><?= View::e($row['business_name'] ?: '—') ?></strong></td>
                        <td>
                            <?= View::e($row['name']) ?>
                            <div class="subtle"><?= View::e($row['email']) ?></div>
                        </td>
                        <td class="mono subtle"><?= View::e($row['upi_id'] ?: '—') ?></td>
                        <td><span class="badge <?= $row['role'] === 'admin' ? 'badge-brand' : '' ?>"><?= View::e($row['role']) ?></span></td>
                        <td><span class="badge badge-<?= ($row['merchant_status'] ?? '') === 'active' ? 'paid' : 'expired' ?>"><?= View::e($row['merchant_status'] ?: 'none') ?></span></td>
                        <td class="right">
                            <?php if (!empty($row['merchant_status'])) : ?>
                                <form method="post" action="/admin/merchants/<?= (int) ($row['merchant_id'] ?? 0) ?>/toggle">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="_x" value="1">
                                    <button class="btn btn-secondary btn-sm" type="submit"
                                            data-confirm="Change this merchant's status?">
                                        <?= ($row['merchant_status'] ?? '') === 'active' ? 'Suspend' : 'Activate' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($pages > 1) : ?>
    <nav class="pagination">
        <?php if ($page > 1) : ?><a href="/admin/merchants?page=<?= $page - 1 ?>&q=<?= urlencode($search) ?>">Previous</a><?php endif; ?>
        <span class="is-current"><?= (int) $page ?> / <?= (int) $pages ?></span>
        <?php if ($page < $pages) : ?><a href="/admin/merchants?page=<?= $page + 1 ?>&q=<?= urlencode($search) ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
<script src="/assets/js/app.js?v=2"></script>
