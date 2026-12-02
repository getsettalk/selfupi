<?php

use SelfUpi\Core\Auth;
use SelfUpi\Core\View;

/** @var string $slot */
/** @var string $appName */
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="container">
    <nav class="public-nav">
        <a class="brand" href="/">
            <span class="brand-mark" aria-hidden="true">SU</span>
            <?= View::e($appName) ?>
        </a>
        <div class="row">
            <a class="nav-link" href="/docs">Docs</a>
            <?php if (Auth::check()) : ?>
                <a class="btn btn-secondary btn-sm" href="/dashboard">Dashboard</a>
            <?php else : ?>
                <a class="nav-link" href="/login">Sign in</a>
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
            <span><?= View::e($appName) ?> — self-hosted UPI gateway. Payments go straight to your own UPI account.</span>
            <span class="row">
                <a href="/docs">API docs</a>
                <a href="/health">Status</a>
            </span>
        </div>
    </footer>
</div>
</body>
</html>
