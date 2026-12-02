<?php use SelfUpi\Core\Csrf; use SelfUpi\Core\View; use SelfUpi\Support\Icon; ?>
<div class="page-head"><h1>Server settings</h1><p class="muted">These apply to the whole install.</p></div>

<form method="post" action="/admin/settings" style="max-width:620px">
    <?= Csrf::field() ?>
    <div class="card">
        <div class="card-body">
            <div class="check" style="margin-bottom:18px">
                <input type="checkbox" id="signups_open" name="signups_open" value="1" <?= $signupsOpen ? 'checked' : '' ?>>
                <div>
                    <label for="signups_open">Allow new sign-ups</label>
                    <p class="hint">Turn this off once your own accounts exist, if the server is not meant to be public.</p>
                </div>
            </div>

            <div class="field">
                <label for="announcement">Announcement banner <span class="subtle">(optional)</span></label>
                <input type="text" id="announcement" name="announcement" maxlength="300"
                       value="<?= View::e($settings['announcement'] ?? '') ?>">
                <p class="hint">Shown on the public home page. Leave empty to hide.</p>
            </div>
        </div>
        <div class="card-foot right">
            <button class="btn" type="submit"><?= Icon::svg('check', 16) ?> Save</button>
        </div>
    </div>
</form>
