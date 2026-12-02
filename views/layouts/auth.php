<?php

use SelfUpi\Core\View;

/** @var string $slot */
/** @var string $appName */
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="auth-wrap">
    <div class="auth-card stack">
        <div class="auth-head">
            <a class="brand" href="/">
                <span class="brand-mark" aria-hidden="true">SU</span>
                <?= View::e($appName) ?>
            </a>
        </div>

        <?php include __DIR__ . '/../partials/flash.php'; ?>

        <?= $slot ?>
    </div>
</div>
</body>
</html>
