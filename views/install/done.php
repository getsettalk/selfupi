<?php use SelfUpi\Core\View; ?>
<div class="card">
    <div class="card-body center">
        <div class="result-icon" style="background:var(--success-soft);color:var(--success);margin:0 auto 14px" aria-hidden="true">✓</div>
        <h1 style="font-size:1.35rem">SelfUPI is installed</h1>
        <p class="muted">Sign in as <strong><?= View::e($email) ?></strong> and add your UPI ID in Settings.</p>

        <div class="alert alert-warning" style="text-align:left;margin:18px 0">
            <div>
                <strong>Two things to do now:</strong>
                <ul style="margin:6px 0 0;padding-left:18px">
                    <li>Back up <code>.env</code> — webhook secrets are encrypted with its <code>APP_KEY</code>.</li>
                    <li>Schedule the worker so webhook retries run:<br>
                        <code>* * * * * cd <?= View::e(SelfUpi\Core\App::root()) ?> &amp;&amp; php bin/selfupi worker --once</code></li>
                </ul>
            </div>
        </div>

        <a class="btn btn-block btn-lg" href="/login">Sign in</a>
    </div>
</div>
