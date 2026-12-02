# SelfUPI

**Your own UPI payment gateway, on your own server.**

A dynamic QR for every order, automatic reconciliation, and HMAC-signed webhooks —
with the money going straight from the buyer's UPI app to *your* VPA. No aggregator,
no percentage cut, nobody holding your funds.

Plain PHP 8.1+. **Zero Composer dependencies.** SQLite or MySQL. Upload the folder
to shared hosting and it runs.

```bash
git clone https://github.com/YOUR-USERNAME/selfupi.git
cd selfupi
php bin/selfupi install
php bin/selfupi serve
```

---

## What it actually does

SelfUPI is **not a payment aggregator** and never touches your money. It:

1. generates a UPI intent link / QR carrying a unique reference per order,
2. shows the buyer a hosted checkout page,
3. decides whether that order was paid, using a **verification driver** you choose,
4. tells your server with a signed `payment.paid` webhook.

Funds move directly from the buyer's bank to the UPI ID you configure. You remain
responsible for complying with the rules that apply to your business.

## Features

| | |
|---|---|
| **Dynamic QR per order** | Pure-PHP QR encoder (ISO/IEC 18004, versions 1–20, all four EC levels). No `imagemagick`, no CDN, no API call. |
| **Hosted checkout** | Mobile-first page with a live countdown, per-app deep links (GPay / PhonePe / Paytm / BHIM), copy-to-clipboard VPA, light & dark. |
| **Popup checkout** | One `<script>` tag. The buyer never leaves your page and your API key never reaches a browser. |
| **Signed webhooks** | HMAC-SHA256 with the timestamp inside the signed payload. Six retries with exponential backoff, full delivery log, one-click retry. |
| **Pluggable verification** | `manual` (buyer submits UTR, you approve) and `paytm` (automatic) ship in the box. Writing your own is one interface. |
| **REST API** | Create orders, read status, list orders, check your key. Idempotency keys supported. |
| **Merchant dashboard** | Passbook with filters and CSV export, payment links, API keys, webhook log, settings. Light and dark, usable on a phone. |
| **Admin panel** | Merchants, transactions, webhook deliveries, audit log, server settings. |
| **No emoji, no icon font** | The interface uses inline SVG that inherits the current colour and scales with the text, so it renders the same on every platform. A test fails the build if an emoji creeps in. |
| **Security by default** | CSRF on every form, Argon2id passwords, hashed API keys, encrypted provider secrets, DB-backed rate limits, SSRF guard on outbound webhooks. |

## Requirements

- PHP **8.1+** with `pdo`, `openssl`, `mbstring`, `json`
- Optional: `gd` (PNG QR codes), `curl` (faster webhook delivery)
- SQLite (default, nothing to set up) or MySQL 5.7+ / MariaDB 10.3+

Check your host with:

```bash
php bin/selfupi doctor
```

## Install

### Shared hosting (cPanel and friends)

1. Upload the project somewhere **outside** `public_html`, e.g. `~/selfupi`.
2. Point your domain's document root at `~/selfupi/public`.
   If you cannot change the document root, upload everything into `public_html` —
   the bundled `.htaccess` forwards requests into `public/` and blocks the source directories.
3. Copy `.env.example` to `.env` and set `APP_URL`.
4. Run the installer from the terminal (or cPanel's "Terminal" / cron one-off):

```bash
php bin/selfupi install
```

5. Make `storage/` writable (`chmod -R 775 storage`).

### VPS / Docker-ish

```bash
php bin/selfupi install        # key, database, first admin
php bin/selfupi serve 8000     # development only
```

For production, serve `public/` with nginx or Apache and run the worker (below)
under systemd, supervisor, or cron.

### The worker

Webhook retries, automatic verification polling and order expiry happen in a
background pass:

```bash
php bin/selfupi worker            # long-running loop
php bin/selfupi worker --once     # single pass, ideal for cron
```

Cron example (every minute):

```
* * * * * cd /home/you/selfupi && php bin/selfupi worker --once >/dev/null 2>&1
```

Without the worker, orders still expire and verification still runs whenever the
checkout page or the status API is hit — you only lose webhook *retries*.

## Using the API

Base URL `https://your-host/api/v1` · header `X-API-Key: supi_live_…`

```bash
curl -X POST https://your-host/api/v1/orders \
  -H "X-API-Key: $SELFUPI_KEY" \
  -H "Content-Type: application/json" \
  -d '{"amount": 1499, "customer_name": "Rahul", "webhook_url": "https://you.example/hook"}'
```

```json
{
  "ok": true,
  "order_id": "ORDK7Q2M9X4B1ZP",
  "amount": 1499,
  "amount_paise": 149900,
  "status": "pending",
  "expires_at": "2026-12-02T10:26:00.000Z",
  "payment_url": "https://your-host/pay/ORDK7Q2M9X4B1ZP"
}
```

Then open it as a popup on your page:

```html
<script src="https://your-host/checkout.js"></script>
<script>
  SelfUpi.open({
    url: order.payment_url,
    onSuccess: () => confirmOnYourServer(),   // never trust this callback alone
    onFailure: (r) => showRetry(r.status)
  });
</script>
```

And confirm on your server before fulfilling:

```bash
curl "https://your-host/api/v1/orders/ORDK7Q2M9X4B1ZP" -H "X-API-Key: $SELFUPI_KEY"
```

Full reference: **`/docs`** on your own install, or [docs/API.md](docs/API.md).
A complete worked example lives in [`examples/php-merchant/`](examples/php-merchant).

### Webhook verification

```
signed_payload = "<t>." + raw_request_body
v1             = hex( hmac_sha256(webhook_secret, signed_payload) )
header         = X-SelfUPI-Signature: t=<unix>,v1=<hex>
```

Always verify against the **raw** body, compare in constant time, reject stale
timestamps, and make your handler idempotent — see [docs/WEBHOOKS.md](docs/WEBHOOKS.md).

## Verification drivers

| Driver | What it needs | Automatic |
|---|---|---|
| `manual` *(default)* | Nothing. The buyer enters the UTR after paying; you approve from the dashboard. | no |
| `paytm` | Paytm for Business MID + merchant key. SelfUPI asks Paytm whether the reference was paid. | yes |

> **Please read:** the `paytm` driver is written to Paytm's published checksum and
> Transaction Status API, and its request building, checksum and response mapping are
> unit-tested with fixtures — but it has not been exercised against a live Paytm
> account in this repository. Run one real ₹1 order before you rely on it, and
> please open an issue with what you find.

Writing a driver is one interface — see [docs/VERIFIERS.md](docs/VERIFIERS.md).

## Security notes

- Keep `APP_KEY` secret **and backed up**: webhook secrets and Paytm keys are encrypted with it.
- API keys are stored hashed; the plaintext is shown exactly once.
- Outbound webhooks refuse private/loopback addresses unless `ALLOW_PRIVATE_WEBHOOKS=true` (a development flag).
- `manual` + "auto-approve references" marks an order paid on the buyer's word alone.
  Leave auto-approve **off** unless you reconcile your bank statement separately.
- Serve over HTTPS and set `FORCE_HTTPS=true` in production.

Found a vulnerability? See [SECURITY.md](SECURITY.md).

## Tests

```bash
php bin/selfupi test          # everything
php tests/run.php qr          # just the QR encoder
```

133 tests, no test framework to install. They cover the QR encoder against the
published ISO tables, money handling, validation, signatures, display formatting,
the full API surface, the manual payment flow, webhook delivery and retries, auth,
and tenant isolation. CI runs them on PHP 8.1 – 8.4 against both SQLite and MySQL.

```bash
SELFUPI_TEST_DRIVER=mysql SELFUPI_TEST_DB_USER=root php tests/run.php
```

## Project layout

```
public/          document root (front controller, checkout.js, assets)
src/Core/        router, request/response, db, validation, auth, crypto
src/Models/      thin data access, no ORM
src/Services/    order lifecycle and webhook delivery
src/Verifiers/   pluggable payment verification
src/Http/        controllers, middleware, routes
views/           plain PHP templates
database/        portable SQL migrations
tests/           zero-dependency test suite
examples/        drop-in merchant integration
```

## Licence

MIT — see [LICENSE](LICENSE). Use it, fork it, sell what you build with it.
