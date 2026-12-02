<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; use SelfUpi\Support\Icon; ?>
<div class="page-head">
    <h1>New payment link</h1>
    <p class="muted">Creates an order you can share directly — no code needed.</p>
</div>

<div class="card" style="max-width:520px">
    <div class="card-body">
        <form method="post" action="/create-link" novalidate>
            <?= Csrf::field() ?>

            <div class="field <?= isset($errors['amount']) ? 'has-error' : '' ?>">
                <label for="amount">Amount (₹)</label>
                <input type="text" id="amount" name="amount" inputmode="decimal" required
                       placeholder="499.00" value="<?= View::e($old['amount'] ?? '') ?>"
                       aria-describedby="amount-hint">
                <p class="hint" id="amount-hint">Between ₹<?= View::e($minAmount) ?> and ₹<?= View::e($maxAmount) ?>, up to 2 decimals.</p>
                <?php if (isset($errors['amount'])) : ?><p class="error-text"><?= View::e($errors['amount']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="customer_name">Customer name <span class="subtle">(optional)</span></label>
                <input type="text" id="customer_name" name="customer_name" maxlength="80"
                       value="<?= View::e($old['customer_name'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="note">Note <span class="subtle">(optional)</span></label>
                <input type="text" id="note" name="note" maxlength="120"
                       value="<?= View::e($old['note'] ?? '') ?>">
            </div>

            <button class="btn btn-block btn-lg" type="submit"><?= Icon::svg('link', 17) ?> Create link</button>
        </form>
    </div>
</div>
