<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var string $slot */
/** @var string $appName */
/** @var array<string, mixed>|null $authUser */

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$brandHref = '/admin';
$brandSub = 'Administration';

$nav = [
    ['/admin',              'Overview',        'dashboard'],
    ['/admin/merchants',    'Merchants',       'users'],
    ['/admin/transactions', 'Transactions',    'rupee'],
    ['/admin/webhooks',     'Webhooks',        'webhook'],
    ['/admin/audit',        'Audit log',       'history'],
    ['/admin/settings',     'Server settings', 'server'],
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
            <a class="nav-link <?= $path === $href ? 'is-active' : '' ?>" href="<?= View::e($href) ?>"
               <?= $path === $href ? 'aria-current="page"' : '' ?>>
                <?= Icon::svg($icon, 18) ?><span><?= View::e($label) ?></span>
            </a>
        <?php endforeach; ?>

        <div class="nav-section">Merchant view</div>
        <a class="nav-link" href="/dashboard"><?= Icon::svg('wallet', 18) ?><span>My dashboard</span></a>
    </aside>

    <div class="main">
        <header class="topbar">
            <span class="topbar-title topbar-left">Server administration</span>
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
