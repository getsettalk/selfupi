# Webhooks

SelfUPI sends one event today: `payment.paid`, fired the moment an order is
confirmed.

## Where it goes

In order of precedence:

1. the `webhook_url` sent with `POST /api/v1/orders`
2. the account default on **Settings**

If neither is set, no webhook is queued — the order still becomes `paid` and the
status API still reports it.

## The request

```
POST https://you.example/selfupi-webhook
Content-Type: application/json
X-SelfUPI-Signature: t=1796184157,v1=9c1e…c4
X-SelfUPI-Event: payment.paid
X-SelfUPI-Delivery: 42

{
  "event": "payment.paid",
  "order_id": "ORDK7Q2M9X4B1ZP",
  "amount": 1499,
  "amount_paise": 149900,
  "currency": "INR",
  "status": "paid",
  "customer_name": "Rahul Sharma",
  "utr": "412345678901",
  "paid_at": "2026-12-02T10:21:44.000Z",
  "created_at": "2026-12-02T10:21:00.000Z"
}
```

## Verifying it

```
signed_payload = "<t>." + raw_request_body
v1             = hex( hmac_sha256(webhook_secret, signed_payload) )
```

The timestamp is **inside** the signed payload, so an attacker cannot take an old
body and pair it with a fresh `t`.

Four things you must do:

1. Hash the **raw** body. Re-encoding the parsed JSON will not match.
2. Compare with a constant-time function (`hash_equals`, `crypto.timingSafeEqual`).
3. Reject a timestamp more than ~5 minutes away from now.
4. Be idempotent — see below.

### PHP

```php
$secret = getenv('SELFUPI_WEBHOOK_SECRET');
$raw    = file_get_contents('php://input');

parse_str(str_replace(',', '&', $_SERVER['HTTP_X_SELFUPI_SIGNATURE'] ?? ''), $parts);

$t = (int) ($parts['t'] ?? 0);

if (abs(time() - $t) > 300) {
    http_response_code(401);
    exit('stale');
}

if (!hash_equals(hash_hmac('sha256', $t . '.' . $raw, $secret), (string) ($parts['v1'] ?? ''))) {
    http_response_code(401);
    exit('bad signature');
}

$event = json_decode($raw, true);

if ($event['event'] === 'payment.paid') {
    mark_order_paid($event['order_id'], $event['amount_paise']);  // idempotent
}

http_response_code(200);
echo 'ok';
```

### Node.js (Express)

```js
app.post('/selfupi-webhook', express.raw({ type: 'application/json' }), (req, res) => {
  const raw = req.body.toString('utf8');
  const parts = Object.fromEntries(
    String(req.get('X-SelfUPI-Signature') || '').split(',').map(p => p.split('='))
  );

  if (Math.abs(Date.now() / 1000 - Number(parts.t)) > 300) return res.status(401).send('stale');

  const expected = crypto
    .createHmac('sha256', process.env.SELFUPI_WEBHOOK_SECRET)
    .update(parts.t + '.' + raw)
    .digest('hex');

  const ok = parts.v1
    && expected.length === parts.v1.length
    && crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(parts.v1));

  if (!ok) return res.status(401).send('bad signature');

  const event = JSON.parse(raw);
  if (event.event === 'payment.paid') markOrderPaid(event.order_id, event.amount_paise);

  res.send('ok');
});
```

### Python (Flask)

```python
@app.post("/selfupi-webhook")
def webhook():
    raw = request.get_data()
    parts = dict(p.split("=", 1) for p in request.headers.get("X-SelfUPI-Signature", "").split(","))

    if abs(time.time() - int(parts.get("t", 0))) > 300:
        abort(401)

    expected = hmac.new(SECRET.encode(), f"{parts['t']}.".encode() + raw, hashlib.sha256).hexdigest()

    if not hmac.compare_digest(expected, parts.get("v1", "")):
        abort(401)

    event = request.get_json()
    if event["event"] == "payment.paid":
        mark_order_paid(event["order_id"], event["amount_paise"])

    return "ok"
```

## Idempotency

The same `order_id` can arrive more than once — a retry after your 200 was lost, a
manual retry from the dashboard, an admin retry. Write your handler so the second
delivery changes nothing:

```sql
UPDATE orders SET status = 'paid', paid_at = NOW()
WHERE reference = ? AND status <> 'paid';
-- then act only if a row was actually updated
```

## Retries

A delivery is attempted up to six times. Anything other than a 2xx — including a
timeout — schedules the next attempt:

| Attempt | Delay after the previous one |
|---|---|
| 1 | immediate |
| 2 | 30 seconds |
| 3 | 2 minutes |
| 4 | 10 minutes |
| 5 | 30 minutes |
| 6 | 2 hours |

Retries are driven by the worker (`php bin/selfupi worker`). Without it, only the
first attempt happens.

Every attempt is recorded with its HTTP status, response body and error, visible
on the order page and in **Admin → Webhooks**, where you can retry by hand.

Answer **200 quickly** and do slow work afterwards; SelfUPI's client times out at
15 seconds by default (`WEBHOOK_TIMEOUT`).

## Rotating the secret

**API & webhooks → Rotate secret** replaces it immediately. Deliveries queued
before the rotation are signed with the new secret when they are sent, so update
your server right away.

## SSRF protection

Outbound webhooks refuse loopback, link-local and RFC1918 destinations. For local
development set `ALLOW_PRIVATE_WEBHOOKS=true`, which also relaxes the `https`
requirement on webhook URLs. Never set it on a public install.
