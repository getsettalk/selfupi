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
    <div class="auth-card">
        <div class="auth-head">
            <?php include __DIR__ . '/../partials/brand.php'; ?>
        </div>

        <?php include __DIR__ . '/../partials/flash.php'; ?>

        <div style="margin-top:14px"><?= $slot ?></div>
    </div>
</div>
</body>
</html>
