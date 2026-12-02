<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; use SelfUpi\Support\Icon; /** @var array $checks */ /** @var bool $canProceed */ ?>
<div class="card">
    <div class="card-body">
        <h1 style="font-size:1.4rem">Install SelfUPI</h1>
        <p class="muted">A one-time setup. This page disappears as soon as it finishes.</p>

        <h2 style="font-size:.95rem;margin-top:20px">Environment</h2>
        <div class="table-wrap" style="border:1px solid var(--border);border-radius:var(--radius)">
            <table>
                <tbody>
                <?php foreach ($checks['items'] as $item) : ?>
                    <tr>
                        <td style="width:26px;color:<?= $item['ok'] ? 'var(--ok)' : 'var(--bad)' ?>"><?= Icon::svg($item['ok'] ? 'check-circle' : 'x-circle', 17) ?></td>
                        <td><?= View::e($item['label']) ?></td>
                        <td class="subtle right"><?= View::e($item['detail']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$canProceed) : ?>
            <div class="alert alert-error" style="margin-top:16px">
                <?= Icon::svg('alert', 18) ?>
                <div>
                    <strong>Fix these first, then reload:</strong>
                    <ul style="margin:6px 0 0;padding-left:18px">
                        <?php foreach ($checks['blocking'] as $problem) : ?><li><?= View::e($problem) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php else : ?>
            <form method="post" action="/install" novalidate style="margin-top:20px">
                <?= Csrf::field() ?>

                <fieldset>
                    <legend>Site</legend>
                    <div class="field <?= isset($errors['app_url']) ? 'has-error' : '' ?>">
                        <label for="app_url">Public URL</label>
                        <input type="url" id="app_url" name="app_url" required
                               value="<?= View::e($old['app_url'] ?? $suggestedUrl) ?>">
                        <p class="hint">Payment links are built from this. Use https in production.</p>
                        <?php if (isset($errors['app_url'])) : ?><p class="error-text"><?= View::e($errors['app_url']) ?></p><?php endif; ?>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Database</legend>
                    <div class="field">
                        <label for="db_driver">Engine</label>
                        <select id="db_driver" name="db_driver">
                            <option value="sqlite" <?= ($old['db_driver'] ?? 'sqlite') === 'sqlite' ? 'selected' : '' ?>>SQLite — nothing to set up</option>
                            <option value="mysql" <?= ($old['db_driver'] ?? '') === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB</option>
                        </select>
                    </div>

                    <div id="mysql-fields" <?= ($old['db_driver'] ?? 'sqlite') === 'mysql' ? '' : 'hidden' ?>>
                        <div class="grid grid-2">
                            <div class="field">
                                <label for="db_host">Host</label>
                                <input type="text" id="db_host" name="db_host" value="<?= View::e($old['db_host'] ?? '127.0.0.1') ?>">
                            </div>
                            <div class="field">
                                <label for="db_port">Port</label>
                                <input type="text" id="db_port" name="db_port" value="<?= View::e($old['db_port'] ?? '3306') ?>">
                            </div>
                        </div>
                        <div class="field <?= isset($errors['db_database']) ? 'has-error' : '' ?>">
                            <label for="db_database">Database name</label>
                            <input type="text" id="db_database" name="db_database" value="<?= View::e($old['db_database'] ?? 'selfupi') ?>">
                            <?php if (isset($errors['db_database'])) : ?><p class="error-text"><?= View::e($errors['db_database']) ?></p><?php endif; ?>
                        </div>
                        <div class="grid grid-2">
                            <div class="field">
                                <label for="db_username">User</label>
                                <input type="text" id="db_username" name="db_username" value="<?= View::e($old['db_username'] ?? '') ?>">
                            </div>
                            <div class="field">
                                <label for="db_password">Password</label>
                                <input type="password" id="db_password" name="db_password" autocomplete="off">
                            </div>
                        </div>
                        <p class="hint">Create the database first; SelfUPI creates the tables.</p>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Your admin account</legend>
                    <div class="field <?= isset($errors['name']) ? 'has-error' : '' ?>">
                        <label for="name">Your name</label>
                        <input type="text" id="name" name="name" required value="<?= View::e($old['name'] ?? '') ?>">
                        <?php if (isset($errors['name'])) : ?><p class="error-text"><?= View::e($errors['name']) ?></p><?php endif; ?>
                    </div>
                    <div class="field <?= isset($errors['business_name']) ? 'has-error' : '' ?>">
                        <label for="business_name">Business name</label>
                        <input type="text" id="business_name" name="business_name" required value="<?= View::e($old['business_name'] ?? '') ?>">
                        <?php if (isset($errors['business_name'])) : ?><p class="error-text"><?= View::e($errors['business_name']) ?></p><?php endif; ?>
                    </div>
                    <div class="field <?= isset($errors['email']) ? 'has-error' : '' ?>">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required value="<?= View::e($old['email'] ?? '') ?>">
                        <?php if (isset($errors['email'])) : ?><p class="error-text"><?= View::e($errors['email']) ?></p><?php endif; ?>
                    </div>
                    <div class="field <?= isset($errors['password']) ? 'has-error' : '' ?>">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password">
                        <p class="hint">At least 10 characters.</p>
                        <?php if (isset($errors['password'])) : ?><p class="error-text"><?= View::e($errors['password']) ?></p><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm password</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" required minlength="10" autocomplete="new-password">
                    </div>
                </fieldset>

                <button class="btn btn-block btn-lg" type="submit">Install</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
  (function () {
    var select = document.getElementById('db_driver');
    var fields = document.getElementById('mysql-fields');
    if (!select || !fields) { return; }
    select.addEventListener('change', function () { fields.hidden = select.value !== 'mysql'; });
  })();
</script>
