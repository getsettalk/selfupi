<?php

use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var array<string, \SelfUpi\Verifiers\VerifierInterface> $verifiers */
/** @var bool $signupsOpen */
/** @var string|null $announcement */

$features = [
    ['qr', 'Dynamic QR per order', 'Every order carries its own reference inside the UPI link, so payments match themselves to orders.'],
    ['webhook', 'Signed webhooks', 'HMAC-SHA256 with the timestamp inside the signed payload, retried with exponential backoff.'],
    ['window', 'Popup checkout', 'One script tag. The buyer never leaves your page, and your API key never reaches the browser.'],
    ['puzzle', 'Pluggable verification', 'Manual UTR approval out of the box, Paytm for Business for automatic checks, or write your own driver.'],
    ['package', 'Zero dependencies', 'Plain PHP 8.1+ with PDO. SQLite or MySQL. Upload the folder to shared hosting and it runs.'],
    ['bank', 'The money stays yours', 'Funds go straight from the buyer\'s UPI app to your VPA. This software never touches them.'],
];

$steps = [
    ['Create order', 'Your server calls the API with the amount from your own cart.'],
    ['Buyer pays', 'They scan the QR or tap through to their UPI app.'],
    ['Verify', 'The order is confirmed by the verification driver you chose.'],
    ['Webhook', 'A signed payment.paid event reaches your server.'],
];
?>
<?php if (!empty($announcement)) : ?>
    <div class="alert alert-info" style="margin-top:12px">
        <?= Icon::svg('info', 18) ?><span><?= View::e($announcement) ?></span>
    </div>
<?php endif; ?>

<section class="hero">
    <span class="eyebrow"><?= Icon::svg('package', 15) ?> Open source &middot; self-hosted &middot; MIT</span>
    <h1>Your own UPI payment gateway</h1>
    <p class="lead">
        A dynamic QR for every order, automatic reconciliation and HMAC-signed webhooks &mdash;
        running on your server, paying into your own UPI account. No aggregator, no cut of your
        revenue, no third party holding your money.
    </p>
    <div class="row" style="justify-content:center">
        <?php if ($signupsOpen) : ?>
            <a class="btn btn-lg" href="/signup">Create an account <?= Icon::svg('arrow-right', 17) ?></a>
        <?php endif; ?>
        <a class="btn btn-secondary btn-lg" href="/docs"><?= Icon::svg('book', 17) ?> Read the API docs</a>
    </div>
</section>

<section class="grid grid-3" style="margin-bottom:72px">
    <?php foreach ($features as [$icon, $title, $body]) : ?>
        <div class="card feature">
            <div class="feature-icon"><?= Icon::svg($icon, 19) ?></div>
            <h3><?= View::e($title) ?></h3>
            <p><?= View::e($body) ?></p>
        </div>
    <?php endforeach; ?>
</section>

<section style="margin-bottom:72px">
    <div class="section-head">
        <h2>How a payment flows</h2>
        <p>Four steps, and your server stays in charge of all of them.</p>
    </div>
    <div class="card">
        <div class="card-body grid grid-4" style="gap:24px">
            <?php foreach ($steps as $index => [$title, $body]) : ?>
                <div class="step">
                    <span class="step-no"><?= $index + 1 ?></span>
                    <div>
                        <h3><?= View::e($title) ?></h3>
                        <p><?= View::e($body) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section style="margin-bottom:72px">
    <div class="section-head">
        <h2>Verification drivers on this server</h2>
        <p>How an order gets confirmed is a choice, not a lock-in.</p>
    </div>
    <div class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Driver</th><th>What it needs</th><th>Confirmation</th></tr></thead>
                <tbody>
                <?php foreach ($verifiers as $verifier) : ?>
                    <tr>
                        <td><strong><?= View::e($verifier->label()) ?></strong></td>
                        <td class="muted"><?= View::e($verifier->description()) ?></td>
                        <td>
                            <span class="badge badge-<?= $verifier->supportsAutomaticCheck() ? 'paid' : 'pending' ?>">
                                <?= $verifier->supportsAutomaticCheck() ? 'automatic' : 'needs approval' ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom:24px">
    <div class="card-body">
        <div class="row" style="gap:14px;align-items:flex-start;flex-wrap:nowrap">
            <div class="feature-icon" style="margin:0"><?= Icon::svg('info', 19) ?></div>
            <div>
                <h2 style="font-size:1.05rem">Not a payment aggregator</h2>
                <p class="muted" style="margin:0">
                    SelfUPI generates UPI intent links and reconciles them against a reference you control.
                    It never holds, routes or settles funds &mdash; every rupee moves directly from the
                    buyer's bank to the UPI ID you configure. You remain responsible for complying with the
                    rules that apply to your business.
                </p>
            </div>
        </div>
    </div>
</section>
