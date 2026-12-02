<?php

use SelfUpi\Core\View;

/** @var array<string, \SelfUpi\Verifiers\VerifierInterface> $verifiers */
/** @var bool $signupsOpen */
/** @var string|null $announcement */
?>
<?php if (!empty($announcement)) : ?>
    <div class="alert alert-info" style="margin-top:12px"><span><?= View::e($announcement) ?></span></div>
<?php endif; ?>

<section class="hero">
    <span class="eyebrow">Open source · self-hosted · MIT</span>
    <h1>Your own UPI payment gateway</h1>
    <p class="lead">
        A dynamic QR for every order, automatic reconciliation and HMAC-signed webhooks —
        running on your server, paying into your own UPI account. No aggregator, no cut of your revenue,
        no third party holding your money.
    </p>
    <div class="row" style="justify-content:center">
        <?php if ($signupsOpen) : ?>
            <a class="btn btn-lg" href="/signup">Create an account</a>
        <?php endif; ?>
        <a class="btn btn-secondary btn-lg" href="/docs">Read the API docs</a>
    </div>
</section>

<section class="grid grid-3" style="margin-bottom:56px">
    <div class="card feature">
        <div class="feature-icon" aria-hidden="true">▦</div>
        <h3>Dynamic QR per order</h3>
        <p>Each order gets its own reference inside the UPI link, so payments match themselves to orders.</p>
    </div>
    <div class="card feature">
        <div class="feature-icon" aria-hidden="true">⇄</div>
        <h3>Signed webhooks</h3>
        <p>HMAC-SHA256 with a timestamp inside the signed payload, retried with exponential backoff.</p>
    </div>
    <div class="card feature">
        <div class="feature-icon" aria-hidden="true">▢</div>
        <h3>Popup checkout</h3>
        <p>One script tag. The buyer never leaves your page, and your API key never reaches the browser.</p>
    </div>
    <div class="card feature">
        <div class="feature-icon" aria-hidden="true">⚙</div>
        <h3>Pluggable verification</h3>
        <p>Manual UTR approval out of the box, Paytm for Business for automatic checks — or write your own driver.</p>
    </div>
    <div class="card feature">
        <div class="feature-icon" aria-hidden="true">◆</div>
        <h3>Zero dependencies</h3>
        <p>Plain PHP 8.2+ with PDO. SQLite or MySQL. Upload the folder to shared hosting and it runs.</p>
    </div>
    <div class="card feature">
        <div class="feature-icon" aria-hidden="true">₹</div>
        <h3>Money stays yours</h3>
        <p>Funds go straight from the buyer's UPI app to your VPA. This software never touches them.</p>
    </div>
</section>

<section class="card" style="margin-bottom:56px">
    <div class="card-head"><h2>How a payment flows</h2></div>
    <div class="card-body grid grid-4">
        <div>
            <div class="badge badge-brand">1</div>
            <h3 style="margin-top:8px;font-size:.98rem">Create order</h3>
            <p class="subtle">Your server calls the API with the amount from your own cart.</p>
        </div>
        <div>
            <div class="badge badge-brand">2</div>
            <h3 style="margin-top:8px;font-size:.98rem">Buyer pays</h3>
            <p class="subtle">They scan the QR or tap through to their UPI app.</p>
        </div>
        <div>
            <div class="badge badge-brand">3</div>
            <h3 style="margin-top:8px;font-size:.98rem">Verify</h3>
            <p class="subtle">The order is confirmed by your chosen verifier.</p>
        </div>
        <div>
            <div class="badge badge-brand">4</div>
            <h3 style="margin-top:8px;font-size:.98rem">Webhook</h3>
            <p class="subtle">A signed <code>payment.paid</code> event reaches your server.</p>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom:56px">
    <div class="card-head"><h2>Verification drivers on this server</h2></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Driver</th><th>What it needs</th><th>Automatic?</th></tr></thead>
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
</section>

<section class="card" style="margin-bottom:24px">
    <div class="card-body">
        <h2>Not a payment aggregator</h2>
        <p class="muted" style="margin:0">
            SelfUPI generates UPI intent links and reconciles them against a reference you control. It never
            holds, routes or settles funds — every rupee moves directly from the buyer's bank to the UPI ID you
            configure. You remain responsible for complying with the rules that apply to your business.
        </p>
    </div>
</section>
