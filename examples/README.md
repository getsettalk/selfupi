# Examples

## `php-merchant/`

A complete, runnable merchant site showing the pattern the docs describe:

- `selfupi.php` — a dependency-free client class (create order, read status, verify webhook)
- `index.php` — a cart page that creates the order **server-side** and opens the popup
- `webhook.php` — a signature-verifying webhook endpoint

Run it against a local SelfUPI:

```bash
# terminal 1 — the gateway
php bin/selfupi serve 8787

# terminal 2 — the merchant site
SELFUPI_URL=http://localhost:8787 \
SELFUPI_KEY=supi_live_your_key \
SELFUPI_WEBHOOK=http://localhost:8898/webhook.php \
php -S localhost:8898 -t examples/php-merchant

# terminal 3 — webhook retries
php bin/selfupi worker
```

Open http://localhost:8898 and pay. For local webhooks, set
`ALLOW_PRIVATE_WEBHOOKS=true` in the gateway's `.env` — never in production.

### What the example deliberately gets right

- The amount comes from the server's cart, never from the browser.
- The API key stays on the server.
- `onSuccess` does **not** mark the order paid; it asks the merchant's own server,
  which asks SelfUPI.
- The webhook verifies the signature against the raw body before trusting anything.
