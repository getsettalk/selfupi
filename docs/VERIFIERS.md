# Verification drivers

A verifier answers exactly one question: **has this order been paid?**

Everything else — QR generation, the checkout page, webhooks, the dashboard — is
independent of how that question gets answered.

## Shipped drivers

### `manual` (default)

The buyer pays with any UPI app, then types the UTR (the 12-digit UPI transaction
reference) into the checkout page. The merchant approves or rejects it from the
dashboard. The order becomes `paid` only on approval.

- Works for **everyone**, with no bank or PSP integration.
- A UTR can be claimed for only one order per merchant, which stops the obvious replay.
- "Auto-approve references" in Settings skips the human step. That means the order is
  marked paid on the buyer's word alone — only turn it on if you reconcile your bank
  statement separately.

### `paytm`

Calls Paytm's Transaction Status API with the merchant's MID and merchant key,
and matches the returned amount against the order before paying it.

- Needs **Paytm for Business** credentials. The merchant key is stored encrypted with `APP_KEY`.
- `TXN_SUCCESS` with a different amount is treated as **failed**, never paid.
- Result code `331` ("no record found") means *pending*, not failed.
- An unreadable or non-200 response is *unavailable* — the order stays pending.

> Honest status: the request building, checksum and response mapping are
> unit-tested against fixtures, but this driver has not been run against a live
> Paytm account in this repository. Test one real ₹1 order before relying on it.

## Writing your own

```php
namespace SelfUpi\Verifiers;

final class MyBankVerifier implements VerifierInterface
{
    public function key(): string { return 'mybank'; }

    public function label(): string { return 'MyBank statement polling'; }

    public function description(): string
    {
        return 'Checks your MyBank business account for a credit matching the order reference.';
    }

    public function supportsAutomaticCheck(): bool { return true; }

    public function requiresBuyerReference(): bool { return false; }

    public function check(array $order, array $merchant): VerificationResult
    {
        $credit = MyBankApi::findCredit((string) $order['order_id']);

        if ($credit === null) {
            return VerificationResult::pending('No matching credit yet.');
        }

        // Never skip this check.
        if ($credit['amount_paise'] !== (int) $order['amount_paise']) {
            return VerificationResult::failed('A different amount was received.');
        }

        return VerificationResult::paid($credit['utr'], $credit['txn_id'], json_encode($credit));
    }

    /** @return array<string, string> field => what the merchant must fix */
    public function configurationIssues(array $merchant): array
    {
        return empty($merchant['upi_id']) ? ['upi_id' => 'Add the UPI ID that receives the money.'] : [];
    }
}
```

Register it in `VerifierRegistry::bootDefaults()`:

```php
self::register(new MyBankVerifier());
```

It now appears in the Settings dropdown and on the public home page. No other file
needs to change.

## The four results

| Result | Meaning | Effect |
|---|---|---|
| `VerificationResult::paid($utr, $txnId, $raw)` | Certain the exact amount arrived for this order. | Order becomes `paid`, webhook queued **once**. |
| `VerificationResult::pending($message)` | Not yet. | Nothing changes; polled again. |
| `VerificationResult::failed($message)` | Definitely wrong — wrong amount, declined. | Order can expire; never pays. |
| `VerificationResult::unavailable($message)` | *You could not tell* — provider down, credentials missing. | Nothing changes. **Never** returns paid. |

The distinction between `failed` and `unavailable` is the one that matters: a
provider outage must never look like a failed payment, and must certainly never
look like a successful one.

## Rules for a driver

1. **Match the amount.** A successful transaction for a different amount is not this order.
2. **Match the reference.** The order id travels in both `tr` and `tn` of the UPI link.
3. **Never guess.** When unsure, return `pending` or `unavailable`.
4. **Keep the raw response.** Pass it to `paid()` / `failed()`; it is stored for disputes.
5. **Make `check()` cheap and idempotent.** It runs every 3 seconds per open checkout.
6. **Do not write to the orders table.** `OrderService` owns the state transition.

## Testing a driver

Cover at minimum: paid, pending, failed, **wrong amount**, and a garbage response.
See `tests/unit/PaytmVerifierTest.php` for the shape — the HTTP layer is injected
so tests never touch the network.
