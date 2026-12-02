<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; ?>
<div class="card">
    <div class="card-body">
        <h1 style="font-size:1.4rem">Create your account</h1>
        <p class="muted">The first account on a fresh install becomes the server admin.</p>

        <form method="post" action="/signup" novalidate>
            <?= Csrf::field() ?>

            <div class="field <?= isset($errors['name']) ? 'has-error' : '' ?>">
                <label for="name">Your name</label>
                <input type="text" id="name" name="name" autocomplete="name" required maxlength="80"
                       value="<?= View::e($old['name'] ?? '') ?>">
                <?php if (isset($errors['name'])) : ?><p class="error-text"><?= View::e($errors['name']) ?></p><?php endif; ?>
            </div>

            <div class="field <?= isset($errors['business_name']) ? 'has-error' : '' ?>">
                <label for="business_name">Business name</label>
                <input type="text" id="business_name" name="business_name" required maxlength="80"
                       value="<?= View::e($old['business_name'] ?? '') ?>"
                       aria-describedby="business-hint">
                <p class="hint" id="business-hint">Buyers see this on the checkout page.</p>
                <?php if (isset($errors['business_name'])) : ?><p class="error-text"><?= View::e($errors['business_name']) ?></p><?php endif; ?>
            </div>

            <div class="field <?= isset($errors['email']) ? 'has-error' : '' ?>">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email" required
                       value="<?= View::e($old['email'] ?? '') ?>">
                <?php if (isset($errors['email'])) : ?><p class="error-text"><?= View::e($errors['email']) ?></p><?php endif; ?>
            </div>

            <div class="field <?= isset($errors['password']) ? 'has-error' : '' ?>">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="new-password"
                       required minlength="10" aria-describedby="password-hint">
                <p class="hint" id="password-hint">At least 10 characters.</p>
                <?php if (isset($errors['password'])) : ?><p class="error-text"><?= View::e($errors['password']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm password</label>
                <input type="password" id="password_confirmation" name="password_confirmation"
                       autocomplete="new-password" required minlength="10">
            </div>

            <button class="btn btn-block btn-lg" type="submit">Create account</button>
        </form>

        <p class="center subtle" style="margin:16px 0 0">Already have an account? <a href="/login">Sign in</a></p>
    </div>
</div>
