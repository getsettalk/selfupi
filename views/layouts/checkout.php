<?php

use SelfUpi\Core\View;

/** @var string $slot */
/** @var bool $embedded */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= View::e($title ?? 'Pay') ?></title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="/assets/css/app.css?v=3">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
</head>
<body class="checkout-body <?= !empty($embedded) ? 'is-embedded' : '' ?>">
<?= $slot ?>
</body>
</html>
