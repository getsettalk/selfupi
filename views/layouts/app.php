<?php

use SelfUpi\Core\Auth;
use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;
use SelfUpi\Models\PaymentAttempt;
use SelfUpi\Support\Icon;

/** @var string $slot */
/** @var string $appName */
/** @var array<string, mixed>|null $authUser */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$merchantForNav = Auth::merchant();
$pendingCount = $merchantForNav === null ? 0 : PaymentAttempt::countPendingForMerchant((int) $merchantForNav['id']);

$nav = [
    ['/dashboard',   'Dashboard',       'dashboard'],
    ['/orders',      'Passbook',        'passbook'],
    ['/create-link', 'New link',        'plus-circle'],
    ['/settings',    'Settings',        'settings'],
    ['/api-keys',    'API & webhooks',  'key'],
];
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="shell">
    <aside class="sidebar">
        <?php include __DIR__ . '/../partials/brand.php'; ?>

        <?php foreach ($nav as [$href, $label, $icon]) : ?>
            <a class="nav-link <?= str_starts_with($path, $href) ? 'is-active' : '' ?>" href="<?= View::e($href) ?>"
               <?= str_starts_with($path, $href) ? 'aria-current="page"' : '' ?>>
                <?= Icon::svg($icon, 18) ?>
                <span><?= View::e($label) ?></span>
                <?php if ($href === '/orders' && $pendingCount > 0) : ?>
                    <span class="pill" title="<?= (int) $pendingCount ?> references waiting"><?= (int) $pendingCount ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <?php if (Auth::isAdmin()) : ?>
            <div class="nav-section">Server</div>
            <a class="nav-link <?= str_starts_with($path, '/admin') ? 'is-active' : '' ?>" href="/admin">
                <?= Icon::svg('shield', 18) ?><span>Admin</span>
            </a>
        <?php endif; ?>

        <div class="nav-section">Help</div>
        <a class="nav-link" href="/docs"><?= Icon::svg('book', 18) ?><span>API docs</span></a>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="row-tight topbar-left">
                <?php if ($merchantForNav !== null) : ?>
                    <span class="topbar-title"><?= View::e($merchantForNav['business_name']) ?></span>
                    <span class="badge badge-<?= $merchantForNav['status'] === 'active' ? 'paid' : 'failed' ?>">
                        <?= View::e($merchantForNav['status']) ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="row-tight">
                <?php include __DIR__ . '/../partials/theme_toggle.php'; ?>
                <span class="subtle topbar-email" style="margin:0 4px"><?= View::e($authUser['email'] ?? '') ?></span>
                <form method="post" action="/logout">
                    <?= Csrf::field() ?>
                    <button class="btn btn-ghost btn-sm" type="submit">
                        <?= Icon::svg('logout', 16) ?><span>Sign out</span>
                    </button>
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
