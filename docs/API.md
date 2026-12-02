# SelfUPI REST API

Base URL: `https://your-host/api/v1`
Authentication: `X-API-Key: supi_live_…` (an `Authorization: Bearer …` header also works)
Content type: `application/json`

Every response carries `ok`. Errors look like:

```json
{ "ok": false, "error": "invalid_amount", "message": "…", "errors": { "amount": "…" } }
```

---

## POST /orders

Creates a payment order.

| Field | Type | Required | Notes |
|---|---|---|---|
| `amount` | number / string | yes | Rupees, up to 2 decimals. Must sit inside the merchant's configured min/max. |
| `customer_name` | string | no | ≤ 80 chars. Shown in the passbook and echoed in the webhook. |
| `customer_email` | string | no | Stored for your records only. |
| `customer_phone` | string | no | Digits, spaces, `+` and `-`. |
| `note` | string | no | ≤ 120 chars. |
| `webhook_url` | string | no | Public `https://` URL. Overrides the account default for this order. |
| `link_type` | string | no | `one_time` (default). |
| `idempotency_key` | string | no | Repeating a call with the same key returns the original order instead of creating a second one. May also be sent as an `Idempotency-Key` header. |

**201**

```json
{
  "ok": true,
  "order_id": "ORDK7Q2M9X4B1ZP",
  "amount": 1499,
  "amount_paise": 149900,
  "currency": "INR",
  "customer_name": "Rahul Sharma",
  "note": null,
  "status": "pending",
  "utr": null,
  "paid_at": null,
  "created_at": "2026-12-02T10:21:00.000Z",
  "expires_at": "2026-12-02T10:26:00.000Z",
  "payment_url": "https://your-host/pay/ORDK7Q2M9X4B1ZP"
}
```

`order_id` is always `ORD` plus 12 uppercase letters/digits — 15 characters.
`amount_paise` is the authoritative integer; `amount` is a convenience and, being
JSON, loses a trailing `.0`.

---

## GET /orders/{order_id}

Reads one order. Reading also refreshes it: an order past `expires_at` flips to
`expired`, and an automatic verifier is polled.

**200**

```json
{
  "ok": true,
  "order": {
    "order_id": "ORDK7Q2M9X4B1ZP",
    "amount": 1499,
    "amount_paise": 149900,
    "currency": "INR",
    "customer_name": "Rahul Sharma",
    "note": null,
    "status": "paid",
    "utr": "412345678901",
    "paid_at": "2026-12-02T10:21:44.000Z",
    "created_at": "2026-12-02T10:21:00.000Z",
    "expires_at": "2026-12-02T10:26:00.000Z"
  }
}
```

| Status | Meaning |
|---|---|
| `pending` | Waiting for payment, inside the validity window. |
| `paid` | Confirmed. Safe to fulfil — once. |
| `expired` | Not paid in time. Create a new order. |
| `failed` | The verifier rejected the payment (e.g. a different amount arrived). |

---

## GET /orders

Lists orders for reconciliation.

| Query | Default | Notes |
|---|---|---|
| `page` | 1 | |
| `per_page` | 25 | max 100 |
| `status` | — | `pending`, `paid`, `expired`, `failed` |

```json
{ "ok": true, "page": 1, "per_page": 25, "total": 134, "orders": [ … ] }
```

---

## GET /me

Confirms the key works and reports account configuration.

```json
{
  "ok": true,
  "merchant": {
    "business_name": "Chai Point",
    "upi_id": "chaipoint@okaxis",
    "verifier": "manual",
    "ready": true,
    "order_ttl_seconds": 300,
    "min_amount": 1,
    "max_amount": 100000,
    "default_webhook_url": "https://you.example/hook"
  },
  "api_key": { "prefix": "supi_live_Ehvb", "label": "Default key", "created_at": "…" },
  "api_version": "v1",
  "checkout_script": "https://your-host/checkout.js"
}
```

---

## Compatibility aliases

For integrations written against the common hosted-gateway shape:

- `POST /api/public/v1/create-order` → same as `POST /api/v1/orders`
- `GET /api/public/v1/order-status?order_id=ORD…` → same as `GET /api/v1/orders/{id}`

---

## Errors

| HTTP | `error` | When |
|---|---|---|
| 400 | `invalid_json` | Body was not valid JSON. |
| 400 | `invalid_request` | A field is missing or the wrong type. |
| 400 | `invalid_amount` | Not a valid rupee amount, or outside the merchant's range. |
| 400 | `invalid_webhook_url` | Not a public `https://` URL. |
| 400 | `UPI_NOT_CONFIGURED` | The merchant has not set a UPI ID (or verifier credentials). |
| 401 | `invalid_api_key` | Key missing, revoked or regenerated. |
| 403 | `merchant_inactive` | Suspended by the server admin. |
| 404 | `not_found` | No order with that id belongs to this key. |
| 409 | `utr_already_used` | That reference was already claimed for another order. |
| 409 | `order_expired` | The link expired before the buyer submitted a reference. |
| 429 | `rate_limited` | Default 60 requests/minute per key. Back off and retry. |
| 500 | `server_error` | Temporary. Retry. |

---

## Rules worth repeating

1. The API key lives on your server. Never in browser JavaScript.
2. Take the amount from your own cart, never from a browser-supplied value.
3. Fulfil only after your server has seen `status: "paid"` or verified a webhook signature.
4. Fulfil **once**. Webhooks are at-least-once.
5. Save `order_id` against the buyer before you open the checkout.
