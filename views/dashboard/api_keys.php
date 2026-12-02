<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\Str;
use SelfUpi\Core\View;
use SelfUpi\Support\Icon;
use SelfUpi\Support\Fmt;

/** @var array<string, mixed>|null $apiKey */
/** @var string|null $freshKey, $freshSecret, $webhookSecret */
/** @var string $baseUrl, $checkoutScript */
?>
<div class="page-head">
    <h1>API &amp; webhooks</h1>
    <p class="muted">Keep these on your server only. Never put them in browser JavaScript.</p>
</div>

<?php if ($freshKey !== null) : ?>
    <div class="alert alert-success" style="margin-bottom:18px">
        <div style="width:100%">
            <strong>New API key — copy it now, it will not be shown again.</strong>
            <div class="secret" style="margin-top:8px" id="fresh-key"><?= View::e($freshKey) ?></div>
            <button class="btn btn-sm btn-secondary" style="margin-top:8px" type="button" data-copy="#fresh-key"><?= Icon::svg('copy', 14) ?> Copy key</button>
        </div>
    </div>
<?php endif; ?>

<?php if ($freshSecret !== null) : ?>
    <div class="alert alert-success" style="margin-bottom:18px">
        <div style="width:100%">
            <strong>New webhook secret.</strong>
            <div class="secret" style="margin-top:8px" id="fresh-secret"><?= View::e($freshSecret) ?></div>
            <button class="btn btn-sm btn-secondary" style="margin-top:8px" type="button" data-copy="#fresh-secret"><?= Icon::svg('copy', 14) ?> Copy secret</button>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><div><?= Icon::svg('key', 17) ?><h2>API key</h2></div></div>
        <div class="card-body">
            <?php if ($apiKey === null) : ?>
                <p class="muted">No key yet.</p>
            <?php else : ?>
                <dl class="kv">
                    <dt>Prefix</dt><dd class="mono"><?= View::e($apiKey['prefix']) ?>…</dd>
                    <dt>Label</dt><dd><?= View::e($apiKey['label']) ?></dd>
                    <dt>Created</dt><dd><?= View::e(Fmt::moment($apiKey['created_at'])) ?></dd>
                    <dt>Last used</dt><dd><?= View::e(Fmt::relative($apiKey['last_used_at'], 'never')) ?></dd>
                </dl>
                <p class="hint">Keys are stored hashed, so only the prefix can be shown again.</p>
            <?php endif; ?>
        </div>
        <div class="card-foot">
            <form method="post" action="/api-keys/regenerate">
                <?= Csrf::field() ?>
                <button class="btn btn-secondary" type="submit"
                        data-confirm="Generate a new API key? The current key stops working immediately.">
                    <?= $apiKey === null ? 'Generate key' : 'Regenerate key' ?>
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><?= Icon::svg('webhook', 17) ?><h2>Webhook secret</h2></div></div>
        <div class="card-body">
            <?php if ($webhookSecret === null) : ?>
                <p class="muted">Create an API key first — the secret comes with it.</p>
            <?php else : ?>
                <p class="hint">Verify the <code>X-SelfUPI-Signature</code> header with this secret.</p>
                <div class="secret" id="secret-value"
                     data-hidden="1"
                     data-value="<?= View::e($webhookSecret) ?>"
                     data-masked="<?= View::e(Str::mask($webhookSecret, 10)) ?>"><?= View::e(Str::mask($webhookSecret, 10)) ?></div>
                <button class="btn btn-sm btn-secondary" style="margin-top:8px" type="button" data-reveal="#secret-value"><?= Icon::svg('eye', 14) ?> Show</button>
                <button class="btn btn-sm btn-secondary" style="margin-top:8px" type="button" data-copy="#secret-value"><?= Icon::svg('copy', 14) ?> Copy</button>
            <?php endif; ?>
        </div>
        <div class="card-foot">
            <form method="post" action="/api-keys/rotate-secret">
                <?= Csrf::field() ?>
                <button class="btn btn-secondary" type="submit"
                        data-confirm="Replace the webhook secret? Update your server right after.">Rotate secret</button>
            </form>
        </div>
    </div>
</div>

<div class="card" style="margin-top:20px">
    <div class="card-head"><div><?= Icon::svg('book', 17) ?><h2>Quick start</h2></div><a class="btn btn-ghost btn-sm" href="/docs">Full docs <?= Icon::svg('chevron-right', 15) ?></a></div>
    <div class="card-body">
        <p class="label">1. Create an order from your server</p>
        <pre><code>curl -X POST <?= View::e($baseUrl) ?>/orders \
  -H "X-API-Key: YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"amount": 499, "customer_name": "Rahul"}'</code></pre>

        <p class="label" style="margin-top:18px">2. Open the popup on your page</p>
        <pre><code>&lt;script src="<?= View::e($checkoutScript) ?>"&gt;&lt;/script&gt;
&lt;script&gt;
  SelfUpi.open({
    url: order.payment_url,
    onSuccess: function (r) { /* confirm on YOUR server, then fulfil */ },
    onFailure: function (r) { /* show retry */ }
  });
&lt;/script&gt;</code></pre>

        <p class="label" style="margin-top:18px">3. Confirm on your server</p>
        <pre><code>curl "<?= View::e($baseUrl) ?>/orders/ORDXXXXXXXXXXXX" -H "X-API-Key: YOUR_KEY"</code></pre>
    </div>
</div>

<script src="/assets/js/app.js?v=2"></script>
