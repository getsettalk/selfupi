<?php

use SelfUpi\Core\View;

/** @var string|null $title */
/** @var string $appName */
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::e(isset($title) ? $title . ' · ' . $appName : $appName) ?></title>
<meta name="description" content="Self-hosted UPI payment gateway. Dynamic QR per order, automatic verification and signed webhooks — money goes straight to your own UPI account.">
<meta name="color-scheme" content="light dark">
<link rel="stylesheet" href="/assets/css/app.css?v=1">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<script>
  (function () {
    try {
      var stored = localStorage.getItem('selfupi-theme');
      if (stored === 'dark' || stored === 'light') {
        document.documentElement.setAttribute('data-theme', stored);
      }
    } catch (e) { /* private mode */ }
  })();
</script>
