<?php

use SelfUpi\Core\View;
use SelfUpi\Support\Icon;

/** @var array<int, array{type:string, message:string}> $flash */
/** @var array<string, string> $errors */

$flashIcons = [
    'success' => 'check-circle',
    'error' => 'x-circle',
    'warning' => 'alert',
    'info' => 'info',
];
?>
<?php foreach (($flash ?? []) as $message) :
    $type = $message['type'] === 'error' ? 'error' : $message['type']; ?>
    <div class="alert alert-<?= View::e($type) ?>" role="alert">
        <?= Icon::svg($flashIcons[$type] ?? 'info', 18) ?>
        <span><?= View::e($message['message']) ?></span>
    </div>
<?php endforeach; ?>

<?php if (!empty($errors) && empty($hideErrorSummary)) : ?>
    <div class="alert alert-error" role="alert">
        <?= Icon::svg('alert', 18) ?>
        <div>
            <strong>Please check the form</strong>
            <ul>
                <?php foreach ($errors as $message) : ?>
                    <li><?= View::e($message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>
