<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; /** @var string $token */ ?>
<div class="card">
    <div class="card-body">
        <h1 style="font-size:1.4rem">Choose a new password</h1>

        <form method="post" action="/reset-password" novalidate>
            <?= Csrf::field() ?>
            <input type="hidden" name="token" value="<?= View::e($token) ?>">

            <div class="field <?= isset($errors['password']) ? 'has-error' : '' ?>">
                <label for="password">New password</label>
                <input type="password" id="password" name="password" autocomplete="new-password" required minlength="10">
                <p class="hint">At least 10 characters.</p>
                <?php if (isset($errors['password'])) : ?><p class="error-text"><?= View::e($errors['password']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm new password</label>
                <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required minlength="10">
            </div>

            <button class="btn btn-block" type="submit">Update password</button>
        </form>
    </div>
</div>
