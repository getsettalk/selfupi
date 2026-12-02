<?php

use SelfUpi\Core\View;

/** @var array<int, array{type:string, message:string}> $flash */
/** @var array<string, string> $errors */
?>
<?php foreach (($flash ?? []) as $message) : ?>
    <div class="alert alert-<?= View::e($message['type'] === 'error' ? 'error' : $message['type']) ?>" role="alert">
        <span><?= View::e($message['message']) ?></span>
    </div>
<?php endforeach; ?>

<?php if (!empty($errors) && empty($hideErrorSummary)) : ?>
    <div class="alert alert-error" role="alert">
        <div>
            <strong>Please check the form:</strong>
            <ul style="margin:6px 0 0;padding-left:18px">
                <?php foreach ($errors as $field => $message) : ?>
                    <li><?= View::e($message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>
