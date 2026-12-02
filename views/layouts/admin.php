<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;

/** @var string $slot */
/** @var string $appName */
/** @var array<string, mixed>|null $authUser */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';

$navItems = [
    ['/admin', 'Overview', '◈'],
    ['/admin/merchants', 'Merchants', '👥'],
    ['/admin/transactions', 'Transactions', '₹'],
    ['/admin/webhooks', 'Webhooks', '⇄'],
    ['/admin/audit', 'Audit log', '🕑'],
    ['/admin/settings', 'Server settings', '⚙'],
];
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="/admin">
            <span class="brand-mark" aria-hidden="true">SU</span>
            <?= View::e($appName) ?> admin
        </a>

        <?php foreach ($navItems as [$href, $label, $glyph]) : ?>
            <a class="nav-link <?= $path === $href ? 'is-active' : '' ?>" href="<?= View::e($href) ?>">
                <span aria-hidden="true"><?= $glyph ?></span><span><?= View::e($label) ?></span>
            </a>
        <?php endforeach; ?>

        <div class="nav-section">Merchant view</div>
        <a class="nav-link" href="/dashboard"><span aria-hidden="true">▤</span><span>My dashboard</span></a>
    </aside>

    <div class="main">
        <header class="topbar">
            <strong>Server administration</strong>
            <div class="row">
                <?php include __DIR__ . '/../partials/theme_toggle.php'; ?>
                <span class="subtle"><?= View::e($authUser['email'] ?? '') ?></span>
                <form method="post" action="/logout">
                    <?= Csrf::field() ?>
                    <button class="btn btn-ghost btn-sm" type="submit">Sign out</button>
                </form>
            </div>
        </header>

        <main class="content">
            <?php include __DIR__ . '/../partials/flash.php'; ?>
            <?= $slot ?>
        </main>
    </div>
</div>
</body>
</html>
