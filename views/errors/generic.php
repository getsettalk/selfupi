<?php use SelfUpi\Core\View; use SelfUpi\Support\Icon; /** @var int $status */ /** @var string $message */ ?>
<section class="hero">
    <span class="eyebrow">Error <?= (int) $status ?></span>
    <h1><?= View::e(match ((int) $status) {
        404 => 'Page not found',
        403 => 'Not allowed',
        401 => 'Please sign in',
        419 => 'Session expired',
        429 => 'Too many requests',
        default => 'Something went wrong',
    }) ?></h1>
    <p class="lead"><?= View::e($message) ?></p>
    <div class="row" style="justify-content:center">
        <a class="btn" href="/"><?= Icon::svg('arrow-right', 16) ?> Go home</a>
        <a class="btn btn-secondary" href="/docs">API docs</a>
    </div>
</section>
