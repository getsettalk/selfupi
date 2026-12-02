<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; /** @var array<string,string> $errors */ /** @var array<string,mixed> $old */ ?>
<div class="card">
    <div class="card-body">
        <h1 style="font-size:1.4rem">Sign in</h1>
        <p class="muted">Use the email you signed up with.</p>

        <form method="post" action="/login" novalidate>
            <?= Csrf::field() ?>

            <div class="field <?= isset($errors['email']) ? 'has-error' : '' ?>">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email" required
                       value="<?= View::e($old['email'] ?? '') ?>"
                       <?= isset($errors['email']) ? 'aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['email'])) : ?><p class="error-text"><?= View::e($errors['email']) ?></p><?php endif; ?>
            </div>

            <div class="field <?= isset($errors['password']) ? 'has-error' : '' ?>">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
                <?php if (isset($errors['password'])) : ?><p class="error-text"><?= View::e($errors['password']) ?></p><?php endif; ?>
            </div>

            <button class="btn btn-block btn-lg" type="submit">Sign in</button>
        </form>

        <p class="center subtle" style="margin:16px 0 0">
            <a href="/forgot-password">Forgot password?</a> · <a href="/signup">Create an account</a>
        </p>
    </div>
</div>
