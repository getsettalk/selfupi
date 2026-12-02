<?php

use SelfUpi\Core\Auth;
use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var string $slot */
/** @var string $appName */
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="container">
    <nav class="public-nav">
        <?php include __DIR__ . '/../partials/brand.php'; ?>
        <div class="row-tight">
            <a class="btn btn-ghost btn-sm" href="/docs"><?= Icon::svg('book', 16) ?> Docs</a>
            <?php if (Auth::check()) : ?>
                <a class="btn btn-secondary btn-sm" href="/dashboard">Dashboard</a>
            <?php else : ?>
                <a class="btn btn-ghost btn-sm" href="/login">Sign in</a>
                <a class="btn btn-sm" href="/signup">Get started</a>
            <?php endif; ?>
            <?php include __DIR__ . '/../partials/theme_toggle.php'; ?>
        </div>
    </nav>

    <main>
        <?php include __DIR__ . '/../partials/flash.php'; ?>
        <?= $slot ?>
    </main>

    <footer class="footer">
        <div class="row-between">
            <span><?= View::e($appName) ?> &mdash; self-hosted UPI gateway. Payments land in your own UPI account.</span>
            <span class="row-tight">
                <a href="/docs">API docs</a>
                <span class="subtle">&middot;</span>
                <a href="/health">Status</a>
            </span>
        </div>
    </footer>
</div>
</body>
</html>
