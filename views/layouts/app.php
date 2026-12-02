<?php

use SelfUpi\Core\Auth;
use SelfUpi\Core\Csrf;
use SelfUpi\Core\Request;
use SelfUpi\Core\View;
use SelfUpi\Models\PaymentAttempt;

/** @var string $slot */
/** @var string $appName */
/** @var array<string, mixed>|null $authUser */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$merchantForNav = Auth::merchant();
$pendingCount = $merchantForNav === null ? 0 : PaymentAttempt::countPendingForMerchant((int) $merchantForNav['id']);

$navItems = [
    ['/dashboard', 'Dashboard', '▤'],
    ['/orders', 'Passbook', '☰'],
    ['/create-link', 'New link', '＋'],
    ['/settings', 'Settings', '⚙'],
    ['/api-keys', 'API & webhooks', '⌘'],
];
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="/dashboard">
            <span class="brand-mark" aria-hidden="true">SU</span>
            <?= View::e($appName) ?>
        </a>

        <?php foreach ($navItems as [$href, $label, $glyph]) : ?>
            <a class="nav-link <?= str_starts_with($path, $href) ? 'is-active' : '' ?>" href="<?= View::e($href) ?>">
                <span aria-hidden="true"><?= $glyph ?></span>
                <span><?= View::e($label) ?></span>
                <?php if ($href === '/orders' && $pendingCount > 0) : ?>
                    <span class="pill"><?= (int) $pendingCount ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <?php if (Auth::isAdmin()) : ?>
            <div class="nav-section">Server</div>
            <a class="nav-link <?= str_starts_with($path, '/admin') ? 'is-active' : '' ?>" href="/admin">
                <span aria-hidden="true">◈</span><span>Admin</span>
            </a>
        <?php endif; ?>

        <div class="nav-section">Help</div>
        <a class="nav-link" href="/docs"><span aria-hidden="true">📘</span><span>API docs</span></a>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="row">
                <?php if ($merchantForNav !== null) : ?>
                    <strong><?= View::e($merchantForNav['business_name']) ?></strong>
                    <span class="badge badge-<?= $merchantForNav['status'] === 'active' ? 'success' : 'failed' ?>">
                        <?= View::e($merchantForNav['status']) ?>
                    </span>
                <?php endif; ?>
            </div>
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
