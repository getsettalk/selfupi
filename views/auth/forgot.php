<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; ?>
<div class="card">
    <div class="card-body">
        <h1 style="font-size:1.4rem">Reset your password</h1>
        <p class="muted">We will email you a link that works for one hour.</p>

        <form method="post" action="/forgot-password" novalidate>
            <?= Csrf::field() ?>
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email" required>
            </div>
            <button class="btn btn-block" type="submit">Send reset link</button>
        </form>

        <p class="center subtle" style="margin:16px 0 0"><a href="/login">Back to sign in</a></p>
    </div>
</div>
