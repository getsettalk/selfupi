<?php use SelfUpi\Core\View; ?>
<div class="page-head"><h1>Audit log</h1></div>

<div class="card">
    <div class="table-wrap">
        <?php if ($rows === []) : ?>
            <p class="table-empty">Nothing logged yet.</p>
        <?php else : ?>
            <table>
                <thead><tr><th>Action</th><th>Who</th><th>Target</th><th>Details</th><th>IP</th><th>When</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <td class="mono"><?= View::e($row['action']) ?></td>
                        <td class="subtle"><?= View::e($row['user_email'] ?: 'system') ?></td>
                        <td class="mono subtle"><?= View::e(trim(($row['target_type'] ?? '') . ' ' . ($row['target_id'] ?? ''))) ?: '—' ?></td>
                        <td class="subtle mono" style="max-width:260px;overflow:hidden;text-overflow:ellipsis"><?= View::e($row['metadata'] ?: '—') ?></td>
                        <td class="subtle"><?= View::e($row['ip'] ?: '—') ?></td>
                        <td class="subtle nowrap"><?= View::e($row['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($pages > 1) : ?>
    <nav class="pagination">
        <?php if ($page > 1) : ?><a href="/admin/audit?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
        <span class="is-current"><?= (int) $page ?> / <?= (int) $pages ?></span>
        <?php if ($page < $pages) : ?><a href="/admin/audit?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </nav>
<?php endif; ?>
