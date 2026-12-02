<?php

use SelfUpi\Core\Csrf;
use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var array<string, mixed> $merchant */
/** @var array<string, \SelfUpi\Verifiers\VerifierInterface> $verifiers */
/** @var bool $hasPaytmKey */

$value = static fn (string $key, mixed $fallback = '') => View::e($old[$key] ?? $merchant[$key] ?? $fallback);
?>
<div class="page-head">
    <h1>Settings</h1>
    <p class="muted">Payments are collected on these details. Nothing here is shared with any third party.</p>
</div>

<form method="post" action="/settings" enctype="multipart/form-data" novalidate style="max-width:720px">
    <?= Csrf::field() ?>

    <div class="card" style="margin-bottom:18px">
        <div class="card-head"><div><?= Icon::svg('bank', 17) ?><h2>Business</h2></div></div>
        <div class="card-body">
            <div class="field <?= isset($errors['business_name']) ? 'has-error' : '' ?>">
                <label for="business_name">Business name</label>
                <input type="text" id="business_name" name="business_name" required maxlength="80" value="<?= $value('business_name') ?>">
                <?php if (isset($errors['business_name'])) : ?><p class="error-text"><?= View::e($errors['business_name']) ?></p><?php endif; ?>
            </div>

            <div class="field <?= isset($errors['payee_name']) ? 'has-error' : '' ?>">
                <label for="payee_name">Payee name shown in UPI apps</label>
                <input type="text" id="payee_name" name="payee_name" required maxlength="50" value="<?= $value('payee_name') ?>"
                       aria-describedby="payee-hint">
                <p class="hint" id="payee-hint">Letters, numbers, spaces, dots and &amp; only — UPI apps reject other characters.</p>
                <?php if (isset($errors['payee_name'])) : ?><p class="error-text"><?= View::e($errors['payee_name']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="logo">Logo <span class="subtle">(optional, PNG/JPG/WebP, max 2 MB)</span></label>
                <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp">
                <?php if (!empty($merchant['logo_path'])) : ?>
                    <p class="hint">
                        Current: <img src="/media/logo/<?= View::e($merchant['logo_path']) ?>" alt="" style="height:28px;vertical-align:middle;border-radius:6px">
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:18px">
        <div class="card-head"><div><?= Icon::svg('wallet', 17) ?><h2>Where the money goes</h2></div></div>
        <div class="card-body">
            <div class="field <?= isset($errors['upi_id']) ? 'has-error' : '' ?>">
                <label for="upi_id">Your UPI ID</label>
                <input type="text" id="upi_id" name="upi_id" required placeholder="yourname@okaxis"
                       value="<?= $value('upi_id') ?>" aria-describedby="upi-hint">
                <p class="hint" id="upi-hint">Every QR is generated for this VPA. Money moves from the buyer straight to you.</p>
                <?php if (isset($errors['upi_id'])) : ?><p class="error-text"><?= View::e($errors['upi_id']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="verifier">How payments are verified</label>
                <select id="verifier" name="verifier" aria-describedby="verifier-hint">
                    <?php foreach ($verifiers as $key => $verifier) : ?>
                        <option value="<?= View::e($key) ?>" <?= ($merchant['verifier'] ?? 'manual') === $key ? 'selected' : '' ?>>
                            <?= View::e($verifier->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint" id="verifier-hint">
                    <?php foreach ($verifiers as $key => $verifier) : ?>
                        <span data-verifier-help="<?= View::e($key) ?>" <?= ($merchant['verifier'] ?? 'manual') === $key ? '' : 'hidden' ?>>
                            <?= View::e($verifier->description()) ?>
                        </span>
                    <?php endforeach; ?>
                </p>
            </div>

            <div class="check" style="margin-bottom:16px">
                <input type="checkbox" id="manual_auto_approve" name="manual_auto_approve" value="1"
                       <?= !empty($merchant['manual_auto_approve']) ? 'checked' : '' ?>>
                <div>
                    <label for="manual_auto_approve">Auto-approve submitted references</label>
                    <p class="hint">
                        Convenient, but it marks an order paid on the buyer's word alone. Leave this off unless you
                        reconcile your bank statement separately.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:18px" data-verifier-panel="paytm" <?= ($merchant['verifier'] ?? '') === 'paytm' ? '' : 'hidden' ?>>
        <div class="card-head"><div><?= Icon::svg('puzzle', 17) ?><h2>Paytm for Business</h2></div></div>
        <div class="card-body">
            <div class="field">
                <label for="paytm_mid">Paytm MID</label>
                <input type="text" id="paytm_mid" name="paytm_mid" maxlength="60" value="<?= $value('paytm_mid') ?>">
            </div>
            <div class="field">
                <label for="paytm_key">Merchant key</label>
                <input type="password" id="paytm_key" name="paytm_key" autocomplete="off"
                       placeholder="<?= $hasPaytmKey ? 'Saved — type a new key to replace it' : 'Paste your merchant key' ?>">
                <p class="hint">Stored encrypted with your APP_KEY and never shown again.</p>
            </div>
            <div class="field">
                <label for="paytm_status_url">Status URL override <span class="subtle">(optional)</span></label>
                <input type="url" id="paytm_status_url" name="paytm_status_url" value="<?= $value('paytm_status_url') ?>"
                       placeholder="https://securegw.paytm.in/v3/order/status">
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:18px">
        <div class="card-head"><div><?= Icon::svg('webhook', 17) ?><h2>Orders &amp; webhooks</h2></div></div>
        <div class="card-body">
            <div class="field <?= isset($errors['webhook_url']) ? 'has-error' : '' ?>">
                <label for="webhook_url">Default webhook URL <span class="subtle">(optional)</span></label>
                <input type="url" id="webhook_url" name="webhook_url" value="<?= $value('webhook_url') ?>"
                       placeholder="https://yoursite.com/selfupi-webhook">
                <p class="hint">Used when a create-order call does not send its own <code>webhook_url</code>. Must be https.</p>
                <?php if (isset($errors['webhook_url'])) : ?><p class="error-text"><?= View::e($errors['webhook_url']) ?></p><?php endif; ?>
            </div>

            <div class="grid grid-3">
                <div class="field">
                    <label for="order_ttl_seconds">Link validity (seconds)</label>
                    <input type="number" id="order_ttl_seconds" name="order_ttl_seconds" min="60" max="3600"
                           value="<?= (int) ($merchant['order_ttl_seconds'] ?? 300) ?>">
                </div>
                <div class="field">
                    <label for="min_amount">Minimum amount (₹)</label>
                    <input type="text" id="min_amount" name="min_amount" inputmode="decimal" value="<?= View::e($minAmount) ?>">
                </div>
                <div class="field">
                    <label for="max_amount">Maximum amount (₹)</label>
                    <input type="text" id="max_amount" name="max_amount" inputmode="decimal" value="<?= View::e($maxAmount) ?>">
                </div>
            </div>
        </div>
        <div class="card-foot row-between">
            <span class="subtle">Changes apply to new orders only.</span>
            <button class="btn" type="submit">Save settings</button>
        </div>
    </div>
</form>

<script>
  (function () {
    var select = document.getElementById('verifier');
    if (!select) { return; }

    function sync() {
      document.querySelectorAll('[data-verifier-help]').forEach(function (el) {
        el.hidden = el.getAttribute('data-verifier-help') !== select.value;
      });
      document.querySelectorAll('[data-verifier-panel]').forEach(function (el) {
        el.hidden = el.getAttribute('data-verifier-panel') !== select.value;
      });
    }

    select.addEventListener('change', sync);
    sync();
  })();
</script>
