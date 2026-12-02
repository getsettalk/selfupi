<?php

use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var string $base */
/** @var string $apiBase */
?>
<div class="page-head" style="padding-top:24px">
    <h1>API documentation</h1>
    <p class="muted">
        Base URL <code><?= View::e($apiBase) ?></code> · JSON in, JSON out · authenticate with
        <code>X-API-Key</code>.
    </p>
</div>

<div class="card" style="margin-bottom:20px">
    <div class="card-body">
        <h2>The four steps</h2>
        <ol class="muted" style="margin:0;padding-left:20px">
            <li>Your <strong>server</strong> creates an order with the amount from your own cart.</li>
            <li>Your <strong>page</strong> opens <code>payment_url</code> in the popup.</li>
            <li>The buyer pays; SelfUPI verifies it with your chosen driver.</li>
            <li>You fulfil the order once, after the signed webhook <em>or</em> a server-side status check.</li>
        </ol>
        <div class="alert alert-warning" style="margin-top:14px">
            <?= Icon::svg('alert', 18) ?>
            <span>Never trust the browser callback alone. Fulfil only after your server has seen
            <code>status: "paid"</code> or verified the webhook signature.</span>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:20px">
    <div class="card-head"><h2><span class="badge badge-brand">POST</span> /api/v1/orders</h2></div>
    <div class="card-body">
        <div class="table-wrap" style="margin-bottom:16px">
            <table>
                <thead><tr><th>Field</th><th>Type</th><th>Required</th><th>Notes</th></tr></thead>
                <tbody>
                <tr><td class="mono">amount</td><td>number</td><td>yes</td><td>Rupees, up to 2 decimals. Your per-merchant min/max applies.</td></tr>
                <tr><td class="mono">customer_name</td><td>string</td><td>no</td><td>Max 80 characters. Echoed in the webhook.</td></tr>
                <tr><td class="mono">customer_email</td><td>string</td><td>no</td><td>Stored for your own records.</td></tr>
                <tr><td class="mono">note</td><td>string</td><td>no</td><td>Max 120 characters.</td></tr>
                <tr><td class="mono">webhook_url</td><td>string</td><td>no</td><td>https only. Overrides the account default.</td></tr>
                <tr><td class="mono">idempotency_key</td><td>string</td><td>no</td><td>Repeat calls with the same key return the same order.</td></tr>
                </tbody>
            </table>
        </div>

        <p class="label">Request</p>
        <pre><code>curl -X POST <?= View::e($apiBase) ?>/orders \
  -H "X-API-Key: supi_live_xxxxxxxxxxxxxxxx" \
  -H "Content-Type: application/json" \
  -d '{"amount": 1499, "customer_name": "Rahul Sharma",
       "webhook_url": "https://yoursite.com/selfupi-webhook"}'</code></pre>

        <p class="label" style="margin-top:14px">Response <span class="badge badge-paid">201</span></p>
        <pre><code>{
  "ok": true,
  "order_id": "ORDK7Q2M9X4B1ZP",
  "amount": 1499,
  "amount_paise": 149900,
  "currency": "INR",
  "customer_name": "Rahul Sharma",
  "status": "pending",
  "paid_at": null,
  "created_at": "2026-12-02T10:21:00.000Z",
  "expires_at": "2026-12-02T10:26:00.000Z",
  "payment_url": "<?= View::e($base) ?>/pay/ORDK7Q2M9X4B1ZP"
}</code></pre>
        <p class="hint">Order ids are always <code>ORD</code> + 12 uppercase letters/digits.</p>
    </div>
</div>

<div class="card" style="margin-bottom:20px">
    <div class="card-head"><h2><span class="badge badge-info">GET</span> /api/v1/orders/{order_id}</h2></div>
    <div class="card-body">
        <pre><code>curl "<?= View::e($apiBase) ?>/orders/ORDK7Q2M9X4B1ZP" \
  -H "X-API-Key: supi_live_xxxxxxxxxxxxxxxx"</code></pre>

        <p class="label" style="margin-top:14px">Response</p>
        <pre><code>{ "ok": true, "order": { "order_id": "ORDK7Q2M9X4B1ZP", "status": "paid",
  "amount": 1499, "utr": "412345678901", "paid_at": "2026-12-02T10:21:44.000Z" } }</code></pre>

        <div class="table-wrap" style="margin-top:14px">
            <table>
                <thead><tr><th>Status</th><th>Meaning</th></tr></thead>
                <tbody>
                <tr><td><span class="badge badge-pending">pending</span></td><td>Waiting for payment, inside the validity window.</td></tr>
                <tr><td><span class="badge badge-paid">paid</span></td><td>Confirmed. Safe to fulfil — once.</td></tr>
                <tr><td><span class="badge badge-expired">expired</span></td><td>Not paid in time. Create a new order.</td></tr>
                <tr><td><span class="badge badge-failed">failed</span></td><td>The verifier rejected the payment.</td></tr>
                </tbody>
            </table>
        </div>

        <p class="label" style="margin-top:18px">Also available</p>
        <ul class="muted">
            <li><code>GET /api/v1/orders?status=paid&amp;page=1&amp;per_page=25</code> — list orders for reconciliation.</li>
            <li><code>GET /api/v1/me</code> — confirm the key works and read account limits.</li>
            <li><code>GET /api/public/v1/create-order</code> / <code>order-status</code> — compatibility aliases.</li>
        </ul>
    </div>
</div>

<div class="card" style="margin-bottom:20px">
    <div class="card-head"><div><?= Icon::svg('webhook', 17) ?><h2>Webhooks</h2></div></div>
    <div class="card-body">
        <p class="muted">
            Fired once when an order becomes paid. Delivery is retried six times with backoff
            (0s, 30s, 2m, 10m, 30m, 2h), so your handler must be idempotent.
        </p>

        <pre><code>POST https://yoursite.com/selfupi-webhook
X-SelfUPI-Signature: t=1789453200,v1=6f3c…9ab
X-SelfUPI-Event: payment.paid

{
  "event": "payment.paid",
  "order_id": "ORDK7Q2M9X4B1ZP",
  "amount": 1499,
  "amount_paise": 149900,
  "currency": "INR",
  "status": "paid",
  "customer_name": "Rahul Sharma",
  "utr": "412345678901",
  "paid_at": "2026-12-02T10:21:44.000Z"
}</code></pre>

        <p class="label" style="margin-top:16px">Verifying the signature</p>
        <pre><code>signed_payload = t + "." + raw_request_body
v1             = hex( hmac_sha256(webhook_secret, signed_payload) )</code></pre>

        <p class="label" style="margin-top:16px">PHP</p>
        <pre><code>&lt;?php
$secret = getenv('SELFUPI_WEBHOOK_SECRET');
$raw    = file_get_contents('php://input');
$header = $_SERVER['HTTP_X_SELFUPI_SIGNATURE'] ?? '';

parse_str(str_replace(',', '&amp;', $header), $parts);   // t=…, v1=…

if (abs(time() - (int) ($parts['t'] ?? 0)) &gt; 300) {
    http_response_code(401); exit('stale');
}

$expected = hash_hmac('sha256', $parts['t'] . '.' . $raw, $secret);

if (!hash_equals($expected, $parts['v1'] ?? '')) {
    http_response_code(401); exit('bad signature');
}

$event = json_decode($raw, true);

if ($event['event'] === 'payment.paid') {
    mark_order_paid($event['order_id'], $event['amount']); // must be idempotent
}

http_response_code(200);
echo 'ok';</code></pre>

        <p class="label" style="margin-top:16px">Node.js</p>
        <pre><code>app.post('/selfupi-webhook', express.raw({ type: 'application/json' }), (req, res) =&gt; {
  const raw = req.body.toString('utf8');
  const parts = Object.fromEntries(
    String(req.get('X-SelfUPI-Signature') || '').split(',').map(p =&gt; p.split('='))
  );

  const expected = crypto.createHmac('sha256', process.env.SELFUPI_WEBHOOK_SECRET)
    .update(parts.t + '.' + raw).digest('hex');

  const ok = parts.v1 &amp;&amp; expected.length === parts.v1.length &amp;&amp;
    crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(parts.v1));

  if (!ok) return res.status(401).send('bad signature');

  const event = JSON.parse(raw);
  if (event.event === 'payment.paid') markOrderPaid(event.order_id, event.amount);
  res.send('ok');
});</code></pre>
    </div>
</div>

<div class="card" style="margin-bottom:20px">
    <div class="card-head"><div><?= Icon::svg('window', 17) ?><h2>Popup checkout</h2></div></div>
    <div class="card-body">
        <pre><code>&lt;script src="<?= View::e($base) ?>/checkout.js"&gt;&lt;/script&gt;

&lt;script&gt;
  document.getElementById('pay').onclick = async () =&gt; {
    // Your endpoint uses the saved cart price — never a browser-supplied amount.
    const order = await (await fetch('/checkout.php', { method: 'POST' })).json();

    SelfUpi.open({
      url: order.payment_url,
      onSuccess: (r) =&gt; confirmOnServer(r.order_id),   // ask YOUR server
      onFailure: (r) =&gt; showRetry(r.status),           // failed | expired | cancelled
      onClose:   ()  =&gt; {}
    });
  };
&lt;/script&gt;</code></pre>
        <p class="hint">
            <code>SelfUpi.open()</code> only accepts a <code>/pay/…</code> URL on this origin, and the popup
            reacts to messages from its own iframe only. If you use a Content-Security-Policy, allow
            <code><?= View::e($base) ?></code> in <code>script-src</code> and <code>frame-src</code>.
        </p>
    </div>
</div>

<div class="card" style="margin-bottom:40px">
    <div class="card-head"><div><?= Icon::svg('alert', 17) ?><h2>Errors</h2></div></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>HTTP</th><th>error</th><th>Meaning</th></tr></thead>
            <tbody>
            <tr><td>400</td><td class="mono">invalid_json</td><td>Body was not valid JSON.</td></tr>
            <tr><td>400</td><td class="mono">invalid_request</td><td>A field is missing or the wrong type.</td></tr>
            <tr><td>400</td><td class="mono">invalid_amount</td><td>Outside the merchant's configured range.</td></tr>
            <tr><td>400</td><td class="mono">invalid_webhook_url</td><td>Must be a public https URL.</td></tr>
            <tr><td>400</td><td class="mono">UPI_NOT_CONFIGURED</td><td>Add a UPI ID (and verifier credentials) in Settings.</td></tr>
            <tr><td>401</td><td class="mono">invalid_api_key</td><td>Key missing, revoked or regenerated.</td></tr>
            <tr><td>403</td><td class="mono">merchant_inactive</td><td>The account was suspended by the server admin.</td></tr>
            <tr><td>404</td><td class="mono">not_found</td><td>No such order for this key.</td></tr>
            <tr><td>409</td><td class="mono">utr_already_used</td><td>That reference was already claimed for another order.</td></tr>
            <tr><td>429</td><td class="mono">rate_limited</td><td>Too many requests. Back off and retry.</td></tr>
            <tr><td>500</td><td class="mono">server_error</td><td>Temporary. Retry.</td></tr>
            </tbody>
        </table>
    </div>
</div>
